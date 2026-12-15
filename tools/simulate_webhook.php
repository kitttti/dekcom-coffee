<?php
require __DIR__ . '/../config.php';

[$_, $url, $amt] = $argv + [null, null, null];
if (!$url || !$amt) {
    exit("usage: php simulate_webhook.php URL AMOUNT [--replay] [--bad-sig]\n");
}

$d = [
    'source' => 'line',
    'amount' => number_format((float)$amt, 2, '.', ''),
    'bankaccount' => 'X-1964',
    'currency' => 'บาท',
    'date' => date('Y-m-d H:i'),
    'balance' => '1000.00',
    'trans_id' => (string)mt_rand(),
    'transactiontype' => 'เงินเข้า',
];

$sig = hash_hmac('sha256', json_encode($d), in_array('--bad-sig', $argv, true) ? 'wrong-key' : PAYNOI_API_KEY);

$send = function () use ($url, $d, $sig): void {
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_POST => 1,
        CURLOPT_RETURNTRANSFER => 1,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['data' => $d, 'signature' => $sig]),
    ]);
    $r = curl_exec($c);
    echo $r, ' HTTP ', curl_getinfo($c, CURLINFO_HTTP_CODE), "\n";
};

$send();
if (in_array('--replay', $argv, true)) {
    $send();
}
