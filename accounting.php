<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$totals = [
    'sales' => 0.00,
    'purchases' => 0.00,
    'expenses' => 0.00,
    'net' => 0.00,
];

if ($conn) {
    $totals['sales'] = (float) $conn->query('SELECT COALESCE(SUM(grand_total), 0) FROM sales')->fetch_row()[0];
    $totals['purchases'] = (float) $conn->query('SELECT COALESCE(SUM(total_amount), 0) FROM purchases')->fetch_row()[0];
    $totals['expenses'] = (float) $conn->query('SELECT COALESCE(SUM(amount), 0) FROM expenses')->fetch_row()[0];
    $totals['net'] = $totals['sales'] - $totals['purchases'] - $totals['expenses'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accounting</title>
    <style>
        body { margin:0; font-family:Arial,sans-serif; background:#f4f7fb; color:#1e2a39; }
        .layout { display:flex; min-height:100vh; }
        .content { flex:1; padding:28px; }
        .panel { background:white; border-radius:12px; padding:22px; box-shadow:0 8px 20px rgba(0,0,0,0.08); margin-bottom:20px; }
        h2 { color:#143d72; margin-top:0; }
        .stats { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px,1fr)); gap:16px; }
        .card { background:#f8fbff; border:1px solid #dfe9f5; border-radius:12px; padding:18px; }
        .label { color:#587089; font-size:12px; text-transform:uppercase; }
        .value { font-size:24px; font-weight:700; margin-top:10px; color:#143d72; }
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
                <h2>Accounting</h2>
                <div class="stats">
                    <div class="card">
                        <div class="label">Total Sales</div>
                        <div class="value">INR <?= number_format($totals['sales'], 2) ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Total Purchases</div>
                        <div class="value">INR <?= number_format($totals['purchases'], 2) ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Total Expenses</div>
                        <div class="value">INR <?= number_format($totals['expenses'], 2) ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Net Result</div>
                        <div class="value">INR <?= number_format($totals['net'], 2) ?></div>
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Section</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>Sales</td><td>INR <?= number_format((float)$totals['sales'], 2) ?></td></tr>
                        <tr><td>Purchases</td><td>INR <?= number_format((float)$totals['purchases'], 2) ?></td></tr>
                        <tr><td>Expenses</td><td>INR <?= number_format((float)$totals['expenses'], 2) ?></td></tr>
                        <tr><td>Net Result</td><td>INR <?= number_format((float)$totals['net'], 2) ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
