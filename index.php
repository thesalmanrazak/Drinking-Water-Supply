<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

if (!is_logged_in()) {
    redirect('/auth/login.php');
}

$role = $_SESSION['user_role'] ?? '';

switch ($role) {

    case 'customer':
        redirect('/app/customer/dashboard.php');
        break;

    case 'owner':
        redirect('/app/owner/dashboard.php');
        break;

    case 'rider':
        redirect('/app/rider/dashboard.php');
        break;

    case 'master_admin':
        redirect('/admin/index.php');
        break;

    default:
        redirect('/auth/login.php');
}
