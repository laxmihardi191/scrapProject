<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);
$currentRoleId = (int) ($_SESSION['role_id'] ?? 0);
$selectedPoId = (int) ($_GET['po_id'] ?? 0);
$editGrnId = (int) ($_GET['edit_grn'] ?? 0);
$selectedPo = null;
$selectedItems = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_grn') {
        $poId = (int) ($_POST['po_id'] ?? 0);
        $grnId = (int) ($_POST['grn_id'] ?? 0);
        $grnNumber = trim((string) ($_POST['grn_number'] ?? ''));
        $receiptDate = trim((string) ($_POST['receipt_date'] ?? date('Y-m-d')));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $receivedItems = $_POST['items'] ?? [];

        $poStmt = $conn->prepare("SELECT id FROM purchase_orders WHERE id = ? AND approval_status = 'approved' AND status <> 'cancelled' LIMIT 1");
        $poStmt->bind_param('i', $poId);
        $poStmt->execute();
        $po = $poStmt->get_result()->fetch_assoc();
        $validItems = [];
        foreach ($receivedItems as $item) {
            $poItemId = (int) ($item['po_item_id'] ?? 0);
            $accepted = max(0, (float) ($item['accepted_quantity'] ?? 0));
            $rejected = max(0, (float) ($item['rejected_quantity'] ?? 0));
            if ($poItemId > 0 && ($accepted > 0 || $rejected > 0)) {
                $validItems[] = [$poItemId, $accepted, $rejected];
            }
        }

        if (!$po || $grnNumber === '' || !$validItems) {
            flashMessage('danger', 'Select an approved PO and enter at least one received quantity.');
        } else {
            $conn->begin_transaction();
            try {
                if ($grnId > 0) {
                    $existingGrnStmt = $conn->prepare('SELECT status, po_id FROM goods_receipts WHERE id = ? FOR UPDATE');
                    $existingGrnStmt->bind_param('i', $grnId);
                    $existingGrnStmt->execute();
                    $existingGrn = $existingGrnStmt->get_result()->fetch_assoc();
                    if (!$existingGrn || $existingGrn['status'] !== 'approved') {
                        throw new RuntimeException('Only an approved GRN can be edited.');
                    }

                    $oldItemsStmt = $conn->prepare('SELECT product_id, accepted_quantity FROM goods_receipt_items WHERE grn_id = ?');
                    $oldItemsStmt->bind_param('i', $grnId);
                    $oldItemsStmt->execute();
                    $oldItemsResult = $oldItemsStmt->get_result();
                    $reverseStockStmt = $conn->prepare('UPDATE products SET current_stock = current_stock - ? WHERE id = ?');
                    while ($oldItem = $oldItemsResult->fetch_assoc()) {
                        $oldAccepted = (float) $oldItem['accepted_quantity'];
                        $oldProductId = (int) ($oldItem['product_id'] ?? 0);
                        if ($oldProductId > 0 && $oldAccepted > 0) {
                            $reverseStockStmt->bind_param('di', $oldAccepted, $oldProductId);
                            $reverseStockStmt->execute();
                        }
                    }

                    $deleteItemsStmt = $conn->prepare('DELETE FROM goods_receipt_items WHERE grn_id = ?');
                    $deleteItemsStmt->bind_param('i', $grnId);
                    $deleteItemsStmt->execute();
                    $updateGrnStmt = $conn->prepare("UPDATE goods_receipts SET grn_number = ?, po_id = ?, receipt_date = ?, status = 'pending_approval', notes = ?, received_by = ?, approved_by = NULL, approved_at = NULL WHERE id = ?");
                    $updateGrnStmt->bind_param('sissii', $grnNumber, $poId, $receiptDate, $notes, $currentUserId, $grnId);
                    $updateGrnStmt->execute();
                    $poStatus = 'confirmed';
                    $poStatusStmt = $conn->prepare('UPDATE purchase_orders SET status = ? WHERE id = ? AND status = \'received\'');
                    $poStatusStmt->bind_param('si', $poStatus, $poId);
                    $poStatusStmt->execute();
                } else {
                    $grnStmt = $conn->prepare("INSERT INTO goods_receipts (grn_number, po_id, receipt_date, status, notes, received_by) VALUES (?, ?, ?, 'pending_approval', ?, ?)");
                    $grnStmt->bind_param('sissi', $grnNumber, $poId, $receiptDate, $notes, $currentUserId);
                    $grnStmt->execute();
                    $grnId = $conn->insert_id;
                }

                $itemLookup = $conn->prepare('SELECT product_id, quantity FROM purchase_order_items WHERE id = ? AND po_id = ? LIMIT 1');
                $itemInsert = $conn->prepare('INSERT INTO goods_receipt_items (grn_id, po_item_id, product_id, ordered_quantity, accepted_quantity, rejected_quantity) VALUES (?, ?, ?, ?, ?, ?)');
                foreach ($validItems as [$poItemId, $accepted, $rejected]) {
                    $itemLookup->bind_param('ii', $poItemId, $poId);
                    $itemLookup->execute();
                    $poItem = $itemLookup->get_result()->fetch_assoc();
                    if (!$poItem || $accepted + $rejected > (float) $poItem['quantity']) {
                        throw new RuntimeException('Received quantity exceeds the PO quantity.');
                    }
                    $productId = (int) ($poItem['product_id'] ?? 0);
                    $ordered = (float) $poItem['quantity'];
                    $itemInsert->bind_param('iiiddd', $grnId, $poItemId, $productId, $ordered, $accepted, $rejected);
                    $itemInsert->execute();
                }
                $conn->commit();
                flashMessage('success', 'Goods receipt logged and submitted for approval. Stock is unchanged until approval.');
                header('Location: goods_receipts.php');
                exit;
            } catch (Throwable $exception) {
                $conn->rollback();
                flashMessage('danger', 'GRN could not be created: ' . $exception->getMessage());
            }
        }
        header('Location: goods_receipts.php' . ($poId ? '?po_id=' . $poId : ''));
        exit;
    }

    if ($action === 'review_grn') {
        $grnId = (int) ($_POST['grn_id'] ?? 0);
        $decision = (string) ($_POST['decision'] ?? '');
        if (!in_array($decision, ['approved', 'rejected'], true) || !in_array($currentRoleId, [1, 2], true)) {
            flashMessage('danger', 'Only Admin or Manager users can approve or reject GRNs.');
        } else {
            $conn->begin_transaction();
            try {
                $grnStmt = $conn->prepare("SELECT id, po_id, status FROM goods_receipts WHERE id = ? FOR UPDATE");
                $grnStmt->bind_param('i', $grnId);
                $grnStmt->execute();
                $grn = $grnStmt->get_result()->fetch_assoc();
                if (!$grn || $grn['status'] !== 'pending_approval') {
                    throw new RuntimeException('This GRN has already been reviewed.');
                }

                $updateStmt = $conn->prepare('UPDATE goods_receipts SET status = ?, approved_by = ?, approved_at = NOW() WHERE id = ?');
                $updateStmt->bind_param('sii', $decision, $currentUserId, $grnId);
                $updateStmt->execute();

                if ($decision === 'approved') {
                    $itemsStmt = $conn->prepare('SELECT product_id, accepted_quantity FROM goods_receipt_items WHERE grn_id = ?');
                    $itemsStmt->bind_param('i', $grnId);
                    $itemsStmt->execute();
                    $itemsResult = $itemsStmt->get_result();
                    $stockStmt = $conn->prepare('UPDATE products SET current_stock = current_stock + ? WHERE id = ?');
                    while ($item = $itemsResult->fetch_assoc()) {
                        $accepted = (float) $item['accepted_quantity'];
                        $productId = (int) ($item['product_id'] ?? 0);
                        if ($productId > 0 && $accepted > 0) {
                            $stockStmt->bind_param('di', $accepted, $productId);
                            $stockStmt->execute();
                        }
                    }
                    $poStatus = 'received';
                    $poUpdate = $conn->prepare('UPDATE purchase_orders SET status = ? WHERE id = ? AND status <> \'cancelled\'');
                    $poUpdate->bind_param('si', $poStatus, $grn['po_id']);
                    $poUpdate->execute();
                } else {
                    $poStatus = 'confirmed';
                    $poUpdate = $conn->prepare("UPDATE purchase_orders SET status = ? WHERE id = ? AND status = 'received'");
                    $poUpdate->bind_param('si', $poStatus, $grn['po_id']);
                    $poUpdate->execute();
                }
                $conn->commit();
                flashMessage('success', $decision === 'approved' ? 'GRN approved and stock updated.' : 'GRN rejected. Stock was not updated.');
            } catch (Throwable $exception) {
                $conn->rollback();
                flashMessage('danger', 'GRN review failed: ' . $exception->getMessage());
            }
        }
        header('Location: goods_receipts.php');
        exit;
    }

    if ($action === 'cancel_grn' || $action === 'delete_grn') {
        $grnId = (int) ($_POST['grn_id'] ?? 0);
        if ($currentRoleId !== 1) {
            flashMessage('danger', 'Only Admin users can cancel or delete approved GRNs.');
        } else {
            $conn->begin_transaction();
            try {
                $grnStmt = $conn->prepare('SELECT id, po_id, status FROM goods_receipts WHERE id = ? FOR UPDATE');
                $grnStmt->bind_param('i', $grnId);
                $grnStmt->execute();
                $grn = $grnStmt->get_result()->fetch_assoc();
                if (!$grn || $grn['status'] !== 'approved') {
                    throw new RuntimeException('Only an approved GRN can be cancelled or deleted.');
                }

                $itemsStmt = $conn->prepare('SELECT product_id, accepted_quantity FROM goods_receipt_items WHERE grn_id = ?');
                $itemsStmt->bind_param('i', $grnId);
                $itemsStmt->execute();
                $itemsResult = $itemsStmt->get_result();
                $stockStmt = $conn->prepare('UPDATE products SET current_stock = current_stock - ? WHERE id = ?');
                while ($item = $itemsResult->fetch_assoc()) {
                    $accepted = (float) $item['accepted_quantity'];
                    $productId = (int) ($item['product_id'] ?? 0);
                    if ($productId > 0 && $accepted > 0) {
                        $stockStmt->bind_param('di', $accepted, $productId);
                        $stockStmt->execute();
                    }
                }

                $poStatus = 'confirmed';
                $poStmt = $conn->prepare("UPDATE purchase_orders SET status = ? WHERE id = ? AND status = 'received'");
                $poStmt->bind_param('si', $poStatus, $grn['po_id']);
                $poStmt->execute();

                if ($action === 'delete_grn') {
                    $deleteStmt = $conn->prepare('DELETE FROM goods_receipts WHERE id = ?');
                    $deleteStmt->bind_param('i', $grnId);
                    $deleteStmt->execute();
                    flashMessage('success', 'Approved GRN deleted and its stock was reversed.');
                } else {
                    $cancelledStatus = 'cancelled';
                    $cancelStmt = $conn->prepare('UPDATE goods_receipts SET status = ?, approved_by = ?, approved_at = NOW() WHERE id = ?');
                    $cancelStmt->bind_param('sii', $cancelledStatus, $currentUserId, $grnId);
                    $cancelStmt->execute();
                    flashMessage('success', 'Approved GRN cancelled and its stock was reversed.');
                }
                $conn->commit();
            } catch (Throwable $exception) {
                $conn->rollback();
                flashMessage('danger', 'GRN action failed: ' . $exception->getMessage());
            }
        }
        header('Location: goods_receipts.php');
        exit;
    }
}

if ($conn && $editGrnId > 0) {
    $editGrnStmt = $conn->prepare("SELECT po_id FROM goods_receipts WHERE id = ? AND status = 'approved' LIMIT 1");
    $editGrnStmt->bind_param('i', $editGrnId);
    $editGrnStmt->execute();
    $editGrn = $editGrnStmt->get_result()->fetch_assoc();
    $selectedPoId = (int) ($editGrn['po_id'] ?? 0);
}

if ($conn && $selectedPoId > 0) {
    $stmt = $conn->prepare("SELECT po.*, s.name AS supplier_name FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id WHERE po.id = ? AND po.approval_status = 'approved' LIMIT 1");
    $stmt->bind_param('i', $selectedPoId);
    $stmt->execute();
    $selectedPo = $stmt->get_result()->fetch_assoc();
    if ($selectedPo) {
        $itemStmt = $conn->prepare('SELECT poi.*, p.name AS product_name FROM purchase_order_items poi LEFT JOIN products p ON p.id = poi.product_id WHERE poi.po_id = ? ORDER BY poi.id');
        $itemStmt->bind_param('i', $selectedPoId);
        $itemStmt->execute();
        $selectedItems = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);

        if ($editGrnId > 0) {
            $grnItemsStmt = $conn->prepare('SELECT gri.*, poi.quantity, poi.product_id, poi.description, p.name AS product_name FROM goods_receipt_items gri JOIN purchase_order_items poi ON poi.id = gri.po_item_id LEFT JOIN products p ON p.id = gri.product_id WHERE gri.grn_id = ? ORDER BY gri.id');
            $grnItemsStmt->bind_param('i', $editGrnId);
            $grnItemsStmt->execute();
            $selectedItems = $grnItemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        }
    }
}

$approvedPos = $conn ? $conn->query("SELECT po.id, po.po_number, s.name AS supplier_name FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id WHERE po.approval_status = 'approved' AND po.status <> 'cancelled' ORDER BY po.id DESC") : null;
$approvedPoList = $conn ? $conn->query("SELECT po.id, po.po_number, s.name AS supplier_name FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id WHERE po.approval_status = 'approved' AND po.status <> 'cancelled' ORDER BY po.id DESC") : null;
$grns = $conn ? $conn->query('SELECT grn.*, po.po_number, s.name AS supplier_name, u.full_name AS approver_name FROM goods_receipts grn JOIN purchase_orders po ON po.id = grn.po_id JOIN suppliers s ON s.id = po.supplier_id LEFT JOIN users u ON u.id = grn.approved_by ORDER BY grn.id DESC') : null;
$approvedGrns = $conn ? $conn->query("SELECT grn.id, grn.grn_number, grn.receipt_date, po.po_number, s.name AS supplier_name FROM goods_receipts grn JOIN purchase_orders po ON po.id = grn.po_id JOIN suppliers s ON s.id = po.supplier_id WHERE grn.status = 'approved' ORDER BY grn.id DESC") : null;
$approvedGrnActions = $conn ? $conn->query("SELECT grn.id, grn.grn_number, grn.receipt_date, po.po_number, s.name AS supplier_name FROM goods_receipts grn JOIN purchase_orders po ON po.id = grn.po_id JOIN suppliers s ON s.id = po.supplier_id WHERE grn.status = 'approved' ORDER BY grn.id DESC") : null;
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Goods Receipts</title>
<style>body{margin:0;font-family:Arial,sans-serif;background:#f4f7fb;color:#1e2a39}.layout{display:flex;min-height:100vh}.content{flex:1;padding:28px}.panel{background:#fff;border-radius:12px;padding:22px;box-shadow:0 8px 20px rgba(0,0,0,.08);margin-bottom:20px}h2{color:#143d72;margin-top:0}.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}.field{display:flex;flex-direction:column;gap:8px}label{font-weight:600}input,select,textarea,button{font:inherit}input,select,textarea{padding:10px 12px;border:1px solid #cdd7e5;border-radius:8px}button,.button-link{background:#143d72;color:#fff;border:0;border-radius:8px;padding:10px 14px;cursor:pointer;font-weight:600}.button-link{display:inline-block;text-decoration:none}table{width:100%;border-collapse:collapse;margin-top:18px}th,td{text-align:left;padding:10px;border-bottom:1px solid #edf2f7}th{color:#587089;font-size:12px;text-transform:uppercase}.alert{padding:10px 12px;border-radius:8px;margin-bottom:16px}.alert-success{background:#e8f9ef;color:#1d6b40}.alert-danger{background:#fdecea;color:#a63b3b}.badge{display:inline-block;padding:4px 8px;border-radius:4px;font-size:11px;font-weight:600}.badge-pending_approval{background:#fff3cd;color:#856404}.badge-approved{background:#d4edda;color:#155724}.badge-rejected{background:#f8d7da;color:#721c24}.muted{color:#68798b;font-size:13px}</style></head>
<body><div class="layout"><?php include __DIR__ . '/module_nav.php'; ?><main class="content">
<?php $grnFormTitle = $editGrnId > 0 ? 'Edit Approved GRN and Resubmit' : 'Goods Receipt Notes (GRN)'; ?>
<div class="panel"><h2>Goods Receipt Notes (GRN)</h2><?php if($message): ?><div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div><?php endif; ?><p class="muted">Goods are logged against an approved PO. Inventory increases only after GRN approval.</p><?php if(!$selectedPo): ?><a class="button-link" href="goods_receipts.php?po_id=<?= $approvedPos && $approvedPos->num_rows ? (int)($approvedPos->fetch_assoc()['id']) : 0 ?>">Select an approved PO</a><?php else: ?><p><strong>PO:</strong> <?= htmlspecialchars($selectedPo['po_number']) ?> | <strong>Supplier:</strong> <?= htmlspecialchars($selectedPo['supplier_name']) ?></p><form method="post"><input type="hidden" name="action" value="create_grn"><input type="hidden" name="po_id" value="<?= (int)$selectedPo['id'] ?>"><div class="form-grid"><div class="field"><label>GRN Number</label><input name="grn_number" value="GRN-<?= date('Ymd-His') ?>" required></div><div class="field"><label>Receipt Date</label><input type="date" name="receipt_date" value="<?= date('Y-m-d') ?>" required></div></div><table><thead><tr><th>Product</th><th>Ordered</th><th>Accepted</th><th>Rejected</th></tr></thead><tbody><?php foreach($selectedItems as $index=>$item): ?><tr><td><?= htmlspecialchars($item['product_name'] ?: $item['description'] ?: 'Unspecified item') ?><input type="hidden" name="items[<?= $index ?>][po_item_id]" value="<?= (int)$item['id'] ?>"></td><td><?= number_format((float)$item['quantity'],2) ?></td><td><input type="number" name="items[<?= $index ?>][accepted_quantity]" min="0" max="<?= htmlspecialchars($item['quantity']) ?>" step="0.01" value="0"></td><td><input type="number" name="items[<?= $index ?>][rejected_quantity]" min="0" max="<?= htmlspecialchars($item['quantity']) ?>" step="0.01" value="0"></td></tr><?php endforeach; ?></tbody></table><div class="field" style="margin-top:14px"><label>Notes</label><textarea name="notes" rows="2"></textarea></div><p><button type="submit">Log Goods Receipt</button> <a class="button-link" href="goods_receipts.php">Cancel</a></p></form><?php endif; ?></div>
<div class="panel"><h2>Approved POs Available for GRN</h2><table><thead><tr><th>PO Number</th><th>Supplier</th><th>Action</th></tr></thead><tbody><?php if($approvedPoList && $approvedPoList->num_rows): while($po=$approvedPoList->fetch_assoc()): ?><tr><td><?= htmlspecialchars($po['po_number']) ?></td><td><?= htmlspecialchars($po['supplier_name']) ?></td><td><a class="button-link" href="goods_receipts.php?po_id=<?= (int)$po['id'] ?>">Log Receipt</a></td></tr><?php endwhile; else: ?><tr><td colspan="3">No approved POs are waiting for receipt.</td></tr><?php endif; ?></tbody></table></div>
<div class="panel"><h2>GRN Approval</h2><table><thead><tr><th>GRN</th><th>PO</th><th>Supplier</th><th>Status</th><th>Review</th></tr></thead><tbody><?php if($grns && $grns->num_rows): while($grn=$grns->fetch_assoc()): ?><tr><td><?= htmlspecialchars($grn['grn_number']) ?></td><td><?= htmlspecialchars($grn['po_number']) ?></td><td><?= htmlspecialchars($grn['supplier_name']) ?></td><td><span class="badge badge-<?= htmlspecialchars($grn['status']) ?>"><?= ucfirst(str_replace('_',' ',htmlspecialchars($grn['status']))) ?></span></td><td><?php if($grn['status']==='pending_approval' && in_array($currentRoleId,[1,2],true)): ?><form method="post" style="display:flex;gap:6px"><input type="hidden" name="action" value="review_grn"><input type="hidden" name="grn_id" value="<?= (int)$grn['id'] ?>"><button name="decision" value="approved">Approve</button><button name="decision" value="rejected" style="background:#a63b3b">Reject</button></form><?php else: ?><?= htmlspecialchars($grn['approver_name'] ?? '-') ?><?php endif; ?></td></tr><?php endwhile; else: ?><tr><td colspan="5">No GRNs logged yet.</td></tr><?php endif; ?></tbody></table></div>
<div class="panel"><h2>Approved GRNs</h2><p class="muted">Edit a posted GRN to reverse its stock and send the revised receipt through GRN approval again.</p><table><thead><tr><th>GRN</th><th>PO</th><th>Supplier</th><th>Date</th><th>Action</th></tr></thead><tbody><?php if($approvedGrns && $approvedGrns->num_rows): while($approvedGrn=$approvedGrns->fetch_assoc()): ?><tr><td><?= htmlspecialchars($approvedGrn['grn_number']) ?></td><td><?= htmlspecialchars($approvedGrn['po_number']) ?></td><td><?= htmlspecialchars($approvedGrn['supplier_name']) ?></td><td><?= htmlspecialchars($approvedGrn['receipt_date']) ?></td><td><a class="button-link" href="grn_edit.php?id=<?= (int)$approvedGrn['id'] ?>">Edit &amp; Resubmit</a></td></tr><?php endwhile; else: ?><tr><td colspan="5">No approved GRNs available for editing.</td></tr><?php endif; ?></tbody></table></div>
<div class="panel"><h2>Approved GRN Actions</h2><p class="muted">Cancelling or deleting an approved GRN reverses its accepted stock. Deleting the related PO requires the GRN to be deleted first.</p><table><thead><tr><th>GRN</th><th>PO</th><th>Supplier</th><th>Actions</th></tr></thead><tbody><?php if($approvedGrnActions && $approvedGrnActions->num_rows): while($actionGrn=$approvedGrnActions->fetch_assoc()): ?><tr><td><?= htmlspecialchars($actionGrn['grn_number']) ?></td><td><?= htmlspecialchars($actionGrn['po_number']) ?></td><td><?= htmlspecialchars($actionGrn['supplier_name']) ?></td><td><a class="button-link" href="grn_edit.php?id=<?= (int)$actionGrn['id'] ?>">Edit</a> <form method="post" style="display:inline" onsubmit="return confirm('Cancel this approved GRN? Stock will be reversed.');"><input type="hidden" name="action" value="cancel_grn"><input type="hidden" name="grn_id" value="<?= (int)$actionGrn['id'] ?>"><button type="submit">Cancel</button></form> <form method="post" style="display:inline" onsubmit="return confirm('Delete this approved GRN permanently? Stock will be reversed.');"><input type="hidden" name="action" value="delete_grn"><input type="hidden" name="grn_id" value="<?= (int)$actionGrn['id'] ?>"><button type="submit" style="background:#a63b3b">Delete</button></form></td></tr><?php endwhile; else: ?><tr><td colspan="4">No approved GRNs available.</td></tr><?php endif; ?></tbody></table></div>
</main></div></body></html>
