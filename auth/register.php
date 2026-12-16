<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (
        $name === '' ||
        $phone === '' ||
        $password === ''
    ) {

        $error = 'Please complete all required fields.';

    } elseif (strlen($password) < 8) {

        $error = 'Password must contain at least 8 characters.';

    } elseif ($password !== $confirm) {

        $error = 'Passwords do not match.';

    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Please enter a valid email address.';

    } else {

        $stmt = $pdo->query("
            SELECT id
            FROM suppliers
            WHERE status = 'active'
            ORDER BY id ASC
            LIMIT 1
        ");

        $supplier = $stmt->fetch();

        if (!$supplier) {

            $error = 'Registration is currently unavailable. Please contact the supplier.';

        } else {

            $stmt = $pdo->prepare("
                SELECT id
                FROM users
                WHERE phone = ?
                   OR (? <> '' AND email = ?)
                LIMIT 1
            ");

            $stmt->execute([
                $phone,
                $email,
                $email
            ]);

            if ($stmt->fetch()) {

                $error = 'This mobile number or email is already registered.';

            } else {

                try {

                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare("
                        INSERT INTO users
                        (
                            supplier_id,
                            name,
                            email,
                            phone,
                            password,
                            role,
                            status
                        )
                        VALUES (?, ?, ?, ?, ?, 'customer', 'pending')
                    ");

                    $stmt->execute([
                        $supplier['id'],
                        $name,
                        $email ?: null,
                        $phone,
                        password_hash($password, PASSWORD_DEFAULT)
                    ]);

                    $user_id = $pdo->lastInsertId();

                    $customer_code = 'CUS-' . str_pad(
                        $user_id,
                        5,
                        '0',
                        STR_PAD_LEFT
                    );

                    $stmt = $pdo->prepare("
                        INSERT INTO customers
                        (
                            supplier_id,
                            user_id,
                            customer_code
                        )
                        VALUES (?, ?, ?)
                    ");

                    $stmt->execute([
                        $supplier['id'],
                        $user_id,
                        $customer_code
                    ]);

                    $pdo->commit();

                    $success = 'Registration successful. Your account is awaiting supplier approval.';

                } catch (Exception $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log($e->getMessage());

                    $error = 'Registration failed. Please try again.';

                }

            }

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Customer Registration</title>

<style>
body {
    background: #eef4f8;
    font-family: Arial, sans-serif;
    padding: 20px;
}

.card {
    max-width: 440px;
    margin: 40px auto;
    padding: 30px;
    background: white;
    border-radius: 16px;
    box-shadow: 0 8px 30px #00000010;
}

h2 {
    color: #153653;
}

label {
    display: block;
    margin: 15px 0 6px;
    font-size: 13px;
    font-weight: bold;
}

input {
    width: 100%;
    padding: 13px;
    box-sizing: border-box;
    border: 1px solid #ddd;
    border-radius: 8px;
}

button {
    width: 100%;
    margin-top: 20px;
    padding: 14px;
    border: 0;
    border-radius: 8px;
    background: #1676b8;
    color: white;
    cursor: pointer;
}

.error, .success {
    padding: 12px;
    border-radius: 8px;
    font-size: 13px;
}

.error {
    background: #fff0f0;
    color: #b52e2e;
}

.success {
    background: #eaf7ee;
    color: #267342;
}
</style>
</head>

<body>

<div class="card">

    <h2>Create Customer Account</h2>

    <p>Register to order drinking water.</p>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if (!$success): ?>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e(csrf_token()) ?>">

        <label>Full Name</label>
        <input name="name" required>

        <label>Mobile Number</label>
        <input name="phone" type="tel" required>

        <label>Email (Optional)</label>
        <input name="email" type="email">

        <label>Password</label>
        <input name="password" type="password" required minlength="8">

        <label>Confirm Password</label>
        <input name="confirm_password" type="password" required minlength="8">

        <button type="submit">Register</button>

    </form>

    <?php endif; ?>

    <p>
        <a href="<?= app_url('auth/login.php') ?>">Back to Login</a>
    </p>

</div>

</body>
</html>
