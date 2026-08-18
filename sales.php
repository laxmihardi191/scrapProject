<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$fromOrderId = isset($_GET['from_order_id']) ? (int) $_GET['from_order_id'] : 0;
$sale = null;

if ($conn && $editId > 0) {
    $stmt = $conn->prepare('SELECT * FROM sales WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $sale = $stmt->get_result()->fetch_assoc();
} elseif ($conn && $fromOrderId > 0) {
    $orderStmt = $conn->prepare('SELECT * FROM sales_orders WHERE id = ? LIMIT 1');
    $orderStmt->bind_param('i', $fromOrderId);
    $orderStmt->execute();
    $order = $orderStmt->get_result()->fetch_assoc();
    if ($order) {
        $sale = [
            'invoice_no' => 'INV-' . date('Ymd') . '-' . rand(1000, 9999),
            'customer_id' => (int) ($order['customer_id'] ?? 0),
            'sale_date' => $order['so_date'] ?? date('Y-m-d'),
            'subtotal' => (float) ($order['total_amount'] ?? 0),
            'discount' => 0.00,
            'tax' => 0.00,
            'grand_total' => (float) ($order['total_amount'] ?? 0),
            'paid_amount' => 0.00,
            'status' => 'pending',
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: sales.php');
        exit;
    }

    $saleId = isset($_POST['sale_id']) ? (int) $_POST['sale_id'] : 0;
    $invoiceNo = trim((string) ($_POST['invoice_no'] ?? ''));
    $customerId = isset($_POST['customer_id']) ? (int) $_POST['customer_id'] : 0;
    $saleDate = trim((string) ($_POST['sale_date'] ?? date('Y-m-d')));
    $subtotal = (float) ($_POST['subtotal'] ?? 0);
    $discount = (float) ($_POST['discount'] ?? 0);
    $tax = (float) ($_POST['tax'] ?? 0);
    $grandTotal = (float) ($_POST['grand_total'] ?? 0);
    $paidAmount = (float) ($_POST['paid_amount'] ?? 0);
    $status = $_POST['status'] ?? 'pending';

    if ($invoiceNo === '' || $customerId <= 0) {
        flashMessage('danger', 'Invoice number and customer are required.');
        header('Location: sales.php' . ($saleId ? '?edit=' . $saleId : ''));
        exit;
    }

    if ($saleId > 0) {
        $stmt = $conn->prepare('UPDATE sales SET invoice_no = ?, customer_id = ?, sale_date = ?, subtotal = ?, discount = ?, tax = ?, grand_total = ?, paid_amount = ?, status = ? WHERE id = ?');
        $stmt->bind_param('siiddddssi', $invoiceNo, $customerId, $saleDate, $subtotal, $discount, $tax, $grandTotal, $paidAmount, $status, $saleId);
        $stmt->execute();
        flashMessage('success', 'Sale updated successfully.');
    } else {
        $stmt = $conn->prepare('INSERT INTO sales (invoice_no, customer_id, sale_date, subtotal, discount, tax, grand_total, paid_amount, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sisddddss', $invoiceNo, $customerId, $saleDate, $subtotal, $discount, $tax, $grandTotal, $paidAmount, $status);
        $stmt->execute();
        flashMessage('success', 'Sale created successfully.');
    }

    header('Location: sales.php');
    exit;
}

$customers = $conn ? $conn->query('SELECT * FROM customers ORDER BY name ASC') : null;
$rows = $conn ? $conn->query('SELECT s.*, c.name AS customer_name FROM sales s JOIN customers c ON c.id = s.customer_id ORDER BY s.id DESC') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales</title>
    <style>
        body { margin:0; font-family:Arial,sans-serif; background:#f4f7fb; color:#1e2a39; }
        .layout { display:flex; min-height:100vh; }
        .content { flex:1; padding:28px; }
        .panel { background:white; border-radius:12px; padding:22px; box-shadow:0 8px 20px rgba(0,0,0,0.08); margin-bottom:20px; }
        h2 { color:#143d72; margin-top:0; }
        .topbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .alert { padding:10px 12px; border-radius:8px; margin-bottom:16px; }
        .alert-success { background:#e8f9ef; color:#1d6b40; border:1px solid #bfe9d2; }
        .alert-danger { background:#fdecea; color:#a63b3b; border:1px solid #f5b7b1; }
        .form-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px; margin-top:14px; }
        .field { display:flex; flex-direction:column; gap:8px; }
        label { font-weight:600; }
        input, select, button { font:inherit; }
        input, select { padding:10px 12px; border:1px solid #cdd7e5; border-radius:8px; }
        button {
            background:#143d72; color:white; border:none; border-radius:8px; padding:11px 16px;
            cursor:pointer; font-weight:600;
        }
        .button-link {
            display:inline-block; background:#143d72; color:white; text-decoration:none; padding:10px 14px; border-radius:8px;
            font-weight:600; margin-bottom:14px;
        }
        .link-btn {
            display:inline-block; background:#eaf3ff; color:#143d72; text-decoration:none; padding:7px 10px; border-radius:8px; font-size:13px; font-weight:600;
        }
        table { width:100%; border-collapse:collapse; margin-top:18px; }
        th, td { text-align:left; padding:10px; border-bottom:1px solid #edf2f7; }
        th { color:#587089; font-size:12px; text-transform:uppercase; }
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <div class="panel">
                <div class="topbar">
                    <h2>Sales</h2>
                    <a class="button-link" href="sales.php">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="sales.php">
                    <?php if ($sale): ?>
                        <input type="hidden" name="sale_id" value="<?= (int)$sale['id'] ?? 0 ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="field">
                            <label for="invoice_no">Invoice No</label>
                            <input id="invoice_no" name="invoice_no" type="text" value="<?= htmlspecialchars($sale['invoice_no'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="customer_id">Customer</label>
                            <select id="customer_id" name="customer_id" required>
                                <option value="">Select customer</option>
                                <?php if ($customers && $customers->num_rows > 0): ?>
                                    <?php while ($customer = $customers->fetch_assoc()): ?>
                                        <option value="<?= (int)$customer['id'] ?>" <?= (($sale['customer_id'] ?? 0) == (int)$customer['id']) ? 'selected' : '' ?>><?= htmlspecialchars($customer['name']) ?></option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="sale_date">Sale Date</label>
                            <input id="sale_date" name="sale_date" type="date" value="<?= htmlspecialchars($sale['sale_date'] ?? date('Y-m-d')) ?>">
                        </div>
                        <div class="field">
                            <label for="subtotal">Subtotal</label>
                            <input id="subtotal" name="subtotal" type="number" step="0.01" value="<?= htmlspecialchars((string)($sale['subtotal'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="discount">Discount</label>
                            <input id="discount" name="discount" type="number" step="0.01" value="<?= htmlspecialchars((string)($sale['discount'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="tax">Tax</label>
                            <input id="tax" name="tax" type="number" step="0.01" value="<?= htmlspecialchars((string)($sale['tax'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="grand_total">Grand Total</label>
                            <input id="grand_total" name="grand_total" type="number" step="0.01" value="<?= htmlspecialchars((string)($sale['grand_total'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="paid_amount">Paid Amount</label>
                            <input id="paid_amount" name="paid_amount" type="number" step="0.01" value="<?= htmlspecialchars((string)($sale['paid_amount'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="pending" <?= (($sale['status'] ?? 'pending') === 'pending') ? 'selected' : '' ?>>Pending</option>
                                <option value="partial" <?= (($sale['status'] ?? 'pending') === 'partial') ? 'selected' : '' ?>>Partial</option>
                                <option value="paid" <?= (($sale['status'] ?? 'pending') === 'paid') ? 'selected' : '' ?>>Paid</option>
                            </select>
                        </div>
                    </div>
                    <div style="margin-top:16px;">
                        <button type="submit"><?= $sale ? 'Update Sale' : 'Add Sale' ?></button>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Sales List</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Customer</th>
                            <th>Date</th>
                            <th>Grand Total</th>
                            <th>Paid</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows && $rows->num_rows > 0): ?>
                            <?php while ($row = $rows->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['invoice_no']) ?></td>
                                    <td><?= htmlspecialchars($row['customer_name']) ?></td>
                                    <td><?= htmlspecialchars($row['sale_date']) ?></td>
                                    <td>INR <?= number_format((float)$row['grand_total'], 2) ?></td>
                                    <td>INR <?= number_format((float)$row['paid_amount'], 2) ?></td>
                                    <td><?= htmlspecialchars($row['status']) ?></td>
                                    <td><a class="link-btn" href="sales.php?edit=<?= (int)$row['id'] ?>">Edit</a></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="7">No sales records found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
