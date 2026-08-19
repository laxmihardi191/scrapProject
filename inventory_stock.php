<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$categoryRows = [];
$productRows = [];

if ($conn) {
    $categoryQuery = $conn->query("SELECT category_name,
        SUM(approved_grn_quantity) AS approved_grn_quantity,
        SUM(available_stock) AS available_stock,
        COUNT(*) AS product_count
        FROM (
            SELECT p.id, COALESCE(c.name, 'Uncategorized') AS category_name,
                p.current_stock AS available_stock,
                COALESCE((SELECT SUM(gri.accepted_quantity)
                    FROM goods_receipt_items gri
                    JOIN goods_receipts grn ON grn.id = gri.grn_id
                    WHERE gri.product_id = p.id AND grn.status = 'approved'), 0) AS approved_grn_quantity
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
        ) AS product_stock
        GROUP BY category_name
        ORDER BY category_name ASC");
    if ($categoryQuery) {
        $categoryRows = $categoryQuery->fetch_all(MYSQLI_ASSOC);
    }

    $productQuery = $conn->query("SELECT p.sku, p.name, p.unit, COALESCE(c.name, 'Uncategorized') AS category_name,
        p.current_stock AS available_stock,
        COALESCE(SUM(CASE WHEN grn.status = 'approved' THEN gri.accepted_quantity ELSE 0 END), 0) AS approved_grn_quantity,
        p.reorder_level
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN goods_receipt_items gri ON gri.product_id = p.id
        LEFT JOIN goods_receipts grn ON grn.id = gri.grn_id
        GROUP BY p.id, p.sku, p.name, p.unit, c.name, p.current_stock, p.reorder_level
        ORDER BY category_name ASC, p.name ASC");
    if ($productQuery) {
        $productRows = $productQuery->fetch_all(MYSQLI_ASSOC);
    }
}

$totalApprovedGrn = array_sum(array_map(static function (array $row): float {
    return (float) $row['approved_grn_quantity'];
}, $categoryRows));
$totalAvailable = array_sum(array_map(static function (array $row): float {
    return (float) $row['available_stock'];
}, $categoryRows));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Available Stock by Category</title>
<style>
body{margin:0;font-family:Arial,sans-serif;background:#f4f7fb;color:#1e2a39}.layout{display:flex;min-height:100vh}.content{flex:1;padding:28px}.panel{background:#fff;border-radius:12px;padding:22px;box-shadow:0 8px 20px rgba(0,0,0,.08);margin-bottom:20px}h2{color:#143d72;margin-top:0}.topbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.button-link{display:inline-block;background:#143d72;color:#fff;text-decoration:none;padding:10px 14px;border-radius:8px;font-weight:600}.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px;margin-top:18px}.stat{background:#f8fbff;border:1px solid #dfe9f5;border-radius:10px;padding:16px}.label{color:#587089;font-size:12px;text-transform:uppercase}.value{color:#143d72;font-size:24px;font-weight:700;margin-top:8px}table{width:100%;border-collapse:collapse;margin-top:18px}th,td{text-align:left;padding:11px;border-bottom:1px solid #edf2f7}th{color:#587089;font-size:12px;text-transform:uppercase}.badge{display:inline-block;padding:4px 8px;border-radius:4px;font-size:11px;font-weight:600}.badge-low{background:#fff3cd;color:#856404}.badge-ok{background:#d4edda;color:#155724}.muted{color:#68798b;font-size:13px}
</style>
</head>
<body><div class="layout"><?php include __DIR__ . '/module_nav.php'; ?><main class="content">
<div class="panel"><div class="topbar"><h2>Available Stock by Category</h2><a class="button-link" href="inventory_stock.php">Refresh</a></div><p class="muted">Approved GRNs increase available stock. Pending or rejected GRNs are excluded from approved receipt quantity and do not update inventory.</p><div class="stats"><div class="stat"><div class="label">Approved GRN Quantity</div><div class="value"><?= number_format($totalApprovedGrn, 2) ?></div></div><div class="stat"><div class="label">Current Available Stock</div><div class="value"><?= number_format($totalAvailable, 2) ?></div></div><div class="stat"><div class="label">Categories</div><div class="value"><?= number_format(count($categoryRows)) ?></div></div></div></div>
<div class="panel"><h2>Category Summary</h2><table><thead><tr><th>Category</th><th>Products</th><th>Approved GRN Qty</th><th>Available Stock</th></tr></thead><tbody><?php if($categoryRows): foreach($categoryRows as $row): ?><tr><td><?= htmlspecialchars($row['category_name']) ?></td><td><?= (int)$row['product_count'] ?></td><td><?= number_format((float)$row['approved_grn_quantity'],2) ?></td><td><?= number_format((float)$row['available_stock'],2) ?></td></tr><?php endforeach; else: ?><tr><td colspan="4">No products found.</td></tr><?php endif; ?></tbody></table></div>
<div class="panel"><h2>Product Stock Detail</h2><table><thead><tr><th>SKU</th><th>Product</th><th>Category</th><th>Approved GRN Qty</th><th>Available Stock</th><th>Unit</th><th>Reorder</th></tr></thead><tbody><?php if($productRows): foreach($productRows as $row): $lowStock=(float)$row['available_stock'] <= (float)$row['reorder_level']; ?><tr><td><?= htmlspecialchars($row['sku']) ?></td><td><?= htmlspecialchars($row['name']) ?></td><td><?= htmlspecialchars($row['category_name']) ?></td><td><?= number_format((float)$row['approved_grn_quantity'],2) ?></td><td><?= number_format((float)$row['available_stock'],2) ?></td><td><?= htmlspecialchars($row['unit']) ?></td><td><span class="badge <?= $lowStock ? 'badge-low' : 'badge-ok' ?>"><?= $lowStock ? 'Reorder' : 'OK' ?></span></td></tr><?php endforeach; else: ?><tr><td colspan="7">No product stock found.</td></tr><?php endif; ?></tbody></table></div>
</main></div></body></html>
