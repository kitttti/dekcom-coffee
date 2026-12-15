<?php
require __DIR__ . '/includes/auth.php';

if (setting('shop_open', '1') !== '1') {
    json_out(['error' => 'ขณะนี้ร้านปิดรับออเดอร์ชั่วคราว'], 403);
}

$member = current_member();
if (setting('allow_guest_order', '1') !== '1' && !$member) {
    json_out(['error' => 'กรุณาเข้าสู่ระบบสมาชิกก่อนสั่งซื้อเครื่องดื่ม'], 401);
}

$in = json_decode(file_get_contents('php://input'), true);
$items = $in['items'] ?? [];
if (!is_array($items) || !$items) {
    json_out(['error' => 'ยังไม่ได้เลือกสินค้า'], 400);
}

$pdo = db();
$rows = [];
$base = 0;
$requestedByProduct = [];

foreach ($items as $k => $v) {
    if (is_array($v)) {
        $id = (int)($v['id'] ?? 0);
        $qty = (int)($v['qty'] ?? 0);
        $sweet = trim((string)($v['sweetness'] ?? '50%'));
    } else {
        $id = (int)$k;
        $qty = (int)$v;
        $sweet = '50%';
    }
    if ($id <= 0 || $qty < 1 || $qty > 50) continue;

    $s = $pdo->prepare('SELECT * FROM products WHERE id=? AND active=1');
    $s->execute([$id]);
    $p = $s->fetch();
    if (!$p) continue;

    $requestedByProduct[$id] = ($requestedByProduct[$id] ?? 0) + $qty;
    if ((int)$p['stock'] < $requestedByProduct[$id]) {
        json_out(['error' => "สินค้า \"{$p['name']}\" คงเหลือไม่เพียงพอ (รวมทุกระดับความหวานสั่งได้สูงสุด {$p['stock']} แก้ว)"], 400);
    }
    $allowedSweets = array_map('trim', explode(',', $p['sweetness_options'] ?: '0%,25%,50%,75%,100%'));
    if (!in_array($sweet, $allowedSweets, true)) {
        $sweet = $allowedSweets[0] ?? '50%';
    }
    $rows[] = [$p, $qty, mb_substr($sweet, 0, 20)];
    $base += (float)$p['price'] * $qty;
}

if (!$rows) {
    json_out(['error' => 'รายการสินค้าไม่ถูกต้อง'], 400);
}

$pdo->prepare("UPDATE orders SET status='expired' WHERE status='pending' AND expires_at<?")
    ->execute([date('Y-m-d H:i:s')]);

$used = $pdo->query("SELECT pay_amount FROM orders WHERE status='pending'")->fetchAll(PDO::FETCH_COLUMN);
$cands = range(1, MAX_UNIQUE_SATANG);
shuffle($cands);
$pay = null;
$usedMap = array_map(fn($x) => number_format((float)$x, 2, '.', ''), $used);

foreach ($cands as $s) {
    $a = round($base + $s / 100, 2);
    if (!in_array(number_format($a, 2, '.', ''), $usedMap, true)) {
        $pay = $a;
        break;
    }
}

if ($pay === null) {
    $pay = round($base, 2);
}

$memberId = $member ? (int)$member['id'] : null;
$ttlMin = max(5, (int)setting('order_ttl_min', (string)ORDER_TTL_MIN));

// Generate clean readable pickup order number e.g. DC-4829A
$code = '';
for ($try = 0; $try < 10; $try++) {
    $cand = 'DC' . random_int(1000, 9999) . chr(random_int(65, 90));
    $chk = $pdo->prepare('SELECT id FROM orders WHERE code=?');
    $chk->execute([$cand]);
    if (!$chk->fetch()) {
        $code = $cand;
        break;
    }
}
if ($code === '') {
    $code = strtoupper(bin2hex(random_bytes(4)));
}

$rawPhone = trim($in['phone'] ?? ($member['phone'] ?? ''));
if ($rawPhone !== '' && !preg_match('/^[0-9]{9,15}$/', $rawPhone)) {
    json_out(['error' => 'หมายเลขโทรศัพท์ต้องเป็นตัวเลขเท่านั้น'], 400);
}

$now = date('Y-m-d H:i:s');
$expiresAt = date('Y-m-d H:i:s', strtotime("+{$ttlMin} min"));

$pdo->prepare('INSERT INTO orders (code, member_id, customer_name, customer_phone, note, base_amount, pay_amount, status, fulfillment_status, slip_status, created_at, expires_at) VALUES (?,?,?,?,?,?,?,\'pending\',\'waiting\',\'none\',?,?)')
    ->execute([
        $code,
        $memberId,
        mb_substr(trim($in['name'] ?? ($member['full_name'] ?? $member['username'] ?? '')), 0, 100),
        mb_substr($rawPhone, 0, 30),
        mb_substr(trim($in['note'] ?? ''), 0, 255),
        $base,
        $pay,
        $now,
        $expiresAt,
    ]);

$oid = (int)$pdo->lastInsertId();
$insItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, name, sweetness, price, qty) VALUES (?,?,?,?,?,?)');
foreach ($rows as [$p, $q, $sw]) {
    $insItem->execute([$oid, $p['id'], $p['name'], $sw, $p['price'], $q]);
}

if (!$member) {
    record_guest_order_code($code);
}

json_out(['code' => $code]);
