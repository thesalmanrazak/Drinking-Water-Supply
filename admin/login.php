
<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (
    is_logged_in() &&
    ($_SESSION['user_role'] ?? '') === 'master_admin'
) {
    redirect('/admin/index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE phone = ?
          AND role = 'master_admin'
        LIMIT 1
    ");

    $stmt->execute([$phone]);

    $user = $stmt->fetch();

    if (
        $user &&
        $user['status'] === 'active' &&
        password_verify($password, $user['password'])
    ) {

        session_regenerate_id(true);

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_role'] = 'master_admin';
        $_SESSION['supplier_id'] = null;

        redirect('/admin/index.php');

    } else {

        $error = 'Invalid administrator credentials.';

    }

}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Master Admin Login</title>

<style>
body {
    background: #172c46;
    font-family: Arial, sans-serif;
    padding: 20px;
}

.card {
    background: white;
    max-width: 400px;
    margin: 70px auto;
    padding: 30px;
    border-radius: 15px;
}

input {
    width: 100%;
    box-sizing: border-box;
    padding: 13px;
    margin: 10px 0 18px;
    border: 1px solid #ddd;
    border-radius: 7px;
}

button {
    background: #1676b8;
    color: white;
    padding: 13px;
    border: 0;
    width: 100%;
    border-radius: 7px;
}

.error {
    color: #b22;
    background: #fff0f0;
    padding: 10px;
}
</style>
</head>

<body>

<div class="card">

    <h2>Master Admin</h2>

    <p>System Administration</p>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e(csrf_token()) ?>">

        <label>Mobile Number</label>
        <input name="phone" required>

        <label>Password</label>
        <input name="password" type="password" required>

        <button type="submit">Login</button>

    </form>

</div>

</body>
</html>
