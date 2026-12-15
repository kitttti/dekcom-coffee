<?php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require __DIR__ . '/includes/paynoi.php';

$f = __DIR__ . '/storage/last_sync';
if (!file_exists($f) || time() - filemtime($f) >= 12) {
    @touch($f);
    @paynoi_pull();
}

paynoi_match();

$s = db()->prepare('SELECT status, fulfillment_status, slip_status FROM orders WHERE code=?');
$s->execute([$_GET['c'] ?? '']);
$row = $s->fetch();

if (!$row) {
    json_out(['status' => 'notfound']);
}

// Keep pending orders with uploaded slip from auto-expiring immediately while staff reviews
json_out([
    'status' => $row['status'],
    'fulfillment_status' => $row['fulfillment_status'],
    'slip_status' => $row['slip_status'],
]);
