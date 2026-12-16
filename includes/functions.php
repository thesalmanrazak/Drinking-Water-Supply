<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/session.php';

function redirect($url) {
    $url = ltrim($url, '/');

    header('Location: ' . rtrim(BASE_URL, '/') . '/' . $url);
    exit;
}

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function csrf_token() {

    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );

    }

    return $_SESSION['csrf_token'];
}

function verify_csrf() {

    $token = $_POST['csrf_token'] ?? '';

    if (
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {

        http_response_code(403);
        exit('Invalid security token.');

    }
}

function is_logged_in() {

    return !empty($_SESSION['user_id']);

}

function current_user() {

    return [
        'id' => $_SESSION['user_id'] ?? null,
        'name' => $_SESSION['user_name'] ?? '',
        'role' => $_SESSION['user_role'] ?? '',
        'supplier_id' => $_SESSION['supplier_id'] ?? null
    ];

}

function require_login() {

    if (!is_logged_in()) {
        redirect('/auth/login.php');
    }

}

function require_role($role) {

    require_login();

    if (($_SESSION['user_role'] ?? '') !== $role) {

        http_response_code(403);
        exit('Access denied.');

    }

}

function app_url($path = '') {

    return BASE_URL . '/' . ltrim($path, '/');

}

function format_money($amount) {

    return 'Rs. ' . number_format((float)$amount, 2);

}
