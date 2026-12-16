<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/images/files.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/diagnostics/diagnostics.php';

diagnostics_start('/image.php');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

$key = $_GET['key'] ?? null;
$size = $_GET['size'] ?? null;
if (!is_image_key($key) || !in_array($size, array_map('strval', IMAGE_SIZES), true)) {
    http_response_code(404);
    exit;
}

$file = IMAGE_DIRECTORY . "/$key/$size.jpg";
try {
    $active = diagnostics_query(localmarket_db(), "SELECT 1 FROM images i
        JOIN listings l ON l.id = i.listing_id
        WHERE i.relative_key = ? AND l.status = 'active'", [$key])->fetchColumn();
} catch (Throwable $error) {
    error_log('Image lookup failed');
    http_response_code(500);
    exit;
}
if (!$active || realpath($file) !== $file || !is_file($file)) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/jpeg');
readfile($file);
