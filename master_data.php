<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$counts = [
    'customers' => 0,
    'suppliers' => 0,
    'products' => 0,
    'employees' => 0,
];

if ($conn) {
    $counts['customers'] = (int) $conn->query('SELECT COUNT(*) FROM customers')->fetch_row()[0];
    $counts['suppliers'] = (int) $conn->query('SELECT COUNT(*) FROM suppliers')->fetch_row()[0];
    $counts['products'] = (int) $conn->query('SELECT COUNT(*) FROM products')->fetch_row()[0];
    $counts['employees'] = (int) $conn->query('SELECT COUNT(*) FROM employees')->fetch_row()[0];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master Data</title>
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
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <div class="panel">
                <h2>Master Data</h2>
                <div class="stats">
                    <div class="card">
                        <div class="label">Customers</div>
                        <div class="value"><?= (int)$counts['customers'] ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Suppliers</div>
                        <div class="value"><?= (int)$counts['suppliers'] ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Products</div>
                        <div class="value"><?= (int)$counts['products'] ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Employees</div>
                        <div class="value"><?= (int)$counts['employees'] ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
