<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireRole(['admin','super_admin']);
$user_id = (int)($_GET['user_id'] ?? 0);
$account = $user_id ? db_query_one($conn, "SELECT registration_id_path FROM user_accounts WHERE user_id=?", 'i', [$user_id]) : null;
if (!$account || !preg_match('#^creator_ids/[a-f0-9]{48}\.(jpg|png|webp|pdf)$#', $account['registration_id_path'] ?? '')) { http_response_code(404); exit('ID document not found.'); }
$path = __DIR__ . '/../storage/private/' . $account['registration_id_path'];
if (!is_file($path)) { http_response_code(404); exit('ID document not found.'); }
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
if (!in_array($mime, ['image/jpeg','image/png','image/webp','application/pdf'], true)) { http_response_code(415); exit('Unsupported document.'); }
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="account-id-' . $user_id . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Content-Length: ' . filesize($path));
readfile($path);
