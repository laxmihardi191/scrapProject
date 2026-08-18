<?php
require __DIR__ . '/config.php';

$message = getFlashMessage();

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        flashMessage('danger', 'Email and password are required.');
        header('Location: index.php');
        exit;
    }

    $conn = getDbConnection();
    if ($conn === null) {
        flashMessage('danger', 'Database connection failed. Please make sure MySQL is running in XAMPP.');
        header('Location: index.php');
        exit;
    }

    $stmt = $conn->prepare('SELECT u.id, u.full_name, u.password, u.role_id, u.department, r.role_name FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.email = ? AND u.status = "active" LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_name'] = $user['full_name'];
        $_SESSION['role_id'] = (int) $user['role_id'];
        $_SESSION['role_name'] = $user['role_name'] ?? 'User';
        $_SESSION['department'] = $user['department'] ?? 'General';
        header('Location: dashboard.php');
        exit;
    }

    flashMessage('danger', 'Invalid email or password.');
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Marfani ERP Login</title>
    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #f4f7fb, #dfeaff);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-box {
            width: 100%;
            max-width: 420px;
            background: white;
            border-radius: 14px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.12);
            padding: 32px;
        }
        h2 {
            margin-top: 0;
            margin-bottom: 12px;
            color: #143d72;
            text-align: center;
        }
        .sub {
            color: #666;
            text-align: center;
            margin-bottom: 20px;
        }
        .alert {
            padding: 10px 12px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-size: 14px;
        }
        .alert-danger {
            background: #fdecea;
            color: #a63b3b;
            border: 1px solid #f5b7b1;
        }
        label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
        }
        input {
            width: 100%;
            box-sizing: border-box;
            padding: 12px 13px;
            margin-bottom: 16px;
            border: 1px solid #cfd8e3;
            border-radius: 8px;
            font-size: 15px;
        }
        button {
            width: 100%;
            background: #143d72;
            color: #fff;
            border: none;
            padding: 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 600;
        }
        .demo {
            margin-top: 18px;
            font-size: 13px;
            color: #4a4a4a;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="login-box">
        <h2>Marfani ERP</h2>
        <div class="sub">Sign in to continue</div>

        <?php if ($message): ?>
            <div class="alert alert-<?= htmlspecialchars($message['type']) ?>">
                <?= htmlspecialchars($message['message']) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="index.php">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="admin@marfani.com" required>

            <label for="password">Password</label>
            <input type="password" id="password" name="password" value="Admin@123" required>

            <button type="submit">Login</button>
        </form>

        <div class="demo">
            Demo credentials: admin@marfani.com / Admin@123
        </div>
    </div>
</body>
</html>
