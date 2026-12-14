<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS'])]);
    session_start();
}
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $page='home', array $params=[]): never { header('Location: index.php?' . http_build_query(['page'=>$page]+$params)); exit; }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function check_csrf(): void { if (!hash_equals(csrf(), (string)($_POST['csrf']??''))) { http_response_code(403); exit('Invalid form token. Please go back and try again.'); } }
function flash(string $type,string $message): void { $_SESSION['flash']=['type'=>$type,'message'=>$message]; }
function current_user(): ?array { return $_SESSION['user']??null; }
function require_login(): array { $u=current_user(); if (!$u) { flash('warning','Please sign in to continue.'); go('login'); } $s=db()->prepare('SELECT is_active FROM users WHERE user_id=?'); $s->execute([$u['user_id']]); if (!(int)$s->fetchColumn()) { $_SESSION=[]; session_regenerate_id(true); flash('warning','This account is disabled.'); go('login'); } return $u; }
function require_admin(): array { $u=require_login(); if ($u['role']!=='admin') { http_response_code(403); exit('Administrator access required.'); } return $u; }
function notify(int $userId,string $message): void { $s=db()->prepare('INSERT INTO notifications(user_id,message) VALUES(?,?)'); $s->execute([$userId,$message]); }
function date_label(?string $date): string { return $date ? date('M j, Y',strtotime($date)) : '—'; }
function status_badge(string $status): string { $class=match(strtolower($status)) {'available','approved','returned'=>'success','pending','active'=>'warning','overdue','rejected','cancelled'=>'danger','borrowed','unavailable'=>'secondary',default=>'light'}; return '<span class="badge text-bg-'.$class.'">'.e($status).'</span>'; }
function unread_count(int $uid): int { $s=db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0'); $s->execute([$uid]); return (int)$s->fetchColumn(); }

/**
 * Append a structured audit entry to activity_logs.
 */
function log_activity(?int $userId, string $action, string $entityType, ?int $entityId, string $details, ?string $actorName = null, ?string $actorRole = null): void
{
    $me = current_user();
    $uid = $userId ?? ($me['user_id'] ?? null);
    $name = $actorName ?? ($me['name'] ?? null);
    $role = $actorRole ?? ($me['role'] ?? ($uid ? 'member' : 'system'));
    if (!in_array($role, ['member', 'admin', 'system'], true)) {
        $role = 'system';
    }
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
    $s = db()->prepare('INSERT INTO activity_logs (user_id, actor_name, actor_role, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $s->execute([$uid ? (int)$uid : null, $name ? mb_strimwidth($name, 0, 120, '') : null, $role, substr($action, 0, 80), substr($entityType, 0, 50), $entityId, mb_strimwidth($details, 0, 500, '…'), $ip]);
}

function store_uploaded_item_image(array $file): ?string
{
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE || empty($file['name'])) {
        return null;
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('Image exceeds the server upload size limit (' . ini_get('upload_max_filesize') . ').');
    }
    if ($err !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed (error code ' . $err . ').');
    }
    if ((int)($file['size'] ?? 0) > 4 * 1024 * 1024) {
        throw new RuntimeException('Choose an image smaller than 4 MB.');
    }

    $tmpPath = (string)($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        throw new RuntimeException('Invalid uploaded file.');
    }

    $mime = null;
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpPath) ?: null;
    }
    if (!$mime) {
        $info = @getimagesize($tmpPath);
        $mime = is_array($info) ? ($info['mime'] ?? null) : null;
    }

    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime ?? ''] ?? null;
    if (!$ext) {
        throw new RuntimeException('Images must be JPG, PNG, or WEBP.');
    }

    $uploadDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        throw new RuntimeException('Could not prepare the uploads folder.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $target = $uploadDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmpPath, $target)) {
        throw new RuntimeException('Image upload failed while saving to disk.');
    }

    return 'uploads/' . $filename;
}
