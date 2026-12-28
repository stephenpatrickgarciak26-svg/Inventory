<?php
session_start();

require_once __DIR__ . '/db.php';

$loginError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $statement = $pdo->prepare('SELECT Username, Password, User_Type FROM user WHERE Username = :username LIMIT 1');
    $statement->execute(['username' => $username]);
    $user = $statement->fetch();

    if ($user && password_verify($password, (string) $user['Password'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'username' => $user['Username'],
            'user_type' => $user['User_Type'],
        ];
        header('Location: dashboard.php');
        exit;
    }

    $loginError = 'Invalid username or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Login</title>
    <style>
        :root {
            --dark-blue: #18324a;
            --gold: #c9a86a;
            --text: #26384a;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: #f4f6f8;
            color: var(--text);
            font-family: Arial, Helvetica, sans-serif;
        }

        .login-card {
            width: min(390px, calc(100% - 32px));
            padding: 36px;
            border-radius: 14px;
            background: #ffffff;
            box-shadow: 0 18px 48px rgba(24, 50, 74, 0.16);
        }

        .login-card h1 {
            margin: 0 0 8px;
            color: var(--dark-blue);
            font-size: 30px;
        }

        .login-card p {
            margin: 0 0 28px;
            color: #687887;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-weight: bold;
        }

        input {
            width: 100%;
            margin-bottom: 18px;
            padding: 12px 14px;
            border: 1px solid #d8e0e7;
            border-radius: 8px;
            font: inherit;
        }

        input:focus {
            border-color: var(--dark-blue);
            outline: 3px solid rgba(24, 50, 74, 0.12);
        }

        button {
            width: 100%;
            padding: 13px 18px;
            border: 0;
            border-radius: 8px;
            background: var(--gold);
            color: var(--dark-blue);
            font: inherit;
            font-weight: bold;
            cursor: pointer;
        }

        .login-error {
            margin-bottom: 18px;
            padding: 10px 12px;
            border-radius: 8px;
            background: #fff1f2;
            color: #842029;
        }
    </style>
</head>
<body>
    <main class="login-card">
        <h1>Inventory Login</h1>
        <p>Sign in to continue.</p>

        <?php if ($loginError !== ''): ?>
            <div class="login-error"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form action="login.php" method="post">
            <label for="username">Username</label>
            <input id="username" name="username" type="text" autocomplete="username" required>

            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>

            <button type="submit">Login</button>
        </form>
    </main>
</body>
</html>
