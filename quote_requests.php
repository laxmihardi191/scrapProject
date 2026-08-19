<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_request') {
        $requestNo = trim((string) ($_POST['request_no'] ?? ''));
        $requestedDate = trim((string) ($_POST['requested_date'] ?? date('Y-m-d')));
        $requiredDate = trim((string) ($_POST['required_date'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $supplierIds = array_values(array_filter(array_map('intval', $_POST['supplier_ids'] ?? [])));
        $items = $_POST['items'] ?? [];

        if ($requestNo === '' || !$supplierIds) {
            flashMessage('danger', 'Request number and at least one supplier are required.');
        } else {
            $validItems = [];
            foreach ($items as $item) {
                $quantity = (float) ($item['quantity'] ?? 0);
                if ($quantity > 0) {
                    $validItems[] = [
                        'product_id' => (int) ($item['product_id'] ?? 0),
                        'description' => trim((string) ($item['description'] ?? '')),
                        'quantity' => $quantity,
                    ];
                }
            }

            if (!$validItems) {
                flashMessage('danger', 'Add at least one requested item.');
            } else {
                $conn->begin_transaction();
                try {
                    $stmt = $conn->prepare('INSERT INTO purchase_quote_requests (request_no, requested_date, required_date, status, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)');
                    $status = 'sent';
                    $stmt->bind_param('sssssi', $requestNo, $requestedDate, $requiredDate, $status, $notes, $currentUserId);
                    $stmt->execute();
                    $requestId = $conn->insert_id;

                    $itemStmt = $conn->prepare('INSERT INTO purchase_quote_items (request_id, product_id, description, quantity) VALUES (?, NULLIF(?, 0), ?, ?)');
                    foreach ($validItems as $item) {
                        $itemStmt->bind_param('iisd', $requestId, $item['product_id'], $item['description'], $item['quantity']);
                        $itemStmt->execute();
                    }

                    $supplierStmt = $conn->prepare('INSERT INTO purchase_quote_suppliers (request_id, supplier_id) VALUES (?, ?)');
                    foreach ($supplierIds as $supplierId) {
                        $supplierStmt->bind_param('ii', $requestId, $supplierId);
                        $supplierStmt->execute();
                    }
                    $conn->commit();
                    flashMessage('success', 'Quote request sent to the selected suppliers.');
                } catch (Throwable $exception) {
                    $conn->rollback();
                    flashMessage('danger', 'Quote request could not be created. Check that the request number is unique.');
                }
            }
        }
        header('Location: quote_requests.php');
        exit;
    }

    if ($action === 'record_response') {
        $supplierRequestId = (int) ($_POST['supplier_request_id'] ?? 0);
        $responseStatus = in_array($_POST['response_status'] ?? '', ['responded', 'declined'], true) ? $_POST['response_status'] : 'responded';
        $quotedTotal = max(0, (float) ($_POST['quoted_total'] ?? 0));
        $quoteNotes = trim((string) ($_POST['quote_notes'] ?? ''));
        $stmt = $conn->prepare('UPDATE purchase_quote_suppliers SET response_status = ?, quoted_total = ?, quote_notes = ?, responded_at = NOW() WHERE id = ?');
        $stmt->bind_param('sdsi', $responseStatus, $quotedTotal, $quoteNotes, $supplierRequestId);
        $stmt->execute();
        flashMessage('success', 'Supplier quote response recorded.');
        header('Location: quote_requests.php');
        exit;
    }

    if ($action === 'award_quote') {
        $supplierRequestId = (int) ($_POST['supplier_request_id'] ?? 0);
        $stmt = $conn->prepare('SELECT pqs.request_id, pqs.supplier_id, pqs.quoted_total, qr.request_no, qr.required_date FROM purchase_quote_suppliers pqs JOIN purchase_quote_requests qr ON qr.id = pqs.request_id WHERE pqs.id = ? AND pqs.response_status = ? LIMIT 1');
        $respondedStatus = 'responded';
        $stmt->bind_param('is', $supplierRequestId, $respondedStatus);
        $stmt->execute();
        $quote = $stmt->get_result()->fetch_assoc();

        if (!$quote) {
            flashMessage('danger', 'Only a responded supplier quote can be awarded.');
        } else {
            $poNumber = 'PO-' . date('Ymd') . '-' . random_int(1000, 9999);
            $poNotes = 'Created from supplier quote request ' . $quote['request_no'];
            $poStmt = $conn->prepare('INSERT INTO purchase_orders (po_number, supplier_id, po_date, delivery_date, total_amount, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $poStatus = 'draft';
            $poDate = date('Y-m-d');
            $poStmt->bind_param('sissdss', $poNumber, $quote['supplier_id'], $poDate, $quote['required_date'], $quote['quoted_total'], $poStatus, $poNotes);
            $poStmt->execute();
            $poId = $conn->insert_id;

            $itemStmt = $conn->prepare('SELECT product_id, description, quantity FROM purchase_quote_items WHERE request_id = ? ORDER BY id ASC');
            $itemStmt->bind_param('i', $quote['request_id']);
            $itemStmt->execute();
            $quoteItems = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $totalQuantity = array_sum(array_map(static function (array $item): float {
                return (float) $item['quantity'];
            }, $quoteItems));
            $lineStmt = $conn->prepare('INSERT INTO purchase_order_items (po_id, product_id, description, quantity, unit_price) VALUES (?, NULLIF(?, 0), ?, ?, ?)');
            foreach ($quoteItems as $item) {
                $unitPrice = (float) $quote['quoted_total'] * ((float) $item['quantity'] / max(1, $totalQuantity)) / max(0.01, (float) $item['quantity']);
                $lineStmt->bind_param('iisdd', $poId, $item['product_id'], $item['description'], $item['quantity'], $unitPrice);
                $lineStmt->execute();
            }
            $awardedStatus = 'awarded';
            $requestStmt = $conn->prepare('UPDATE purchase_quote_requests SET status = ? WHERE id = ?');
            $requestStmt->bind_param('si', $awardedStatus, $quote['request_id']);
            $requestStmt->execute();
            flashMessage('success', 'Quote awarded and draft PO created. Review the PO items before submitting it for approval.');
            header('Location: purchase_orders.php?edit=' . $poId);
            exit;
        }
        header('Location: quote_requests.php');
        exit;
    }
}

$suppliers = $conn ? $conn->query('SELECT id, name FROM suppliers ORDER BY name ASC') : null;
$products = $conn ? $conn->query('SELECT id, name, purchase_price FROM products ORDER BY name ASC') : null;
$requests = $conn ? $conn->query('SELECT qr.*, u.full_name, COUNT(DISTINCT pqs.id) AS supplier_count, SUM(pqs.response_status = "responded") AS response_count FROM purchase_quote_requests qr LEFT JOIN users u ON u.id = qr.created_by LEFT JOIN purchase_quote_suppliers pqs ON pqs.request_id = qr.id GROUP BY qr.id ORDER BY qr.id DESC') : null;
$responses = $conn ? $conn->query('SELECT pqs.*, qr.request_no, s.name AS supplier_name FROM purchase_quote_suppliers pqs JOIN purchase_quote_requests qr ON qr.id = pqs.request_id JOIN suppliers s ON s.id = pqs.supplier_id ORDER BY pqs.id DESC') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Supplier Quote Requests</title>
<style>
body{margin:0;font-family:Arial,sans-serif;background:#f4f7fb;color:#1e2a39}.layout{display:flex;min-height:100vh}.content{flex:1;padding:28px}.panel{background:#fff;border-radius:12px;padding:22px;box-shadow:0 8px 20px rgba(0,0,0,.08);margin-bottom:20px}h2{color:#143d72;margin-top:0}.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}.field{display:flex;flex-direction:column;gap:8px}label{font-weight:600}input,select,textarea,button{font:inherit}input,select,textarea{padding:10px 12px;border:1px solid #cdd7e5;border-radius:8px}button,.button-link{background:#143d72;color:#fff;border:0;border-radius:8px;padding:10px 14px;cursor:pointer;font-weight:600}.button-link{display:inline-block;text-decoration:none}table{width:100%;border-collapse:collapse;margin-top:18px}th,td{text-align:left;padding:10px;border-bottom:1px solid #edf2f7}th{color:#587089;font-size:12px;text-transform:uppercase}.alert{padding:10px 12px;border-radius:8px;margin-bottom:16px}.alert-success{background:#e8f9ef;color:#1d6b40}.alert-danger{background:#fdecea;color:#a63b3b}.badge{display:inline-block;padding:4px 8px;border-radius:4px;font-size:11px;font-weight:600}.badge-sent,.badge-responded{background:#d1ecf1;color:#0c5460}.badge-awarded,.badge-approved{background:#d4edda;color:#155724}.badge-draft,.badge-invited{background:#fff3cd;color:#856404}.badge-declined,.badge-rejected{background:#f8d7da;color:#721c24}.supplier-list{display:flex;gap:10px;flex-wrap:wrap}.supplier-list label{font-weight:400;background:#eef5fc;padding:8px;border-radius:6px}.item-row{display:grid;grid-template-columns:2fr 1fr 2fr;gap:10px;margin-bottom:10px}.muted{color:#68798b;font-size:13px}
</style>
</head>
<body><div class="layout"><?php include __DIR__ . '/module_nav.php'; ?><main class="content">
<div class="panel"><h2>Request Quotes From Suppliers</h2><?php if($message): ?><div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="action" value="create_request"><div class="form-grid"><div class="field"><label>Request Number</label><input name="request_no" value="RFQ-<?= date('Ymd-His') ?>" required></div><div class="field"><label>Request Date</label><input type="date" name="requested_date" value="<?= date('Y-m-d') ?>" required></div><div class="field"><label>Required By</label><input type="date" name="required_date"></div></div><div class="field" style="margin-top:14px"><label>Suppliers</label><div class="supplier-list"><?php if($suppliers): while($supplier=$suppliers->fetch_assoc()): ?><label><input type="checkbox" name="supplier_ids[]" value="<?= (int)$supplier['id'] ?>"> <?= htmlspecialchars($supplier['name']) ?></label><?php endwhile; endif; ?></div></div><div class="field" style="margin-top:14px"><label>Requested Items</label><div id="items"><div class="item-row"><select name="items[0][product_id]"><option value="">Product / description</option><?php if($products): while($product=$products->fetch_assoc()): ?><option value="<?= (int)$product['id'] ?>"><?= htmlspecialchars($product['name']) ?></option><?php endwhile; endif; ?></select><input type="number" step="0.01" min="0" name="items[0][quantity]" placeholder="Quantity" required><input name="items[0][description]" placeholder="Description"></div></div><button type="button" id="add-item">Add item</button></div><div class="field" style="margin-top:14px"><label>Notes</label><textarea name="notes" rows="2"></textarea></div><p><button type="submit">Send Quote Request</button></p></form></div>
<div class="panel"><h2>Quote Requests</h2><table><thead><tr><th>Request</th><th>Date</th><th>Suppliers</th><th>Responses</th><th>Status</th></tr></thead><tbody><?php if($requests && $requests->num_rows): while($row=$requests->fetch_assoc()): ?><tr><td><?= htmlspecialchars($row['request_no']) ?></td><td><?= htmlspecialchars($row['requested_date']) ?></td><td><?= (int)$row['supplier_count'] ?></td><td><?= (int)$row['response_count'] ?></td><td><span class="badge badge-<?= htmlspecialchars($row['status']) ?>"><?= ucfirst(htmlspecialchars($row['status'])) ?></span></td></tr><?php endwhile; else: ?><tr><td colspan="5">No quote requests yet.</td></tr><?php endif; ?></tbody></table></div>
<div class="panel"><h2>Supplier Responses</h2><p class="muted">Record supplier quotations here, then award one to create a draft purchase order.</p><table><thead><tr><th>Request</th><th>Supplier</th><th>Response</th><th>Quoted Total</th><th>Action</th></tr></thead><tbody><?php if($responses && $responses->num_rows): while($row=$responses->fetch_assoc()): ?><tr><td><?= htmlspecialchars($row['request_no']) ?></td><td><?= htmlspecialchars($row['supplier_name']) ?></td><td><span class="badge badge-<?= htmlspecialchars($row['response_status']) ?>"><?= ucfirst(htmlspecialchars($row['response_status'])) ?></span></td><td><?= $row['quoted_total'] !== null ? 'INR '.number_format((float)$row['quoted_total'],2) : '-' ?></td><td><form method="post" style="display:flex;gap:6px;flex-wrap:wrap"><input type="hidden" name="action" value="record_response"><input type="hidden" name="supplier_request_id" value="<?= (int)$row['id'] ?>"><input name="quoted_total" type="number" step="0.01" min="0" placeholder="Total" value="<?= htmlspecialchars((string)($row['quoted_total'] ?? '')) ?>"><select name="response_status"><option value="responded">Responded</option><option value="declined">Declined</option></select><input name="quote_notes" placeholder="Notes"><button type="submit">Save</button></form><?php if($row['response_status']==='responded'): ?><form method="post" style="margin-top:6px"><input type="hidden" name="action" value="award_quote"><input type="hidden" name="supplier_request_id" value="<?= (int)$row['id'] ?>"><button type="submit">Award and Create PO</button></form><?php endif; ?></td></tr><?php endwhile; else: ?><tr><td colspan="5">No supplier responses yet.</td></tr><?php endif; ?></tbody></table></div>
</main></div><script>let itemIndex=1;document.getElementById('add-item').addEventListener('click',function(){const row=document.querySelector('.item-row').cloneNode(true);row.querySelectorAll('input,select').forEach(function(input){input.name=input.name.replace(/items\[0\]/,'items['+itemIndex+']');input.value='';});document.getElementById('items').appendChild(row);itemIndex++;});</script></body></html>
