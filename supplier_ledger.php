<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$supplierId = isset($_GET['supplier_id']) ? (int) $_GET['supplier_id'] : 0;
$supplier = null;
$rows = [];
$openingBalance = 0.00;
$closingBalance = 0.00;

if ($conn && $supplierId > 0) {
    $supplierStmt = $conn->prepare('SELECT * FROM suppliers WHERE id = ? LIMIT 1');
    $supplierStmt->bind_param('i', $supplierId);
    $supplierStmt->execute();
    $supplier = $supplierStmt->get_result()->fetch_assoc();

    if ($supplier) {
        $stmt = $conn->prepare('SELECT purchase_date AS entry_date, "Purchase" AS type, purchase_no AS reference, 0.00 AS debit, total_amount AS credit, CONCAT("Purchase ", purchase_no) AS note FROM purchases WHERE supplier_id = ? UNION ALL SELECT payment_date AS entry_date, CASE payment_type WHEN "payment" THEN "Payment" ELSE "Adjustment" END AS type, CONCAT(reference_type, "-", reference_id) AS reference, CASE WHEN payment_type = "payment" THEN amount ELSE 0.00 END AS debit, CASE WHEN payment_type = "payment" THEN 0.00 ELSE amount END AS credit, note FROM payments WHERE reference_type = "purchase" AND reference_id IN (SELECT id FROM purchases WHERE supplier_id = ?) ORDER BY entry_date ASC, reference ASC');
        $stmt->bind_param('ii', $supplierId, $supplierId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $running = 0.00;
        foreach ($rows as &$row) {
            $row['debit'] = (float) ($row['debit'] ?? 0);
            $row['credit'] = (float) ($row['credit'] ?? 0);
            $row['balance'] = $running + $row['credit'] - $row['debit'];
            $running = $row['balance'];
        }
        unset($row);
        $closingBalance = $running;
    }
}

if (!$supplier) {
    $supplierList = $conn ? $conn->query('SELECT * FROM suppliers ORDER BY name ASC') : null;
}

function exportLedgerCsv(string $title, array $rows, float $closing): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . strtolower(str_replace(' ', '_', $title)) . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Date', 'Type', 'Reference', 'Debit', 'Credit', 'Balance']);
    foreach ($rows as $row) {
        fputcsv($output, [
            $row['entry_date'],
            $row['type'],
            $row['reference'],
            number_format((float) $row['debit'], 2, '.', ''),
            number_format((float) $row['credit'], 2, '.', ''),
            number_format((float) $row['balance'], 2, '.', ''),
        ]);
    }
    fputcsv($output, ['', '', 'Closing Balance', '', '', number_format($closing, 2, '.', '')]);
    fclose($output);
    exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv' && $supplierId > 0) {
    exportLedgerCsv('Supplier Ledger', $rows, $closingBalance);
}

if (isset($_GET['export']) && $_GET['export'] === 'pdf' && $supplierId > 0) {
    $pdf = "%PDF-1.4\n";
    $lines = [
        'Supplier Ledger',
        'Supplier: ' . ($supplier['name'] ?? 'N/A'),
        'Closing Balance: INR ' . number_format($closingBalance, 2),
    ];
    $content = "BT\n/F1 18 Tf\n50 760 Td\n(Supplier Ledger) Tj\n0 -24 Td\n/F1 12 Tf\n";
    foreach ($lines as $line) {
        $content .= "(" . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line) . ") Tj\n0 -18 Td\n";
    }
    $content .= "ET";
    $objects = [
        "<< /Type /Catalog /Pages 2 0 R >>",
        "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>",
        "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream",
        "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
    ];
    $offsets = [0];
    foreach ($objects as $i => $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $obj . "\nendobj\n";
    }
    $xrefStart = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefStart . "\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="supplier_ledger.pdf"');
    echo $pdf;
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supplier Ledger</title>
    <style>
        body { margin:0; font-family:Arial,sans-serif; background:#f4f7fb; color:#1e2a39; }
        .layout { display:flex; min-height:100vh; }
        .content { flex:1; padding:28px; }
        .panel { background:white; border-radius:12px; padding:22px; box-shadow:0 8px 20px rgba(0,0,0,0.08); }
        h2 { color:#143d72; margin-top:0; }
        .topbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .actions { display:flex; gap:10px; flex-wrap:wrap; }
        .btn { display:inline-block; padding:10px 14px; border-radius:8px; text-decoration:none; font-weight:600; }
        .btn-primary { background:#143d72; color:white; }
        .btn-secondary { background:#eaf3ff; color:#143d72; }
        .meta { color:#587089; margin:10px 0 18px; }
        .summary { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:16px; margin:18px 0; }
        .card { background:#f8fbff; border:1px solid #dfe9f5; border-radius:12px; padding:18px; }
        .label { color:#587089; font-size:12px; text-transform:uppercase; }
        .value { font-size:22px; font-weight:700; margin-top:8px; color:#143d72; }
        table { width:100%; border-collapse:collapse; margin-top:18px; }
        th, td { text-align:left; padding:10px; border-bottom:1px solid #edf2f7; }
        th { color:#587089; font-size:12px; text-transform:uppercase; }
        select, button { font:inherit; }
        select { padding:10px 12px; border:1px solid #cdd7e5; border-radius:8px; }
        .search { margin-bottom:18px; }
        .quick-link { margin-top:14px; }
        .search-input { width: 300px; padding:10px 12px; border:1px solid #cdd7e5; border-radius:8px; }
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <div class="panel">
                <div class="topbar">
                    <h2>Supplier Ledger</h2>
                    <?php if ($supplier): ?>
                        <div class="actions">
                            <a class="btn btn-primary" href="supplier_ledger.php?supplier_id=<?= (int)$supplierId ?>&export=csv">Download Excel</a>
                            <a class="btn btn-secondary" href="supplier_ledger.php?supplier_id=<?= (int)$supplierId ?>&export=pdf">Download PDF</a>
                            <?php if (canAccessModule('customers')): ?>
                                <a class="btn btn-secondary" href="customer_ledger.php">Customer Ledger</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!$supplier): ?>
                    <form class="search" method="GET" action="supplier_ledger.php">
                        <label for="supplierSearch">Search Supplier</label>
                        <div style="display:flex; gap:10px; margin-top:10px; flex-wrap:wrap; align-items:center;">
                            <input id="supplierSearch" class="search-input" type="text" placeholder="Type supplier name..." onkeyup="filterSelectOptions('supplier_id', this.value)">
                            <select id="supplier_id" name="supplier_id" required>
                                <option value="">Choose supplier</option>
                                <?php if ($supplierList && $supplierList->num_rows > 0): ?>
                                    <?php while ($item = $supplierList->fetch_assoc()): ?>
                                        <option value="<?= (int)$item['id'] ?>"><?= htmlspecialchars($item['name']) ?></option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                            <button class="btn btn-primary" type="submit">View Ledger</button>
                        </div>
                    </form>
                    <?php if (canAccessModule('customers')): ?>
                        <div class="quick-link">
                            <a class="btn btn-secondary" href="customer_ledger.php">Open Customer Ledger</a>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="meta">Supplier: <?= htmlspecialchars($supplier['name']) ?> | Phone: <?= htmlspecialchars($supplier['phone'] ?? '-') ?> | Email: <?= htmlspecialchars($supplier['email'] ?? '-') ?></div>

                    <div class="summary">
                        <div class="card">
                            <div class="label">Closing Balance</div>
                            <div class="value">INR <?= number_format($closingBalance, 2) ?></div>
                        </div>
                    </div>

                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Type</th>
                                <th>Reference</th>
                                <th>Debit</th>
                                <th>Credit</th>
                                <th>Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($rows)): ?>
                                <?php foreach ($rows as $row): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($row['entry_date']) ?></td>
                                        <td><?= htmlspecialchars($row['type']) ?></td>
                                        <td><?= htmlspecialchars($row['reference']) ?></td>
                                        <td>INR <?= number_format((float)$row['debit'], 2) ?></td>
                                        <td>INR <?= number_format((float)$row['credit'], 2) ?></td>
                                        <td>INR <?= number_format((float)$row['balance'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="6">No ledger transactions found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <script>
        function filterSelectOptions(selectId, query) {
            const select = document.getElementById(selectId);
            if (!select) return;
            const value = query.toLowerCase().trim();
            Array.from(select.options).forEach(option => {
                if (!option.value) {
                    option.hidden = false;
                    return;
                }
                const text = option.text.toLowerCase();
                option.hidden = value !== '' && !text.includes(value);
            });
        }
    </script>
</body>
</html>
