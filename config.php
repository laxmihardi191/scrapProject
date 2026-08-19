<?php
session_start();

$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'marfani_erp_php';

function getDbConnection()
{
    global $DB_HOST, $DB_USER, $DB_PASS, $DB_NAME;

    $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
    if ($conn->connect_error) {
        return null;
    }

    return $conn;
}

function initializeAccessSchema(): void
{
    $conn = getDbConnection();
    if (!$conn) {
        return;
    }

    $checks = ['department' => 'department', 'permissions' => 'permissions'];
    foreach ($checks as $column => $field) {
        $result = $conn->query("SHOW COLUMNS FROM users LIKE '$field'");
        if ($result && $result->num_rows === 0) {
            if ($field === 'department') {
                $conn->query("ALTER TABLE users ADD COLUMN department VARCHAR(50) NOT NULL DEFAULT 'General' AFTER role_id");
            }
            if ($field === 'permissions') {
                $conn->query("ALTER TABLE users ADD COLUMN permissions JSON NOT NULL DEFAULT ('{}') AFTER department");
            }
        }
    }
}

function initializeEmployeePayrollSchema(): void
{
    $conn = getDbConnection();
    if (!$conn) {
        return;
    }

    $employeesTable = $conn->query("SHOW TABLES LIKE 'employees'");
    if ($employeesTable && $employeesTable->num_rows === 0) {
        $conn->query("CREATE TABLE employees (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_code VARCHAR(50) NOT NULL UNIQUE,
            full_name VARCHAR(150) NOT NULL,
            email VARCHAR(150) DEFAULT NULL,
            phone VARCHAR(30) DEFAULT NULL,
            department VARCHAR(100) DEFAULT 'General',
            designation VARCHAR(100) DEFAULT NULL,
            joining_date DATE DEFAULT NULL,
            basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            status ENUM('Active','Inactive','Probation') NOT NULL DEFAULT 'Active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
    }

    $payrollTable = $conn->query("SHOW TABLES LIKE 'payrolls'");
    if ($payrollTable && $payrollTable->num_rows === 0) {
        $conn->query("CREATE TABLE payrolls (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            salary_month VARCHAR(20) NOT NULL,
            basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            allowance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            deductions DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            net_salary DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            payment_status ENUM('Pending','Paid') NOT NULL DEFAULT 'Pending',
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id)
        )");
    }
}

function initializePOApprovalSchema(): void
{
    $conn = getDbConnection();
    if (!$conn) {
        return;
    }

    // Create approval settings table
    $approvalsSettingsTable = $conn->query("SHOW TABLES LIKE 'po_approval_settings'");
    if ($approvalsSettingsTable && $approvalsSettingsTable->num_rows === 0) {
        $conn->query("CREATE TABLE po_approval_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            min_amount DECIMAL(12,2) NOT NULL,
            max_amount DECIMAL(12,2),
            approver_role_id INT NOT NULL,
            required_approvals INT DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (approver_role_id) REFERENCES roles(id)
        ) ENGINE=InnoDB");
        
        // Insert default approval settings
        $conn->query("INSERT INTO po_approval_settings (min_amount, max_amount, approver_role_id, required_approvals) VALUES
            (0, 50000, 3, 1),
            (50000, 200000, 2, 2),
            (200000, NULL, 1, 1)");
    }

    // Create approval workflow table
    $approvalsTable = $conn->query("SHOW TABLES LIKE 'po_approval_workflow'");
    if ($approvalsTable && $approvalsTable->num_rows === 0) {
        $conn->query("CREATE TABLE po_approval_workflow (
            id INT AUTO_INCREMENT PRIMARY KEY,
            po_id INT NOT NULL,
            approval_stage INT NOT NULL DEFAULT 1,
            approver_id INT,
            approver_role_id INT NOT NULL,
            approval_status ENUM('pending','approved','rejected') DEFAULT 'pending',
            comments TEXT,
            approved_date TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (po_id) REFERENCES purchase_orders(id),
            FOREIGN KEY (approver_id) REFERENCES users(id),
            FOREIGN KEY (approver_role_id) REFERENCES roles(id)
        ) ENGINE=InnoDB");
    }

    // Create approval history table
    $historyTable = $conn->query("SHOW TABLES LIKE 'po_approval_history'");
    if ($historyTable && $historyTable->num_rows === 0) {
        $conn->query("CREATE TABLE po_approval_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            po_id INT NOT NULL,
            user_id INT NOT NULL,
            action VARCHAR(50) NOT NULL,
            old_status VARCHAR(50),
            new_status VARCHAR(50),
            comments TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (po_id) REFERENCES purchase_orders(id),
            FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB");
    }

    // Add approval fields to purchase_orders if they don't exist
    $poTable = $conn->query("SHOW COLUMNS FROM purchase_orders LIKE 'approval_status'");
    if ($poTable && $poTable->num_rows === 0) {
        $conn->query("ALTER TABLE purchase_orders ADD COLUMN approval_status ENUM('draft','pending_approval','approved','rejected') DEFAULT 'draft' AFTER status");
        $conn->query("ALTER TABLE purchase_orders ADD COLUMN approved_by INT DEFAULT NULL AFTER approval_status");
        $conn->query("ALTER TABLE purchase_orders ADD COLUMN approved_date TIMESTAMP NULL AFTER approved_by");
        $conn->query("ALTER TABLE purchase_orders ADD FOREIGN KEY (approved_by) REFERENCES users(id)");
    }
}

function initializeProcurementWorkflowSchema(): void
{
    $conn = getDbConnection();
    if (!$conn) {
        return;
    }

    $conn->query("CREATE TABLE IF NOT EXISTS purchase_quote_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        request_no VARCHAR(50) NOT NULL UNIQUE,
        requested_date DATE NOT NULL,
        required_date DATE DEFAULT NULL,
        status ENUM('draft','sent','received','awarded','cancelled') NOT NULL DEFAULT 'draft',
        notes TEXT,
        created_by INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (created_by) REFERENCES users(id)
    ) ENGINE=InnoDB");

    $conn->query("CREATE TABLE IF NOT EXISTS purchase_quote_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        request_id INT NOT NULL,
        product_id INT DEFAULT NULL,
        description VARCHAR(255) DEFAULT NULL,
        quantity DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        FOREIGN KEY (request_id) REFERENCES purchase_quote_requests(id) ON DELETE CASCADE,
        FOREIGN KEY (product_id) REFERENCES products(id)
    ) ENGINE=InnoDB");

    $conn->query("CREATE TABLE IF NOT EXISTS purchase_quote_suppliers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        request_id INT NOT NULL,
        supplier_id INT NOT NULL,
        response_status ENUM('invited','responded','declined') NOT NULL DEFAULT 'invited',
        quoted_total DECIMAL(12,2) DEFAULT NULL,
        quote_notes TEXT,
        responded_at TIMESTAMP NULL,
        FOREIGN KEY (request_id) REFERENCES purchase_quote_requests(id) ON DELETE CASCADE,
        FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
        UNIQUE KEY request_supplier (request_id, supplier_id)
    ) ENGINE=InnoDB");

    $conn->query("CREATE TABLE IF NOT EXISTS goods_receipts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        grn_number VARCHAR(50) NOT NULL UNIQUE,
        po_id INT NOT NULL,
        receipt_date DATE NOT NULL,
        status ENUM('pending_approval','approved','rejected') NOT NULL DEFAULT 'pending_approval',
        notes TEXT,
        received_by INT DEFAULT NULL,
        approved_by INT DEFAULT NULL,
        approved_at TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (po_id) REFERENCES purchase_orders(id),
        FOREIGN KEY (received_by) REFERENCES users(id),
        FOREIGN KEY (approved_by) REFERENCES users(id)
    ) ENGINE=InnoDB");

    $grnStatusCheck = $conn->query("SHOW COLUMNS FROM goods_receipts LIKE 'status'");
    $grnStatusColumn = $grnStatusCheck ? $grnStatusCheck->fetch_assoc() : null;
    if ($grnStatusColumn && strpos((string) ($grnStatusColumn['Type'] ?? ''), "'cancelled'") === false) {
        $conn->query("ALTER TABLE goods_receipts MODIFY status ENUM('pending_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'pending_approval'");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS goods_receipt_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        grn_id INT NOT NULL,
        po_item_id INT NOT NULL,
        product_id INT DEFAULT NULL,
        ordered_quantity DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        accepted_quantity DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        rejected_quantity DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        FOREIGN KEY (grn_id) REFERENCES goods_receipts(id) ON DELETE CASCADE,
        FOREIGN KEY (po_item_id) REFERENCES purchase_order_items(id),
        FOREIGN KEY (product_id) REFERENCES products(id)
    ) ENGINE=InnoDB");

    $lineTotalCheck = $conn->query("SHOW COLUMNS FROM purchase_order_items LIKE 'line_total'");
    $lineTotalColumn = $lineTotalCheck ? $lineTotalCheck->fetch_assoc() : null;
    if ($lineTotalColumn && stripos((string) ($lineTotalColumn['Extra'] ?? ''), 'GENERATED') !== false) {
        $conn->query('ALTER TABLE purchase_order_items DROP COLUMN line_total');
        $conn->query('ALTER TABLE purchase_order_items ADD COLUMN line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER gst_amount');
        $conn->query('UPDATE purchase_order_items SET line_total = (quantity * unit_price) + gst_amount');
    }
}

initializeAccessSchema();
initializeEmployeePayrollSchema();
initializePOApprovalSchema();
initializeProcurementWorkflowSchema();

function ensureDefaultRoles(): void
{
    $conn = getDbConnection();
    if (!$conn) {
        return;
    }

    $defaultRoles = [
        ['id' => 1, 'role_name' => 'Admin'],
        ['id' => 2, 'role_name' => 'Manager'],
        ['id' => 3, 'role_name' => 'Staff'],
        ['id' => 4, 'role_name' => 'Audit'],
        ['id' => 5, 'role_name' => 'Data Entry Level'],
    ];

    foreach ($defaultRoles as $role) {
        $roleId = (int) $role['id'];
        $roleName = $role['role_name'];
        $check = $conn->prepare('SELECT id FROM roles WHERE id = ? LIMIT 1');
        $check->bind_param('i', $roleId);
        $check->execute();
        $exists = $check->get_result()->fetch_assoc();

        if ($exists) {
            $update = $conn->prepare('UPDATE roles SET role_name = ? WHERE id = ?');
            $update->bind_param('si', $roleName, $roleId);
            $update->execute();
        } else {
            $insert = $conn->prepare('INSERT INTO roles (id, role_name) VALUES (?, ?)');
            $insert->bind_param('is', $roleId, $roleName);
            $insert->execute();
        }
    }
}

ensureDefaultRoles();

function getModuleNames(): array
{
    return ['dashboard', 'customers', 'suppliers', 'products', 'sales', 'purchases', 'expenses', 'reports', 'users', 'employees', 'payroll'];
}

function getPermissionActions(): array
{
    return ['view', 'edit', 'delete', 'cancel_voucher'];
}

function getRoleDefaults(): array
{
    return [
        1 => [
            'dashboard' => ['view' => true, 'edit' => true],
            'customers' => ['view' => true, 'edit' => true, 'delete' => true, 'cancel_voucher' => true],
            'suppliers' => ['view' => true, 'edit' => true, 'delete' => true],
            'products' => ['view' => true, 'edit' => true, 'delete' => true],
            'sales' => ['view' => true, 'edit' => true, 'delete' => true, 'cancel_voucher' => true],
            'purchases' => ['view' => true, 'edit' => true, 'delete' => true, 'cancel_voucher' => true],
            'expenses' => ['view' => true, 'edit' => true, 'delete' => true],
            'reports' => ['view' => true, 'edit' => true],
            'users' => ['view' => true, 'edit' => true, 'delete' => false],
            'employees' => ['view' => true, 'edit' => true, 'delete' => true],
            'payroll' => ['view' => true, 'edit' => true, 'delete' => true],
        ],
        2 => [
            'dashboard' => ['view' => true, 'edit' => false],
            'customers' => ['view' => true, 'edit' => true, 'delete' => false, 'cancel_voucher' => false],
            'suppliers' => ['view' => true, 'edit' => true, 'delete' => false],
            'products' => ['view' => true, 'edit' => true, 'delete' => false],
            'sales' => ['view' => true, 'edit' => true, 'delete' => false, 'cancel_voucher' => false],
            'purchases' => ['view' => true, 'edit' => true, 'delete' => false, 'cancel_voucher' => false],
            'expenses' => ['view' => true, 'edit' => true, 'delete' => false],
            'reports' => ['view' => true, 'edit' => false],
            'users' => ['view' => false, 'edit' => false, 'delete' => false],
            'employees' => ['view' => true, 'edit' => true, 'delete' => false],
            'payroll' => ['view' => true, 'edit' => true, 'delete' => false],
        ],
        3 => [
            'dashboard' => ['view' => true, 'edit' => false],
            'customers' => ['view' => true, 'edit' => false, 'delete' => false, 'cancel_voucher' => false],
            'suppliers' => ['view' => true, 'edit' => false, 'delete' => false],
            'products' => ['view' => true, 'edit' => false, 'delete' => false],
            'sales' => ['view' => true, 'edit' => false, 'delete' => false, 'cancel_voucher' => false],
            'purchases' => ['view' => true, 'edit' => false, 'delete' => false, 'cancel_voucher' => false],
            'expenses' => ['view' => true, 'edit' => false, 'delete' => false],
            'reports' => ['view' => true, 'edit' => false],
            'users' => ['view' => false, 'edit' => false, 'delete' => false],
            'employees' => ['view' => true, 'edit' => false, 'delete' => false],
            'payroll' => ['view' => true, 'edit' => false, 'delete' => false],
        ],
        4 => [
            'dashboard' => ['view' => true, 'edit' => false],
            'customers' => ['view' => true, 'edit' => false, 'delete' => false, 'cancel_voucher' => false],
            'suppliers' => ['view' => true, 'edit' => false, 'delete' => false],
            'products' => ['view' => true, 'edit' => false, 'delete' => false],
            'sales' => ['view' => true, 'edit' => false, 'delete' => false, 'cancel_voucher' => false],
            'purchases' => ['view' => true, 'edit' => false, 'delete' => false, 'cancel_voucher' => false],
            'expenses' => ['view' => true, 'edit' => false, 'delete' => false],
            'reports' => ['view' => true, 'edit' => true],
            'users' => ['view' => false, 'edit' => false, 'delete' => false],
            'employees' => ['view' => true, 'edit' => false, 'delete' => false],
            'payroll' => ['view' => true, 'edit' => false, 'delete' => false],
        ],
        5 => [
            'dashboard' => ['view' => true, 'edit' => false],
            'customers' => ['view' => true, 'edit' => true, 'delete' => false, 'cancel_voucher' => false],
            'suppliers' => ['view' => true, 'edit' => true, 'delete' => false],
            'products' => ['view' => true, 'edit' => true, 'delete' => false],
            'sales' => ['view' => true, 'edit' => true, 'delete' => false, 'cancel_voucher' => false],
            'purchases' => ['view' => true, 'edit' => true, 'delete' => false, 'cancel_voucher' => false],
            'expenses' => ['view' => true, 'edit' => true, 'delete' => false],
            'reports' => ['view' => true, 'edit' => false],
            'users' => ['view' => false, 'edit' => false, 'delete' => false],
            'employees' => ['view' => true, 'edit' => true, 'delete' => false],
            'payroll' => ['view' => true, 'edit' => true, 'delete' => false],
        ],
    ];
}

function getPermissionsForRole(int $roleId): array
{
    $defaults = getRoleDefaults();
    return $defaults[$roleId] ?? $defaults[3];
}

function hydrateUserSessionContext(): void
{
    if (!isset($_SESSION['user_id'])) {
        return;
    }

    $conn = getDbConnection();
    if (!$conn) {
        return;
    }

    $userId = (int) $_SESSION['user_id'];
    $stmt = $conn->prepare('SELECT u.id, u.full_name, u.role_id, u.department, u.permissions, r.role_name FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row) {
        return;
    }

    $_SESSION['user_name'] = $row['full_name'] ?? ($_SESSION['user_name'] ?? 'User');
    $_SESSION['role_id'] = (int) ($row['role_id'] ?? ($_SESSION['role_id'] ?? 0));
    $_SESSION['role_name'] = $row['role_name'] ?? ($_SESSION['role_name'] ?? 'User');
    $_SESSION['department'] = $row['department'] ?? ($_SESSION['department'] ?? 'General');

    $permissions = json_decode((string) ($row['permissions'] ?? '{}'), true);
    if (is_array($permissions) && !empty($permissions)) {
        $_SESSION['permissions'] = $permissions;
    }
}

function getUserPermissionArray(?int $userId = null): array
{
    hydrateUserSessionContext();

    $roleId = (int) ($_SESSION['role_id'] ?? 0);
    if ($userId === null && isset($_SESSION['user_id'])) {
        $userId = (int) $_SESSION['user_id'];
    }

    if ($userId !== null) {
        $conn = getDbConnection();
        if ($conn) {
            $stmt = $conn->prepare('SELECT role_id, department, permissions FROM users WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if ($row) {
                $roleId = (int) ($row['role_id'] ?? $roleId);
                $permissions = json_decode((string) ($row['permissions'] ?? '{}'), true);
                if (is_array($permissions) && !empty($permissions)) {
                    $base = getPermissionsForRole($roleId);
                    foreach ($permissions as $module => $rights) {
                        if (is_array($rights) && isset($base[$module])) {
                            foreach ($rights as $action => $value) {
                                $base[$module][$action] = (bool) $value;
                            }
                        }
                    }
                    return $base;
                }
            }
        }
    }

    return getPermissionsForRole($roleId);
}

function getAccessSummaryForCurrentUser(): array
{
    $roleId = (int) ($_SESSION['role_id'] ?? 0);
    $roleName = $_SESSION['role_name'] ?? 'Unknown';
    $dept = $_SESSION['department'] ?? 'General';
    $perms = getUserPermissionArray();

    $summary = [];
    foreach ($perms as $module => $rights) {
        $summary[$module] = [
            'label' => ucfirst($module),
            'department' => $dept,
            'view' => (bool) ($rights['view'] ?? false),
            'edit' => (bool) ($rights['edit'] ?? false),
            'delete' => (bool) ($rights['delete'] ?? false),
            'cancel_voucher' => (bool) ($rights['cancel_voucher'] ?? false),
        ];
    }

    return [
        'role_id' => $roleId,
        'role_name' => $roleName,
        'department' => $dept,
        'modules' => $summary,
    ];
}

function canAccessModule(string $module): bool
{
    $perms = getUserPermissionArray();
    return !empty($perms[$module]['view'] ?? false);
}

function canDo(string $module, string $action): bool
{
    $perms = getUserPermissionArray();
    return !empty($perms[$module][$action] ?? false);
}

function requirePermission(string $module, string $action): void
{
    if (!canDo($module, $action)) {
        header('Location: dashboard.php');
        exit;
    }
}

function flashMessage(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlashMessage(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function requireLogin(): void
{
    if (!isset($_SESSION['user_id'])) {
        header('Location: index.php');
        exit;
    }

    hydrateUserSessionContext();
}

function requireAdmin(): void
{
    if (!isset($_SESSION['role_id']) || (int) $_SESSION['role_id'] !== 1) {
        header('Location: dashboard.php');
        exit;
    }
}
