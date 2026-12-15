<?php
require_once __DIR__ . '/../backoffice_auth.php';
require_once __DIR__ . '/../paynoi.php';

$portal = defined('CURRENT_PORTAL') ? CURRENT_PORTAL : 'staff';
init_portal_session($portal);
$staff = current_staff();
if (!$staff) {
    json_out(['error' => 'Unauthorized'], 401);
}

$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_read') {
    $pdo->exec("UPDATE notifications SET is_read=1 WHERE is_read=0");
    json_out(['ok' => true]);
}

paynoi_match();

$unread = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE is_read=0")->fetchColumn();
$items = $pdo->query("SELECT id, order_id, order_code, notif_type, title, message, is_read, created_at FROM notifications ORDER BY id DESC LIMIT 15")->fetchAll();

json_out([
    'unread_count' => $unread,
    'items' => $items,
]);
