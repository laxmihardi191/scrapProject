<?php
require __DIR__ . '/config.php';
requireLogin();
requireAdmin();

$conn = getDbConnection();
$message = getFlashMessage();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$user = null;

if ($conn && $editId > 0) {
    $stmt = $conn->prepare('SELECT u.*, r.role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: users.php');
        exit;
    }

    $userId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $roleId = (int) ($_POST['role_id'] ?? 0);
    $status = $_POST['status'] ?? 'active';
    $department = trim((string) ($_POST['department'] ?? 'General'));
    $password = $_POST['password'] ?? '';
    $permissions = [];

    foreach (['dashboard', 'customers', 'suppliers', 'products', 'sales', 'purchases', 'expenses', 'reports', 'users'] as $module) {
        $modulePerms = [];
        foreach (['view', 'edit', 'delete', 'cancel_voucher'] as $action) {
            $modulePerms[$action] = isset($_POST['perm_' . $module . '_' . $action]) ? 1 : 0;
        }
        $permissions[$module] = $modulePerms;
    }

    if ($fullName === '' || $email === '' || $roleId <= 0) {
        flashMessage('danger', 'Name, email, and role are required.');
        header('Location: users.php' . ($userId ? '?edit=' . $userId : ''));
        exit;
    }

    $permissionJson = json_encode($permissions, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

    if ($userId > 0) {
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare('UPDATE users SET full_name = ?, email = ?, role_id = ?, status = ?, department = ?, permissions = ?, password = ? WHERE id = ?');
            $stmt->bind_param('ssissssi', $fullName, $email, $roleId, $status, $department, $permissionJson, $hash, $userId);
        } else {
            $stmt = $conn->prepare('UPDATE users SET full_name = ?, email = ?, role_id = ?, status = ?, department = ?, permissions = ? WHERE id = ?');
            $stmt->bind_param('ssisssi', $fullName, $email, $roleId, $status, $department, $permissionJson, $userId);
        }
        $stmt->execute();
        flashMessage('success', 'User updated successfully.');
    } else {
        if ($password === '') {
            flashMessage('danger', 'Password is required for new users.');
            header('Location: users.php');
            exit;
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare('INSERT INTO users (full_name, email, password, role_id, status, department, permissions) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sssisss', $fullName, $email, $hash, $roleId, $status, $department, $permissionJson);
        $stmt->execute();
        flashMessage('success', 'User created successfully.');
    }

    header('Location: users.php');
    exit;
}

$rows = $conn ? $conn->query('SELECT u.*, r.role_name FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.id DESC') : null;
$roles = $conn ? $conn->query('SELECT * FROM roles ORDER BY id ASC') : null;
$moduleNames = getModuleNames();
$permissionActions = getPermissionActions();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management</title>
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
                    <h2>User Management</h2>
                    <a class="button-link" href="users.php">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="users.php">
                    <?php if ($user): ?>
                        <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="field">
                            <label for="full_name">Full Name</label>
                            <input id="full_name" name="full_name" type="text" value="<?= htmlspecialchars($user['full_name'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="email">Email</label>
                            <input id="email" name="email" type="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="role_id">Role</label>
                            <select id="role_id" name="role_id" required>
                                <option value="">Select role</option>
                                <?php if ($roles && $roles->num_rows > 0): ?>
                                    <?php while ($role = $roles->fetch_assoc()): ?>
                                        <option value="<?= (int)$role['id'] ?>" <?= (($user['role_id'] ?? 0) == (int)$role['id']) ? 'selected' : '' ?>><?= htmlspecialchars($role['role_name']) ?></option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="active" <?= (($user['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= (($user['status'] ?? 'active') === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="department">Department</label>
                            <input id="department" name="department" type="text" value="<?= htmlspecialchars($user['department'] ?? 'General') ?>">
                        </div>
                        <div class="field">
                            <label for="password">Password <?= $user ? '(leave blank to keep current)' : '' ?></label>
                            <input id="password" name="password" type="password" value="">
                        </div>
                    </div>

                    <div style="margin-top:24px; margin-bottom:8px; font-weight:700; color:#143d72;">Module Access Rights</div>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px;">
                        <?php foreach ($moduleNames as $module): ?>
                            <div style="border:1px solid #dfe9f5; border-radius:10px; padding:10px; background:#f8fbff;">
                                <div style="font-weight:700; margin-bottom:8px; text-transform:capitalize;"><?= htmlspecialchars($module) ?></div>
                                <?php foreach ($permissionActions as $action): ?>
                                    <?php $checked = false; $permValue = $user['permissions'] ?? null; if (is_string($permValue)) { $decoded = json_decode($permValue, true); if (is_array($decoded) && isset($decoded[$module][$action])) { $checked = (bool) $decoded[$module][$action]; } } elseif (is_array($permValue) && isset($permValue[$module][$action])) { $checked = (bool)$permValue[$module][$action]; } ?>
                                    <label style="display:flex; align-items:center; gap:8px; margin:4px 0; font-size:14px;">
                                        <input type="checkbox" name="perm_<?= $module ?>_<?= $action ?>" <?= $checked ? 'checked' : '' ?>>
                                        <?= htmlspecialchars($action) ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div style="margin-top:16px;">
                        <button type="submit"><?= $user ? 'Update User' : 'Add User' ?></button>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Users</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows && $rows->num_rows > 0): ?>
                            <?php while ($row = $rows->fetch_assoc()): ?>
                                <tr>
                                    <td><?= (int)$row['id'] ?></td>
                                    <td><?= htmlspecialchars($row['full_name']) ?></td>
                                    <td><?= htmlspecialchars($row['email']) ?></td>
                                    <td><?= htmlspecialchars($row['role_name']) ?></td>
                                    <td><?= htmlspecialchars($row['status']) ?></td>
                                    <td><a class="link-btn" href="users.php?edit=<?= (int)$row['id'] ?>">Edit</a></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="6">No users found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
