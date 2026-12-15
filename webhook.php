<?php
require __DIR__ . '/includes/paynoi.php';

$raw = file_get_contents('php://input');
$b = json_decode($raw, true);

if (!paynoi_verify($b)) {
    db()->prepare('INSERT INTO webhook_logs (result, body) VALUES (?, ?)')
        ->execute(['BAD_SIGNATURE', substr($raw, 0, 2000)]);
    json_out(['status' => 0], 401);
}

$new = paynoi_store($b['data'], 'webhook');
$matched = paynoi_match();
$result = $new ? ($matched ? 'MATCHED' : 'STORED') : 'DUPLICATE_WEBHOOK';

db()->prepare('INSERT INTO webhook_logs (result, body) VALUES (?, ?)')
    ->execute([$result, $raw]);

json_out(['status' => 1]);
