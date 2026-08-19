<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();
$currentUserRoleId = (int) ($_SESSION['role_id'] ?? 0);
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

$pendingApprovals = [];
$approvedPOs = [];
$rejectedPOs = [];

if ($conn) {
    // Get pending approvals for current user's role
    $pendingStmt = $conn->prepare('
        SELECT DISTINCT po.*, s.name as supplier_name, paw.approval_stage, paw.id as workflow_id
        FROM purchase_orders po
        LEFT JOIN suppliers s ON s.id = po.supplier_id
        LEFT JOIN po_approval_workflow paw ON paw.po_id = po.id
        WHERE po.approval_status = ? AND (paw.approver_role_id = ? OR ? = 1) AND paw.approval_status = ?
        ORDER BY po.created_at DESC
    ');
    $pendingApprovalStatus = 'pending_approval';
    $pendingWorkflowStatus = 'pending';
    $pendingStmt->bind_param('siis', $pendingApprovalStatus, $currentUserRoleId, $currentUserRoleId, $pendingWorkflowStatus);
    $pendingStmt->execute();
    $pendingApprovals = $pendingStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Get approved POs (by current user)
    $approvedStmt = $conn->prepare('
        SELECT po.*, s.name as supplier_name
        FROM purchase_orders po
        LEFT JOIN suppliers s ON s.id = po.supplier_id
        LEFT JOIN po_approval_history pah ON pah.po_id = po.id
        WHERE pah.user_id = ? AND pah.action = ? AND pah.new_status = ?
        ORDER BY pah.created_at DESC
        LIMIT 10
    ');
    $action = 'APPROVED';
    $approvedStatus = 'approved';
    $approvedStmt->bind_param('iss', $currentUserId, $action, $approvedStatus);
    $approvedStmt->execute();
    $approvedPOs = $approvedStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Get rejected POs
    $rejectedStmt = $conn->prepare('
        SELECT po.*, s.name as supplier_name
        FROM purchase_orders po
        LEFT JOIN suppliers s ON s.id = po.supplier_id
        WHERE po.approval_status = ?
        ORDER BY po.created_at DESC
        LIMIT 10
    ');
    $rejectedStatus = 'rejected';
    $rejectedStmt->bind_param('s', $rejectedStatus);
    $rejectedStmt->execute();
    $rejectedPOs = $rejectedStmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PO Approvals</title>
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
        .alert-info { background:#e7f3ff; color:#0c3e7a; border:1px solid #b8d4f1; }
        .badge { display:inline-block; padding:4px 8px; border-radius:4px; font-size:11px; font-weight:600; }
        .badge-pending_approval { background:#ffc107; color:#000; }
        .badge-approved { background:#d4edda; color:#155724; }
        .badge-rejected { background:#f8d7da; color:#721c24; }
        table { width:100%; border-collapse:collapse; margin-top:18px; }
        th, td { text-align:left; padding:10px; border-bottom:1px solid #edf2f7; }
        th { color:#587089; font-size:12px; text-transform:uppercase; }
        .link-btn { display:inline-block; background:#eaf3ff; color:#143d72; text-decoration:none; padding:7px 10px; border-radius:8px; font-size:13px; font-weight:600; }
        .pending-count { background:#ffc107; color:#000; padding:6px 12px; border-radius:20px; font-weight:600; font-size:14px; }
        .empty-state { text-align:center; padding:40px 20px; color:#999; }
        .empty-state p { margin:0; }
        .card-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; }
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <?php if ($message): ?>
                <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
            <?php endif; ?>

            <div class="panel">
                <div class="topbar">
                    <h2>PO Approvals Dashboard</h2>
                    <a href="purchase_orders.php" style="display:inline-block; background:#143d72; color:white; text-decoration:none; padding:10px 14px; border-radius:8px; font-weight:600;">All POs</a>
                </div>

                <?php if (count($pendingApprovals) > 0): ?>
                    <div style="background:#fff3cd; padding:12px; border-radius:8px; margin-bottom:20px; display:flex; align-items:center; gap:12px;">
                        <div class="pending-count"><?= count($pendingApprovals) ?></div>
                        <div>
                            <strong>Pending Approvals</strong>
                            <p style="margin:0; font-size:12px; color:#666;">Purchase orders awaiting your approval</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Pending Approvals -->
            <div class="panel">
                <div class="card-header">
                    <h2 style="margin:0;">Pending Approvals (<?= count($pendingApprovals) ?>)</h2>
                </div>

                <?php if (count($pendingApprovals) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>PO Number</th>
                                <th>Supplier</th>
                                <th>Amount</th>
                                <th>Stage</th>
                                <th>PO Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingApprovals as $po): ?>
                                <tr>
                                    <td><?= htmlspecialchars($po['po_number']) ?></td>
                                    <td><?= htmlspecialchars($po['supplier_name'] ?? '-') ?></td>
                                    <td>INR <?= number_format((float)($po['total_amount'] ?? 0), 2) ?></td>
                                    <td><span class="badge" style="background:#e3f2fd; color:#143d72;">Stage <?= htmlspecialchars($po['approval_stage'] ?? '1') ?></span></td>
                                    <td><?= htmlspecialchars($po['po_date']) ?></td>
                                    <td>
                                        <a class="link-btn" href="purchase_orders.php?edit=<?= (int)$po['id'] ?>">Review & Approve</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty-state">
                        <p>✓ No pending approvals</p>
                        <p style="font-size:12px; color:#999;">All purchase orders have been reviewed</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Approved POs (Recent) -->
            <div class="panel">
                <h2>Recently Approved (<?= count($approvedPOs) ?>)</h2>

                <?php if (count($approvedPOs) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>PO Number</th>
                                <th>Supplier</th>
                                <th>Amount</th>
                                <th>Approved Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($approvedPOs as $po): ?>
                                <tr>
                                    <td><?= htmlspecialchars($po['po_number']) ?></td>
                                    <td><?= htmlspecialchars($po['supplier_name'] ?? '-') ?></td>
                                    <td>INR <?= number_format((float)($po['total_amount'] ?? 0), 2) ?></td>
                                    <td><?= htmlspecialchars($po['approved_date'] ?? $po['created_at']) ?></td>
                                    <td>
                                        <a class="link-btn" href="goods_receipts.php?po_id=<?= (int)$po['id'] ?>">Create GRN</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty-state">
                        <p>No approved purchase orders yet</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Rejected POs -->
            <div class="panel">
                <h2>Rejected (<?= count($rejectedPOs) ?>)</h2>

                <?php if (count($rejectedPOs) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>PO Number</th>
                                <th>Supplier</th>
                                <th>Amount</th>
                                <th>Rejected Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rejectedPOs as $po): ?>
                                <tr>
                                    <td><?= htmlspecialchars($po['po_number']) ?></td>
                                    <td><?= htmlspecialchars($po['supplier_name'] ?? '-') ?></td>
                                    <td>INR <?= number_format((float)($po['total_amount'] ?? 0), 2) ?></td>
                                    <td><?= htmlspecialchars($po['created_at']) ?></td>
                                    <td>
                                        <a class="link-btn" href="purchase_orders.php?edit=<?= (int)$po['id'] ?>">View</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty-state">
                        <p>No rejected purchase orders</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
