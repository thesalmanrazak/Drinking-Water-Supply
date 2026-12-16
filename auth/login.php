<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    redirect('/');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $selected_role = $_POST['role'] ?? '';

    $allowed_roles = ['customer', 'owner', 'rider'];

    if (
        !in_array($selected_role, $allowed_roles, true) ||
        $phone === '' ||
        $password === ''
    ) {

        $error = 'Please enter valid login details.';

    } else {

        $stmt = $pdo->prepare("
            SELECT *
            FROM users
            WHERE phone = ?
            LIMIT 1
        ");

        $stmt->execute([$phone]);

        $user = $stmt->fetch();

        if (
            !$user ||
            !password_verify($password, $user['password'])
        ) {

            $error = 'Incorrect phone number or password.';

        } elseif ($user['role'] === 'master_admin') {

            $error = 'Please use the Master Admin login.';

        } elseif ($user['role'] !== $selected_role) {

            $error = 'Selected account type does not match your account.';

        } elseif ($user['status'] !== 'active') {

            $error = $user['status'] === 'pending'
                ? 'Your account is awaiting supplier approval.'
                : 'Your account is not active. Please contact the supplier.';

        } else {

            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['supplier_id'] = $user['supplier_id'];

            $stmt = $pdo->prepare("
                UPDATE users
                SET last_login = NOW()
                WHERE id = ?
            ");

            $stmt->execute([$user['id']]);

            redirect('/');

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Login | Water Supply</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #eef4f8;
    font-family: Arial, sans-serif;
    padding: 20px;
}

.login-card {
    background: white;
    width: 100%;
    max-width: 400px;
    padding: 32px;
    border-radius: 18px;
    box-shadow: 0 10px 40px rgba(0,0,0,.07);
}

.logo {
    text-align: center;
    font-size: 35px;
    color: #1676b8;
}

h2 {
    text-align: center;
    color: #153653;
    margin-bottom: 5px;
}

.subtitle {
    text-align: center;
    color: #81909d;
    margin-bottom: 28px;
    font-size: 13px;
}

label {
    display: block;
    margin: 16px 0 7px;
    font-size: 13px;
    font-weight: bold;
    color: #34495e;
}

input, select {
    width: 100%;
    padding: 13px;
    border: 1px solid #dce4eb;
    border-radius: 9px;
    font-size: 14px;
    background: white;
}

button {
    width: 100%;
    padding: 14px;
    border: 0;
    border-radius: 9px;
    background: #1676b8;
    color: white;
    font-weight: bold;
    margin-top: 22px;
    cursor: pointer;
}

.error {
    background: #fff0f0;
    color: #c0392b;
    padding: 12px;
    border-radius: 8px;
    font-size: 13px;
}

.links {
    text-align: center;
    margin-top: 20px;
    font-size: 13px;
}

.links a {
    color: #1676b8;
    text-decoration: none;
}
</style>
</head>

<body>

<div class="login-card">

    <div class="logo">💧</div>

    <h2>Water Supply</h2>

    <div class="subtitle">
        Your drinking water delivery partner
    </div>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e(csrf_token()) ?>">

        <label>Login As</label>

        <select name="role" required>

            <option value="customer" selected>
                Customer
            </option>

            <option value="owner">
                Owner
            </option>

            <option value="rider">
                Rider
            </option>

        </select>

        <label>Mobile Number</label>

        <input type="tel"
               name="phone"
               placeholder="Enter mobile number"
               required>

        <label>Password</label>

        <input type="password"
               name="password"
               placeholder="Enter password"
               required>

        <button type="submit">
            Login
        </button>

    </form>

    <div class="links">
        New customer?
        <a href="<?= app_url('auth/register.php') ?>">
            Register here
        </a>
        <br><br>
        <a href="<?= app_url('admin/login.php') ?>">
            Master Admin
        </a>
    </div>

</div>

</body>
</html>
