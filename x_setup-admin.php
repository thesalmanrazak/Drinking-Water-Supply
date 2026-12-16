<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'master_admin'
");

$admin_exists = (int)$stmt->fetchColumn() > 0;

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$admin_exists) {

    verify_csrf();

    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$name || !$phone || strlen($password) < 12) {

        $error = 'Complete all required fields. Password must have at least 12 characters.';

    } else {

        try {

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
                VALUES (
                    NULL, ?, ?, ?, ?,
                    'master_admin',
                    'active'
                )
            ");

            $stmt->execute([
                $name,
                $email ?: null,
                $phone,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

            $success = 'Master Admin created. Delete setup-admin.php now.';

            $admin_exists = true;

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $error = 'Unable to create administrator. Check phone and email uniqueness.';

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Initial Admin Setup</title>

<style>
body {
    background: #eef3f8;
    font-family: Arial, sans-serif;
    padding: 20px;
}

.card {
    max-width: 430px;
    margin: 40px auto;
    background: white;
    padding: 30px;
    border-radius: 15px;
}

input {
    width: 100%;
    box-sizing: border-box;
    padding: 12px;
    margin: 8px 0 15px;
    border: 1px solid #ddd;
    border-radius: 7px;
}

button {
    background: #153653;
    color: white;
    padding: 13px;
    width: 100%;
    border: 0;
    border-radius: 7px;
    cursor: pointer;
}

.error, .success {
    padding: 12px;
    border-radius: 7px;
}

.error { background: #ffecec; color: #a22; }
.success { background: #eaf7ee; color: #267342; }
</style>
</head>

<body>

<div class="card">

    <h2>Master Admin Setup</h2>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($admin_exists && !$success): ?>

        <p>A Master Admin account already exists. Setup is disabled.</p>

    <?php elseif (!$admin_exists): ?>

        <form method="POST">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <label>Administrator Name</label>
            <input name="name" required>

            <label>Mobile Number</label>
            <input name="phone" required>

            <label>Email</label>
            <input name="email" type="email">

            <label>Password (12 characters minimum)</label>
            <input name="password" type="password"
                   minlength="12" required>

            <button type="submit">
                Create Master Admin
            </button>

        </form>

    <?php endif; ?>

</div>

</body>
</html>
