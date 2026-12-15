<?php
require_once __DIR__ . '/db.php';
start_named_session('DEKCOM_MEMBER_SESS');

/**
 * Customer Member Authentication ONLY (completely separated from Admin/Staff backend)
 */
function current_member(): ?array
{
    if (empty($_SESSION['member_id'])) return null;
    static $m = false;
    if ($m !== false) return $m;
    $st = db()->prepare("SELECT id, username, full_name, phone, email, role, active FROM users WHERE id=? AND role='member' AND active=1");
    $st->execute([$_SESSION['member_id']]);
    $m = $st->fetch() ?: null;
    if (!$m) unset($_SESSION['member_id']);
    return $m;
}

/**
 * Store guest order code in the current PHP session only (isolated from member accounts).
 */
function record_guest_order_code(string $code): void
{
    $code = strtoupper(trim($code));
    if ($code === '') return;
    if (!isset($_SESSION['guest_order_codes']) || !is_array($_SESSION['guest_order_codes'])) {
        $_SESSION['guest_order_codes'] = [];
    }
    array_unshift($_SESSION['guest_order_codes'], $code);
    $_SESSION['guest_order_codes'] = array_values(array_unique(array_slice($_SESSION['guest_order_codes'], 0, 15)));
}

/**
 * Clear guest session order codes on logout so accounts never mix.
 */
function clear_guest_order_codes(): void
{
    unset($_SESSION['guest_order_codes']);
}

/**
 * Return validated guest order codes stored in the current PHP session.
 */
function get_guest_order_codes(): array
{
    $guestCodes = $_SESSION['guest_order_codes'] ?? [];
    if (!is_array($guestCodes) || !$guestCodes) {
        return [];
    }
    return array_values(array_filter(
        array_map('strval', $guestCodes),
        fn($c) => (bool)preg_match('/^[A-Z0-9]{4,16}$/', $c)
    ));
}

/**
 * Migrate any active guest orders placed in this browser session to the newly authenticated member_id,
 * then clear the temporary guest code array.
 */
function claim_guest_orders_for_member(int $memberId): void
{
    if ($memberId <= 0) {
        clear_guest_order_codes();
        return;
    }
    $cleanCodes = get_guest_order_codes();
    if ($cleanCodes) {
        $inPh = implode(',', array_fill(0, count($cleanCodes), '?'));
        $params = array_merge([$memberId], $cleanCodes);
        db()->prepare("UPDATE orders SET member_id = ? WHERE member_id IS NULL AND code IN ($inPh)")
            ->execute($params);
    }
    clear_guest_order_codes();
}

/**
 * Fetch active orders belonging STRICTLY to the current logged-in member
 * (or strictly to the current guest session when not logged in).
 *
 * Returns:
 *  - 'paid_waiting': paid orders waiting for pickup (waiting, preparing, ready), newest paid first
 *  - 'ready': subset of paid_waiting where fulfillment_status === 'ready'
 *  - 'pending': unpaid pending orders belonging to this customer
 */
function get_customer_active_orders(): array
{
    $pdo = db();
    $member = current_member();
    $rows = [];

    if ($member) {
        $st = $pdo->prepare("
            SELECT id, code, member_id, customer_name, pay_amount, status, fulfillment_status, slip_status, created_at, paid_at
            FROM orders
            WHERE member_id = ?
              AND (
                (status = 'paid' AND fulfillment_status IN ('waiting', 'preparing', 'ready'))
                OR status = 'pending'
              )
            ORDER BY COALESCE(paid_at, created_at) DESC, id DESC
            LIMIT 20
        ");
        $st->execute([(int)$member['id']]);
        $rows = $st->fetchAll();
    } else {
        $cleanCodes = get_guest_order_codes();
        if ($cleanCodes) {
            $inPh = implode(',', array_fill(0, count($cleanCodes), '?'));
            $st = $pdo->prepare("
                SELECT id, code, member_id, customer_name, pay_amount, status, fulfillment_status, slip_status, created_at, paid_at
                FROM orders
                WHERE member_id IS NULL
                  AND code IN ($inPh)
                  AND (
                    (status = 'paid' AND fulfillment_status IN ('waiting', 'preparing', 'ready'))
                    OR status = 'pending'
                  )
                ORDER BY COALESCE(paid_at, created_at) DESC, id DESC
            ");
            $st->execute($cleanCodes);
            $rows = $st->fetchAll();
        }
    }

    $paidWaiting = [];
    $ready = [];
    $pending = [];

    foreach ($rows as $r) {
        if ($r['status'] === 'paid' && in_array($r['fulfillment_status'], ['waiting', 'preparing', 'ready'], true)) {
            $paidWaiting[] = $r;
            if ($r['fulfillment_status'] === 'ready') {
                $ready[] = $r;
            }
        } elseif ($r['status'] === 'pending') {
            $pending[] = $r;
        }
    }

    return [
        'paid_waiting' => $paidWaiting,
        'ready' => $ready,
        'pending' => $pending,
    ];
}
