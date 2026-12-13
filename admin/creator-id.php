<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireRole(['admin', 'super_admin']);

$store_id = (int)($_GET['store_id'] ?? 0);
$application = $store_id > 0
    ? db_query_one($conn, "SELECT id_document_path FROM stores WHERE store_id=?", 'i', [$store_id])
    : null;

if (!$application || !preg_match('#^creator_ids/[a-f0-9]{48}\.(jpg|png|webp|pdf)$#', $application['id_document_path'] ?? '')) {
    http_response_code(404);
    exit('ID document not found.');
}

$file_path = __DIR__ . '/../storage/private/' . $application['id_document_path'];
if (!is_file($file_path)) {
    http_response_code(404);
    exit('ID document not found.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file_path);
$allowed_mimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
if (!in_array($mime, $allowed_mimes, true)) {
    http_response_code(415);
    exit('Unsupported ID document.');
}

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="creator-id-' . $store_id . '.' . pathinfo($file_path, PATHINFO_EXTENSION) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Content-Length: ' . filesize($file_path));
readfile($file_path);
exit;
