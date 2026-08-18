<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$expense = null;

if ($conn && $editId > 0) {
    $stmt = $conn->prepare('SELECT * FROM expenses WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $expense = $stmt->get_result()->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: expenses.php');
        exit;
    }

    $expenseId = isset($_POST['expense_id']) ? (int) $_POST['expense_id'] : 0;
    $category = trim((string) ($_POST['category'] ?? ''));
    $amount = (float) ($_POST['amount'] ?? 0);
    $expenseDate = trim((string) ($_POST['expense_date'] ?? date('Y-m-d')));
    $note = trim((string) ($_POST['note'] ?? ''));

    if ($category === '') {
        flashMessage('danger', 'Expense category is required.');
        header('Location: expenses.php' . ($expenseId ? '?edit=' . $expenseId : ''));
        exit;
    }

    if ($expenseId > 0) {
        $stmt = $conn->prepare('UPDATE expenses SET category = ?, amount = ?, expense_date = ?, note = ? WHERE id = ?');
        $stmt->bind_param('sdsi', $category, $amount, $expenseDate, $note, $expenseId);
        $stmt->execute();
        flashMessage('success', 'Expense updated successfully.');
    } else {
        $stmt = $conn->prepare('INSERT INTO expenses (category, amount, expense_date, note) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('sds', $category, $amount, $expenseDate, $note);
        $stmt->execute();
        flashMessage('success', 'Expense created successfully.');
    }

    header('Location: expenses.php');
    exit;
}

$rows = $conn ? $conn->query('SELECT * FROM expenses ORDER BY id DESC') : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Expenses</title>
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
        input, button { font:inherit; }
        input { padding:10px 12px; border:1px solid #cdd7e5; border-radius:8px; }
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
                    <h2>Expenses</h2>
                    <a class="button-link" href="expenses.php">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="expenses.php">
                    <?php if ($expense): ?>
                        <input type="hidden" name="expense_id" value="<?= (int)$expense['id'] ?>">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="field">
                            <label for="category">Category</label>
                            <input id="category" name="category" type="text" value="<?= htmlspecialchars($expense['category'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="amount">Amount</label>
                            <input id="amount" name="amount" type="number" step="0.01" value="<?= htmlspecialchars((string)($expense['amount'] ?? '0')) ?>">
                        </div>
                        <div class="field">
                            <label for="expense_date">Expense Date</label>
                            <input id="expense_date" name="expense_date" type="date" value="<?= htmlspecialchars($expense['expense_date'] ?? date('Y-m-d')) ?>">
                        </div>
                        <div class="field" style="grid-column: 1 / -1;">
                            <label for="note">Note</label>
                            <input id="note" name="note" type="text" value="<?= htmlspecialchars($expense['note'] ?? '') ?>">
                        </div>
                    </div>
                    <div style="margin-top:16px;">
                        <button type="submit"><?= $expense ? 'Update Expense' : 'Add Expense' ?></button>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Expense List</h2>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Category</th>
                            <th>Amount</th>
                            <th>Date</th>
                            <th>Note</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows && $rows->num_rows > 0): ?>
                            <?php while ($row = $rows->fetch_assoc()): ?>
                                <tr>
                                    <td><?= (int)$row['id'] ?></td>
                                    <td><?= htmlspecialchars($row['category']) ?></td>
                                    <td>INR <?= number_format((float)$row['amount'], 2) ?></td>
                                    <td><?= htmlspecialchars($row['expense_date']) ?></td>
                                    <td><?= htmlspecialchars($row['note'] ?? '-') ?></td>
                                    <td><a class="link-btn" href="expenses.php?edit=<?= (int)$row['id'] ?>">Edit</a></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="6">No expense records found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
