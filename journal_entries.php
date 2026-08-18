<?php
require __DIR__ . '/config.php';
requireLogin();

$conn = getDbConnection();
$message = getFlashMessage();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$conn) {
        flashMessage('danger', 'Database connection failed.');
        header('Location: journal_entries.php');
        exit;
    }

    $entryDate = trim((string) ($_POST['entry_date'] ?? date('Y-m-d')));
    $account = trim((string) ($_POST['account'] ?? ''));
    $entryType = trim((string) ($_POST['entry_type'] ?? 'Debit'));
    $amount = (float) ($_POST['amount'] ?? 0);
    $note = trim((string) ($_POST['note'] ?? ''));

    if ($account === '' || $amount <= 0) {
        flashMessage('danger', 'Account and amount are required.');
        header('Location: journal_entries.php');
        exit;
    }

    $stmt = $conn->prepare('INSERT INTO journal_entries (entry_date, account_name, entry_type, amount, note) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('ssdds', $entryDate, $account, $entryType, $amount, $note);
    $stmt->execute();
    flashMessage('success', 'Journal entry created successfully.');
    header('Location: journal_entries.php');
    exit;
}

if ($conn) {
    $result = $conn->query('SHOW TABLES LIKE "journal_entries"');
    if ($result && $result->num_rows === 0) {
        $conn->query('CREATE TABLE journal_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            entry_date DATE NOT NULL,
            account_name VARCHAR(150) NOT NULL,
            entry_type ENUM("Debit","Credit") NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            note VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )');
    }
    $journalRows = $conn->query('SELECT * FROM journal_entries ORDER BY entry_date DESC, id DESC');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journal Entries</title>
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
        table { width:100%; border-collapse:collapse; margin-top:18px; }
        th, td { text-align:left; padding:10px; border-bottom:1px solid #edf2f7; }
        th { color:#587089; font-size:12px; text-transform:uppercase; }
        .badge { display:inline-block; padding:4px 8px; border-radius:4px; font-size:11px; font-weight:600; }
        .badge-Debit { background:#fff3cd; color:#856404; }
        .badge-Credit { background:#d4edda; color:#155724; }
    </style>
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/module_nav.php'; ?>
        <div class="content">
            <div class="panel">
                <div class="topbar">
                    <h2>Journal Entries</h2>
                    <a class="link-btn" href="journal_entries.php" style="display:inline-block; background:#eaf3ff; color:#143d72; text-decoration:none; padding:7px 10px; border-radius:8px; font-size:13px; font-weight:600;">Refresh</a>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= htmlspecialchars($message['type']) ?>"><?= htmlspecialchars($message['message']) ?></div>
                <?php endif; ?>

                <form method="POST" action="journal_entries.php">
                    <div class="form-grid">
                        <div class="field">
                            <label for="entry_date">Entry Date</label>
                            <input id="entry_date" name="entry_date" type="date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="field">
                            <label for="account">Account</label>
                            <input id="account" name="account" type="text" placeholder="Cash, Bank, Sales Revenue..." required>
                        </div>
                        <div class="field">
                            <label for="entry_type">Entry Type</label>
                            <select id="entry_type" name="entry_type">
                                <option value="Debit">Debit</option>
                                <option value="Credit">Credit</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="amount">Amount</label>
                            <input id="amount" name="amount" type="number" step="0.01" min="0.01" required>
                        </div>
                        <div class="field" style="grid-column: 1 / -1;">
                            <label for="note">Note</label>
                            <input id="note" name="note" type="text" placeholder="Narration or reference">
                        </div>
                    </div>
                    <div style="margin-top:16px;">
                        <button type="submit">Add Journal Entry</button>
                    </div>
                </form>
            </div>

            <div class="panel">
                <h2>Entry History</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Account</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($journalRows && $journalRows->num_rows > 0): ?>
                            <?php while ($row = $journalRows->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['entry_date']) ?></td>
                                    <td><?= htmlspecialchars($row['account_name']) ?></td>
                                    <td><span class="badge badge-<?= htmlspecialchars($row['entry_type']) ?>"><?= htmlspecialchars($row['entry_type']) ?></span></td>
                                    <td>INR <?= number_format((float)($row['amount'] ?? 0), 2) ?></td>
                                    <td><?= htmlspecialchars($row['note'] ?? '-') ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="5">No journal entries found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
