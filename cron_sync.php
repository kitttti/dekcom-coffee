<?php
require __DIR__ . '/includes/paynoi.php';

if (PHP_SAPI !== 'cli' && !hash_equals(CRON_SECRET, $_GET['key'] ?? '')) {
    json_out(['error' => 'forbidden'], 403);
}

echo json_encode([
    'new' => paynoi_pull(),
    'matched' => paynoi_match(),
]);
