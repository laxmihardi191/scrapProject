<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$supplierId = isset($_GET['supplier_id']) ? (int) $_GET['supplier_id'] : 0;
$order = null;
$supplier = null;
$orderItems = [];
$approvalWorkflow = [];
$approvalHistory = [];
$canApprove = false;
$needsApproval = false;

if ($conn) {
    foreach (['quantity', 'rate'] as $field) {
        $check = $conn->query("SHOW COLUMNS FROM purchase_orders LIKE '$field'");
        if ($check && $check->num_rows === 0) {
            $conn->query("ALTER TABLE purchase_orders ADD COLUMN $field DECIMAL(12,2) NOT NULL DEFAULT 0.00");
        }
    }

    $itemCheck = $conn->query("SHOW TABLES LIKE 'purchase_order_items'");
    if ($itemCheck && $itemCheck->num_rows === 0) {
        $conn->query("CREATE TABLE purchase_order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            po_id INT NOT NULL,
            product_id INT NULL,
            description VARCHAR(255) DEFAULT NULL,
            quantity DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            gst_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            FOREIGN KEY (po_id) REFERENCES purchase_orders(id)
        ) ENGINE=InnoDB");
    } else {
        foreach (['product_id', 'description', 'gst_rate', 'gst_amount', 'line_total'] as $field) {
            $check = $conn->query("SHOW COLUMNS FROM purchase_order_items LIKE '$field'");
            if ($check && $check->num_rows === 0) {
                if ($field === 'description') {
                    $conn->query("ALTER TABLE purchase_order_items ADD COLUMN $field VARCHAR(255) DEFAULT NULL");
                } elseif ($field === 'product_id') {
                    $conn->query("ALTER TABLE purchase_order_items ADD COLUMN $field INT NULL");
                } else {
                    $conn->query("ALTER TABLE purchase_order_items ADD COLUMN $field DECIMAL(12,2) NOT NULL DEFAULT 0.00");
                }
            }
        }
    }
}

if ($conn && $editId > 0) {
    $stmt = $conn->prepare('SELECT * FROM purchase_orders WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $supplierId = $order['supplier_id'] ?? $supplierId;

    $itemStmt = $conn->prepare('SELECT * FROM purchase_order_items WHERE po_id = ? ORDER BY id ASC');
    $itemStmt->bind_param('i', $editId);
    $itemStmt->execute();
    $orderItems = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // Get approval workflow
    $workflowStmt = $conn->prepare('SELECT paw.*, u.full_name FROM po_approval_workflow paw LEFT JOIN users u ON u.id = paw.approver_id WHERE paw.po_id = ? ORDER BY paw.approval_stage ASC');
    $workflowStmt->bind_param('i', $editId);
    $workflowStmt->execute();
    $approvalWorkflow = $workflowStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // Get approval history
    $historyStmt = $conn->prepare('SELECT pah.*, u.full_name FROM po_approval_history pah LEFT JOIN users u ON u.id = pah.user_id WHERE pah.po_id = ? ORDER BY pah.created_at DESC');
    $historyStmt->bind_param('i', $editId);
    $historyStmt->execute();
    $approvalHistory = $historyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // Check if current user can approve
    if (($order['approval_status'] ?? 'draft') === 'pending_approval') {
        $currentUserRoleId = (int) ($_SESSION['role_id'] ?? 0);
        $checkApprovalStmt = $conn->prepare('SELECT id FROM po_approval_workflow WHERE po_id = ? AND approval_status = ? AND (approver_role_id = ? OR ? = 1) LIMIT 1');
        $pendingStatus = 'pending';
        $checkApprovalStmt->bind_param('isii', $editId, $pendingStatus, $currentUserRoleId, $currentUserRoleId);
        $checkApprovalStmt->execute();
        $canApprove = $checkApprovalStmt->get_result()->num_rows > 0;
    }
    
    $needsApproval = in_array($order['approval_status'] ?? 'draft', ['pending_approval', 'approved', 'rejected']);
}

if ($supplierId > 0 && $conn) {
    $stmt = $conn->prepare('SELECT * FROM suppliers WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $supplierId);
    $stmt->execute();
    $supplier = $stmt->get_result()->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: purchase_orders.php');
        exit;
    }

    // Handle approval actions
    if (isset($_POST['po_lifecycle_action'])) {
        $poId = (int) ($_POST['po_id'] ?? 0);
        $lifecycleAction = (string) $_POST['po_lifecycle_action'];
        if ($currentUserRoleId !== 1 || !in_array($lifecycleAction, ['cancel', 'delete'], true)) {
            flashMessage('danger', 'Only Admin users can cancel or delete approved purchase orders.');
        } else {
            $conn->begin_transaction();
            try {
                $poStmt = $conn->prepare("SELECT id, status, approval_status FROM purchase_orders WHERE id = ? FOR UPDATE");
                $poStmt->bind_param('i', $poId);
                $poStmt->execute();
                $poData = $poStmt->get_result()->fetch_assoc();
                if (!$poData || $poData['approval_status'] !== 'approved' || $poData['status'] === 'cancelled') {
                    throw new RuntimeException('Only an approved, active PO can be cancelled or deleted.');
                }

                $grnCheck = $conn->prepare('SELECT COUNT(*) AS grn_count FROM goods_receipts WHERE po_id = ?');
                $grnCheck->bind_param('i', $poId);
                $grnCheck->execute();
                $grnCount = (int) $grnCheck->get_result()->fetch_assoc()['grn_count'];
                if ($grnCount > 0) {
                    throw new RuntimeException('This PO has GRN history. Cancel or delete the GRN first, then cancel or delete the PO.');
                }

                if ($lifecycleAction === 'cancel') {
                    $cancelledStatus = 'cancelled';
                    $cancelStmt = $conn->prepare('UPDATE purchase_orders SET status = ? WHERE id = ?');
                    $cancelStmt->bind_param('si', $cancelledStatus, $poId);
                    $cancelStmt->execute();
                    flashMessage('success', 'Approved PO cancelled.');
                } else {
                    $deleteHistory = $conn->prepare('DELETE FROM po_approval_history WHERE po_id = ?');
                    $deleteHistory->bind_param('i', $poId);
                    $deleteHistory->execute();
                    $deleteWorkflow = $conn->prepare('DELETE FROM po_approval_workflow WHERE po_id = ?');
                    $deleteWorkflow->bind_param('i', $poId);
                    $deleteWorkflow->execute();
                    $deleteItems = $conn->prepare('DELETE FROM purchase_order_items WHERE po_id = ?');
                    $deleteItems->bind_param('i', $poId);
                    $deleteItems->execute();
                    $deletePo = $conn->prepare('DELETE FROM purchase_orders WHERE id = ?');
                    $deletePo->bind_param('i', $poId);
                    $deletePo->execute();
                    flashMessage('success', 'Approved PO deleted.');
                }
                $conn->commit();
            } catch (Throwable $exception) {
                $conn->rollback();
                flashMessage('danger', $exception->getMessage());
            }
        }
        header('Location: purchase_orders.php');
        exit;
    }

    if (isset($_POST['approve_po'])) {
        $poId = isset($_POST['po_id']) ? (int) $_POST['po_id'] : 0;
        $approvalComments = trim((string) ($_POST['approval_comments'] ?? ''));
        $approvalAction = trim((string) ($_POST['approval_action'] ?? ''));
        
        if ($poId > 0 && in_array($approvalAction, ['approve', 'reject'])) {
            $currentUserRoleId = (int) ($_SESSION['role_id'] ?? 0);
            $currentUserId = (int) ($_SESSION['user_id'] ?? 0);
            
            // Update the approval workflow record
            $updateStmt = $conn->prepare('UPDATE po_approval_workflow SET approval_status = ?, approver_id = ?, comments = ?, approved_date = NOW() WHERE po_id = ? AND approval_status = ? AND (approver_role_id = ? OR ? = 1) LIMIT 1');
            $approvalStatus = ($approvalAction === 'approve') ? 'approved' : 'rejected';
            $pendingStatus = 'pending';
            $updateStmt->bind_param('siissii', $approvalStatus, $currentUserId, $approvalComments, $poId, $pendingStatus, $currentUserRoleId, $currentUserRoleId);
            $updateStmt->execute();
            
            if ($updateStmt->affected_rows > 0) {
                // Check if all required approvals are done
                $checkAllStmt = $conn->prepare('SELECT COUNT(*) as pending_count FROM po_approval_workflow WHERE po_id = ? AND approval_status = ?');
                $checkAllStmt->bind_param('is', $poId, $pendingStatus);
                $checkAllStmt->execute();
                $pendingCheck = $checkAllStmt->get_result()->fetch_assoc();
                
                $newApprovalStatus = ($approvalAction === 'reject') ? 'rejected' : (($pendingCheck['pending_count'] == 0) ? 'approved' : 'pending_approval');
                
                // Update PO approval status
                $updatePoStmt = $conn->prepare('UPDATE purchase_orders SET approval_status = ?, approved_by = ?, approved_date = NOW() WHERE id = ?');
                $updatePoStmt->bind_param('sii', $newApprovalStatus, $currentUserId, $poId);
                $updatePoStmt->execute();
                
                // Add to approval history
                $action = ($approvalAction === 'approve') ? 'APPROVED' : 'REJECTED';
                $historyStmt = $conn->prepare('INSERT INTO po_approval_history (po_id, user_id, action, new_status, comments) VALUES (?, ?, ?, ?, ?)');
                $historyStmt->bind_param('iisss', $poId, $currentUserId, $action, $newApprovalStatus, $approvalComments);
                $historyStmt->execute();
                
                $message_text = ($approvalAction === 'approve') ? 'Purchase Order approved successfully.' : 'Purchase Order rejected.';
                flashMessage('success', $message_text);
            }
            
            if ($approvalAction === 'approve' && $newApprovalStatus === 'approved') {
                header('Location: goods_receipts.php?po_id=' . $poId);
            } else {
                header('Location: purchase_orders.php?edit=' . $poId);
            }
            exit;
        }
    }
    
    // Handle submit for approval
    if (isset($_POST['submit_for_approval'])) {
        $poId = isset($_POST['po_id']) ? (int) $_POST['po_id'] : 0;
        
        if ($poId > 0) {
            $poStmt = $conn->prepare('SELECT total_amount FROM purchase_orders WHERE id = ? LIMIT 1');
            $poStmt->bind_param('i', $poId);
            $poStmt->execute();
            $poData = $poStmt->get_result()->fetch_assoc();
            
            if ($poData) {
                $totalAmount = (float) $poData['total_amount'];
                
                // Get approval requirements based on amount
                $settingsStmt = $conn->prepare('SELECT approver_role_id, required_approvals FROM po_approval_settings WHERE min_amount <= ? AND (max_amount IS NULL OR max_amount >= ?) ORDER BY min_amount DESC LIMIT 1');
                $settingsStmt->bind_param('dd', $totalAmount, $totalAmount);
                $settingsStmt->execute();
                $settings = $settingsStmt->get_result()->fetch_assoc();
                
                if ($settings) {
                    $requiredApprovals = (int) $settings['required_approvals'];
                    $approverRoleId = (int) $settings['approver_role_id'];
                    
                    // Create approval workflow records
                    for ($i = 1; $i <= $requiredApprovals; $i++) {
                        $insertApprovalStmt = $conn->prepare('INSERT INTO po_approval_workflow (po_id, approval_stage, approver_role_id, approval_status) VALUES (?, ?, ?, ?)');
                        $approvalStatusValue = 'pending';
                        $insertApprovalStmt->bind_param('iiss', $poId, $i, $approverRoleId, $approvalStatusValue);
                        $insertApprovalStmt->execute();
                    }
                    
                    // Update PO status to pending_approval
                    $updatePoStmt = $conn->prepare('UPDATE purchase_orders SET approval_status = ? WHERE id = ?');
                    $pendingApprovalStatus = 'pending_approval';
                    $updatePoStmt->bind_param('si', $pendingApprovalStatus, $poId);
                    $updatePoStmt->execute();
                    
                    // Add to approval history
                    $currentUserId = (int) ($_SESSION['user_id'] ?? 0);
                    $action = 'SUBMITTED_FOR_APPROVAL';
                    $historyStmt = $conn->prepare('INSERT INTO po_approval_history (po_id, user_id, action, new_status) VALUES (?, ?, ?, ?)');
                    $historyStmt->bind_param('iiss', $poId, $currentUserId, $action, $pendingApprovalStatus);
                    $historyStmt->execute();
                    
                    flashMessage('success', 'Purchase Order submitted for approval.');
                } else {
                    flashMessage('danger', 'No approval settings configured for this amount.');
                }
            }
            
            header('Location: purchase_orders.php?edit=' . $poId);
            exit;
        }
    }

    $orderId = isset($_POST['order_id']) ? (int) $_POST['order_id'] : 0;
    $poNumber = trim((string) ($_POST['po_number'] ?? ''));
    $supplierIdPost = isset($_POST['supplier_id']) ? (int) $_POST['supplier_id'] : 0;
    $poDate = trim((string) ($_POST['po_date'] ?? ''));
    $deliveryDate = trim((string) ($_POST['delivery_date'] ?? ''));
    $status = trim((string) ($_POST['status'] ?? 'draft'));
    if ($status === 'received') {
        $status = 'confirmed';
    }
    $notes = trim((string) ($_POST['notes'] ?? ''));
    $items = $_POST['items'] ?? [];

    $lineTotalSum = 0.0;
    foreach ($items as $item) {
        $qty = (float) ($item['quantity'] ?? 0);
        $rate = (float) ($item['rate'] ?? 0);
        $gstRate = (float) ($item['gst_rate'] ?? 0);
        if ($qty <= 0 || $rate <= 0) {
            continue;
        }
        $base = $qty * $rate;
        $gstAmount = $base * ($gstRate / 100);
        $lineTotal = $base + $gstAmount;
        $lineTotalSum += $lineTotal;
    }

    if ($poNumber === '') {
        flashMessage('danger', 'PO Number is required.');
        header('Location: purchase_orders.php' . ($orderId ? '?edit=' . $orderId : ($supplierIdPost ? '?supplier_id=' . $supplierIdPost : '')));
        exit;
    }

    if ($supplierIdPost <= 0) {
        flashMessage('danger', 'Supplier is required.');
        header('Location: purchase_orders.php' . ($orderId ? '?edit=' . $orderId : ''));
        exit;
    }

    if ($lineTotalSum <= 0) {
        flashMessage('danger', 'At least one valid line item is required.');
        header('Location: purchase_orders.php' . ($orderId ? '?edit=' . $orderId : ($supplierIdPost ? '?supplier_id=' . $supplierIdPost : '')));
        exit;
    }

    $existingApprovalStatus = 'draft';
    if ($orderId > 0) {
        $approvalCheck = $conn->prepare('SELECT approval_status FROM purchase_orders WHERE id = ? LIMIT 1');
        $approvalCheck->bind_param('i', $orderId);
        $approvalCheck->execute();
        $existingApproval = $approvalCheck->get_result()->fetch_assoc();
        $existingApprovalStatus = (string) ($existingApproval['approval_status'] ?? 'draft');
        if ($existingApprovalStatus === 'pending_approval') {
            flashMessage('danger', 'This PO is pending approval and cannot be edited until it is approved or rejected.');
            header('Location: purchase_orders.php?edit=' . $orderId);
            exit;
        }
    }

    if ($orderId > 0) {
        $stmt = $conn->prepare('UPDATE purchase_orders SET po_number = ?, supplier_id = ?, po_date = ?, delivery_date = ?, total_amount = ?, status = ?, notes = ? WHERE id = ?');
        $stmt->bind_param('sissdssi', $poNumber, $supplierIdPost, $poDate, $deliveryDate, $lineTotalSum, $status, $notes, $orderId);
        $stmt->execute();
        $targetId = $orderId;
        flashMessage('success', 'Purchase Order updated successfully.');
    } else {
        $stmt = $conn->prepare('INSERT INTO purchase_orders (po_number, supplier_id, po_date, delivery_date, total_amount, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sissdss', $poNumber, $supplierIdPost, $poDate, $deliveryDate, $lineTotalSum, $status, $notes);
        $stmt->execute();
        $targetId = $conn->insert_id;
        flashMessage('success', 'Purchase Order created successfully.');
    }

    if ($orderId > 0 && in_array($existingApprovalStatus, ['approved', 'rejected'], true)) {
        $resetStatus = 'draft';
        $resetStmt = $conn->prepare('UPDATE purchase_orders SET approval_status = ?, approved_by = NULL, approved_date = NULL WHERE id = ?');
        $resetStmt->bind_param('si', $resetStatus, $orderId);
        $resetStmt->execute();
        $deleteWorkflow = $conn->prepare('DELETE FROM po_approval_workflow WHERE po_id = ?');
        $deleteWorkflow->bind_param('i', $orderId);
        $deleteWorkflow->execute();
        $currentUserId = (int) ($_SESSION['user_id'] ?? 0);
        $historyAction = 'EDITED_FOR_REAPPROVAL';
        $historyStmt = $conn->prepare('INSERT INTO po_approval_history (po_id, user_id, action, old_status, new_status) VALUES (?, ?, ?, ?, ?)');
        $historyStmt->bind_param('iisss', $orderId, $currentUserId, $historyAction, $existingApprovalStatus, $resetStatus);
        $historyStmt->execute();
        flashMessage('success', 'PO updated and reset to Draft. Submit it again for PO approval.');
    }

    $conn->query('DELETE FROM purchase_order_items WHERE po_id = ' . (int) $targetId);

    foreach ($items as $item) {
        $qty = (float) ($item['quantity'] ?? 0);
        $rate = (float) ($item['rate'] ?? 0);
        $gstRate = (float) ($item['gst_rate'] ?? 0);
        if ($qty <= 0 || $rate <= 0) {
            continue;
        }

        $description = trim((string) ($item['description'] ?? ''));
        $productId = isset($item['product_id']) ? (int) $item['product_id'] : 0;
        $base = $qty * $rate;
        $gstAmount = $base * ($gstRate / 100);
        $lineTotal = $base + $gstAmount;

        $insertItem = $conn->prepare('INSERT INTO purchase_order_items (po_id, product_id, description, quantity, unit_price, gst_rate, gst_amount, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $insertItem->bind_param('iisddddd', $targetId, $productId, $description, $qty, $rate, $gstRate, $gstAmount, $lineTotal);
        $insertItem->execute();
    }

    header('Location: purchase_orders.php?edit=' . $targetId);
    exit;
}

$suppliers = $conn ? $conn->query('SELECT id, name, gstin_number FROM suppliers ORDER BY name ASC') : null;
$orders = $conn ? $conn->query('SELECT po.*, s.name as supplier_name, s.gstin_number FROM purchase_orders po LEFT JOIN suppliers s ON s.id = po.supplier_id' . ($supplierId ? ' WHERE po.supplier_id = ' . $supplierId : '') . ' ORDER BY po.id DESC') : null;
$products = $conn ? $conn->query('SELECT p.id, p.name, p.purchase_price, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY c.name ASC, p.name ASC') : null;
$productOptions = [];
if ($products) {
    while ($product = $products->fetch_assoc()) {
        $productOptions[] = [
            'id' => (int) ($product['id'] ?? 0),
            'name' => (string) ($product['name'] ?? ''),
            'price' => (float) ($product['purchase_price'] ?? 0),
            'category_name' => (string) ($product['category_name'] ?? 'General')
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Orders</title>
    <style>
        body { margin:0; font-family:Arial,sans-serif; background:#f4f7fb; color:#1e2a39; }
        .layout { display:flex; min-height:100vh; }
        .content { flex:1; padding:28px; }
        .panel { background:white; border-radius:12px; padding:22px; box-shadow:0 8px 20px rgba(0,0,0,0.08); margin-bottom:20px; }
        h2 { color:#143d72; margin-top:0; }
        h3 { margin:0; }
        .topbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .alert { padding:10px 12px; border-radius:8px; margin-bottom:16px; }
        .alert-success { background:#e8f9ef; color:#1d6b40; border:1px solid #bfe9d2; }
        .alert-danger { background:#fdecea; color:#a63b3b; border:1px solid #f5b7b1; }
        .form-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px; margin-top:14px; }
        .field { display:flex; flex-direction:column; gap:8px; }
        label { font-weight:600; }
        input, select, textarea, button { font:inherit; }
        input, select { padding:10px 12px; border:1px solid #cdd7e5; border-radius:8px; }
        textarea { padding:10px 12px; border:1px solid #cdd7e5; border-radius:8px; resize:vertical; }
        button { background:#143d72; color:white; border:none; border-radius:8px; padding:11px 16px; cursor:pointer; font-weight:600; }
        .button-link { display:inline-block; background:#143d72; color:white; text-decoration:none; padding:10px 14px; border-radius:8px; font-weight:600; margin-bottom:14px; }
        .link-btn { display:inline-block; background:#eaf3ff; color:#143d72; text-decoration:none; padding:7px 10px; border-radius:8px; font-size:13px; font-weight:600; }
        table { width:100%; border-collapse:collapse; margin-top:18px; }
        th, td { text-align:left; padding:10px; border-bottom:1px solid #edf2f7; }
        th { color:#587089; font-size:12px; text-transform:uppercase; }
        .badge { display:inline-block; padding:4px 8px; border-radius:4px; font-size:11px; font-weight:600; }
        .badge-draft { background:#fff3cd; color:#856404; }
        .badge-confirmed { background:#d1ecf1; color:#0c5460; }
        .badge-received { background:#d4edda; color:#155724; }
        .badge-cancelled { background:#f8d7da; color:#721c24; }
        .badge-pending_approval { background:#ffc107; color:#000; }
        .badge-approved { background:#d4edda; color:#155724; }
        .badge-rejected { background:#f8d7da; color:#721c24; }
        .mini-btn { background:#eaf3ff; color:#143d72; }
        .approval-section { background:#f9f9f9; padding:14px; border-radius:8px; margin-top:14px; border-left:4px solid #143d72; }
        .workflow-item { display:flex; gap:10px; align-items:center; padding:8px; background:white; margin-bottom:8px; border-radius:6px; }
        .workflow-badge { min-width:100px; font-weight:600; font-size:11px; padding:4px 8px; border-radius:4px; text-align:center; }
        .badge-pending { background:#fff3cd; color:#856404; }
        .badge-stage { background:#e3f2fd; color:#143d72; }
        .approval-form { background:white; padding:12px; border-radius:6px; margin-top:10px; }
        .approval-form textarea { width:100%; }
        .history-item { padding:10px; background:#f5f5f5; border-left:3px solid #143d72; margin-bottom:8px; border-radius:4px; }
        .history-time { font-size:11px; color:#666; }
        .history-action { font-weight:600; }
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <div class="panel">
                <div class="topbar">
                    <h2>Purchase Orders</h2>
                    <a class="button-link" href="purchase_orders.php<?= $supplierId ? '?supplier_id=' . $supplierId : '' ?>">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="purchase_orders.php">
                    <?php if ($order): ?>
                        <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="field">
                            <label for="po_number">PO Number</label>
                            <input id="po_number" name="po_number" type="text" value="<?= htmlspecialchars($order['po_number'] ?? 'PO-' . date('Ymd') . '-' . rand(1000, 9999)) ?>" required>
                        </div>
                        <div class="field">
                            <label for="supplier_id">Supplier</label>
                            <select id="supplier_id" name="supplier_id" required onchange="updateSupplierGST()">
                                <option value="">Choose supplier</option>
                                <?php if ($suppliers && $suppliers->num_rows > 0): ?>
                                    <?php while ($sup = $suppliers->fetch_assoc()): ?>
                                        <option value="<?= (int)$sup['id'] ?>" data-gstin="<?= htmlspecialchars($sup['gstin_number'] ?? '') ?>" <?= ($supplierId == $sup['id'] || ($order && $order['supplier_id'] == $sup['id']) ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($sup['name']) ?>
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="gstin_number">Supplier GSTIN</label>
                            <input id="gstin_number" name="gstin_number" type="text" readonly value="<?= htmlspecialchars($supplier['gstin_number'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="po_date">PO Date</label>
                            <input id="po_date" name="po_date" type="date" value="<?= htmlspecialchars($order['po_date'] ?? date('Y-m-d')) ?>" required>
                        </div>
                        <div class="field">
                            <label for="delivery_date">Delivery Date</label>
                            <input id="delivery_date" name="delivery_date" type="date" value="<?= htmlspecialchars($order['delivery_date'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="draft" <?= ($order && $order['status'] === 'draft' ? 'selected' : '') ?>>Draft</option>
                                <option value="confirmed" <?= ($order && $order['status'] === 'confirmed' ? 'selected' : '') ?>>Confirmed</option>
                                <option value="cancelled" <?= ($order && $order['status'] === 'cancelled' ? 'selected' : '') ?>>Cancelled</option>
                            </select>
                        </div>
                        <?php if ($order && $needsApproval): ?>
                        <div class="field" style="grid-column: 1 / -1;">
                            <label>Approval Status</label>
                            <div style="padding:8px; background:#f5f5f5; border-radius:4px;">
                                <span class="badge badge-<?= htmlspecialchars($order['approval_status'] ?? 'draft') ?>">
                                    <?= ucfirst(str_replace('_', ' ', htmlspecialchars($order['approval_status'] ?? 'draft'))) ?>
                                </span>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if ($order && in_array(($order['approval_status'] ?? 'draft'), ['approved', 'rejected'], true)): ?>
                            <div class="field" style="grid-column: 1 / -1; color:#856404; background:#fff3cd; padding:10px; border-radius:6px;">
                                This PO has been reviewed. Saving changes will reset it to Draft and require PO approval again.
                            </div>
                        <?php endif; ?>
                        <div class="field" style="grid-column: 1 / -1;">
                            <label for="notes">Notes</label>
                            <textarea id="notes" name="notes" rows="3"><?= htmlspecialchars($order['notes'] ?? '') ?></textarea>
                        </div>
                    </div>

                    <div class="panel" style="margin-top:20px; padding:14px;">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px;">
                            <h3>Line Items</h3>
                            <button type="button" class="mini-btn" id="add-item-row">+ Add Row</button>
                        </div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Description</th>
                                    <th>Qty</th>
                                    <th>Rate</th>
                                    <th>GST %</th>
                                    <th>GST Amount</th>
                                    <th>Line Total</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="po-item-table-body">
                                <?php if (!empty($orderItems)): ?>
                                    <?php foreach ($orderItems as $index => $line): ?>
                                        <tr data-row-index="<?= $index ?>">
                                            <td>
                                                <select name="items[<?= $index ?>][product_id]">
                                                    <option value="">Choose product</option>
                                                    <?php foreach ($productOptions as $product): ?>
                                                        <option value="<?= (int)$product['id'] ?>" <?= ((int)($line['product_id'] ?? 0) === (int)$product['id'] ? 'selected' : '') ?> data-price="<?= (float)$product['price'] ?>"><?= htmlspecialchars($product['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td><input type="text" name="items[<?= $index ?>][description]" value="<?= htmlspecialchars($line['description'] ?? '') ?>"></td>
                                            <td><input type="number" step="0.01" min="0" name="items[<?= $index ?>][quantity]" class="item-quantity" value="<?= htmlspecialchars((string)($line['quantity'] ?? '0')) ?>"></td>
                                            <td><input type="number" step="0.01" min="0" name="items[<?= $index ?>][rate]" class="item-rate" value="<?= htmlspecialchars((string)($line['unit_price'] ?? '0')) ?>"></td>
                                            <td><input type="number" step="0.01" min="0" name="items[<?= $index ?>][gst_rate]" class="item-gst-rate" value="<?= htmlspecialchars((string)($line['gst_rate'] ?? '18')) ?>"></td>
                                            <td><input type="number" step="0.01" min="0" class="item-gst-amount" readonly value="<?= htmlspecialchars((string)($line['gst_amount'] ?? '0')) ?>"></td>
                                            <td><input type="number" step="0.01" min="0" class="item-line-total" readonly value="<?= htmlspecialchars((string)($line['line_total'] ?? '0')) ?>"></td>
                                            <td><button type="button" class="mini-btn remove-item-row">Remove</button></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr data-row-index="0">
                                        <td>
                                            <select name="items[0][product_id]">
                                                <option value="">Choose product</option>
                                                <?php foreach ($productOptions as $product): ?>
                                                    <option value="<?= (int)$product['id'] ?>" data-price="<?= (float)$product['price'] ?>"><?= htmlspecialchars($product['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td><input type="text" name="items[0][description]" value=""></td>
                                        <td><input type="number" step="0.01" min="0" name="items[0][quantity]" class="item-quantity" value="1"></td>
                                        <td><input type="number" step="0.01" min="0" name="items[0][rate]" class="item-rate" value="0"></td>
                                        <td><input type="number" step="0.01" min="0" name="items[0][gst_rate]" class="item-gst-rate" value="18"></td>
                                        <td><input type="number" step="0.01" min="0" class="item-gst-amount" readonly value="0"></td>
                                        <td><input type="number" step="0.01" min="0" class="item-line-total" readonly value="0"></td>
                                        <td><button type="button" class="mini-btn remove-item-row">Remove</button></td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-top:14px; flex-wrap:wrap;">
                            <strong>Grand Total:</strong>
                            <input id="po-grand-total" type="number" step="0.01" value="<?= htmlspecialchars((string)($order['total_amount'] ?? '0')) ?>" readonly style="width:180px;">
                        </div>
                    </div>

                    <?php if ($order && !empty($approvalWorkflow)): ?>
                    <div class="approval-section">
                        <h3 style="margin-top:0;">Approval Workflow</h3>
                        <?php foreach ($approvalWorkflow as $workflow): ?>
                            <div class="workflow-item">
                                <div class="workflow-badge badge-stage">Stage <?= htmlspecialchars($workflow['approval_stage']) ?></div>
                                <div style="flex:1;">
                                    <strong><?= $workflow['full_name'] ? htmlspecialchars($workflow['full_name']) : 'Pending Assignment' ?></strong>
                                </div>
                                <div class="workflow-badge badge-<?= htmlspecialchars($workflow['approval_status']) ?>">
                                    <?= ucfirst(htmlspecialchars($workflow['approval_status'])) ?>
                                </div>
                                <?php if ($workflow['comments']): ?>
                                    <div style="font-size:11px; color:#666;">
                                        <?= htmlspecialchars($workflow['comments']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <?php if ($order && ($order['approval_status'] ?? 'draft') === 'draft' && !$needsApproval): ?>
                    <div style="margin-top:16px;">
                        <form method="POST" action="purchase_orders.php" style="display:inline;">
                            <input type="hidden" name="po_id" value="<?= (int)$order['id'] ?>">
                            <button type="submit" name="submit_for_approval" style="background:#28a745; margin-right:8px;">Submit for Approval</button>
                        </form>
                    </div>
                    <?php endif; ?>

                    <?php if ($canApprove && ($order['approval_status'] ?? 'draft') === 'pending_approval'): ?>
                    <div class="approval-form">
                        <h3 style="margin-top:0;">Approval Action</h3>
                        <form method="POST" action="purchase_orders.php">
                            <input type="hidden" name="po_id" value="<?= (int)$order['id'] ?>">
                            <input type="hidden" name="approve_po" value="1">
                            
                            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:14px; margin-bottom:14px;">
                                <div class="field">
                                    <label for="approval_action">Action</label>
                                    <select id="approval_action" name="approval_action" required>
                                        <option value="">Select Action</option>
                                        <option value="approve">Approve</option>
                                        <option value="reject">Reject</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="field">
                                <label for="approval_comments">Comments</label>
                                <textarea id="approval_comments" name="approval_comments" rows="3" placeholder="Add your comments..."></textarea>
                            </div>
                            
                            <button type="submit" style="background:#28a745;">Submit Approval</button>
                        </form>
                    </div>
                    <?php endif; ?>

                    <?php if ($order && !empty($approvalHistory)): ?>
                    <div class="approval-section" style="margin-top:16px;">
                        <h3 style="margin-top:0;">Approval History</h3>
                        <?php foreach ($approvalHistory as $history): ?>
                            <div class="history-item">
                                <div class="history-action"><?= htmlspecialchars($history['action']) ?></div>
                                <div class="history-time"><?= htmlspecialchars($history['full_name'] ?? 'System') ?> - <?= date('M d, Y H:i', strtotime($history['created_at'])) ?></div>
                                <?php if ($history['comments']): ?>
                                    <div style="font-size:12px; margin-top:4px; color:#333;">
                                        <?= htmlspecialchars($history['comments']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <div style="margin-top:16px;">
                        <button type="submit"><?= $order && in_array(($order['approval_status'] ?? 'draft'), ['approved', 'rejected'], true) ? 'Edit & Resubmit PO' : ($order ? 'Update Purchase Order' : 'Add Purchase Order') ?></button>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Purchase Order List <?php if ($supplier): ?> - <?= htmlspecialchars($supplier['name']) ?> <?php endif; ?></h2>
                <table>
                    <thead>
                        <tr>
                            <th>PO Number</th>
                            <th>Supplier</th>
                            <th>GSTIN</th>
                            <th>PO Date</th>
                            <th>Delivery Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Approval Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($orders && $orders->num_rows > 0): ?>
                            <?php while ($row = $orders->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['po_number']) ?></td>
                                    <td><?= htmlspecialchars($row['supplier_name'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($row['gstin_number'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($row['po_date']) ?></td>
                                    <td><?= htmlspecialchars($row['delivery_date'] ?? '-') ?></td>
                                    <td>INR <?= number_format((float)($row['total_amount'] ?? 0), 2) ?></td>
                                    <td><span class="badge badge-<?= htmlspecialchars($row['status']) ?>"><?= ucfirst(htmlspecialchars($row['status'])) ?></span></td>
                                    <td><span class="badge badge-<?= htmlspecialchars($row['approval_status'] ?? 'draft') ?>"><?= ucfirst(str_replace('_', ' ', htmlspecialchars($row['approval_status'] ?? 'draft'))) ?></span></td>
                                    <td>
                                        <a class="link-btn" href="purchase_orders.php?edit=<?= (int)$row['id'] ?>">Edit</a>
                                        <?php if (($row['approval_status'] ?? '') === 'approved' && $row['status'] !== 'cancelled' && (int) ($_SESSION['role_id'] ?? 0) === 1): ?>
                                            <form method="post" style="display:inline; margin-left:4px;" onsubmit="return confirm('Cancel this approved PO?');">
                                                <input type="hidden" name="po_id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" name="po_lifecycle_action" value="cancel" class="mini-btn">Cancel</button>
                                            </form>
                                            <form method="post" style="display:inline; margin-left:4px;" onsubmit="return confirm('Delete this approved PO permanently?');">
                                                <input type="hidden" name="po_id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" name="po_lifecycle_action" value="delete" class="mini-btn" style="background:#a63b3b; color:#fff;">Delete</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="9">No purchase orders found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script>
        const purchaseOrderProducts = <?php echo json_encode($productOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;

        function updateSupplierGST() {
            const select = document.getElementById('supplier_id');
            const option = select.options[select.selectedIndex];
            const gstin = option ? (option.getAttribute('data-gstin') || '') : '';
            document.getElementById('gstin_number').value = gstin;
        }

        function escapeHtml(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function getProductSelectMarkup(selectedId = '') {
            const grouped = {};
            purchaseOrderProducts.forEach(function (product) {
                const category = product.category_name || 'General';
                if (!grouped[category]) {
                    grouped[category] = [];
                }
                grouped[category].push(product);
            });

            let html = '<option value="">Choose product</option>';
            Object.keys(grouped).forEach(function (category) {
                html += '<optgroup label="' + escapeHtml(category) + '">';
                grouped[category].forEach(function (product) {
                    const selected = String(product.id) === String(selectedId) ? ' selected' : '';
                    html += '<option value="' + product.id + '" data-price="' + product.price + '"' + selected + '>' + escapeHtml(product.name) + '</option>';
                });
                html += '</optgroup>';
            });
            return html;
        }

        function calculateRowTotals(row) {
            const qty = parseFloat(row.querySelector('.item-quantity')?.value || 0);
            const rate = parseFloat(row.querySelector('.item-rate')?.value || 0);
            const gstRate = parseFloat(row.querySelector('.item-gst-rate')?.value || 0);
            const base = qty * rate;
            const gstAmount = base * (gstRate / 100);
            const lineTotal = base + gstAmount;
            row.querySelector('.item-gst-amount').value = isNaN(gstAmount) ? '0.00' : gstAmount.toFixed(2);
            row.querySelector('.item-line-total').value = isNaN(lineTotal) ? '0.00' : lineTotal.toFixed(2);
        }

        function updateGrandTotal() {
            let total = 0;
            document.querySelectorAll('#po-item-table-body tr').forEach(function (row) {
                const lineValue = parseFloat(row.querySelector('.item-line-total')?.value || 0);
                total += lineValue;
            });
            document.getElementById('po-grand-total').value = total.toFixed(2);
        }

        function attachRowEvents(row) {
            row.querySelector('.remove-item-row')?.addEventListener('click', function () {
                row.remove();
                updateGrandTotal();
            });
            row.querySelector('.item-quantity')?.addEventListener('input', function () {
                calculateRowTotals(row);
                updateGrandTotal();
            });
            row.querySelector('.item-rate')?.addEventListener('input', function () {
                calculateRowTotals(row);
                updateGrandTotal();
            });
            row.querySelector('.item-gst-rate')?.addEventListener('input', function () {
                calculateRowTotals(row);
                updateGrandTotal();
            });
            row.querySelector('select[name$="[product_id]"]')?.addEventListener('change', function () {
                const selected = this.options[this.selectedIndex];
                const priceField = row.querySelector('.item-rate');
                if (selected && selected.dataset.price && priceField) {
                    priceField.value = parseFloat(selected.dataset.price || 0).toFixed(2);
                    calculateRowTotals(row);
                    updateGrandTotal();
                }
            });
            calculateRowTotals(row);
        }

        function addRow() {
            const tbody = document.getElementById('po-item-table-body');
            const index = tbody.children.length;
            const row = document.createElement('tr');
            row.setAttribute('data-row-index', index);
            row.innerHTML = `
                <td>
                    <select name="items[${index}][product_id]">${getProductSelectMarkup('')}</select>
                </td>
                <td><input type="text" name="items[${index}][description]" value=""></td>
                <td><input type="number" step="0.01" min="0" name="items[${index}][quantity]" class="item-quantity" value="1"></td>
                <td><input type="number" step="0.01" min="0" name="items[${index}][rate]" class="item-rate" value="0"></td>
                <td><input type="number" step="0.01" min="0" name="items[${index}][gst_rate]" class="item-gst-rate" value="18"></td>
                <td><input type="number" step="0.01" min="0" class="item-gst-amount" readonly value="0"></td>
                <td><input type="number" step="0.01" min="0" class="item-line-total" readonly value="0"></td>
                <td><button type="button" class="mini-btn remove-item-row">Remove</button></td>
            `;
            tbody.appendChild(row);
            attachRowEvents(row);
            updateGrandTotal();
        }

        document.getElementById('add-item-row').addEventListener('click', addRow);
        document.querySelectorAll('#po-item-table-body tr').forEach(function (row) {
            attachRowEvents(row);
        });
        updateSupplierGST();
        updateGrandTotal();
    </script>
</body>
</html>
