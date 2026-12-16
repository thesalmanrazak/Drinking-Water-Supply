<?php

define('APP_NAME', 'Water Supply Management');

// Detect the project's URL path from its actual WAMP/Apache folder.
// This works whether the repository folder is /water-supply, /Drinking-Water-Supply,
// another folder name, or the web root itself.
$baseUrl = '/water-supply';
$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$projectRoot = realpath(dirname(__DIR__));

if ($documentRoot && $projectRoot) {
    $documentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
    $projectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');

    $isDocumentRoot = strcasecmp($projectRoot, $documentRoot) === 0;
    $isInsideDocumentRoot = strncasecmp(
        $projectRoot,
        $documentRoot . '/',
        strlen($documentRoot) + 1
    ) === 0;

    if ($isDocumentRoot) {
        $baseUrl = '';
    } elseif ($isInsideDocumentRoot) {
        $relativePath = trim(substr($projectRoot, strlen($documentRoot)), '/');
        $baseUrl = $relativePath === '' ? '' : '/' . $relativePath;
    }
}

define('BASE_URL', $baseUrl);
define('APP_TIMEZONE', 'Asia/Karachi');

date_default_timezone_set(APP_TIMEZONE);
