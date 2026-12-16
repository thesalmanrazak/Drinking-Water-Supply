<?php

require_once __DIR__ . '/functions.php';

$required_role = $required_role ?? '';

if ($required_role === '') {
    http_response_code(500);
    exit('Role configuration missing.');
}

require_role($required_role);
