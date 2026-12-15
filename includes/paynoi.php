<?php
require_once __DIR__ . '/db.php';

function paynoi_sign($data)
{
    return hash_hmac('sha256', json_encode($data), PAYNOI_API_KEY);
}

function paynoi_verify($b)
{
    return is_array($b) && isset($b['data'], $b['signature']) && hash_equals(paynoi_sign($b['data']), (string)$b['signature']);
}

function paynoi_store($d, $src)
{
    if (!is_array($d)) return false;
    $type = $d['transactiontype'] ?? $d['type'] ?? '';
    if ($type !== 'เงินเข้า') return false;
    $amt = (float)str_replace(',', '', (string)($d['amount'] ?? 0));
    $ts = strtotime((string)($d['date'] ?? ''));
    if ($amt <= 0 || !$ts) return false;
    $bal = number_format((float)str_replace(',', '', (string)($d['balance'] ?? 0)), 2, '.', '');
    $key = sha1(number_format($amt, 2, '.', '') . '|' . date('Y-m-d H:i', $ts) . '|' . $bal);
    $st = db()->prepare('INSERT IGNORE INTO payments(amount,paid_at,balance,trans_id,source,dedupe_key) VALUES(?,?,?,?,?,?)');
    $st->execute([$amt, date('Y-m-d H:i:s', $ts), $bal, $d['trans_id'] ?? null, $src, $key]);
    return $st->rowCount() > 0;
}

function paynoi_pull()
{
    $url = 'https://paynoi.com/api_line?api_key=' . urlencode(PAYNOI_API_KEY) . '&record_key=' . urlencode(PAYNOI_RECORD_KEY);
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $r = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($r === false || $code != 200) return 0;
    $j = json_decode($r, true);
    if (!is_array($j) || ($j['status'] ?? '') !== 'success' || empty($j['data']) || !is_array($j['data'])) {
        return 0;
    }
    $n = 0;
    foreach ($j['data'] as $item) {
        if (!is_array($item)) continue;
        $txList = array_key_exists('amount', $item) ? [$item] : $item;
        foreach ($txList as $t) {
            if (!is_array($t)) continue;
            if (paynoi_store([
                'amount' => $t['amount'] ?? 0,
                'date' => $t['date'] ?? '',
                'balance' => $t['balance'] ?? 0,
                'transactiontype' => $t['type'] ?? ($t['transactiontype'] ?? ''),
                'trans_id' => $t['trans_id'] ?? null,
            ], 'api_line')) {
                $n++;
            }
        }
    }
    return $n;
}

function paynoi_match()
{
    $pdo = db();
    $now = date('Y-m-d H:i:s');
    $n = 0;
    $pdo->prepare("UPDATE orders SET status='expired' WHERE status='pending' AND expires_at<?")->execute([$now]);
    $ps = $pdo->prepare("SELECT * FROM payments WHERE matched_order_id IS NULL AND paid_at>? ORDER BY paid_at");
    $ps->execute([date('Y-m-d H:i:s', strtotime('-3 days'))]);
    foreach ($ps->fetchAll() as $p) {
        $q = $pdo->prepare("SELECT id, code, pay_amount, customer_name FROM orders WHERE pay_amount=? AND status IN('pending','expired') AND ? BETWEEN DATE_SUB(created_at,INTERVAL 70 SECOND) AND expires_at ORDER BY id DESC LIMIT 1");
        $q->execute([$p['amount'], $p['paid_at']]);
        $ord = $q->fetch();
        $st = 'paid';
        if (!$ord) {
            $q = $pdo->prepare("SELECT id, code, pay_amount, customer_name FROM orders WHERE pay_amount=? AND status='expired' AND ?>expires_at AND ?<=DATE_ADD(expires_at,INTERVAL 1 DAY) ORDER BY id DESC LIMIT 1");
            $q->execute([$p['amount'], $p['paid_at'], $p['paid_at']]);
            $ord = $q->fetch();
            $st = 'late';
        }
        if ($ord) {
            $pdo->prepare("UPDATE orders SET status=?,paid_at=?,payment_id=? WHERE id=?")->execute([$st, $p['paid_at'], $p['id'], $ord['id']]);
            $pdo->prepare("UPDATE payments SET matched_order_id=? WHERE id=?")->execute([$ord['id'], $p['id']]);
            if ($st === 'paid') {
                deduct_order_stock($pdo, (int)$ord['id']);
                create_paid_notification($pdo, (int)$ord['id'], $ord['code'], (float)$ord['pay_amount'], (string)$ord['customer_name']);
            }
            $n++;
        }
    }
    return $n;
}
