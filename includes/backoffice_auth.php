<?php
require_once __DIR__ . '/db.php';

/**
 * Role-isolated authentication for Admin (/admin/) and Staff (/staff/).
 * - Admin portal uses session 'DEKCOM_ADMIN_PORTAL' and key 'admin_uid' (strictly role = 'admin').
 * - Staff portal uses session 'DEKCOM_STAFF_PORTAL' and key 'staff_uid' (strictly role = 'staff').
 * This guarantees logging in or switching pages on Sidebar in one portal NEVER switches into the other.
 */
function init_portal_session(string $portal): void
{
    if (!defined('CURRENT_PORTAL')) {
        define('CURRENT_PORTAL', $portal === 'admin' ? 'admin' : 'staff');
    }
    $sessName = CURRENT_PORTAL === 'admin' ? 'DEKCOM_ADMIN_PORTAL' : 'DEKCOM_STAFF_PORTAL';
    if (PHP_SAPI !== 'cli') {
        if (session_status() === PHP_SESSION_ACTIVE && session_name() !== $sessName) {
            session_write_close();
        }
        if (session_status() === PHP_SESSION_NONE) {
            session_name($sessName);
            session_start();
        }
    }
}

function portal_session_key(string $portal = ''): string
{
    $p = $portal !== '' ? $portal : (defined('CURRENT_PORTAL') ? CURRENT_PORTAL : 'staff');
    return $p === 'admin' ? 'admin_uid' : 'staff_uid';
}

function current_staff(): ?array
{
    $portal = defined('CURRENT_PORTAL') ? CURRENT_PORTAL : 'staff';
    $key = portal_session_key($portal);
    if (empty($_SESSION[$key])) {
        return null;
    }

    static $cache = [];
    if (array_key_exists($portal, $cache)) {
        return $cache[$portal];
    }

    $expectedRole = $portal === 'admin' ? 'admin' : 'staff';
    $st = db()->prepare("SELECT id, username, full_name, phone, email, role, permissions, active FROM users WHERE id=? AND role=? AND active=1 LIMIT 1");
    $st->execute([(int)$_SESSION[$key], $expectedRole]);
    $u = $st->fetch() ?: null;

    if (!$u) {
        unset($_SESSION[$key]);
        $cache[$portal] = null;
        return null;
    }

    $perms = json_decode((string)$u['permissions'], true);
    $u['perms'] = is_array($perms) ? $perms : default_permissions($u['role']);
    $cache[$portal] = $u;
    return $u;
}

function is_admin(): bool
{
    $u = current_staff();
    return $u !== null && $u['role'] === 'admin' && (defined('CURRENT_PORTAL') && CURRENT_PORTAL === 'admin');
}

function has_perm(string $perm): bool
{
    $u = current_staff();
    if (!$u) return false;
    if ($u['role'] === 'admin') return true;
    return !empty($u['perms'][$perm]);
}

function require_portal_user(string $portal, string $perm = ''): array
{
    init_portal_session($portal);
    $u = current_staff();
    if (!$u) {
        header('Location: login.php');
        exit;
    }
    if ($perm !== '' && !has_perm($perm)) {
        http_response_code(403);
        ?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>ไม่มีสิทธิ์เข้าถึง</title>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <?= css_asset('common.css', '../') ?>
</head>
<body class="d-flex align-items-center justify-content-center p-4">
  <div class="card p-4 p-md-5 text-center shadow-sm border" style="max-width:440px;border-radius:16px;border-color:var(--o-border)!important">
    <h1 class="h4 text-danger fw-bold mb-2">ไม่มีสิทธิ์เข้าถึงส่วนนี้</h1>
    <p class="text-muted small mb-4">บัญชีของคุณไม่ได้รับอนุญาตให้เข้าใช้งานเมนูนี้ กรุณาติดต่อผู้ดูแลระบบ (Admin)</p>
    <a href="index.php" class="btn btn-o">กลับหน้าหลัก</a>
  </div>
</body>
</html>
        <?php
        exit;
    }
    return $u;
}

/**
 * Log out strictly from the given backoffice portal session without affecting other portals.
 */
function portal_logout(string $portal): void
{
    init_portal_session($portal);
    unset($_SESSION[portal_session_key($portal)]);
    header('Location: login.php');
    exit;
}

/**
 * Helper to log a verified user into the matching isolated portal session ('admin' or 'staff')
 * and return the target redirect URL relative to /admin/ or /staff/.
 */
function login_into_role_portal(array $user): string
{
    $targetRole = $user['role'] === 'admin' ? 'admin' : 'staff';
    $targetSess = $targetRole === 'admin' ? 'DEKCOM_ADMIN_PORTAL' : 'DEKCOM_STAFF_PORTAL';
    $targetKey = portal_session_key($targetRole);

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    session_name($targetSess);
    $existingCookieId = $_COOKIE[$targetSess] ?? '';
    if (is_string($existingCookieId) && preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $existingCookieId)) {
        session_id($existingCookieId);
    } else {
        session_id(session_create_id());
    }
    session_start();
    session_regenerate_id(true);
    $_SESSION[$targetKey] = (int)$user['id'];
    session_write_close();

    return '../' . $targetRole . '/index.php';
}
