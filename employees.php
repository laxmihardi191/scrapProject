<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: employees.php');
        exit;
    }

    $employeeId = isset($_POST['employee_id']) ? (int) $_POST['employee_id'] : 0;
    $employeeCode = trim((string) ($_POST['employee_code'] ?? ''));
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $department = trim((string) ($_POST['department'] ?? 'General'));
    $designation = trim((string) ($_POST['designation'] ?? ''));
    $joiningDate = trim((string) ($_POST['joining_date'] ?? ''));
    $basicSalary = (float) ($_POST['basic_salary'] ?? 0);
    $status = trim((string) ($_POST['status'] ?? 'Active'));

    if ($employeeCode === '' || $fullName === '') {
        flashMessage('danger', 'Employee code and full name are required.');
        header('Location: employees.php' . ($employeeId ? '?edit=' . $employeeId : ''));
        exit;
    }

    if ($employeeId > 0) {
        $stmt = $conn->prepare('UPDATE employees SET employee_code = ?, full_name = ?, email = ?, phone = ?, department = ?, designation = ?, joining_date = ?, basic_salary = ?, status = ? WHERE id = ?');
        $stmt->bind_param('ssssssdsi', $employeeCode, $fullName, $email, $phone, $department, $designation, $joiningDate, $basicSalary, $status, $employeeId);
        $stmt->execute();
        flashMessage('success', 'Employee updated successfully.');
    } else {
        $stmt = $conn->prepare('INSERT INTO employees (employee_code, full_name, email, phone, department, designation, joining_date, basic_salary, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('ssssssdss', $employeeCode, $fullName, $email, $phone, $department, $designation, $joiningDate, $basicSalary, $status);
        $stmt->execute();
        flashMessage('success', 'Employee added successfully.');
    }

    header('Location: employees.php');
    exit;
}

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$employee = null;
if ($editId > 0) {
    $stmt = $conn->prepare('SELECT * FROM employees WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $employee = $stmt->get_result()->fetch_assoc();
}

$employees = $conn ? $conn->query('SELECT * FROM employees ORDER BY full_name ASC') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Management</title>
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
        .badge-Active { background:#d4edda; color:#155724; }
        .badge-Inactive { background:#f8d7da; color:#721c24; }
        .badge-Probation { background:#fff3cd; color:#856404; }
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <div class="panel">
                <div class="topbar">
                    <h2>Employee Management</h2>
                    <a class="link-btn" href="employees.php">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="employees.php">
                    <?php if ($employee): ?>
                        <input type="hidden" name="employee_id" value="<?= (int)$employee['id'] ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="field">
                            <label for="employee_code">Employee Code</label>
                            <input id="employee_code" name="employee_code" type="text" value="<?= htmlspecialchars($employee['employee_code'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="full_name">Full Name</label>
                            <input id="full_name" name="full_name" type="text" value="<?= htmlspecialchars($employee['full_name'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="email">Email</label>
                            <input id="email" name="email" type="email" value="<?= htmlspecialchars($employee['email'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="phone">Phone</label>
                            <input id="phone" name="phone" type="text" value="<?= htmlspecialchars($employee['phone'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="department">Department</label>
                            <input id="department" name="department" type="text" value="<?= htmlspecialchars($employee['department'] ?? 'General') ?>">
                        </div>
                        <div class="field">
                            <label for="designation">Designation</label>
                            <input id="designation" name="designation" type="text" value="<?= htmlspecialchars($employee['designation'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="joining_date">Joining Date</label>
                            <input id="joining_date" name="joining_date" type="date" value="<?= htmlspecialchars($employee['joining_date'] ?? '') ?>">
                        </div>
                        <div class="field">
                            <label for="basic_salary">Basic Salary</label>
                            <input id="basic_salary" name="basic_salary" type="number" step="0.01" value="<?= htmlspecialchars((string)($employee['basic_salary'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="Active" <?= ($employee && $employee['status'] === 'Active' ? 'selected' : '') ?>>Active</option>
                                <option value="Probation" <?= ($employee && $employee['status'] === 'Probation' ? 'selected' : '') ?>>Probation</option>
                                <option value="Inactive" <?= ($employee && $employee['status'] === 'Inactive' ? 'selected' : '') ?>>Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div style="margin-top:16px;">
                        <button type="submit"><?= $employee ? 'Update Employee' : 'Add Employee' ?></button>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Employee List</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name</th>
                            <th>Department</th>
                            <th>Designation</th>
                            <th>Basic Salary</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($employees && $employees->num_rows > 0): ?>
                            <?php while ($row = $employees->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['employee_code']) ?></td>
                                    <td><?= htmlspecialchars($row['full_name']) ?></td>
                                    <td><?= htmlspecialchars($row['department'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($row['designation'] ?? '-') ?></td>
                                    <td>INR <?= number_format((float)($row['basic_salary'] ?? 0), 2) ?></td>
                                    <td><span class="badge badge-<?= htmlspecialchars($row['status']) ?>"><?= htmlspecialchars($row['status']) ?></span></td>
                                    <td>
                                        <a class="link-btn" href="employees.php?edit=<?= (int)$row['id'] ?>">Edit</a>
                                        <a class="link-btn" href="payroll.php?employee_id=<?= (int)$row['id'] ?>" style="margin-left:6px;">Payroll</a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="7">No employees found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
