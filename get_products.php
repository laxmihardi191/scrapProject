<?php
require __DIR__ . '/config.php';

header('Content-Type: application/json');

$conn = getDbConnection();

if (!$conn) {
    echo json_encode([]);
    exit;
}

$categoryId = isset($_GET['category_id']) ? (int) $_GET['category_id'] : 0;

if ($categoryId <= 0) {
    echo json_encode([]);
    exit;
}

$stmt = $conn->prepare('SELECT id, name, purchase_price, sale_price FROM products WHERE category_id = ? ORDER BY name ASC');
$stmt->bind_param('i', $categoryId);
$stmt->execute();
$result = $stmt->get_result();

$products = [];
while ($row = $result->fetch_assoc()) {
    $products[] = [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'purchase_price' => (float) ($row['purchase_price'] ?? 0),
        'sale_price' => (float) ($row['sale_price'] ?? 0),
    ];
}

echo json_encode($products);
?>
