<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$stats = [
    'customers' => 0,
    'suppliers' => 0,
    'products' => 0,
    'sales' => 0,
    'purchases' => 0,
    'sales_total' => 0.00,
    'purchase_total' => 0.00,
];
$accessSummary = getAccessSummaryForCurrentUser();

if ($conn) {
    $stats['customers'] = (int) $conn->query('SELECT COUNT(*) FROM customers')->fetch_row()[0];
    $stats['suppliers'] = (int) $conn->query('SELECT COUNT(*) FROM suppliers')->fetch_row()[0];
    $stats['products'] = (int) $conn->query('SELECT COUNT(*) FROM products')->fetch_row()[0];
    $stats['sales'] = (int) $conn->query('SELECT COUNT(*) FROM sales')->fetch_row()[0];
    $stats['purchases'] = (int) $conn->query('SELECT COUNT(*) FROM purchases')->fetch_row()[0];
    $stats['sales_total'] = (float) $conn->query('SELECT COALESCE(SUM(grand_total), 0) FROM sales')->fetch_row()[0];
    $stats['purchase_total'] = (float) $conn->query('SELECT COALESCE(SUM(total_amount), 0) FROM purchases')->fetch_row()[0];

    $recentSales = $conn->query('SELECT s.invoice_no, c.name AS customer, s.grand_total, s.sale_date FROM sales s JOIN customers c ON c.id = s.customer_id ORDER BY s.id DESC LIMIT 5');
    $recentPurchases = $conn->query('SELECT p.purchase_no, sup.name AS supplier, p.total_amount, p.purchase_date FROM purchases p JOIN suppliers sup ON sup.id = p.supplier_id ORDER BY p.id DESC LIMIT 5');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            margin: 0;
            color: #1e2a39;
        }
        .layout {
            display: flex;
            min-height: 100vh;
        }
        .content {
            flex: 1;
            padding: 28px;
        }
        .wrap {
            max-width: 1100px;
            margin: 0 auto;
            background: white;
            border-radius: 14px;
            padding: 28px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
        }
        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            gap: 12px;
            flex-wrap: wrap;
        }
        h1 { color: #143d72; margin: 0; }
        .logout {
            display: inline-block;
            background: #143d72;
            color: white;
            padding: 10px 16px;
            text-decoration: none;
            border-radius: 8px;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin: 20px 0 30px;
        }
        .card {
            background: #f8fbff;
            border: 1px solid #dfe9f5;
            border-radius: 12px;
            padding: 18px;
        }
        .card .label {
            color: #587089;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: .06em;
        }
        .card .value {
            font-size: 26px;
            font-weight: 700;
            margin-top: 8px;
            color: #143d72;
        }
        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 22px;
            margin-top: 20px;
        }
        .panel {
            border: 1px solid #e6edf7;
            border-radius: 12px;
            padding: 18px;
            background: #fff;
        }
        .access-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-top: 16px;
        }
        .access-card {
            background: #f8fbff;
            border: 1px solid #dfe9f5;
            border-radius: 10px;
            padding: 12px;
        }
        .access-label {
            font-weight: 700;
            margin-bottom: 8px;
            text-transform: capitalize;
        }
        .tiny {
            display: block;
            margin: 4px 0;
            color: #587089;
            font-size: 13px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
        }
        th, td {
            padding: 10px 8px;
            border-bottom: 1px solid #edf2f7;
            text-align: left;
            font-size: 14px;
        }
        th {
            color: #587089;
            font-size: 12px;
            text-transform: uppercase;
        }
        .muted {
            color: #587089;
        }
        @media (max-width: 768px) {
            .grid { grid-template-columns: 1fr; }
            .layout { flex-direction: column; }
        }
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <div class="wrap">
                <div class="topbar">
                    <h1>Welcome, <?= htmlspecialchars($_SESSION['user_name'] ?? 'User') ?>!</h1>
                    <a class="logout" href="logout.php">Logout</a>
                </div>

                <div class="muted">You are successfully signed in to Marfani ERP.</div>

                <div class="stats">
                    <div class="card">
                        <div class="label">Customers</div>
                        <div class="value"><?= number_format($stats['customers']) ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Suppliers</div>
                        <div class="value"><?= number_format($stats['suppliers']) ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Products</div>
                        <div class="value"><?= number_format($stats['products']) ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Sales</div>
                        <div class="value"><?= number_format($stats['sales']) ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Purchases</div>
                        <div class="value"><?= number_format($stats['purchases']) ?></div>
                    </div>
                    <div class="card">
                        <div class="label">Sales Total</div>
                        <div class="value">INR <?= number_format($stats['sales_total'], 2) ?></div>
                    </div>
                </div>

                <div class="panel" style="margin-top:24px;">
                    <h3>Role Access Control</h3>
                    <div class="muted">Role: <?= htmlspecialchars($accessSummary['role_name'] ?? 'Unknown') ?> &nbsp;|&nbsp; Department: <?= htmlspecialchars($accessSummary['department']) ?></div>
                    <div class="access-grid">
                        <?php foreach ($accessSummary['modules'] as $module => $rights): ?>
                            <div class="access-card">
                                <div class="access-label"><?= htmlspecialchars($module) ?></div>
                                <span class="tiny">View: <?= $rights['view'] ? 'Yes' : 'No' ?></span>
                                <span class="tiny">Edit: <?= $rights['edit'] ? 'Yes' : 'No' ?></span>
                                <span class="tiny">Delete: <?= $rights['delete'] ? 'Yes' : 'No' ?></span>
                                <span class="tiny">Cancel Voucher: <?= $rights['cancel_voucher'] ? 'Yes' : 'No' ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="grid">
                    <div class="panel">
                        <h3>Recent Sales</h3>
                        <table>
                            <thead>
                                <tr>
                                    <th>Invoice</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($conn && $recentSales && $recentSales->num_rows > 0): ?>
                                    <?php while ($row = $recentSales->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($row['invoice_no']) ?></td>
                                            <td><?= htmlspecialchars($row['customer']) ?></td>
                                            <td>INR <?= number_format((float)$row['grand_total'], 2) ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr><td colspan="3">No sales data found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="panel">
                        <h3>Recent Purchases</h3>
                        <table>
                            <thead>
                                <tr>
                                    <th>PO No</th>
                                    <th>Supplier</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($conn && $recentPurchases && $recentPurchases->num_rows > 0): ?>
                                    <?php while ($row = $recentPurchases->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($row['purchase_no']) ?></td>
                                            <td><?= htmlspecialchars($row['supplier']) ?></td>
                                            <td>INR <?= number_format((float)$row['total_amount'], 2) ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr><td colspan="3">No purchase data found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
