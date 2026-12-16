<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$viewer = current_user();
$targetId = (int)($_GET['id'] ?? 0);
if ($targetId <= 0) {
    http_response_code(404);
    exit;
}
$stmt = $pdo->prepare("SELECT id, role, supplier_id, profile_image FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$targetId]);
$target = $stmt->fetch();
if (!$target || empty($target['profile_image'])) {
    http_response_code(404);
    exit;
}

// Ordinary users may only retrieve their own profile image.
// Master Admin is the only role allowed to inspect other users' images.
if (($viewer['role'] ?? '') !== 'master_admin' && (int)$viewer['id'] !== $targetId) {
    http_response_code(403);
    exit('Access denied.');
}
$relative = (string)$target['profile_image'];
$base = realpath(__DIR__ . '/uploads/profiles');
$file = realpath(__DIR__ . '/' . $relative);
if (!$base || !$file || strpos($file, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
    http_response_code(404);
    exit;
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');
readfile($file);
exit;
