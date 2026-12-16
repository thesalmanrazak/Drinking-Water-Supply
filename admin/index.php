<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('master_admin');

$user = current_user();

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $business = trim($_POST['business_name'] ?? '');
    $owner = trim($_POST['owner_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (
        !$business ||
        !$owner ||
        !$phone ||
        strlen($password) < 8
    ) {

        $message = 'Complete all required fields. Password must have at least 8 characters.';

    } else {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id
                FROM users
                WHERE phone = ?
            ");

            $stmt->execute([$phone]);

            if ($stmt->fetch()) {

                throw new Exception('Phone number already exists.');

            }

            $stmt = $pdo->prepare("
                INSERT INTO suppliers
                (business_name, owner_name, phone, email, status)
                VALUES (?, ?, ?, ?, 'active')
            ");

            $stmt->execute([
                $business,
                $owner,
                $phone,
                $email ?: null
            ]);

            $supplier_id = $pdo->lastInsertId();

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
                VALUES (?, ?, ?, ?, ?, 'owner', 'active')
            ");

            $stmt->execute([
                $supplier_id,
                $owner,
                $email ?: null,
                $phone,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

            $pdo->commit();

            $message = 'Supplier and Owner account created successfully.';

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $message = $e instanceof PDOException
                ? 'Unable to create supplier. Check database records and unique fields.'
                : $e->getMessage();

        }

    }

}

$suppliers = $pdo->query("
    SELECT
        s.*,
        (
            SELECT COUNT(*)
            FROM customers c
            WHERE c.supplier_id = s.id
        ) AS total_customers
    FROM suppliers s
    ORDER BY s.id DESC
")->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Master Admin Dashboard</title>

<style>
body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f0f4f8;
    color: #243746;
}

.header {
    background: #172c46;
    color: white;
    padding: 20px;
}

.container {
    max-width: 1000px;
    margin: 25px auto;
    padding: 15px;
}

.card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 20px;
}

input {
    width: 100%;
    padding: 12px;
    box-sizing: border-box;
    margin: 7px 0 15px;
    border: 1px solid #ddd;
    border-radius: 7px;
}

button {
    background: #1676b8;
    color: white;
    padding: 12px 18px;
    border: 0;
    border-radius: 7px;
    cursor: pointer;
}

table {
    width: 100%;
    border-collapse: collapse;
}

td, th {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

.message {
    padding: 12px;
    background: #eaf7ee;
    border-radius: 8px;
    margin-bottom: 15px;
}

a {
    color: white;
}
</style>
</head>

<body>

<div class="header">

    <h2>Water Supply | Master Admin</h2>

    Welcome, <?= e($user['name']) ?>

    &nbsp; | &nbsp;

    <a href="<?= app_url('admin/logout.php') ?>">
        Logout
    </a>

</div>

<div class="container">

    <?php if ($message): ?>
        <div class="message"><?= e($message) ?></div>
    <?php endif; ?>

    <div class="card">

        <h3>Create Supplier & Owner</h3>

        <form method="POST">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <label>Business Name</label>
            <input name="business_name" required>

            <label>Owner Name</label>
            <input name="owner_name" required>

            <label>Mobile Number</label>
            <input name="phone" required>

            <label>Email</label>
            <input name="email" type="email">

            <label>Owner Password</label>
            <input name="password"
                   type="password"
                   minlength="8"
                   required>

            <button type="submit">
                Create Supplier
            </button>

        </form>

    </div>

    <div class="card">

        <h3>Registered Suppliers</h3>

        <table>

            <tr>
                <th>Business</th>
                <th>Owner</th>
                <th>Phone</th>
                <th>Customers</th>
                <th>Status</th>
            </tr>

            <?php foreach ($suppliers as $supplier): ?>

                <tr>

                    <td><?= e($supplier['business_name']) ?></td>

                    <td><?= e($supplier['owner_name']) ?></td>

                    <td><?= e($supplier['phone']) ?></td>

                    <td><?= (int)$supplier['total_customers'] ?></td>

                    <td><?= e($supplier['status']) ?></td>

                </tr>

            <?php endforeach; ?>

        </table>

    </div>

</div>

</body>
</html>
