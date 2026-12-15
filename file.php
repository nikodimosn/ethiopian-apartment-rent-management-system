<?php
/** Serves uploaded screenshots only to the owner or to the tenant who uploaded them. */
require __DIR__ . '/includes/bootstrap.php';
$u = current_user();
if (!$u) { http_response_code(403); exit; }

$name = basename(get('f'));
if (!preg_match('/^[a-z]+_\d{8}_\d{6}_[a-f0-9]{12}\.(jpg|png|webp|pdf)$/', $name)) { http_response_code(404); exit; }

if ($u['role'] !== 'admin') {
    $ok = val('SELECT COUNT(*) FROM payments WHERE screenshot = ? AND tenant_id = ?', [$name, $u['id']])
       || val('SELECT COUNT(*) FROM users WHERE id_photo = ? AND id = ?', [$name, $u['id']]);
    if (!$ok) { http_response_code(403); exit; }
}
$path = ROOT . '/uploads/' . $name;
if (!is_file($path)) { http_response_code(404); exit; }

$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
header('Content-Type: ' . $types[pathinfo($name, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
