<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$customer = null;

if ($conn && $editId > 0) {
    $stmt = $conn->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $customer = $stmt->get_result()->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: customers.php');
        exit;
    }

    $customerId = isset($_POST['customer_id']) ? (int) $_POST['customer_id'] : 0;
    $name = trim((string) ($_POST['name'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));
    $openingBalance = (float) ($_POST['opening_balance'] ?? 0);
    $gstin = trim((string) ($_POST['gstin_number'] ?? ''));
    $bankAccount = trim((string) ($_POST['bank_account_number'] ?? ''));
    $ifsc = trim((string) ($_POST['ifsc_code'] ?? ''));
    $branchName = trim((string) ($_POST['branch_name'] ?? ''));
    $pincode = trim((string) ($_POST['pincode'] ?? ''));
    $state = trim((string) ($_POST['state'] ?? ''));
    $country = trim((string) ($_POST['country'] ?? ''));

    if ($name === '') {
        flashMessage('danger', 'Customer name is required.');
        header('Location: customers.php' . ($customerId ? '?edit=' . $customerId : ''));
        exit;
    }

    if ($customerId > 0) {
        $stmt = $conn->prepare('UPDATE customers SET name = ?, phone = ?, email = ?, address = ?, opening_balance = ?, gstin_number = ?, bank_account_number = ?, ifsc_code = ?, branch_name = ?, pincode = ?, state = ?, country = ? WHERE id = ?');
        $stmt->bind_param('ssssdssssssi', $name, $phone, $email, $address, $openingBalance, $gstin, $bankAccount, $ifsc, $branchName, $pincode, $state, $country, $customerId);
        $stmt->execute();
        flashMessage('success', 'Customer updated successfully.');
    } else {
        $stmt = $conn->prepare('INSERT INTO customers (name, phone, email, address, opening_balance, gstin_number, bank_account_number, ifsc_code, branch_name, pincode, state, country) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('ssssdsssssss', $name, $phone, $email, $address, $openingBalance, $gstin, $bankAccount, $ifsc, $branchName, $pincode, $state, $country);
        $stmt->execute();
        flashMessage('success', 'Customer created successfully.');
    }

    header('Location: customers.php');
    exit;
}

$rows = $conn ? $conn->query('SELECT * FROM customers ORDER BY id DESC') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers</title>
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
        input, button { font:inherit; }
        input { padding:10px 12px; border:1px solid #cdd7e5; border-radius:8px; }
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
                    <h2>Customers</h2>
                    <a class="button-link" href="customers.php">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="customers.php">
                    <?php if ($customer): ?>
                        <input type="hidden" name="customer_id" value="<?= (int)$customer['id'] ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="field">
                            <label for="name">Name</label>
                            <input id="name" name="name" type="text" value="<?= htmlspecialchars($customer['name'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="phone">Phone</label>
                            <input id="phone" name="phone" type="text" value="<?= htmlspecialchars($customer['phone'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="email">Email</label>
                            <input id="email" name="email" type="email" value="<?= htmlspecialchars($customer['email'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="opening_balance">Opening Balance</label>
                            <input id="opening_balance" name="opening_balance" type="number" step="0.01" value="<?= htmlspecialchars((string)($customer['opening_balance'] ?? '0')) ?>">
                        </div>
                        <div class="field" style="grid-column: 1 / -1;">
                            <label for="address">Address</label>
                            <input id="address" name="address" type="text" value="<?= htmlspecialchars($customer['address'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="gstin_number">GSTIN Number</label>
                            <input id="gstin_number" name="gstin_number" type="text" placeholder="e.g., 27AABCT1234A1Z0" value="<?= htmlspecialchars($customer['gstin_number'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="bank_account_number">Bank Account Number</label>
                            <input id="bank_account_number" name="bank_account_number" type="text" value="<?= htmlspecialchars($customer['bank_account_number'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="ifsc_code">IFSC Code</label>
                            <input id="ifsc_code" name="ifsc_code" type="text" placeholder="e.g., SBIN0001234" value="<?= htmlspecialchars($customer['ifsc_code'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="branch_name">Branch Name</label>
                            <input id="branch_name" name="branch_name" type="text" value="<?= htmlspecialchars($customer['branch_name'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="pincode">Pincode</label>
                            <input id="pincode" name="pincode" type="text" value="<?= htmlspecialchars($customer['pincode'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="state">State</label>
                            <input id="state" name="state" type="text" value="<?= htmlspecialchars($customer['state'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="country">Country</label>
                            <input id="country" name="country" type="text" value="<?= htmlspecialchars($customer['country'] ?? '') ?>">
                        </div>
                    </div>
                    <div style="margin-top:16px;">
                        <button type="submit"><?= $customer ? 'Update Customer' : 'Add Customer' ?></button>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Customer List</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Phone</th>
                            <th>Email</th>
                            <th>Address</th>
                            <th>Opening Balance</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows && $rows->num_rows > 0): ?>
                            <?php while ($row = $rows->fetch_assoc()): ?>
                                <tr>
                                    <td><?= (int)$row['id'] ?></td>
                                    <td><?= htmlspecialchars($row['name']) ?></td>
                                    <td><?= htmlspecialchars($row['phone'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($row['email'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($row['address'] ?? '-') ?></td>
                                    <td>INR <?= number_format((float)($row['opening_balance'] ?? 0), 2) ?></td>
                                    <td>
                                        <a class="link-btn" href="customers.php?edit=<?= (int)$row['id'] ?>">Edit</a>
                                        <a class="link-btn" href="customer_ledger.php?customer_id=<?= (int)$row['id'] ?>" style="margin-left:6px;">Ledger</a>
                                        <a class="link-btn" href="sales_orders.php?customer_id=<?= (int)$row['id'] ?>" style="margin-left:6px;">SO</a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="7">No customer records found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
