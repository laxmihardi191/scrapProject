<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$product = null;

if ($conn && $editId > 0) {
    $stmt = $conn->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: products.php');
        exit;
    }

    $productId = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
    $sku = trim((string) ($_POST['sku'] ?? ''));
    $name = trim((string) ($_POST['name'] ?? ''));
    $categoryId = isset($_POST['category_id']) ? (int) $_POST['category_id'] : 0;
    $unit = trim((string) ($_POST['unit'] ?? 'pcs'));
    $purchasePrice = (float) ($_POST['purchase_price'] ?? 0);
    $salePrice = (float) ($_POST['sale_price'] ?? 0);
    $currentStock = (int) ($_POST['current_stock'] ?? 0);
    $reorderLevel = (int) ($_POST['reorder_level'] ?? 10);

    if ($sku === '' || $name === '') {
        flashMessage('danger', 'SKU and product name are required.');
        header('Location: products.php' . ($productId ? '?edit=' . $productId : ''));
        exit;
    }

    if ($productId > 0) {
        $stmt = $conn->prepare('UPDATE products SET sku = ?, name = ?, category_id = ?, unit = ?, purchase_price = ?, sale_price = ?, current_stock = ?, reorder_level = ? WHERE id = ?');
        $stmt->bind_param('ssisddddi', $sku, $name, $categoryId, $unit, $purchasePrice, $salePrice, $currentStock, $reorderLevel, $productId);
        $stmt->execute();
        flashMessage('success', 'Product updated successfully.');
    } else {
        $stmt = $conn->prepare('INSERT INTO products (sku, name, category_id, unit, purchase_price, sale_price, current_stock, reorder_level) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('ssisdddi', $sku, $name, $categoryId, $unit, $purchasePrice, $salePrice, $currentStock, $reorderLevel);
        $stmt->execute();
        flashMessage('success', 'Product created successfully.');
    }

    header('Location: products.php');
    exit;
}

$categories = $conn ? $conn->query('SELECT * FROM categories ORDER BY name ASC') : null;
$rows = $conn ? $conn->query('SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.id DESC') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products</title>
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
                    <h2>Products</h2>
                    <a class="button-link" href="products.php">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="products.php">
                    <?php if ($product): ?>
                        <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="field">
                            <label for="sku">SKU</label>
                            <input id="sku" name="sku" type="text" value="<?= htmlspecialchars($product['sku'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="name">Name</label>
                            <input id="name" name="name" type="text" value="<?= htmlspecialchars($product['name'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="category_id">Category</label>
                            <select id="category_id" name="category_id">
                                <option value="0">Uncategorized</option>
                                <?php if ($categories && $categories->num_rows > 0): ?>
                                    <?php while ($category = $categories->fetch_assoc()): ?>
                                        <option value="<?= (int)$category['id'] ?>" <?= (($product['category_id'] ?? 0) == (int)$category['id']) ? 'selected' : '' ?>><?= htmlspecialchars($category['name']) ?></option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="unit">Unit</label>
                            <input id="unit" name="unit" type="text" value="<?= htmlspecialchars($product['unit'] ?? 'pcs') ?>">
                        </div>
                        <div class="field">
                            <label for="purchase_price">Purchase Price</label>
                            <input id="purchase_price" name="purchase_price" type="number" step="0.01" value="<?= htmlspecialchars((string)($product['purchase_price'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="sale_price">Sale Price</label>
                            <input id="sale_price" name="sale_price" type="number" step="0.01" value="<?= htmlspecialchars((string)($product['sale_price'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="current_stock">Current Stock</label>
                            <input id="current_stock" name="current_stock" type="number" value="<?= htmlspecialchars((string)($product['current_stock'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="reorder_level">Reorder Level</label>
                            <input id="reorder_level" name="reorder_level" type="number" value="<?= htmlspecialchars((string)($product['reorder_level'] ?? '10')) ?>">
                        </div>
                    </div>
                    <div style="margin-top:16px;">
                        <button type="submit"><?= $product ? 'Update Product' : 'Add Product' ?></button>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Product List</h2>
                <table>
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Name</th>
                            <th>Category</th>
                            <th>Stock</th>
                            <th>Purchase</th>
                            <th>Sale</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows && $rows->num_rows > 0): ?>
                            <?php while ($row = $rows->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['sku']) ?></td>
                                    <td><?= htmlspecialchars($row['name']) ?></td>
                                    <td><?= htmlspecialchars($row['category_name'] ?? 'Uncategorized') ?></td>
                                    <td><?= (int)$row['current_stock'] ?></td>
                                    <td>INR <?= number_format((float)$row['purchase_price'], 2) ?></td>
                                    <td>INR <?= number_format((float)$row['sale_price'], 2) ?></td>
                                    <td><a class="link-btn" href="products.php?edit=<?= (int)$row['id'] ?>">Edit</a></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="7">No product records found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
