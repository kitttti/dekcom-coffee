<?php
require __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/paynoi.php';

$pdo = db();
$curMem = current_member();
$s = $pdo->prepare('SELECT * FROM orders WHERE code=?');
$s->execute([strtoupper(trim($_POST['c'] ?? ''))]);
$o = $s->fetch();

if (!$o) json_out(['code' => 'NOT_FOUND_ORDER'], 404);
if (!empty($o['member_id']) && (!$curMem || (int)$o['member_id'] !== (int)$curMem['id'])) {
    json_out(['code' => 'FORBIDDEN_ORDER'], 403);
}
if ($o['status'] === 'paid') json_out(['code' => 'PAID']);
if ((int)$o['slip_attempts'] >= 8) json_out(['code' => 'TOO_MANY'], 429);

$pdo->prepare('UPDATE orders SET slip_attempts=slip_attempts+1 WHERE id=?')->execute([$o['id']]);

$f = $_FILES['slip'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] < 512 || $f['size'] > 5 * 1024 * 1024) {
    json_out(['code' => 'INVALID_FILE'], 400);
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || !@getimagesize($f['tmp_name'])) {
    json_out(['code' => 'INVALID_FILE'], 400);
}

$sha = hash_file('sha256', $f['tmp_name']);
$d = $pdo->prepare('SELECT 1 FROM slips WHERE sha256=? AND order_id<>?');
$d->execute([$sha, $o['id']]);
if ($d->fetch()) {
    json_out(['code' => 'DUPLICATE_SLIP'], 409);
}

$dir = __DIR__ . '/storage/slips';
if (!is_dir($dir)) mkdir($dir, 0775, true);
$ext = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
$relPath = 'storage/slips/' . $sha . '.' . $ext;
move_uploaded_file($f['tmp_name'], __DIR__ . '/' . $relPath);

$pdo->prepare('INSERT INTO slips (order_id, sha256, file_path) VALUES (?,?,?)')->execute([$o['id'], $sha, $relPath]);
// Extend expiry by 30 minutes while awaiting slip review & notify Admin/Staff
$pdo->prepare("UPDATE orders SET slip_status='uploaded', slip_image=?, expires_at=GREATEST(expires_at, DATE_ADD(NOW(), INTERVAL 30 MINUTE)) WHERE id=?")
    ->execute([$relPath, $o['id']]);

@paynoi_pull();
paynoi_match();

$s->execute([$o['code']]);
$updated = $s->fetch();
if ($updated['status'] === 'paid') {
    $pdo->prepare("UPDATE orders SET slip_status='verified' WHERE id=?")->execute([$o['id']]);
    json_out(['code' => 'PAID']);
}

create_paid_notification($pdo, (int)$o['id'], $o['code'], (float)$o['pay_amount'], (string)$o['customer_name'], 'slip_uploaded');
json_out(['code' => $updated['status'] === 'late' ? 'LATE' : 'SLIP_UPLOADED']);
