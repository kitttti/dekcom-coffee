<?php
require_once __DIR__ . '/../backoffice_layout.php';
require_once __DIR__ . '/../loyalty.php';

$portal = defined('CURRENT_PORTAL') ? CURRENT_PORTAL : 'staff';
$staff = require_portal_user($portal, 'orders');
$pdo = db();
$isAdmin = is_admin();
$error = '';
$search = trim($_GET['q'] ?? '');
$selectedMemberId = (int)($_GET['member_id'] ?? $_POST['member_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!loyalty_valid_csrf($_POST['csrf_token'] ?? null)) {
            throw new DomainException('แบบฟอร์มหมดอายุ กรุณาลองใหม่อีกครั้ง');
        }

        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save_reward') {
            if (!$isAdmin) {
                http_response_code(403);
                exit('Forbidden');
            }
            $rewardId = (int)($_POST['reward_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $costRaw = $_POST['points_cost'] ?? '';
            $cost = filter_var($costRaw, FILTER_VALIDATE_INT);
            if ($name === '' || mb_strlen($name) > 100 || mb_strlen($description) > 255 || $cost === false || $cost < 1 || $cost > 1000000) {
                throw new DomainException('กรุณาตรวจสอบชื่อ รายละเอียด และแต้มที่ใช้แลกรางวัล');
            }

            if ($rewardId > 0) {
                $st = $pdo->prepare("UPDATE loyalty_rewards SET name=?, description=?, points_cost=? WHERE id=?");
                $st->execute([$name, $description, $cost, $rewardId]);
                if ($st->rowCount() === 0) {
                    $check = $pdo->prepare("SELECT id FROM loyalty_rewards WHERE id=?");
                    $check->execute([$rewardId]);
                    if (!$check->fetchColumn()) {
                        throw new DomainException('ไม่พบรางวัลที่ต้องการแก้ไข');
                    }
                }
            } else {
                $code = 'reward-' . bin2hex(random_bytes(12));
                $pdo->prepare("INSERT INTO loyalty_rewards (code, name, description, points_cost, is_active) VALUES (?,?,?,?,1)")
                    ->execute([$code, $name, $description, $cost]);
            }
            header('Location: loyalty.php?tab=rewards&notice=reward_saved');
            exit;
        }

        if ($action === 'toggle_reward') {
            if (!$isAdmin) {
                http_response_code(403);
                exit('Forbidden');
            }
            $rewardId = (int)($_POST['reward_id'] ?? 0);
            $st = $pdo->prepare("UPDATE loyalty_rewards SET is_active=1-is_active WHERE id=?");
            $st->execute([$rewardId]);
            if ($st->rowCount() !== 1) {
                throw new DomainException('ไม่พบรางวัลที่ต้องการเปลี่ยนสถานะ');
            }
            header('Location: loyalty.php?tab=rewards&notice=reward_status');
            exit;
        }

        if ($action === 'award_order') {
            $orderId = (int)($_POST['order_id'] ?? 0);
            $result = loyalty_award_paid_order($pdo, $orderId, (int)$staff['id']);
            header('Location: loyalty.php?member_id=' . $result['member_id'] . '&notice=points_added');
            exit;
        }

        if ($action === 'award_manual') {
            $memberId = (int)($_POST['member_id'] ?? 0);
            $cups = filter_var($_POST['cups'] ?? '', FILTER_VALIDATE_INT);
            $note = trim($_POST['note'] ?? '');
            $idempotencyKey = (string)($_POST['idempotency_key'] ?? '');
            if ($cups === false || mb_strlen($note) > 180 || !preg_match('/^[a-f0-9]{32}$/', $idempotencyKey)) {
                throw new DomainException('กรุณาตรวจสอบจำนวนแก้วและรายละเอียดรายการ');
            }
            loyalty_award_manual($pdo, $memberId, $cups, $note, $idempotencyKey, (int)$staff['id']);
            header('Location: loyalty.php?member_id=' . $memberId . '&notice=points_added');
            exit;
        }

        if ($action === 'redeem_reward') {
            $memberId = (int)($_POST['member_id'] ?? 0);
            $rewardId = (int)($_POST['reward_id'] ?? 0);
            $idempotencyKey = (string)($_POST['idempotency_key'] ?? '');
            if (!preg_match('/^[a-f0-9]{32}$/', $idempotencyKey)) {
                throw new DomainException('แบบฟอร์มแลกรางวัลไม่ถูกต้อง กรุณาลองใหม่');
            }
            loyalty_redeem_reward($pdo, $memberId, $rewardId, $idempotencyKey, (int)$staff['id']);
            header('Location: loyalty.php?member_id=' . $memberId . '&notice=reward_redeemed');
            exit;
        }

        if ($action === 'adjust_points') {
            $memberId = (int)($_POST['member_id'] ?? 0);
            $delta = filter_var($_POST['points_delta'] ?? '', FILTER_VALIDATE_INT);
            $reason = trim($_POST['reason'] ?? '');
            $idempotencyKey = (string)($_POST['idempotency_key'] ?? '');
            if ($delta === false || abs($delta) > 1000000 || mb_strlen($reason) > 255 || !preg_match('/^[a-f0-9]{32}$/', $idempotencyKey)) {
                throw new DomainException('กรุณาระบุจำนวนแต้มและเหตุผลให้ถูกต้อง');
            }
            loyalty_adjust_points($pdo, $memberId, $delta, $reason, $idempotencyKey, (int)$staff['id']);
            header('Location: loyalty.php?member_id=' . $memberId . '&notice=points_adjusted');
            exit;
        }

        throw new DomainException('ไม่รู้จักรายการที่ต้องการดำเนินการ');
    } catch (DomainException $e) {
        $error = $e->getMessage();
        $selectedMemberId = (int)($_POST['member_id'] ?? $selectedMemberId);
    }
}

$noticeMessages = [
    'points_added' => 'เพิ่มแต้มเรียบร้อยแล้ว',
    'reward_redeemed' => 'แลกรางวัลและหักแต้มเรียบร้อย',
    'points_adjusted' => 'ปรับแต้มพร้อมบันทึกประวัติเรียบร้อย',
    'reward_saved' => 'บันทึกรางวัลเรียบร้อย',
    'reward_status' => 'เปลี่ยนสถานะรางวัลเรียบร้อย',
];
$notice = $noticeMessages[$_GET['notice'] ?? ''] ?? '';
$csrf = loyalty_csrf_token();
$manualIdempotencyKey = bin2hex(random_bytes(16));
$adjustmentIdempotencyKey = bin2hex(random_bytes(16));

$members = [];
if ($search !== '') {
    $like = '%' . $search . '%';
    $st = $pdo->prepare("SELECT id, username, full_name, phone FROM users WHERE role='member' AND active=1 AND (username LIKE ? OR phone LIKE ?) ORDER BY username LIMIT 20");
    $st->execute([$like, $like]);
    $members = $st->fetchAll();
}

$member = null;
$balance = 0;
$todayRedemptions = 0;
$eligibleOrders = [];
$memberHistory = [];
$activeRewards = $pdo->query("SELECT id, name, description, points_cost FROM loyalty_rewards WHERE is_active=1 ORDER BY points_cost, name")->fetchAll();

if ($selectedMemberId > 0) {
    $st = $pdo->prepare("SELECT id, username, full_name, phone FROM users WHERE id=? AND role='member' AND active=1");
    $st->execute([$selectedMemberId]);
    $member = $st->fetch() ?: null;
    if ($member) {
        $balance = loyalty_balance($pdo, (int)$member['id']);
        $todayRedemptions = loyalty_today_redemptions($pdo, (int)$member['id']);
        $st = $pdo->prepare("
            SELECT o.id, o.code, o.created_at, o.paid_at, COALESCE(SUM(oi.qty),0) AS cups
            FROM orders o
            JOIN order_items oi ON oi.order_id=o.id
            LEFT JOIN loyalty_ledger l ON l.order_id=o.id AND l.entry_type='earn'
            WHERE o.member_id=? AND o.status='paid' AND l.id IS NULL
            GROUP BY o.id, o.code, o.created_at, o.paid_at
            ORDER BY COALESCE(o.paid_at,o.created_at) DESC, o.id DESC
            LIMIT 50
        ");
        $st->execute([(int)$member['id']]);
        $eligibleOrders = $st->fetchAll();

        $st = $pdo->prepare("
            SELECT l.*, COALESCE(NULLIF(l.staff_name_snapshot,''),s.full_name,'-') AS staff_name, o.code AS order_code
            FROM loyalty_ledger l
            LEFT JOIN users s ON s.id=l.staff_id
            LEFT JOIN orders o ON o.id=l.order_id
            WHERE l.member_id=?
            ORDER BY l.id DESC
            LIMIT 30
        ");
        $st->execute([(int)$member['id']]);
        $memberHistory = $st->fetchAll();
    }
}

$editReward = null;
if ($isAdmin && (int)($_GET['edit_reward'] ?? 0) > 0) {
    $st = $pdo->prepare("SELECT id, name, description, points_cost FROM loyalty_rewards WHERE id=?");
    $st->execute([(int)$_GET['edit_reward']]);
    $editReward = $st->fetch() ?: null;
}

$rewardRows = $isAdmin
    ? $pdo->query("SELECT id, name, description, points_cost, is_active FROM loyalty_rewards ORDER BY is_active DESC, points_cost, name")->fetchAll()
    : [];
$monthlyReport = null;
$recentLedger = [];
if ($isAdmin) {
    $zone = new DateTimeZone('Asia/Bangkok');
    $monthStart = (new DateTimeImmutable('first day of this month', $zone))->setTime(0, 0)->format('Y-m-d H:i:s');
    $nextMonth = (new DateTimeImmutable('first day of next month', $zone))->setTime(0, 0)->format('Y-m-d H:i:s');
    $st = $pdo->prepare("
        SELECT COALESCE(SUM(CASE WHEN entry_type IN ('earn','earn_manual') THEN points_delta ELSE 0 END),0) AS earned,
               COALESCE(SUM(CASE WHEN entry_type='redeem' THEN -points_delta ELSE 0 END),0) AS redeemed,
               SUM(entry_type='redeem') AS redemptions
        FROM loyalty_ledger WHERE created_at>=? AND created_at<?
    ");
    $st->execute([$monthStart, $nextMonth]);
    $monthlyReport = $st->fetch();
    $recentLedger = $pdo->query("
        SELECT l.*,
               COALESCE(NULLIF(l.member_username_snapshot,''),m.username,'-') AS username,
               COALESCE(NULLIF(l.member_name_snapshot,''),m.full_name,'สมาชิกที่ถูกลบ') AS member_name,
               COALESCE(NULLIF(l.staff_name_snapshot,''),s.full_name,'-') AS staff_name,
               o.code AS order_code
        FROM loyalty_ledger l
        LEFT JOIN users m ON m.id=l.member_id
        LEFT JOIN users s ON s.id=l.staff_id
        LEFT JOIN orders o ON o.id=l.order_id
        ORDER BY l.id DESC
        LIMIT 50
    ")->fetchAll();
}

admin_header('ระบบสะสมแต้ม', 'loyalty');
?>

<?php if ($notice !== ''): ?>
  <div class="alert alert-success rounded-3 py-2 small" role="status"><?= h($notice) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
  <div class="alert alert-danger rounded-3 py-2 small" role="alert"><?= h($error) ?></div>
<?php endif; ?>

<div class="pos-toolbar-strip mb-3">
  <div>
    <div class="fw-bold">ระบบสะสมแต้มลูกค้า</div>
    <div class="small text-muted">ได้ 1 แต้มต่อแก้วหลังชำระเงิน · รองรับหน้าร้านและออเดอร์ออนไลน์ · แลกรางวัลได้ไม่เกิน 2 ครั้งต่อลูกค้าต่อวัน</div>
  </div>
  <?php if ($isAdmin): ?>
    <a href="#rewardManagement" class="btn btn-sm btn-o px-3"><i class="bi bi-gift me-1"></i>จัดการรางวัล</a>
  <?php endif; ?>
</div>

<div class="row g-3">
  <div class="col-xl-5">
    <section class="card border-0 shadow-sm rounded-4 mb-3">
      <div class="card-body p-4">
        <h2 class="h5 fw-bold mb-3"><i class="bi bi-search me-2 text-warning"></i>ค้นหาสมาชิก</h2>
        <form method="get" class="d-flex gap-2">
          <input name="q" value="<?= h($search) ?>" class="form-control" placeholder="ชื่อบัญชี หรือเบอร์โทรศัพท์" aria-label="ค้นหาชื่อบัญชีหรือเบอร์โทรศัพท์" required>
          <button class="btn btn-o flex-shrink-0">ค้นหา</button>
        </form>
        <?php if ($search !== ''): ?>
          <div class="mt-3">
            <?php if (!$members): ?>
              <div class="text-muted small">ไม่พบสมาชิกที่ตรงกับคำค้นหา</div>
            <?php else: ?>
              <div class="list-group">
                <?php foreach ($members as $result): ?>
                  <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2" href="?q=<?= urlencode($search) ?>&member_id=<?= (int)$result['id'] ?>">
                    <span><b><?= h($result['full_name']) ?></b><span class="d-block small text-muted">@<?= h($result['username']) ?> · <?= h($result['phone'] ?: 'ไม่มีเบอร์') ?></span></span>
                    <i class="bi bi-chevron-right"></i>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <?php if ($member): ?>
      <section class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body p-4">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
              <h2 class="h5 fw-bold mb-1"><?= h($member['full_name']) ?></h2>
              <div class="small text-muted">@<?= h($member['username']) ?> · <?= h($member['phone'] ?: 'ไม่มีเบอร์') ?></div>
            </div>
            <div class="text-end">
              <div class="small text-muted">แต้มคงเหลือ</div>
              <div class="fs-2 fw-bold text-warning"><?= number_format($balance) ?> แต้ม</div>
            </div>
          </div>
          <div class="small text-muted mt-2">ใช้สิทธิ์แลกรางวัลแล้ววันนี้ <?= $todayRedemptions ?>/2 ครั้ง</div>
        </div>
      </section>

      <section class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body p-4">
          <h3 class="h6 fw-bold mb-2"><i class="bi bi-shop me-2 text-warning"></i>เพิ่มแต้มจากการซื้อหน้าร้าน</h3>
          <p class="small text-muted">ตรวจสอบรายการในสมุดบันทึกก่อน แล้วกรอกจำนวนแก้ว ระบบคิด 1 แต้มต่อแก้วและเก็บชื่อพนักงานกับเวลาไว้</p>
          <form method="post" class="row g-2">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="award_manual">
            <input type="hidden" name="member_id" value="<?= (int)$member['id'] ?>">
            <input type="hidden" name="idempotency_key" value="<?= h($manualIdempotencyKey) ?>">
            <div class="col-sm-4"><label class="form-label small" for="manualCups">จำนวนแก้ว</label><input id="manualCups" type="number" name="cups" class="form-control" min="1" max="1000" required></div>
            <div class="col-sm-8"><label class="form-label small" for="manualNote">หมายเหตุ (ถ้ามี)</label><input id="manualNote" name="note" class="form-control" maxlength="180" placeholder="เช่น วันที่ซื้อ/รายละเอียดจากสมุด"></div>
            <div class="col-12"><button class="btn btn-sm btn-o">บันทึกแต้มหน้าร้าน</button></div>
          </form>
        </div>
      </section>

      <section class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body p-4">
          <h3 class="h6 fw-bold mb-3"><i class="bi bi-cup-hot me-2 text-warning"></i>เพิ่มแต้มจากออเดอร์ที่ชำระแล้ว</h3>
          <?php if (!$eligibleOrders): ?>
            <div class="text-muted small">ไม่มีออเดอร์ที่รอรับแต้มสำหรับสมาชิกคนนี้</div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table align-middle mb-0">
                <thead><tr><th>ออเดอร์</th><th>จำนวนแก้ว</th><th class="text-end">ดำเนินการ</th></tr></thead>
                <tbody>
                  <?php foreach ($eligibleOrders as $order): ?>
                    <tr>
                      <td><b>#<?= h($order['code']) ?></b><div class="small text-muted"><?= h($order['paid_at'] ?: $order['created_at']) ?></div></td>
                      <td><?= (int)$order['cups'] ?> แต้ม</td>
                      <td class="text-end">
                        <form method="post">
                          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                          <input type="hidden" name="action" value="award_order">
                          <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                          <button class="btn btn-sm btn-o">เพิ่มแต้ม</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <section class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body p-4">
          <h3 class="h6 fw-bold mb-3"><i class="bi bi-gift me-2 text-warning"></i>แลกรางวัล</h3>
          <?php if (!$activeRewards): ?>
            <div class="text-muted small">ยังไม่มีรางวัลที่เปิดให้แลก</div>
          <?php else: ?>
            <div class="d-flex flex-column gap-2">
              <?php foreach ($activeRewards as $reward):
                $canRedeem = $balance >= (int)$reward['points_cost'] && $todayRedemptions < 2;
              ?>
                <div class="d-flex justify-content-between align-items-center gap-3 p-3 border rounded-3">
                  <div><b><?= h($reward['name']) ?></b><div class="small text-muted"><?= h($reward['description']) ?> · <?= (int)$reward['points_cost'] ?> แต้ม</div></div>
                  <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="redeem_reward">
                    <input type="hidden" name="member_id" value="<?= (int)$member['id'] ?>">
                    <input type="hidden" name="reward_id" value="<?= (int)$reward['id'] ?>">
                    <input type="hidden" name="idempotency_key" value="<?= h(bin2hex(random_bytes(16))) ?>">
                    <button class="btn btn-sm btn-outline-warning" <?= $canRedeem ? '' : 'disabled' ?>>ยืนยันแลก</button>
                  </form>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <section class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body p-4">
          <h3 class="h6 fw-bold mb-2"><i class="bi bi-pencil-square me-2 text-warning"></i>ปรับแก้แต้ม</h3>
          <p class="small text-muted">ใช้เมื่อจำเป็นต้องแก้ข้อผิดพลาดเท่านั้น ระบบจะบันทึกพนักงาน เวลา และเหตุผล โดยไม่ลบประวัติเดิม</p>
          <form method="post" class="row g-2">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="adjust_points">
            <input type="hidden" name="member_id" value="<?= (int)$member['id'] ?>">
            <input type="hidden" name="idempotency_key" value="<?= h($adjustmentIdempotencyKey) ?>">
            <div class="col-sm-4"><label class="form-label small" for="pointsDelta">แต้ม (+/-)</label><input id="pointsDelta" type="number" name="points_delta" class="form-control" min="-1000000" max="1000000" required></div>
            <div class="col-sm-8"><label class="form-label small" for="pointsReason">เหตุผล</label><input id="pointsReason" name="reason" class="form-control" maxlength="255" required></div>
            <div class="col-12"><button class="btn btn-sm btn-outline-secondary">บันทึกการปรับแต้ม</button></div>
          </form>
        </div>
      </section>

      <section class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
          <h3 class="h6 fw-bold mb-3">ประวัติแต้มของสมาชิก</h3>
          <?php if (!$memberHistory): ?>
            <div class="text-muted small">ยังไม่มีประวัติแต้ม</div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead><tr><th>วันที่</th><th>รายการ</th><th>พนักงาน</th><th class="text-end">แต้ม</th></tr></thead>
                <tbody>
                  <?php foreach ($memberHistory as $entry): ?>
                    <tr>
                      <td class="small text-muted"><?= h($entry['created_at']) ?></td>
                      <td><?= h($entry['description']) ?><?= $entry['order_code'] ? ' · #' . h($entry['order_code']) : '' ?></td>
                      <td class="small"><?= h($entry['staff_name'] ?: '-') ?></td>
                      <td class="text-end fw-bold <?= (int)$entry['points_delta'] < 0 ? 'text-danger' : 'text-success' ?>"><?= (int)$entry['points_delta'] > 0 ? '+' : '' ?><?= (int)$entry['points_delta'] ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </section>
    <?php elseif ($selectedMemberId > 0): ?>
      <div class="alert alert-warning">ไม่พบบัญชีสมาชิกหรือบัญชีถูกปิดใช้งาน</div>
    <?php endif; ?>
  </div>

  <div class="col-xl-7">
    <?php if ($isAdmin): ?>
      <section class="card border-0 shadow-sm rounded-4 mb-3" id="rewardManagement">
        <div class="card-body p-4">
          <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h5 fw-bold mb-0"><i class="bi bi-gift me-2 text-warning"></i>จัดการรางวัล</h2>
            <?php if ($editReward): ?><a href="loyalty.php?tab=rewards#rewardManagement" class="btn btn-sm btn-outline-secondary">ยกเลิกแก้ไข</a><?php endif; ?>
          </div>
          <form method="post" class="row g-3 mb-4">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="save_reward">
            <input type="hidden" name="reward_id" value="<?= (int)($editReward['id'] ?? 0) ?>">
            <div class="col-md-5"><label class="form-label small" for="rewardName">ชื่อรางวัล</label><input id="rewardName" name="name" class="form-control" maxlength="100" value="<?= h($editReward['name'] ?? '') ?>" required></div>
            <div class="col-md-3"><label class="form-label small" for="rewardCost">แต้มที่ใช้แลก</label><input id="rewardCost" type="number" name="points_cost" class="form-control" min="1" max="1000000" value="<?= h($editReward['points_cost'] ?? '') ?>" required></div>
            <div class="col-md-4"><label class="form-label small" for="rewardDescription">รายละเอียด</label><input id="rewardDescription" name="description" class="form-control" maxlength="255" value="<?= h($editReward['description'] ?? '') ?>"></div>
            <div class="col-12"><button class="btn btn-o"><?= $editReward ? 'บันทึกการแก้ไข' : 'เพิ่มรางวัล' ?></button></div>
          </form>

          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead><tr><th>รางวัล</th><th>แต้ม</th><th>สถานะ</th><th class="text-end">จัดการ</th></tr></thead>
              <tbody>
                <?php foreach ($rewardRows as $reward): ?>
                  <tr>
                    <td><b><?= h($reward['name']) ?></b><div class="small text-muted"><?= h($reward['description']) ?></div></td>
                    <td><?= (int)$reward['points_cost'] ?></td>
                    <td><span class="badge bg-<?= $reward['is_active'] ? 'success' : 'secondary' ?>"><?= $reward['is_active'] ? 'เปิดใช้' : 'ปิดใช้' ?></span></td>
                    <td class="text-end">
                      <div class="d-inline-flex gap-1">
                        <a href="loyalty.php?edit_reward=<?= (int)$reward['id'] ?>#rewardManagement" class="btn btn-sm btn-outline-secondary">แก้ไข</a>
                        <form method="post">
                          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                          <input type="hidden" name="action" value="toggle_reward">
                          <input type="hidden" name="reward_id" value="<?= (int)$reward['id'] ?>">
                          <button class="btn btn-sm btn-outline-<?= $reward['is_active'] ? 'danger' : 'success' ?>"><?= $reward['is_active'] ? 'นำออก' : 'เปิดใช้' ?></button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="small text-muted mt-2">การนำรางวัลออกเป็นการปิดใช้งาน เพื่อเก็บประวัติการแลกเดิมไว้ตรวจสอบ</div>
        </div>
      </section>

      <section class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
          <h2 class="h5 fw-bold mb-3">รายงานสะสมแต้มเดือนนี้</h2>
          <div class="row g-3 mb-4">
            <div class="col-sm-4"><div class="border rounded-3 p-3 h-100"><div class="small text-muted">แต้มที่ให้</div><div class="fs-4 fw-bold text-success"><?= number_format((int)$monthlyReport['earned']) ?></div></div></div>
            <div class="col-sm-4"><div class="border rounded-3 p-3 h-100"><div class="small text-muted">แต้มที่แลก</div><div class="fs-4 fw-bold text-danger"><?= number_format((int)$monthlyReport['redeemed']) ?></div></div></div>
            <div class="col-sm-4"><div class="border rounded-3 p-3 h-100"><div class="small text-muted">จำนวนครั้งที่แลก</div><div class="fs-4 fw-bold"><?= number_format((int)$monthlyReport['redemptions']) ?></div></div></div>
          </div>
          <h3 class="h6 fw-bold">รายการล่าสุด</h3>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead><tr><th>วันที่</th><th>สมาชิก</th><th>รายการ</th><th>พนักงาน</th><th class="text-end">แต้ม</th></tr></thead>
              <tbody>
                <?php foreach ($recentLedger as $entry): ?>
                  <tr>
                    <td class="small text-muted"><?= h($entry['created_at']) ?></td>
                    <td><?= h($entry['member_name']) ?><div class="small text-muted">@<?= h($entry['username']) ?></div></td>
                    <td><?= h($entry['description']) ?><?= $entry['order_code'] ? ' · #' . h($entry['order_code']) : '' ?></td>
                    <td class="small"><?= h($entry['staff_name'] ?: '-') ?></td>
                    <td class="text-end fw-bold"><?= (int)$entry['points_delta'] > 0 ? '+' : '' ?><?= (int)$entry['points_delta'] ?></td>
                  </tr>
                <?php endforeach; ?>
                <?php if (!$recentLedger): ?><tr><td colspan="5" class="text-center text-muted py-3">ยังไม่มีรายการสะสมแต้ม</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </section>
    <?php else: ?>
      <section class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
          <h2 class="h5 fw-bold mb-3">วิธีใช้งานสำหรับพนักงาน</h2>
          <ol class="mb-0">
            <li class="mb-2">ค้นหาสมาชิกด้วยชื่อบัญชีหรือเบอร์โทรศัพท์</li>
            <li class="mb-2">หน้าร้าน: ตรวจสมุดบันทึกแล้วกรอกจำนวนแก้ว หรือเลือกออเดอร์ออนไลน์ที่ชำระแล้ว ระบบให้ 1 แต้มต่อแก้ว</li>
            <li class="mb-2">เมื่อลูกค้าแลกรางวัล ตรวจสอบตัวตนและแต้มคงเหลือ แล้วกดยืนยันแลก</li>
            <li>หากพบแต้มผิด ให้ใช้ส่วนปรับแก้และระบุเหตุผล ระบบจะเก็บประวัติไว้</li>
          </ol>
        </div>
      </section>
    <?php endif; ?>
  </div>
</div>

<?php admin_footer(); ?>
