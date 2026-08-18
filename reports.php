<?php
require __DIR__ . '/config.php';
requireLogin();

function buildPdfReport(array $totals): string
{
    $lines = [
        'Marfani ERP Report',
        '==================',
        'Sales: INR ' . number_format((float) $totals['sales'], 2),
        'Purchases: INR ' . number_format((float) $totals['purchases'], 2),
        'Expenses: INR ' . number_format((float) $totals['expenses'], 2),
        'Net Result: INR ' . number_format((float) $totals['net'], 2),
    ];

    $content = "BT\n/F1 18 Tf\n72 760 Td\n(Marfani ERP Report) Tj\n0 -28 Td\n/F1 12 Tf\n";
    foreach ($lines as $index => $line) {
        if ($index === 0) { continue; }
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

    $pdf = "%PDF-1.4\n";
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

    return $pdf;
}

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

if (isset($_GET['download']) && $_GET['download'] === 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="marfani_report.xls"');
    $lines = [
        "Category,Amount",
        "Sales," . number_format((float) $totals['sales'], 2, '.', ''),
        "Purchases," . number_format((float) $totals['purchases'], 2, '.', ''),
        "Expenses," . number_format((float) $totals['expenses'], 2, '.', ''),
        "Net Result," . number_format((float) $totals['net'], 2, '.', ''),
    ];
    echo implode(PHP_EOL, $lines);
    exit;
}

if (isset($_GET['download']) && $_GET['download'] === 'pdf') {
    $pdf = buildPdfReport($totals);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="marfani_report.pdf"');
    echo $pdf;
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports</title>
    <style>
        body { margin:0; font-family:Arial,sans-serif; background:#f4f7fb; color:#1e2a39; }
        .layout { display:flex; min-height:100vh; }
        .content { flex:1; padding:28px; }
        .panel { background:white; border-radius:12px; padding:22px; box-shadow:0 8px 20px rgba(0,0,0,0.08); }
        h2 { color:#143d72; margin-top:0; }
        .topbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .actions { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:20px; }
        .btn { display:inline-block; padding:10px 14px; border-radius:8px; text-decoration:none; font-weight:600; }
        .btn-primary { background:#143d72; color:white; }
        .btn-secondary { background:#eaf3ff; color:#143d72; }
        .stats { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px,1fr)); gap:16px; margin-top:20px; }
        .card { background:#f8fbff; border:1px solid #dfe9f5; border-radius:12px; padding:18px; }
        .label { color:#587089; font-size:12px; text-transform:uppercase; }
        .value { font-size:24px; font-weight:700; margin-top:10px; color:#143d72; }
        table { width:100%; border-collapse:collapse; margin-top:24px; }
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
                    <h2>Reports</h2>
                    <div class="actions">
                        <a class="btn btn-primary" href="reports.php?download=excel">Download Excel</a>
                        <a class="btn btn-secondary" href="reports.php?download=pdf">Download PDF</a>
                    </div>
                </div>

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
                            <th>Category</th>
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
