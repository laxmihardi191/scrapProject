<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();

if ($conn) {
    $result = $conn->query('SHOW TABLES LIKE "bank_ledger"');
    if ($result && $result->num_rows === 0) {
        $conn->query('CREATE TABLE bank_ledger (
            id INT AUTO_INCREMENT PRIMARY KEY,
            entry_date DATE NOT NULL,
            description VARCHAR(255) NOT NULL,
            type ENUM("Deposit","Withdrawal") NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            note VARCHAR(255) DEFAULT NULL
        )');

        $conn->query("INSERT INTO bank_ledger (entry_date, description, type, amount, balance, note) VALUES
            ('2026-07-01', 'Opening balance', 'Deposit', 250000.00, 250000.00, 'Opening bank balance'),
            ('2026-07-05', 'Customer receipt', 'Deposit', 8800.00, 258800.00, 'Invoice INV-2001'),
            ('2026-07-15', 'Supplier payment', 'Withdrawal', 35000.00, 223800.00, 'PO-1001 payment')");
    }
}

$ledger = $conn ? $conn->query('SELECT * FROM bank_ledger ORDER BY entry_date DESC, id DESC') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bank Ledger</title>
    <style>
        body { margin:0; font-family:Arial,sans-serif; background:#f4f7fb; color:#1e2a39; }
        .layout { display:flex; min-height:100vh; }
        .content { flex:1; padding:28px; }
        .panel { background:white; border-radius:12px; padding:22px; box-shadow:0 8px 20px rgba(0,0,0,0.08); }
        h2 { color:#143d72; margin-top:0; }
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
                <h2>Bank Ledger</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Balance</th>
                            <th>Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($ledger && $ledger->num_rows > 0): ?>
                            <?php while ($row = $ledger->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['entry_date']) ?></td>
                                    <td><?= htmlspecialchars($row['description']) ?></td>
                                    <td><?= htmlspecialchars($row['type']) ?></td>
                                    <td>INR <?= number_format((float)($row['amount'] ?? 0), 2) ?></td>
                                    <td>INR <?= number_format((float)($row['balance'] ?? 0), 2) ?></td>
                                    <td><?= htmlspecialchars($row['note'] ?? '-') ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="6">No bank entries found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
