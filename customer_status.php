<?php
require __DIR__ . '/includes/auth.php';

$active = get_customer_active_orders();
$readyList = array_map(fn($r) => [
    'code' => $r['code'],
    'customer_name' => $r['customer_name'] ?: 'ลูกค้า',
    'pay_amount' => baht($r['pay_amount']),
], $active['ready']);

$waitingList = array_map(fn($r) => [
    'code' => $r['code'],
    'fulfillment_status' => $r['fulfillment_status'],
], $active['paid_waiting']);

json_out([
    'ready_count' => count($readyList),
    'waiting_count' => count($waitingList),
    'ready_orders' => $readyList,
    'latest_waiting_code' => $waitingList[0]['code'] ?? '',
]);
