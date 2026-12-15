<?php
require_once __DIR__ . '/db.php';

function loyalty_balance(PDO $pdo, int $memberId): int
{
    $st = $pdo->prepare("SELECT COALESCE(SUM(points_delta), 0) FROM loyalty_ledger WHERE member_id=?");
    $st->execute([$memberId]);
    return (int)$st->fetchColumn();
}

function loyalty_today_window(): array
{
    $zone = new DateTimeZone('Asia/Bangkok');
    $start = new DateTimeImmutable('today', $zone);
    return [$start->format('Y-m-d H:i:s'), $start->modify('+1 day')->format('Y-m-d H:i:s')];
}

function loyalty_today_redemptions(PDO $pdo, int $memberId): int
{
    [$start, $end] = loyalty_today_window();
    $st = $pdo->prepare("SELECT COUNT(*) FROM loyalty_ledger WHERE member_id=? AND entry_type='redeem' AND created_at>=? AND created_at<?");
    $st->execute([$memberId, $start, $end]);
    return (int)$st->fetchColumn();
}

function loyalty_csrf_token(): string
{
    if (empty($_SESSION['loyalty_csrf']) || !is_string($_SESSION['loyalty_csrf'])) {
        $_SESSION['loyalty_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['loyalty_csrf'];
}

function loyalty_valid_csrf($token): bool
{
    return is_string($token)
        && isset($_SESSION['loyalty_csrf'])
        && is_string($_SESSION['loyalty_csrf'])
        && hash_equals($_SESSION['loyalty_csrf'], $token);
}

function loyalty_staff_snapshot(PDO $pdo, int $staffId): array
{
    $st = $pdo->prepare("SELECT username, full_name FROM users WHERE id=? AND role IN ('admin','staff') AND active=1");
    $st->execute([$staffId]);
    $staff = $st->fetch();
    if (!$staff) {
        throw new DomainException('ไม่พบบัญชีพนักงานที่ใช้งานได้');
    }
    return $staff;
}

function loyalty_award_paid_order(PDO $pdo, int $orderId, int $staffId): array
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id, code, member_id, status FROM orders WHERE id=? FOR UPDATE");
        $st->execute([$orderId]);
        $order = $st->fetch();
        if (!$order || $order['status'] !== 'paid' || empty($order['member_id'])) {
            throw new DomainException('ไม่พบออเดอร์สมาชิกที่ชำระเงินแล้ว');
        }
        $memberSt = $pdo->prepare("SELECT id, username, full_name FROM users WHERE id=? AND role='member' AND active=1 FOR UPDATE");
        $memberSt->execute([(int)$order['member_id']]);
        $member = $memberSt->fetch();
        if (!$member) {
            throw new DomainException('ไม่พบบัญชีสมาชิกที่ใช้งานได้');
        }
        $actor = loyalty_staff_snapshot($pdo, $staffId);

        $st = $pdo->prepare("SELECT COALESCE(SUM(qty), 0) FROM order_items WHERE order_id=?");
        $st->execute([$orderId]);
        $cups = (int)$st->fetchColumn();
        if ($cups < 1) {
            throw new DomainException('ออเดอร์นี้ไม่มีรายการเครื่องดื่มสำหรับสะสมแต้ม');
        }

        $st = $pdo->prepare("INSERT INTO loyalty_ledger (member_id, member_username_snapshot, member_name_snapshot, points_delta, entry_type, description, order_id, staff_id, staff_username_snapshot, staff_name_snapshot, created_at) VALUES (?,?,?,?,'earn',?,?,?,?,?,?)");
        $st->execute([
            (int)$member['id'],
            (string)$member['username'],
            (string)$member['full_name'],
            $cups,
            "สะสมแต้มจากออเดอร์ #{$order['code']}",
            $orderId,
            $staffId,
            (string)$actor['username'],
            (string)$actor['full_name'],
            date('Y-m-d H:i:s'),
        ]);
        $pdo->commit();
        return ['member_id' => (int)$member['id'], 'points' => $cups];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
            throw new DomainException('ออเดอร์นี้ได้รับแต้มไปแล้ว', 0, $e);
        }
        throw $e;
    }
}

function loyalty_award_manual(PDO $pdo, int $memberId, int $cups, string $note, string $idempotencyKey, int $staffId): void
{
    if ($cups < 1 || $cups > 1000) {
        throw new DomainException('จำนวนแก้วต้องอยู่ระหว่าง 1 ถึง 1,000 แก้ว');
    }
    if (!preg_match('/^[a-f0-9]{32}$/', $idempotencyKey)) {
        throw new DomainException('รายการสะสมแต้มไม่ถูกต้อง กรุณาลองใหม่');
    }

    $pdo->beginTransaction();
    try {
        $memberSt = $pdo->prepare("SELECT id, username, full_name FROM users WHERE id=? AND role='member' AND active=1 FOR UPDATE");
        $memberSt->execute([$memberId]);
        $member = $memberSt->fetch();
        if (!$member) {
            throw new DomainException('ไม่พบบัญชีสมาชิกที่ใช้งานได้');
        }
        $actor = loyalty_staff_snapshot($pdo, $staffId);

        $description = "สะสมแต้มหน้าร้าน {$cups} แก้ว";
        if ($note !== '') {
            $description .= ': ' . mb_substr($note, 0, 180);
        }
        $st = $pdo->prepare("INSERT INTO loyalty_ledger (member_id, member_username_snapshot, member_name_snapshot, points_delta, entry_type, description, staff_id, staff_username_snapshot, staff_name_snapshot, idempotency_key, created_at) VALUES (?,?,?,?,'earn_manual',?,?,?,?,?,?)");
        $st->execute([
            (int)$member['id'],
            (string)$member['username'],
            (string)$member['full_name'],
            $cups,
            $description,
            $staffId,
            (string)$actor['username'],
            (string)$actor['full_name'],
            $idempotencyKey,
            date('Y-m-d H:i:s'),
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
            throw new DomainException('รายการนี้ถูกบันทึกไปแล้ว กรุณาตรวจสอบประวัติแต้ม', 0, $e);
        }
        throw $e;
    }
}

function loyalty_redeem_reward(PDO $pdo, int $memberId, int $rewardId, string $idempotencyKey, int $staffId): void
{
    if (!preg_match('/^[a-f0-9]{32}$/', $idempotencyKey)) {
        throw new DomainException('รายการแลกรางวัลไม่ถูกต้อง กรุณาลองใหม่');
    }

    $pdo->beginTransaction();
    try {
        $memberSt = $pdo->prepare("SELECT id, username, full_name FROM users WHERE id=? AND role='member' AND active=1 FOR UPDATE");
        $memberSt->execute([$memberId]);
        $member = $memberSt->fetch();
        if (!$member) {
            throw new DomainException('ไม่พบบัญชีสมาชิกที่ใช้งานได้');
        }
        $actor = loyalty_staff_snapshot($pdo, $staffId);

        $rewardSt = $pdo->prepare("SELECT id, name, points_cost FROM loyalty_rewards WHERE id=? AND is_active=1 FOR UPDATE");
        $rewardSt->execute([$rewardId]);
        $reward = $rewardSt->fetch();
        if (!$reward) {
            throw new DomainException('รางวัลนี้ไม่พร้อมให้แลกแล้ว');
        }

        if (loyalty_today_redemptions($pdo, $memberId) >= 2) {
            throw new DomainException('สมาชิกแลกรางวัลครบ 2 ครั้งของวันนี้แล้ว');
        }

        $balance = loyalty_balance($pdo, $memberId);
        $cost = (int)$reward['points_cost'];
        if ($cost < 1 || $balance < $cost) {
            throw new DomainException('แต้มสะสมของสมาชิกไม่เพียงพอสำหรับแลกรางวัลนี้');
        }

        $description = "แลกรางวัล: {$reward['name']}";
        $st = $pdo->prepare("INSERT INTO loyalty_ledger (member_id, member_username_snapshot, member_name_snapshot, points_delta, entry_type, description, reward_id, reward_name, staff_id, staff_username_snapshot, staff_name_snapshot, idempotency_key, created_at) VALUES (?,?,?,?,'redeem',?,?,?,?,?,?,?,?)");
        $st->execute([
            (int)$member['id'],
            (string)$member['username'],
            (string)$member['full_name'],
            -$cost,
            $description,
            (int)$reward['id'],
            (string)$reward['name'],
            $staffId,
            (string)$actor['username'],
            (string)$actor['full_name'],
            $idempotencyKey,
            date('Y-m-d H:i:s'),
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
            throw new DomainException('รายการแลกนี้ถูกบันทึกไปแล้ว กรุณาตรวจสอบประวัติแต้ม', 0, $e);
        }
        throw $e;
    }
}

function loyalty_adjust_points(PDO $pdo, int $memberId, int $pointsDelta, string $reason, string $idempotencyKey, int $staffId): void
{
    if ($pointsDelta === 0 || $reason === '' || !preg_match('/^[a-f0-9]{32}$/', $idempotencyKey)) {
        throw new DomainException('กรุณาระบุจำนวนแต้มที่ไม่เป็นศูนย์และเหตุผล');
    }

    $pdo->beginTransaction();
    try {
        $memberSt = $pdo->prepare("SELECT id, username, full_name FROM users WHERE id=? AND role='member' AND active=1 FOR UPDATE");
        $memberSt->execute([$memberId]);
        $member = $memberSt->fetch();
        if (!$member) {
            throw new DomainException('ไม่พบบัญชีสมาชิกที่ใช้งานได้');
        }
        $actor = loyalty_staff_snapshot($pdo, $staffId);

        if (loyalty_balance($pdo, $memberId) + $pointsDelta < 0) {
            throw new DomainException('ไม่สามารถหักแต้มเกินยอดคงเหลือได้');
        }

        $st = $pdo->prepare("INSERT INTO loyalty_ledger (member_id, member_username_snapshot, member_name_snapshot, points_delta, entry_type, description, staff_id, staff_username_snapshot, staff_name_snapshot, idempotency_key, created_at) VALUES (?,?,?,?,'adjustment',?,?,?,?,?,?)");
        $st->execute([
            (int)$member['id'],
            (string)$member['username'],
            (string)$member['full_name'],
            $pointsDelta,
            mb_substr($reason, 0, 255),
            $staffId,
            (string)$actor['username'],
            (string)$actor['full_name'],
            $idempotencyKey,
            date('Y-m-d H:i:s'),
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
            throw new DomainException('รายการปรับแต้มนี้ถูกบันทึกไปแล้ว กรุณาตรวจสอบประวัติแต้ม', 0, $e);
        }
        throw $e;
    }
}
