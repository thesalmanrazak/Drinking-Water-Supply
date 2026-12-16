<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$viewer = current_user();
$targetId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$targetId || $targetId < 1) {
    http_response_code(404);
    exit;
}

$stmt = $pdo->prepare("SELECT id, role, profile_image FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$targetId]);
$target = $stmt->fetch();

if (!$target || empty($target['profile_image'])) {
    http_response_code(404);
    exit;
}

// Users can view their own profile image. Master Admin can view all profile images.
if (($viewer['role'] ?? '') !== 'master_admin' && (int)($viewer['id'] ?? 0) !== $targetId) {
    http_response_code(403);
    exit('Access denied.');
}

// Only serve files stored inside uploads/profiles.
$relative = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string)$target['profile_image']);
$expectedPrefix = 'uploads' . DIRECTORY_SEPARATOR . 'profiles' . DIRECTORY_SEPARATOR;
if (strpos($relative, $expectedPrefix) !== 0) {
    http_response_code(404);
    exit;
}

$base = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profiles');
$file = realpath(__DIR__ . DIRECTORY_SEPARATOR . $relative);
if (!$base || !$file || !is_file($file) || !is_readable($file)) {
    http_response_code(404);
    exit;
}

$basePrefix = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
$pathMatches = DIRECTORY_SEPARATOR === '\\'
    ? strncasecmp($file, $basePrefix, strlen($basePrefix)) === 0
    : strpos($file, $basePrefix) === 0;

if (!$pathMatches) {
    http_response_code(404);
    exit;
}

// getimagesize() detects MIME without requiring PHP's optional Fileinfo extension.
$imageInfo = @getimagesize($file);
$mime = $imageInfo['mime'] ?? '';
if (!$imageInfo || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

$safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file));
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($file));
header('Content-Disposition: inline; filename="' . $safeFilename . '"');
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');

readfile($file);
exit;
