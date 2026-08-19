<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$grnId = (int) ($_GET['id'] ?? $_POST['grn_id'] ?? 0);
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);
$message = getFlashMessage();

if (!$conn || $grnId <= 0) {
    flashMessage('danger', 'Approved GRN was not found.');
    header('Location: goods_receipts.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $grnNumber = trim((string) ($_POST['grn_number'] ?? ''));
    $receiptDate = trim((string) ($_POST['receipt_date'] ?? date('Y-m-d')));
    $notes = trim((string) ($_POST['notes'] ?? ''));
    $items = $_POST['items'] ?? [];

    if ($grnNumber === '') {
        flashMessage('danger', 'GRN number is required.');
        header('Location: grn_edit.php?id=' . $grnId);
        exit;
    }

    $conn->begin_transaction();
    try {
        $grnStmt = $conn->prepare("SELECT po_id, status FROM goods_receipts WHERE id = ? FOR UPDATE");
        $grnStmt->bind_param('i', $grnId);
        $grnStmt->execute();
        $grn = $grnStmt->get_result()->fetch_assoc();
        if (!$grn || $grn['status'] !== 'approved') {
            throw new RuntimeException('Only an approved GRN can be edited.');
        }

        $oldItemsStmt = $conn->prepare('SELECT product_id, accepted_quantity FROM goods_receipt_items WHERE grn_id = ?');
        $oldItemsStmt->bind_param('i', $grnId);
        $oldItemsStmt->execute();
        $oldItems = $oldItemsStmt->get_result();
        $reverseStmt = $conn->prepare('UPDATE products SET current_stock = current_stock - ? WHERE id = ?');
        while ($oldItem = $oldItems->fetch_assoc()) {
            $oldAccepted = (float) $oldItem['accepted_quantity'];
            $oldProductId = (int) ($oldItem['product_id'] ?? 0);
            if ($oldProductId > 0 && $oldAccepted > 0) {
                $reverseStmt->bind_param('di', $oldAccepted, $oldProductId);
                $reverseStmt->execute();
            }
        }

        $validItems = [];
        $lookupStmt = $conn->prepare('SELECT product_id, quantity FROM purchase_order_items WHERE id = ? AND po_id = ? LIMIT 1');
        foreach ($items as $item) {
            $poItemId = (int) ($item['po_item_id'] ?? 0);
            $accepted = max(0, (float) ($item['accepted_quantity'] ?? 0));
            $rejected = max(0, (float) ($item['rejected_quantity'] ?? 0));
            if ($poItemId <= 0 || ($accepted <= 0 && $rejected <= 0)) {
                continue;
            }
            $lookupStmt->bind_param('ii', $poItemId, $grn['po_id']);
            $lookupStmt->execute();
            $poItem = $lookupStmt->get_result()->fetch_assoc();
            if (!$poItem || $accepted + $rejected > (float) $poItem['quantity']) {
                throw new RuntimeException('Received quantity exceeds the PO quantity.');
            }
            $validItems[] = [$poItemId, (int) ($poItem['product_id'] ?? 0), (float) $poItem['quantity'], $accepted, $rejected];
        }
        if (!$validItems) {
            throw new RuntimeException('Enter at least one accepted or rejected quantity.');
        }

        $deleteStmt = $conn->prepare('DELETE FROM goods_receipt_items WHERE grn_id = ?');
        $deleteStmt->bind_param('i', $grnId);
        $deleteStmt->execute();
        $updateStmt = $conn->prepare("UPDATE goods_receipts SET grn_number = ?, receipt_date = ?, status = 'pending_approval', notes = ?, received_by = ?, approved_by = NULL, approved_at = NULL WHERE id = ?");
        $updateStmt->bind_param('sssii', $grnNumber, $receiptDate, $notes, $currentUserId, $grnId);
        $updateStmt->execute();
        $itemStmt = $conn->prepare('INSERT INTO goods_receipt_items (grn_id, po_item_id, product_id, ordered_quantity, accepted_quantity, rejected_quantity) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($validItems as [$poItemId, $productId, $ordered, $accepted, $rejected]) {
            $itemStmt->bind_param('iiiddd', $grnId, $poItemId, $productId, $ordered, $accepted, $rejected);
            $itemStmt->execute();
        }
        $poStatus = 'confirmed';
        $poStmt = $conn->prepare("UPDATE purchase_orders SET status = ? WHERE id = ? AND status = 'received'");
        $poStmt->bind_param('si', $poStatus, $grn['po_id']);
        $poStmt->execute();
        $conn->commit();
        flashMessage('success', 'GRN updated and returned to pending approval. Stock remains unchanged until approval.');
        header('Location: goods_receipts.php');
        exit;
    } catch (Throwable $exception) {
        $conn->rollback();
        flashMessage('danger', $exception->getMessage());
        header('Location: grn_edit.php?id=' . $grnId);
        exit;
    }
}

$grnStmt = $conn->prepare("SELECT grn.*, po.po_number, po.id AS po_id, s.name AS supplier_name FROM goods_receipts grn JOIN purchase_orders po ON po.id = grn.po_id JOIN suppliers s ON s.id = po.supplier_id WHERE grn.id = ? AND grn.status = 'approved' LIMIT 1");
$grnStmt->bind_param('i', $grnId);
$grnStmt->execute();
$grn = $grnStmt->get_result()->fetch_assoc();
if (!$grn) {
    flashMessage('danger', 'Only approved GRNs can be edited.');
    header('Location: goods_receipts.php');
    exit;
}
$itemStmt = $conn->prepare('SELECT gri.*, poi.quantity, poi.product_id, poi.description, p.name AS product_name FROM goods_receipt_items gri JOIN purchase_order_items poi ON poi.id = gri.po_item_id LEFT JOIN products p ON p.id = gri.product_id WHERE gri.grn_id = ? ORDER BY gri.id');
$itemStmt->bind_param('i', $grnId);
$itemStmt->execute();
$items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Edit GRN</title>
<style>body{margin:0;font-family:Arial,sans-serif;background:#f4f7fb;color:#1e2a39}.layout{display:flex;min-height:100vh}.content{flex:1;padding:28px}.panel{background:#fff;border-radius:12px;padding:22px;box-shadow:0 8px 20px rgba(0,0,0,.08);margin-bottom:20px}h2{color:#143d72;margin-top:0}.field{display:flex;flex-direction:column;gap:8px;margin-top:14px}input,textarea,button{font:inherit}input,textarea{padding:10px 12px;border:1px solid #cdd7e5;border-radius:8px}button,.button-link{background:#143d72;color:#fff;border:0;border-radius:8px;padding:10px 14px;cursor:pointer;font-weight:600}.button-link{display:inline-block;text-decoration:none}table{width:100%;border-collapse:collapse;margin-top:18px}th,td{text-align:left;padding:10px;border-bottom:1px solid #edf2f7}th{color:#587089;font-size:12px;text-transform:uppercase}.alert{padding:10px 12px;border-radius:8px;margin-bottom:16px}.alert-danger{background:#fdecea;color:#a63b3b}.muted{color:#68798b;font-size:13px}</style></head>
<body><div class="layout"><?php include __DIR__ . '/module_nav.php'; ?><main class="content"><div class="panel"><h2>Edit Approved GRN and Resubmit</h2><?php if($message): ?><div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div><?php endif; ?><p class="muted">PO <?= htmlspecialchars($grn['po_number']) ?> | Supplier <?= htmlspecialchars($grn['supplier_name']) ?>. Existing posted stock will be reversed and the revised GRN must be approved again.</p><form method="post"><input type="hidden" name="grn_id" value="<?= $grnId ?>"><div class="field"><label>GRN Number</label><input name="grn_number" value="<?= htmlspecialchars($grn['grn_number']) ?>" required></div><div class="field"><label>Receipt Date</label><input type="date" name="receipt_date" value="<?= htmlspecialchars($grn['receipt_date']) ?>" required></div><table><thead><tr><th>Product</th><th>Ordered</th><th>Accepted</th><th>Rejected</th></tr></thead><tbody><?php foreach($items as $index=>$item): ?><tr><td><?= htmlspecialchars($item['product_name'] ?: $item['description'] ?: 'Unspecified item') ?><input type="hidden" name="items[<?= $index ?>][po_item_id]" value="<?= (int)$item['po_item_id'] ?>"></td><td><?= number_format((float)$item['quantity'],2) ?></td><td><input type="number" name="items[<?= $index ?>][accepted_quantity]" min="0" max="<?= htmlspecialchars($item['quantity']) ?>" step="0.01" value="<?= htmlspecialchars($item['accepted_quantity']) ?>"></td><td><input type="number" name="items[<?= $index ?>][rejected_quantity]" min="0" max="<?= htmlspecialchars($item['quantity']) ?>" step="0.01" value="<?= htmlspecialchars($item['rejected_quantity']) ?>"></td></tr><?php endforeach; ?></tbody></table><div class="field"><label>Notes</label><textarea name="notes" rows="3"><?= htmlspecialchars($grn['notes'] ?? '') ?></textarea></div><p><button type="submit">Save and Send for GRN Approval</button> <a class="button-link" href="goods_receipts.php">Cancel</a></p></form></div></main></div></body></html>
