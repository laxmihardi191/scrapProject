<?php
require __DIR__ . '/config.php';
requireLogin();

function escapePdfText(string $text): string
{
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
}

function buildPayslipPdf(array $payroll): string
{
    $employeeName = $payroll['full_name'] ?? 'Employee';
    $employeeCode = $payroll['employee_code'] ?? 'N/A';
    $month = $payroll['salary_month'] ?? 'N/A';

    $lines = [
        'Marfani ERP Payslip',
        'Employee: ' . $employeeName . ' (' . $employeeCode . ')',
        'Month: ' . $month,
        'Basic Salary: INR ' . number_format((float) ($payroll['basic_salary'] ?? 0), 2),
        'Allowance: INR ' . number_format((float) ($payroll['allowance'] ?? 0), 2),
        'Deductions: INR ' . number_format((float) ($payroll['deductions'] ?? 0), 2),
        'Net Salary: INR ' . number_format((float) ($payroll['net_salary'] ?? 0), 2),
        'Status: ' . ($payroll['payment_status'] ?? 'Pending'),
        'Generated: ' . date('Y-m-d H:i:s'),
    ];

    $content = "BT\n/F1 18 Tf\n72 760 Td\n(Marfani ERP Payslip) Tj\n0 -26 Td\n/F1 12 Tf\n";
    foreach ($lines as $index => $line) {
        if ($index === 0) {
            continue;
        }
        $content .= '(' . escapePdfText($line) . ') Tj\n0 -18 Td\n';
    }
    $content .= "ET";

    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length ' . strlen($content) . ' >>\nstream\n' . $content . '\nendstream',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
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
$message = getFlashMessage();
$employeeId = isset($_GET['employee_id']) ? (int) $_GET['employee_id'] : 0;
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$payslipId = isset($_GET['payslip_id']) ? (int) $_GET['payslip_id'] : 0;
$employee = null;

if ($payslipId > 0 && $conn) {
    $stmt = $conn->prepare('SELECT p.*, e.full_name, e.employee_code FROM payrolls p LEFT JOIN employees e ON e.id = p.employee_id WHERE p.id = ? LIMIT 1');
    $stmt->bind_param('i', $payslipId);
    $stmt->execute();
    $payslip = $stmt->get_result()->fetch_assoc();

    if ($payslip) {
        $pdf = buildPayslipPdf($payslip);
        $filename = 'payslip_' . preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) ($payslip['employee_code'] ?? 'employee')) . '_' . preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) ($payslip['salary_month'] ?? 'month')) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $pdf;
        exit;
    }
}

if ($employeeId > 0 && $conn) {
    $stmt = $conn->prepare('SELECT * FROM employees WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $employeeId);
    $stmt->execute();
    $employee = $stmt->get_result()->fetch_assoc();
}

if ($editId > 0 && $conn) {
    $stmt = $conn->prepare('SELECT p.*, e.full_name, e.employee_code FROM payrolls p LEFT JOIN employees e ON e.id = p.employee_id WHERE p.id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $existingPayroll = $stmt->get_result()->fetch_assoc();
    if ($existingPayroll) {
        $employeeId = (int) ($existingPayroll['employee_id'] ?? 0);
        $employee = $conn->query('SELECT * FROM employees WHERE id = ' . $employeeId)->fetch_assoc();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: payroll.php');
        exit;
    }

    $payrollId = isset($_POST['payroll_id']) ? (int) $_POST['payroll_id'] : 0;
    $employeeIdPost = isset($_POST['employee_id']) ? (int) $_POST['employee_id'] : 0;
    $salaryMonth = trim((string) ($_POST['salary_month'] ?? ''));
    $basicSalary = (float) ($_POST['basic_salary'] ?? 0);
    $allowance = (float) ($_POST['allowance'] ?? 0);
    $deductions = (float) ($_POST['deductions'] ?? 0);
    $netSalary = (float) ($_POST['net_salary'] ?? 0);
    $paymentStatus = trim((string) ($_POST['payment_status'] ?? 'Pending'));
    $notes = trim((string) ($_POST['notes'] ?? ''));

    if ($employeeIdPost <= 0 || $salaryMonth === '') {
        flashMessage('danger', 'Employee and salary month are required.');
        header('Location: payroll.php' . ($payrollId ? '?edit=' . $payrollId : ($employeeIdPost ? '?employee_id=' . $employeeIdPost : '')));
        exit;
    }

    if ($netSalary <= 0) {
        $netSalary = ($basicSalary + $allowance) - $deductions;
    }

    if ($payrollId > 0) {
        $stmt = $conn->prepare('UPDATE payrolls SET employee_id = ?, salary_month = ?, basic_salary = ?, allowance = ?, deductions = ?, net_salary = ?, payment_status = ?, notes = ? WHERE id = ?');
        $stmt->bind_param('isddddssi', $employeeIdPost, $salaryMonth, $basicSalary, $allowance, $deductions, $netSalary, $paymentStatus, $notes, $payrollId);
        $stmt->execute();
        flashMessage('success', 'Payroll updated successfully.');
    } else {
        $stmt = $conn->prepare('INSERT INTO payrolls (employee_id, salary_month, basic_salary, allowance, deductions, net_salary, payment_status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('isddddss', $employeeIdPost, $salaryMonth, $basicSalary, $allowance, $deductions, $netSalary, $paymentStatus, $notes);
        $stmt->execute();
        flashMessage('success', 'Payroll created successfully.');
    }

    header('Location: payroll.php?employee_id=' . $employeeIdPost);
    exit;
}

$employees = $conn ? $conn->query('SELECT * FROM employees ORDER BY full_name ASC') : null;
$payrolls = $conn ? $conn->query('SELECT p.*, e.full_name, e.employee_code FROM payrolls p LEFT JOIN employees e ON e.id = p.employee_id ' . ($employeeId ? ' WHERE p.employee_id = ' . $employeeId : '') . ' ORDER BY p.id DESC') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll Management</title>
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
        button { background:#143d72; color:white; border:none; border-radius:8px; padding:11px 16px; cursor:pointer; font-weight:600; }
        .link-btn { display:inline-block; background:#eaf3ff; color:#143d72; text-decoration:none; padding:7px 10px; border-radius:8px; font-size:13px; font-weight:600; }
        table { width:100%; border-collapse:collapse; margin-top:18px; }
        th, td { text-align:left; padding:10px; border-bottom:1px solid #edf2f7; }
        th { color:#587089; font-size:12px; text-transform:uppercase; }
        .badge { display:inline-block; padding:4px 8px; border-radius:4px; font-size:11px; font-weight:600; }
        .badge-Pending { background:#fff3cd; color:#856404; }
        .badge-Paid { background:#d4edda; color:#155724; }
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <div class="panel">
                <div class="topbar">
                    <h2>Payroll Management</h2>
                    <a class="link-btn" href="payroll.php<?= $employeeId ? '?employee_id=' . $employeeId : '' ?>">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="payroll.php">
                    <?php if (isset($_GET['edit'])): ?>
                        <input type="hidden" name="payroll_id" value="<?= (int)$_GET['edit'] ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="field">
                            <label for="employee_id">Employee</label>
                            <select id="employee_id" name="employee_id" required>
                                <option value="">Choose employee</option>
                                <?php if ($employees && $employees->num_rows > 0): ?>
                                    <?php while ($emp = $employees->fetch_assoc()): ?>
                                        <option value="<?= (int)$emp['id'] ?>" <?= ($employeeId == $emp['id'] || (isset($existingPayroll) && $existingPayroll['employee_id'] == $emp['id']) ? 'selected' : '') ?>><?= htmlspecialchars($emp['full_name']) ?> (<?= htmlspecialchars($emp['employee_code']) ?>)</option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="salary_month">Salary Month</label>
                            <input id="salary_month" name="salary_month" type="month" value="<?= htmlspecialchars($existingPayroll['salary_month'] ?? date('Y-m')) ?>" required>
                        </div>
                        <div class="field">
                            <label for="basic_salary">Basic Salary</label>
                            <input id="basic_salary" name="basic_salary" type="number" step="0.01" value="<?= htmlspecialchars((string)($existingPayroll['basic_salary'] ?? ($employee['basic_salary'] ?? 0))) ?>" required>
                        </div>
                        <div class="field">
                            <label for="allowance">Addition / Allowance</label>
                            <input id="allowance" name="allowance" type="number" step="0.01" value="<?= htmlspecialchars((string)($existingPayroll['allowance'] ?? 0)) ?>">
                        </div>
                        <div class="field">
                            <label for="deductions">Deduction</label>
                            <input id="deductions" name="deductions" type="number" step="0.01" value="<?= htmlspecialchars((string)($existingPayroll['deductions'] ?? 0)) ?>">
                        </div>
                        <div class="field">
                            <label for="net_salary">Net Salary</label>
                            <input id="net_salary" name="net_salary" type="number" step="0.01" value="<?= htmlspecialchars((string)($existingPayroll['net_salary'] ?? 0)) ?>" readonly>
                        </div>
                        <div class="field">
                            <label for="payment_status">Payment Status</label>
                            <select id="payment_status" name="payment_status">
                                <option value="Pending" <?= (isset($existingPayroll) && $existingPayroll['payment_status'] === 'Pending' ? 'selected' : '') ?>>Pending</option>
                                <option value="Paid" <?= (isset($existingPayroll) && $existingPayroll['payment_status'] === 'Paid' ? 'selected' : '') ?>>Paid</option>
                            </select>
                        </div>
                        <div class="field" style="grid-column: 1 / -1;">
                            <label for="notes">Notes</label>
                            <textarea id="notes" name="notes" rows="3" style="padding:10px 12px; border:1px solid #cdd7e5; border-radius:8px; resize:vertical;"><?= htmlspecialchars($existingPayroll['notes'] ?? '') ?></textarea>
                        </div>
                    </div>
                    <div style="margin-top:16px; display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                        <button type="submit"><?= isset($existingPayroll) ? 'Update Payroll' : 'Add Payroll' ?></button>
                        <?php if (isset($existingPayroll) && !empty($existingPayroll)): ?>
                            <a class="link-btn" href="payroll.php?payslip=pdf&payslip_id=<?= (int)$existingPayroll['id'] ?>" target="_blank">Generate Payslip PDF</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Payroll List <?= $employee ? ' - ' . htmlspecialchars($employee['full_name']) : '' ?></h2>
                <table>
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Month</th>
                            <th>Basic</th>
                            <th>Allowance</th>
                            <th>Deductions</th>
                            <th>Net</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($payrolls && $payrolls->num_rows > 0): ?>
                            <?php while ($row = $payrolls->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['full_name'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($row['salary_month']) ?></td>
                                    <td>INR <?= number_format((float)($row['basic_salary'] ?? 0), 2) ?></td>
                                    <td>INR <?= number_format((float)($row['allowance'] ?? 0), 2) ?></td>
                                    <td>INR <?= number_format((float)($row['deductions'] ?? 0), 2) ?></td>
                                    <td>INR <?= number_format((float)($row['net_salary'] ?? 0), 2) ?></td>
                                    <td><span class="badge badge-<?= htmlspecialchars($row['payment_status']) ?>"><?= htmlspecialchars($row['payment_status']) ?></span></td>
                                    <td>
                                        <a class="link-btn" href="payroll.php?edit=<?= (int)$row['id'] ?>&employee_id=<?= (int)$row['employee_id'] ?>">Edit</a>
                                        <a class="link-btn" href="payroll.php?payslip=pdf&payslip_id=<?= (int)$row['id'] ?>" target="_blank">Payslip PDF</a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="8">No payroll records found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script>
        function calculateNetSalary() {
            const basicSalary = parseFloat(document.getElementById('basic_salary').value || 0);
            const allowance = parseFloat(document.getElementById('allowance').value || 0);
            const deductions = parseFloat(document.getElementById('deductions').value || 0);
            const netSalary = (basicSalary + allowance) - deductions;
            document.getElementById('net_salary').value = isNaN(netSalary) ? '0.00' : netSalary.toFixed(2);
        }

        document.addEventListener('DOMContentLoaded', function () {
            ['basic_salary', 'allowance', 'deductions'].forEach(function (fieldId) {
                const field = document.getElementById(fieldId);
                if (field) {
                    field.addEventListener('input', calculateNetSalary);
                }
            });
            calculateNetSalary();
        });
    </script>
</body>
</html>
