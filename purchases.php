<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$purchase = null;

if ($conn && $editId > 0) {
    $stmt = $conn->prepare('SELECT * FROM purchases WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $purchase = $stmt->get_result()->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: purchases.php');
        exit;
    }

    $purchaseId = isset($_POST['purchase_id']) ? (int) $_POST['purchase_id'] : 0;
    $purchaseNo = trim((string) ($_POST['purchase_no'] ?? ''));
    $supplierId = isset($_POST['supplier_id']) ? (int) $_POST['supplier_id'] : 0;
    $purchaseDate = trim((string) ($_POST['purchase_date'] ?? date('Y-m-d')));
    $totalAmount = (float) ($_POST['total_amount'] ?? 0);
    $paidAmount = (float) ($_POST['paid_amount'] ?? 0);
    $status = $_POST['status'] ?? 'pending';

    if ($purchaseNo === '' || $supplierId <= 0) {
        flashMessage('danger', 'Purchase number and supplier are required.');
        header('Location: purchases.php' . ($purchaseId ? '?edit=' . $purchaseId : ''));
        exit;
    }

    if ($purchaseId > 0) {
        $stmt = $conn->prepare('UPDATE purchases SET purchase_no = ?, supplier_id = ?, purchase_date = ?, total_amount = ?, paid_amount = ?, status = ? WHERE id = ?');
        $stmt->bind_param('siidssi', $purchaseNo, $supplierId, $purchaseDate, $totalAmount, $paidAmount, $status, $purchaseId);
        $stmt->execute();
        flashMessage('success', 'Purchase updated successfully.');
    } else {
        $stmt = $conn->prepare('INSERT INTO purchases (purchase_no, supplier_id, purchase_date, total_amount, paid_amount, status) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('siidds', $purchaseNo, $supplierId, $purchaseDate, $totalAmount, $paidAmount, $status);
        $stmt->execute();
        flashMessage('success', 'Purchase created successfully.');
    }

    header('Location: purchases.php');
    exit;
}

$suppliers = $conn ? $conn->query('SELECT * FROM suppliers ORDER BY name ASC') : null;
$rows = $conn ? $conn->query('SELECT p.*, s.name AS supplier_name FROM purchases p JOIN suppliers s ON s.id = p.supplier_id ORDER BY p.id DESC') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchases</title>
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
                    <h2>Purchases</h2>
                    <a class="button-link" href="purchases.php">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="purchases.php">
                    <?php if ($purchase): ?>
                        <input type="hidden" name="purchase_id" value="<?= (int)$purchase['id'] ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="field">
                            <label for="purchase_no">Purchase No</label>
                            <input id="purchase_no" name="purchase_no" type="text" value="<?= htmlspecialchars($purchase['purchase_no'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="supplier_id">Supplier</label>
                            <select id="supplier_id" name="supplier_id" required>
                                <option value="">Select supplier</option>
                                <?php if ($suppliers && $suppliers->num_rows > 0): ?>
                                    <?php while ($supplier = $suppliers->fetch_assoc()): ?>
                                        <option value="<?= (int)$supplier['id'] ?>" <?= (($purchase['supplier_id'] ?? 0) == (int)$supplier['id']) ? 'selected' : '' ?>><?= htmlspecialchars($supplier['name']) ?></option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="purchase_date">Purchase Date</label>
                            <input id="purchase_date" name="purchase_date" type="date" value="<?= htmlspecialchars($purchase['purchase_date'] ?? date('Y-m-d')) ?>">
                        </div>
                        <div class="field">
                            <label for="total_amount">Total Amount</label>
                            <input id="total_amount" name="total_amount" type="number" step="0.01" value="<?= htmlspecialchars((string)($purchase['total_amount'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="paid_amount">Paid Amount</label>
                            <input id="paid_amount" name="paid_amount" type="number" step="0.01" value="<?= htmlspecialchars((string)($purchase['paid_amount'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="pending" <?= (($purchase['status'] ?? 'pending') === 'pending') ? 'selected' : '' ?>>Pending</option>
                                <option value="partial" <?= (($purchase['status'] ?? 'pending') === 'partial') ? 'selected' : '' ?>>Partial</option>
                                <option value="paid" <?= (($purchase['status'] ?? 'pending') === 'paid') ? 'selected' : '' ?>>Paid</option>
                            </select>
                        </div>
                    </div>
                    <div style="margin-top:16px;">
                        <button type="submit"><?= $purchase ? 'Update Purchase' : 'Add Purchase' ?></button>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Purchase List</h2>
                <table>
                    <thead>
                        <tr>
                            <th>PO No</th>
                            <th>Supplier</th>
                            <th>Date</th>
                            <th>Total</th>
                            <th>Paid</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows && $rows->num_rows > 0): ?>
                            <?php while ($row = $rows->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['purchase_no']) ?></td>
                                    <td><?= htmlspecialchars($row['supplier_name']) ?></td>
                                    <td><?= htmlspecialchars($row['purchase_date']) ?></td>
                                    <td>INR <?= number_format((float)$row['total_amount'], 2) ?></td>
                                    <td>INR <?= number_format((float)$row['paid_amount'], 2) ?></td>
                                    <td><?= htmlspecialchars($row['status']) ?></td>
                                    <td><a class="link-btn" href="purchases.php?edit=<?= (int)$row['id'] ?>">Edit</a></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="7">No purchase records found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
