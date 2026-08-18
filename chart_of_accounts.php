<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();

if ($conn) {
    $result = $conn->query('SHOW TABLES LIKE "chart_of_accounts"');
    if ($result && $result->num_rows === 0) {
        $conn->query('CREATE TABLE chart_of_accounts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            account_code VARCHAR(50) NOT NULL UNIQUE,
            account_name VARCHAR(150) NOT NULL,
            account_type VARCHAR(50) NOT NULL,
            normal_balance ENUM("Debit","Credit") NOT NULL,
            status ENUM("Active","Inactive") NOT NULL DEFAULT "Active"
        )');
        $conn->query("INSERT INTO chart_of_accounts (account_code, account_name, account_type, normal_balance, status) VALUES
            ('101', 'Cash', 'Asset', 'Debit', 'Active'),
            ('102', 'Bank', 'Asset', 'Debit', 'Active'),
            ('201', 'Accounts Payable', 'Liability', 'Credit', 'Active'),
            ('202', 'GST Payable', 'Liability', 'Credit', 'Active'),
            ('301', 'Sales Revenue', 'Income', 'Credit', 'Active'),
            ('401', 'Purchase Expense', 'Expense', 'Debit', 'Active'),
            ('402', 'Salary Expense', 'Expense', 'Debit', 'Active')");
    }
}

$accounts = $conn ? $conn->query('SELECT * FROM chart_of_accounts ORDER BY account_code ASC') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chart of Accounts</title>
    <style>
        body { margin:0; font-family:Arial,sans-serif; background:#f4f7fb; color:#1e2a39; }
        .layout { display:flex; min-height:100vh; }
        .content { flex:1; padding:28px; }
        .panel { background:white; border-radius:12px; padding:22px; box-shadow:0 8px 20px rgba(0,0,0,0.08); }
        h2 { color:#143d72; margin-top:0; }
        table { width:100%; border-collapse:collapse; margin-top:18px; }
        th, td { text-align:left; padding:10px; border-bottom:1px solid #edf2f7; }
        th { color:#587089; font-size:12px; text-transform:uppercase; }
        .badge { display:inline-block; padding:4px 8px; border-radius:4px; font-size:11px; font-weight:600; }
        .badge-Active { background:#d4edda; color:#155724; }
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <div class="panel">
                <h2>Chart of Accounts</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Account Name</th>
                            <th>Type</th>
                            <th>Normal Balance</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($accounts && $accounts->num_rows > 0): ?>
                            <?php while ($row = $accounts->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['account_code']) ?></td>
                                    <td><?= htmlspecialchars($row['account_name']) ?></td>
                                    <td><?= htmlspecialchars($row['account_type']) ?></td>
                                    <td><?= htmlspecialchars($row['normal_balance']) ?></td>
                                    <td><span class="badge badge-<?= htmlspecialchars($row['status']) ?>"><?= htmlspecialchars($row['status']) ?></span></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="5">No accounts found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
