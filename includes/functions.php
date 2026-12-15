<?php
/* ---------- output & routing ---------- */
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function url(string $path = ''): string { global $CONFIG; return $CONFIG['base_url'] . '/' . ltrim($path, '/'); }
function redirect(string $path): never { header('Location: ' . url($path)); exit; }
function money($n): string { global $CONFIG; return number_format((float)$n, 2) . ' ' . $CONFIG['currency']; }
function money_short($n): string { return number_format((float)$n, 0); }
function greg_label(?string $d): string { return $d ? date('M j, Y', strtotime($d)) : ''; }
function post(string $k, $default = '') { return isset($_POST[$k]) ? (is_string($_POST[$k]) ? trim($_POST[$k]) : $_POST[$k]) : $default; }
function get(string $k, $default = '') { return isset($_GET[$k]) ? trim((string)$_GET[$k]) : $default; }

/* ---------- database shortcuts ---------- */
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []) { return q($sql, $p)->fetch(); }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }

function setting(string $k, $default = '') {
    static $cache = null;
    if ($cache === null) { $cache = []; foreach (all('SELECT k, v FROM settings') as $r) $cache[$r['k']] = $r['v']; }
    return $cache[$k] ?? $default;
}
function set_setting(string $k, string $v): void {
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

/* ---------- security ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">'; }
function check_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals(csrf_token(), (string)($_POST['_csrf'] ?? ''))) {
        http_response_code(419); exit('Session expired. Please go back and try again.');
    }
}
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

/* ---------- auth ---------- */
function current_user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = one('SELECT * FROM users WHERE id = ? AND is_active = 1', [$_SESSION['uid']]) ?: null;
        }
    }
    return $u;
}
function require_login(?string $role = null): array {
    $u = current_user();
    if (!$u) redirect('login.php');
    if ($role && $u['role'] !== $role) redirect($u['role'] === 'admin' ? 'admin/' : 'tenant/');
    if ($u['must_change_password'] && basename($_SERVER['SCRIPT_NAME']) !== 'profile.php') {
        flash('info', 'Please set a new password to continue.');
        redirect('profile.php');
    }
    check_csrf();
    daily_tasks();
    return $u;
}
function normalize_phone(string $p): string {
    $p = preg_replace('/\D+/', '', $p);
    if (str_starts_with($p, '251')) $p = '0' . substr($p, 3);
    elseif (strlen($p) === 9) $p = '0' . $p;
    return $p;
}
function random_password(int $len = 8): string {
    $chars = 'abcdefghjkmnpqrstuvwxyz23456789';
    $s = ''; for ($i = 0; $i < $len; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
    return $s;
}
function normalize_ref(string $r): string { return strtoupper(preg_replace('/\s+/', '', $r)); }

/* ---------- notifications & SMS ---------- */
function notify(int $user_id, string $title, string $body = '', string $link = '', ?string $ref_key = null, bool $sms = false): bool {
    try {
        q('INSERT INTO notifications (user_id, title, body, link, ref_key) VALUES (?,?,?,?,?)', [$user_id, $title, $body, $link, $ref_key]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') return false; // already sent (duplicate ref_key)
        throw $e;
    }
    if ($sms) {
        $phone = val('SELECT phone FROM users WHERE id = ?', [$user_id]);
        if ($phone) send_sms($phone, $title . ($body ? ' - ' . $body : ''));
    }
    return true;
}
function notify_admins(string $title, string $body = '', string $link = ''): void {
    foreach (all("SELECT id FROM users WHERE role = 'admin' AND is_active = 1") as $a) notify((int)$a['id'], $title, $body, $link);
}
function send_sms(string $phone, string $message): bool {
    global $CONFIG;
    $s = $CONFIG['sms'];
    $message = setting('business_name', 'Esru') . ': ' . $message;
    if (empty($s['enabled']) || empty($s['url'])) {
        $safe = preg_replace('/(password(?: is)?:?\s*)\S+/i', '$1********', $message); // never store passwords in the log
        @file_put_contents(ROOT . '/uploads/sms.log', date('c') . " TO $phone: $safe\n", FILE_APPEND);
        return false;
    }
    $payload = [$s['to_field'] => $phone, $s['msg_field'] => $message];
    if (!empty($s['sender'])) $payload['sender'] = $s['sender'];
    $ch = curl_init($s['url']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $s['token']],
    ]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return $res !== false && $code < 300;
}
function unread_count(int $uid): int { return (int)val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid]); }

/* ---------- uploads ---------- */
/** Saves an uploaded image/PDF to /uploads and returns the stored file name, or throws. */
function save_upload(string $field, string $prefix): string {
    global $CONFIG;
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Please choose a file.');
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed. Try a smaller image.');
    if ($f['size'] > $CONFIG['max_upload']) throw new RuntimeException('File is too large (max ' . round($CONFIG['max_upload'] / 1048576) . ' MB).');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$mime] ?? null;
    if (!$ext) throw new RuntimeException('Only JPG, PNG, WEBP or PDF files are allowed.');
    $name = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], ROOT . '/uploads/' . $name)) throw new RuntimeException('Could not save the file.');
    return $name;
}

/* ---------- UI helpers ---------- */
function badge(string $status): string {
    $map = [
        'paid' => ['Paid', 'green'], 'approved' => ['Approved', 'green'], 'active' => ['Active', 'green'],
        'partial' => ['Partly paid', 'amber'], 'pending' => ['Waiting approval', 'blue'],
        'unpaid' => ['Unpaid', 'gray'], 'due' => ['Due', 'amber'], 'upcoming' => ['Upcoming', 'gray'],
        'overdue' => ['Overdue', 'red'], 'rejected' => ['Rejected', 'red'], 'ended' => ['Ended', 'gray'],
        'vacant' => ['Vacant', 'gray'], 'occupied' => ['Occupied', 'green'],
    ];
    [$label, $c] = $map[$status] ?? [ucfirst($status), 'gray'];
    return "<span class=\"badge badge-$c\">" . e($label) . '</span>';
}
function time_ago(string $dt): string {
    $d = time() - strtotime($dt);
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d / 60) . ' min ago';
    if ($d < 86400) return floor($d / 3600) . ' h ago';
    if ($d < 604800) return floor($d / 86400) . ' d ago';
    return date('M j', strtotime($dt));
}
function initials(string $name): string {
    $p = preg_split('/\s+/', trim($name));
    return mb_strtoupper(mb_substr($p[0] ?? '', 0, 1) . mb_substr($p[1] ?? '', 0, 1));
}
function method_label(string $m): string {
    return ['bank' => 'Bank transfer', 'telebirr' => 'telebirr', 'cbebirr' => 'CBE Birr', 'mpesa' => 'M-Pesa', 'other' => 'Other'][$m] ?? $m;
}
function receipt_no(int $id): string { return 'ESR-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT); }
