<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$customerId = isset($_GET['customer_id']) ? (int) $_GET['customer_id'] : 0;
$order = null;
$customer = null;
$orderItems = [];

if ($conn) {
    foreach (['quantity', 'rate'] as $field) {
        $check = $conn->query("SHOW COLUMNS FROM sales_orders LIKE '$field'");
        if ($check && $check->num_rows === 0) {
            $conn->query("ALTER TABLE sales_orders ADD COLUMN $field DECIMAL(12,2) NOT NULL DEFAULT 0.00");
        }
    }

    $itemCheck = $conn->query("SHOW TABLES LIKE 'sales_order_items'");
    if ($itemCheck && $itemCheck->num_rows === 0) {
        $conn->query("CREATE TABLE sales_order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            so_id INT NOT NULL,
            product_id INT NULL,
            description VARCHAR(255) DEFAULT NULL,
            quantity DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            gst_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            FOREIGN KEY (so_id) REFERENCES sales_orders(id)
        ) ENGINE=InnoDB");
    } else {
        foreach (['product_id', 'description', 'gst_rate', 'gst_amount', 'line_total'] as $field) {
            $check = $conn->query("SHOW COLUMNS FROM sales_order_items LIKE '$field'");
            if ($check && $check->num_rows === 0) {
                if ($field === 'description') {
                    $conn->query("ALTER TABLE sales_order_items ADD COLUMN $field VARCHAR(255) DEFAULT NULL");
                } elseif ($field === 'product_id') {
                    $conn->query("ALTER TABLE sales_order_items ADD COLUMN $field INT NULL");
                } else {
                    $conn->query("ALTER TABLE sales_order_items ADD COLUMN $field DECIMAL(12,2) NOT NULL DEFAULT 0.00");
                }
            }
        }
    }
}

if ($conn && $editId > 0) {
    $stmt = $conn->prepare('SELECT * FROM sales_orders WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $customerId = $order['customer_id'] ?? $customerId;

    $itemStmt = $conn->prepare('SELECT * FROM sales_order_items WHERE so_id = ? ORDER BY id ASC');
    $itemStmt->bind_param('i', $editId);
    $itemStmt->execute();
    $orderItems = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

if ($customerId > 0 && $conn) {
    $stmt = $conn->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $customerId);
    $stmt->execute();
    $customer = $stmt->get_result()->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: sales_orders.php');
        exit;
    }

    $orderId = isset($_POST['order_id']) ? (int) $_POST['order_id'] : 0;
    $soNumber = trim((string) ($_POST['so_number'] ?? ''));
    $customerIdPost = isset($_POST['customer_id']) ? (int) $_POST['customer_id'] : 0;
    $soDate = trim((string) ($_POST['so_date'] ?? ''));
    $deliveryDate = trim((string) ($_POST['delivery_date'] ?? ''));
    $status = trim((string) ($_POST['status'] ?? 'draft'));
    $notes = trim((string) ($_POST['notes'] ?? ''));
    $items = $_POST['items'] ?? [];

    $lineTotalSum = 0.0;
    foreach ($items as $item) {
        $qty = (float) ($item['quantity'] ?? 0);
        $rate = (float) ($item['rate'] ?? 0);
        $gstRate = (float) ($item['gst_rate'] ?? 0);
        if ($qty <= 0 || $rate <= 0) {
            continue;
        }
        $base = $qty * $rate;
        $gstAmount = $base * ($gstRate / 100);
        $lineTotal = $base + $gstAmount;
        $lineTotalSum += $lineTotal;
    }

    if ($soNumber === '') {
        flashMessage('danger', 'SO Number is required.');
        header('Location: sales_orders.php' . ($orderId ? '?edit=' . $orderId : ($customerIdPost ? '?customer_id=' . $customerIdPost : '')));
        exit;
    }

    if ($customerIdPost <= 0) {
        flashMessage('danger', 'Customer is required.');
        header('Location: sales_orders.php' . ($orderId ? '?edit=' . $orderId : ''));
        exit;
    }

    if ($lineTotalSum <= 0) {
        flashMessage('danger', 'At least one valid line item is required.');
        header('Location: sales_orders.php' . ($orderId ? '?edit=' . $orderId : ($customerIdPost ? '?customer_id=' . $customerIdPost : '')));
        exit;
    }

    if ($orderId > 0) {
        $stmt = $conn->prepare('UPDATE sales_orders SET so_number = ?, customer_id = ?, so_date = ?, delivery_date = ?, total_amount = ?, status = ?, notes = ? WHERE id = ?');
        $stmt->bind_param('sisdssi', $soNumber, $customerIdPost, $soDate, $deliveryDate, $lineTotalSum, $status, $notes, $orderId);
        $stmt->execute();
        $targetId = $orderId;
        flashMessage('success', 'Sales Order updated successfully.');
    } else {
        $stmt = $conn->prepare('INSERT INTO sales_orders (so_number, customer_id, so_date, delivery_date, total_amount, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sisdsss', $soNumber, $customerIdPost, $soDate, $deliveryDate, $lineTotalSum, $status, $notes);
        $stmt->execute();
        $targetId = $conn->insert_id;
        flashMessage('success', 'Sales Order created successfully.');
    }

    $conn->query('DELETE FROM sales_order_items WHERE so_id = ' . (int) $targetId);

    foreach ($items as $item) {
        $qty = (float) ($item['quantity'] ?? 0);
        $rate = (float) ($item['rate'] ?? 0);
        $gstRate = (float) ($item['gst_rate'] ?? 0);
        if ($qty <= 0 || $rate <= 0) {
            continue;
        }

        $description = trim((string) ($item['description'] ?? ''));
        $productId = isset($item['product_id']) ? (int) $item['product_id'] : 0;
        $base = $qty * $rate;
        $gstAmount = $base * ($gstRate / 100);
        $lineTotal = $base + $gstAmount;

        $insertItem = $conn->prepare('INSERT INTO sales_order_items (so_id, product_id, description, quantity, unit_price, gst_rate, gst_amount, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $insertItem->bind_param('iisddddd', $targetId, $productId, $description, $qty, $rate, $gstRate, $gstAmount, $lineTotal);
        $insertItem->execute();
    }

    header('Location: sales_orders.php' . ($customerIdPost ? '?customer_id=' . $customerIdPost : ''));
    exit;
}

$customers = $conn ? $conn->query('SELECT id, name FROM customers ORDER BY name ASC') : null;
$orders = $conn ? $conn->query('SELECT so.*, c.name as customer_name FROM sales_orders so LEFT JOIN customers c ON c.id = so.customer_id' . ($customerId ? ' WHERE so.customer_id = ' . $customerId : '') . ' ORDER BY so.id DESC') : null;
$products = $conn ? $conn->query('SELECT p.id, p.name, p.sale_price, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY c.name ASC, p.name ASC') : null;
$productOptions = [];
if ($products) {
    while ($product = $products->fetch_assoc()) {
        $productOptions[] = [
            'id' => (int) ($product['id'] ?? 0),
            'name' => (string) ($product['name'] ?? ''),
            'price' => (float) ($product['sale_price'] ?? 0),
            'category_name' => (string) ($product['category_name'] ?? 'General')
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Orders</title>
    <style>
        body { margin:0; font-family:Arial,sans-serif; background:#f4f7fb; color:#1e2a39; }
        .layout { display:flex; min-height:100vh; }
        .content { flex:1; padding:28px; }
        .panel { background:white; border-radius:12px; padding:22px; box-shadow:0 8px 20px rgba(0,0,0,0.08); margin-bottom:20px; }
        h2 { color:#143d72; margin-top:0; }
        h3 { margin:0; }
        .topbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .alert { padding:10px 12px; border-radius:8px; margin-bottom:16px; }
        .alert-success { background:#e8f9ef; color:#1d6b40; border:1px solid #bfe9d2; }
        .alert-danger { background:#fdecea; color:#a63b3b; border:1px solid #f5b7b1; }
        .form-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px; margin-top:14px; }
        .field { display:flex; flex-direction:column; gap:8px; }
        label { font-weight:600; }
        input, select, textarea, button { font:inherit; }
        input, select { padding:10px 12px; border:1px solid #cdd7e5; border-radius:8px; }
        textarea { padding:10px 12px; border:1px solid #cdd7e5; border-radius:8px; resize:vertical; }
        button { background:#143d72; color:white; border:none; border-radius:8px; padding:11px 16px; cursor:pointer; font-weight:600; }
        .button-link { display:inline-block; background:#143d72; color:white; text-decoration:none; padding:10px 14px; border-radius:8px; font-weight:600; margin-bottom:14px; }
        .link-btn { display:inline-block; background:#eaf3ff; color:#143d72; text-decoration:none; padding:7px 10px; border-radius:8px; font-size:13px; font-weight:600; }
        table { width:100%; border-collapse:collapse; margin-top:18px; }
        th, td { text-align:left; padding:10px; border-bottom:1px solid #edf2f7; }
        th { color:#587089; font-size:12px; text-transform:uppercase; }
        .badge { display:inline-block; padding:4px 8px; border-radius:4px; font-size:11px; font-weight:600; }
        .badge-draft { background:#fff3cd; color:#856404; }
        .badge-confirmed { background:#d1ecf1; color:#0c5460; }
        .badge-shipped { background:#d4edda; color:#155724; }
        .badge-cancelled { background:#f8d7da; color:#721c24; }
        .mini-btn { background:#eaf3ff; color:#143d72; }
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <div class="panel">
                <div class="topbar">
                    <h2>Sales Orders</h2>
                    <a class="button-link" href="sales_orders.php<?= $customerId ? '?customer_id=' . $customerId : '' ?>">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="sales_orders.php">
                    <?php if ($order): ?>
                        <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="field">
                            <label for="so_number">SO Number</label>
                            <input id="so_number" name="so_number" type="text" value="<?= htmlspecialchars($order['so_number'] ?? 'SO-' . date('Ymd') . '-' . rand(1000, 9999)) ?>" required>
                        </div>
                        <div class="field">
                            <label for="customer_id">Customer</label>
                            <select id="customer_id" name="customer_id" required>
                                <option value="">Choose customer</option>
                                <?php if ($customers && $customers->num_rows > 0): ?>
                                    <?php while ($cust = $customers->fetch_assoc()): ?>
                                        <option value="<?= (int)$cust['id'] ?>" <?= ($customerId == $cust['id'] || ($order && $order['customer_id'] == $cust['id']) ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($cust['name']) ?>
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="so_date">SO Date</label>
                            <input id="so_date" name="so_date" type="date" value="<?= htmlspecialchars($order['so_date'] ?? date('Y-m-d')) ?>" required>
                        </div>
                        <div class="field">
                            <label for="delivery_date">Delivery Date</label>
                            <input id="delivery_date" name="delivery_date" type="date" value="<?= htmlspecialchars($order['delivery_date'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="draft" <?= ($order && $order['status'] === 'draft' ? 'selected' : '') ?>>Draft</option>
                                <option value="confirmed" <?= ($order && $order['status'] === 'confirmed' ? 'selected' : '') ?>>Confirmed</option>
                                <option value="shipped" <?= ($order && $order['status'] === 'shipped' ? 'selected' : '') ?>>Shipped</option>
                                <option value="cancelled" <?= ($order && $order['status'] === 'cancelled' ? 'selected' : '') ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="field" style="grid-column: 1 / -1;">
                            <label for="notes">Notes</label>
                            <textarea id="notes" name="notes" rows="3"><?= htmlspecialchars($order['notes'] ?? '') ?></textarea>
                        </div>
                    </div>

                    <div class="panel" style="margin-top:20px; padding:14px;">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px;">
                            <h3>Line Items</h3>
                            <button type="button" class="mini-btn" id="add-item-row">+ Add Row</button>
                        </div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Description</th>
                                    <th>Qty</th>
                                    <th>Rate</th>
                                    <th>GST %</th>
                                    <th>GST Amount</th>
                                    <th>Line Total</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="so-item-table-body">
                                <?php if (!empty($orderItems)): ?>
                                    <?php foreach ($orderItems as $index => $line): ?>
                                        <tr data-row-index="<?= $index ?>">
                                            <td>
                                                <select name="items[<?= $index ?>][product_id]">
                                                    <option value="">Choose product</option>
                                                    <?php foreach ($productOptions as $product): ?>
                                                        <option value="<?= (int)$product['id'] ?>" <?= ((int)($line['product_id'] ?? 0) === (int)$product['id'] ? 'selected' : '') ?> data-price="<?= (float)$product['price'] ?>"><?= htmlspecialchars($product['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td><input type="text" name="items[<?= $index ?>][description]" value="<?= htmlspecialchars($line['description'] ?? '') ?>"></td>
                                            <td><input type="number" step="0.01" min="0" name="items[<?= $index ?>][quantity]" class="item-quantity" value="<?= htmlspecialchars((string)($line['quantity'] ?? '0')) ?>"></td>
                                            <td><input type="number" step="0.01" min="0" name="items[<?= $index ?>][rate]" class="item-rate" value="<?= htmlspecialchars((string)($line['unit_price'] ?? '0')) ?>"></td>
                                            <td><input type="number" step="0.01" min="0" name="items[<?= $index ?>][gst_rate]" class="item-gst-rate" value="<?= htmlspecialchars((string)($line['gst_rate'] ?? '18')) ?>"></td>
                                            <td><input type="number" step="0.01" min="0" class="item-gst-amount" readonly value="<?= htmlspecialchars((string)($line['gst_amount'] ?? '0')) ?>"></td>
                                            <td><input type="number" step="0.01" min="0" class="item-line-total" readonly value="<?= htmlspecialchars((string)($line['line_total'] ?? '0')) ?>"></td>
                                            <td><button type="button" class="mini-btn remove-item-row">Remove</button></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr data-row-index="0">
                                        <td>
                                            <select name="items[0][product_id]">
                                                <option value="">Choose product</option>
                                                <?php foreach ($productOptions as $product): ?>
                                                    <option value="<?= (int)$product['id'] ?>" data-price="<?= (float)$product['price'] ?>"><?= htmlspecialchars($product['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td><input type="text" name="items[0][description]" value=""></td>
                                        <td><input type="number" step="0.01" min="0" name="items[0][quantity]" class="item-quantity" value="1"></td>
                                        <td><input type="number" step="0.01" min="0" name="items[0][rate]" class="item-rate" value="0"></td>
                                        <td><input type="number" step="0.01" min="0" name="items[0][gst_rate]" class="item-gst-rate" value="18"></td>
                                        <td><input type="number" step="0.01" min="0" class="item-gst-amount" readonly value="0"></td>
                                        <td><input type="number" step="0.01" min="0" class="item-line-total" readonly value="0"></td>
                                        <td><button type="button" class="mini-btn remove-item-row">Remove</button></td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-top:14px; flex-wrap:wrap;">
                            <strong>Grand Total:</strong>
                            <input id="so-grand-total" type="number" step="0.01" value="<?= htmlspecialchars((string)($order['total_amount'] ?? '0')) ?>" readonly style="width:180px;">
                        </div>
                    </div>

                    <div style="margin-top:16px;">
                        <button type="submit"><?= $order ? 'Update Sales Order' : 'Add Sales Order' ?></button>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Sales Order List <?php if ($customer): ?> - <?= htmlspecialchars($customer['name']) ?> <?php endif; ?></h2>
                <table>
                    <thead>
                        <tr>
                            <th>SO Number</th>
                            <th>Customer</th>
                            <th>SO Date</th>
                            <th>Delivery Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($orders && $orders->num_rows > 0): ?>
                            <?php while ($row = $orders->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['so_number']) ?></td>
                                    <td><?= htmlspecialchars($row['customer_name'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($row['so_date']) ?></td>
                                    <td><?= htmlspecialchars($row['delivery_date'] ?? '-') ?></td>
                                    <td>INR <?= number_format((float)($row['total_amount'] ?? 0), 2) ?></td>
                                    <td><span class="badge badge-<?= htmlspecialchars($row['status']) ?>"><?= ucfirst(htmlspecialchars($row['status'])) ?></span></td>
                                    <td>
                                        <a class="link-btn" href="sales_orders.php?edit=<?= (int)$row['id'] ?>">Edit</a>
                                        <a class="link-btn" href="sales.php?from_order_id=<?= (int)$row['id'] ?>" style="margin-left:6px;">Generate Invoice</a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="7">No sales orders found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script>
        const salesOrderProducts = <?php echo json_encode($productOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;

        function escapeHtml(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function getProductSelectMarkup(selectedId = '') {
            const grouped = {};
            salesOrderProducts.forEach(function (product) {
                const category = product.category_name || 'General';
                if (!grouped[category]) {
                    grouped[category] = [];
                }
                grouped[category].push(product);
            });

            let html = '<option value="">Choose product</option>';
            Object.keys(grouped).forEach(function (category) {
                html += '<optgroup label="' + escapeHtml(category) + '">';
                grouped[category].forEach(function (product) {
                    const selected = String(product.id) === String(selectedId) ? ' selected' : '';
                    html += '<option value="' + product.id + '" data-price="' + product.price + '"' + selected + '>' + escapeHtml(product.name) + '</option>';
                });
                html += '</optgroup>';
            });
            return html;
        }

        function calculateRowTotals(row) {
            const qty = parseFloat(row.querySelector('.item-quantity')?.value || 0);
            const rate = parseFloat(row.querySelector('.item-rate')?.value || 0);
            const gstRate = parseFloat(row.querySelector('.item-gst-rate')?.value || 0);
            const base = qty * rate;
            const gstAmount = base * (gstRate / 100);
            const lineTotal = base + gstAmount;
            row.querySelector('.item-gst-amount').value = isNaN(gstAmount) ? '0.00' : gstAmount.toFixed(2);
            row.querySelector('.item-line-total').value = isNaN(lineTotal) ? '0.00' : lineTotal.toFixed(2);
        }

        function updateGrandTotal() {
            let total = 0;
            document.querySelectorAll('#so-item-table-body tr').forEach(function (row) {
                const lineValue = parseFloat(row.querySelector('.item-line-total')?.value || 0);
                total += lineValue;
            });
            document.getElementById('so-grand-total').value = total.toFixed(2);
        }

        function attachRowEvents(row) {
            row.querySelector('.remove-item-row')?.addEventListener('click', function () {
                row.remove();
                updateGrandTotal();
            });
            row.querySelector('.item-quantity')?.addEventListener('input', function () {
                calculateRowTotals(row);
                updateGrandTotal();
            });
            row.querySelector('.item-rate')?.addEventListener('input', function () {
                calculateRowTotals(row);
                updateGrandTotal();
            });
            row.querySelector('.item-gst-rate')?.addEventListener('input', function () {
                calculateRowTotals(row);
                updateGrandTotal();
            });
            row.querySelector('select[name$="[product_id]"]')?.addEventListener('change', function () {
                const selected = this.options[this.selectedIndex];
                const priceField = row.querySelector('.item-rate');
                if (selected && selected.dataset.price && priceField) {
                    priceField.value = parseFloat(selected.dataset.price || 0).toFixed(2);
                    calculateRowTotals(row);
                    updateGrandTotal();
                }
            });
            calculateRowTotals(row);
        }

        function addRow() {
            const tbody = document.getElementById('so-item-table-body');
            const index = tbody.children.length;
            const row = document.createElement('tr');
            row.setAttribute('data-row-index', index);
            row.innerHTML = `
                <td>
                    <select name="items[${index}][product_id]">${getProductSelectMarkup('')}</select>
                </td>
                <td><input type="text" name="items[${index}][description]" value=""></td>
                <td><input type="number" step="0.01" min="0" name="items[${index}][quantity]" class="item-quantity" value="1"></td>
                <td><input type="number" step="0.01" min="0" name="items[${index}][rate]" class="item-rate" value="0"></td>
                <td><input type="number" step="0.01" min="0" name="items[${index}][gst_rate]" class="item-gst-rate" value="18"></td>
                <td><input type="number" step="0.01" min="0" class="item-gst-amount" readonly value="0"></td>
                <td><input type="number" step="0.01" min="0" class="item-line-total" readonly value="0"></td>
                <td><button type="button" class="mini-btn remove-item-row">Remove</button></td>
            `;
            tbody.appendChild(row);
            attachRowEvents(row);
            updateGrandTotal();
        }

        document.getElementById('add-item-row').addEventListener('click', addRow);
        document.querySelectorAll('#so-item-table-body tr').forEach(function (row) {
            attachRowEvents(row);
        });
        updateGrandTotal();
    </script>
</body>
</html>
