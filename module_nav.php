<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$moduleLinks = [
    'dashboard.php' => ['module' => 'dashboard', 'label' => 'Dashboard', 'group' => 'Main'],
    'users.php' => ['module' => 'users', 'label' => 'Users', 'group' => 'Main'],
    'customers.php' => ['module' => 'customers', 'label' => 'Customers', 'group' => 'Sales'],
    'customer_ledger.php' => ['module' => 'customers', 'label' => 'Customer Ledger', 'group' => 'Sales'],
    'sales_orders.php' => ['module' => 'customers', 'label' => 'Sales Orders', 'group' => 'Sales'],
    'sales.php' => ['module' => 'sales', 'label' => 'Sales', 'group' => 'Sales'],
    'suppliers.php' => ['module' => 'suppliers', 'label' => 'Suppliers', 'group' => 'Procurement'],
    'supplier_ledger.php' => ['module' => 'suppliers', 'label' => 'Supplier Ledger', 'group' => 'Procurement'],
    'quote_requests.php' => ['module' => 'suppliers', 'label' => 'Supplier Quote Requests', 'group' => 'Procurement'],
    'purchase_orders.php' => ['module' => 'suppliers', 'label' => 'Purchase Orders', 'group' => 'Procurement'],
    'po_approvals.php' => ['module' => 'suppliers', 'label' => 'PO Approvals', 'group' => 'Procurement'],
    'goods_receipts.php' => ['module' => 'products', 'label' => 'Goods Receipts (GRN)', 'group' => 'Inventory'],
    'inventory_stock.php' => ['module' => 'products', 'label' => 'Stock by Category', 'group' => 'Inventory'],
    'purchases.php' => ['module' => 'purchases', 'label' => 'Purchases', 'group' => 'Purchase'],
    'expenses.php' => ['module' => 'expenses', 'label' => 'Expenses', 'group' => 'Accounts'],
    'journal_entries.php' => ['module' => 'expenses', 'label' => 'Journal Entries', 'group' => 'Accounts'],
    'chart_of_accounts.php' => ['module' => 'reports', 'label' => 'Chart of Accounts', 'group' => 'Accounts'],
    'bank_ledger.php' => ['module' => 'expenses', 'label' => 'Bank Ledger', 'group' => 'Accounts'],
    'gst_report.php' => ['module' => 'reports', 'label' => 'GST / VAT Report', 'group' => 'Accounts'],
    'products.php' => ['module' => 'products', 'label' => 'Products', 'group' => 'Inventory'],
    'reports.php' => ['module' => 'reports', 'label' => 'Reports', 'group' => 'Accounts'],
    'employees.php' => ['module' => 'employees', 'label' => 'Employees', 'group' => 'HR'],
    'payroll.php' => ['module' => 'payroll', 'label' => 'Payroll', 'group' => 'HR'],
    'master_data.php' => ['module' => 'users', 'label' => 'Master Data', 'group' => 'HR'],
    'accounting.php' => ['module' => 'users', 'label' => 'Accounting', 'group' => 'Accounts'],
    'administration.php' => ['module' => 'users', 'label' => 'Administration', 'group' => 'HR'],
];

$navGroups = [
    'Main' => [],
    'Procurement' => [],
    'Sales' => [],
    'Purchase' => [],
    'Inventory' => [],
    'HR' => [],
    'Accounts' => [],
    'Reports' => [],
];

foreach ($moduleLinks as $file => $meta) {
    $navGroups[$meta['group']][] = $file;
}
?>
<nav class="sidebar">
    <div class="brand">Marfani ERP</div>
    <div class="nav-links">
        <?php foreach ($navGroups as $groupName => $files): ?>
            <?php $hasVisibleLink = false; ?>
            <?php foreach ($files as $file): ?>
                <?php if (canAccessModule($moduleLinks[$file]['module'])): ?>
                    <?php $hasVisibleLink = true; ?>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($hasVisibleLink): ?>
                <div class="nav-section">
                    <div class="nav-section-title"><?= htmlspecialchars($groupName) ?></div>
                    <?php foreach ($files as $file): ?>
                        <?php if (canAccessModule($moduleLinks[$file]['module'])): ?>
                            <a class="nav-item <?= $currentPage === $file ? 'active' : '' ?>" href="<?= $file ?>"><?= htmlspecialchars($moduleLinks[$file]['label']) ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
        <a class="nav-item danger" href="logout.php">Logout</a>
    </div>
</nav>
<style>
    .sidebar {
        width: 220px;
        min-height: 100vh;
        background: #143d72;
        color: white;
        padding: 20px 16px;
        box-sizing: border-box;
        position: sticky;
        top: 0;
    }
    .brand {
        font-size: 24px;
        font-weight: 700;
        margin-bottom: 20px;
    }
    .nav-links {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .nav-section {
        display: flex;
        flex-direction: column;
        gap: 6px;
        padding-top: 8px;
        border-top: 1px solid rgba(255,255,255,0.12);
    }
    .nav-section:first-child {
        border-top: none;
        padding-top: 0;
    }
    .nav-section-title {
        font-size: 11px;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #b8c7db;
        font-weight: 700;
        padding: 0 8px 4px;
    }
    .nav-item {
        display: block;
        padding: 10px 12px;
        color: #eaf3ff;
        text-decoration: none;
        border-radius: 8px;
        font-weight: 600;
    }
    .nav-item.active,
    .nav-item:hover {
        background: rgba(255,255,255,0.12);
    }
    .nav-item.danger {
        margin-top: 18px;
        background: rgba(255,255,255,0.08);
    }
</style>
