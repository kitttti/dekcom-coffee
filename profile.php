<?php
require __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/loyalty.php';
$member = current_member();
if (!$member) {
    header('Location: login.php');
    exit;
}

$pdo = db();
$msg = '';
$err = '';
$errField = '';
$postedAct = '';
$formFullName = $member['full_name'];
$formPhone = $member['phone'];
$formEmail = $member['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    $postedAct = $act;
    if ($act === 'update_profile') {
        $rawFullName = trim($_POST['full_name'] ?? '');
        $formFullName = $rawFullName;
        $fullName = $rawFullName !== '' ? $rawFullName : $member['username'];
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $formPhone = $phone;
        $formEmail = $email;

        if ($phone !== '' && !preg_match('/^[0-9]{9,10}$/', $phone)) {
            $err = 'หมายเลขโทรศัพท์ต้องเป็นตัวเลข 9-10 หลักเท่านั้น';
            $errField = 'phone';
        } elseif ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/', $email))) {
            $err = 'กรุณากรอกอีเมลให้อยู่ในรูปแบบที่ถูกต้อง เช่น name@example.com';
            $errField = 'email';
        } else {
            $pdo->prepare("UPDATE users SET full_name=?, phone=?, email=? WHERE id=? AND role='member'")
                ->execute([$fullName, $phone, $email, $member['id']]);
            $msg = 'อัปเดตข้อมูลส่วนตัวเรียบร้อยแล้ว';
            $stM = $pdo->prepare("SELECT id, username, full_name, phone, email, role, active FROM users WHERE id=?");
            $stM->execute([$member['id']]);
            $member = $stM->fetch();
            $formFullName = $member['full_name'];
            $formPhone = $member['phone'];
            $formEmail = $member['email'];
        }
    } elseif ($act === 'change_pass') {
        $oldP = $_POST['old_password'] ?? '';
        $newP = $_POST['new_password'] ?? '';
        $chk = $pdo->prepare("SELECT password_hash FROM users WHERE id=?");
        $chk->execute([$member['id']]);
        $hash = (string)$chk->fetchColumn();
        if (!password_verify($oldP, $hash)) {
            $err = 'รหัสผ่านเดิมไม่ถูกต้อง';
            $errField = 'old_password';
        } elseif (mb_strlen($newP) < 8) {
            $err = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษรขึ้นไป';
            $errField = 'new_password';
        } else {
            $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")
                ->execute([password_hash($newP, PASSWORD_DEFAULT), $member['id']]);
            $msg = 'เปลี่ยนรหัสผ่านเรียบร้อยแล้ว';
        }
    }
}

$keepEditOpen = ($_SERVER['REQUEST_METHOD'] === 'POST' && $err !== '');

$st = $pdo->prepare("
    SELECT o.*, (SELECT GROUP_CONCAT(CONCAT(name,' (หวาน ',sweetness,') ×',qty) SEPARATOR ', ') FROM order_items WHERE order_id=o.id) AS items_text
    FROM orders o
    WHERE o.member_id=?
    ORDER BY o.id DESC
    LIMIT 30
");
$st->execute([$member['id']]);
$orders = $st->fetchAll();

// Fetch reorder payloads for listed orders (clamped to currently active products & stock)
$reorderByOrder = [];
if ($orders) {
    $oids = array_map(fn($x) => (int)$x['id'], $orders);
    $ph = implode(',', array_fill(0, count($oids), '?'));
    $itSt = $pdo->prepare("
        SELECT oi.order_id, oi.product_id, oi.sweetness, oi.qty,
               p.name AS cur_name, p.price AS cur_price, p.stock AS cur_stock, p.active AS cur_active
        FROM order_items oi
        JOIN products p ON p.id = oi.product_id
        WHERE oi.order_id IN ($ph) AND p.active = 1 AND p.stock > 0
    ");
    $itSt->execute($oids);
    foreach ($itSt->fetchAll() as $ir) {
        $oid = (int)$ir['order_id'];
        $reorderByOrder[$oid][] = [
            'id' => (int)$ir['product_id'],
            'name' => (string)$ir['cur_name'],
            'price' => (float)$ir['cur_price'],
            'sweetness' => (string)$ir['sweetness'],
            'qty' => min((int)$ir['qty'], (int)$ir['cur_stock']),
            'stock' => (int)$ir['cur_stock'],
        ];
    }
}

$totalSpent = 0;
foreach ($orders as $o) {
    if ($o['status'] === 'paid') $totalSpent += (float)$o['pay_amount'];
}

$loyaltyBalance = loyalty_balance($pdo, (int)$member['id']);
$loyaltyTodayRedemptions = loyalty_today_redemptions($pdo, (int)$member['id']);
$loyaltyRewards = $pdo->query("SELECT name, description, points_cost FROM loyalty_rewards WHERE is_active=1 ORDER BY points_cost, name")->fetchAll();
$loyaltyHistorySt = $pdo->prepare("SELECT points_delta, entry_type, description, created_at FROM loyalty_ledger WHERE member_id=? ORDER BY id DESC LIMIT 20");
$loyaltyHistorySt->execute([(int)$member['id']]);
$loyaltyHistory = $loyaltyHistorySt->fetchAll();

$payTh = ['pending' => 'รอชำระเงิน', 'paid' => 'ชำระแล้ว', 'late' => 'โอนช้า', 'expired' => 'หมดเวลา', 'cancelled' => 'ยกเลิก'];
$fulTh = ['waiting' => 'รอคิว', 'preparing' => 'กำลังชง', 'ready' => 'พร้อมรับสินค้า', 'completed' => 'รับแล้ว', 'cancelled' => 'ยกเลิก'];
$fulCls = ['waiting' => 'secondary', 'preparing' => 'warning text-dark', 'ready' => 'success', 'completed' => 'success', 'cancelled' => 'dark'];

site_header('ข้อมูลบัญชีสมาชิก', 'profile');
?>

<?php if ($msg): ?><div class="alert alert-success py-2 small mb-4" role="status" aria-live="polite"><i class="bi bi-check-circle me-1" aria-hidden="true"></i> <?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger py-2 small mb-4" role="alert"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i> <?= h($err) ?></div><?php endif; ?>

<div class="mx-auto" style="max-width:1060px">
<div class="surface-card p-4 p-lg-5 mb-4">
  <div class="row g-4 align-items-center">
    <div class="col-md-7 d-flex align-items-center gap-3">
      <div class="brand-mark" style="width:58px;height:58px;font-size:1.5rem" aria-hidden="true">
        <i class="bi bi-person-fill"></i>
      </div>
      <div>
        <h1 class="h4 fw-bold mb-1"><?= h($member['full_name']) ?></h1>
        <div class="small text-muted">บัญชีสมาชิก @<?= h($member['username']) ?> · โทร: <?= h($member['phone'] ?: '-') ?></div>
      </div>
    </div>
    <div class="col-md-5 text-md-end">
      <div class="small text-muted">ยอดใช้จ่ายสะสม (ชำระสำเร็จ)</div>
      <div class="fs-3 fw-bold price mb-2">฿<?= baht($totalSpent) ?></div>
      <div class="d-flex flex-wrap gap-2 justify-content-md-end">
        <button type="button" class="btn btn-sm btn-outline-o" data-bs-toggle="collapse" data-bs-target="#editProfileBox" aria-controls="editProfileBox" aria-expanded="<?= $keepEditOpen ? 'true' : 'false' ?>">
          <i class="bi bi-sliders" aria-hidden="true"></i> แก้ไขข้อมูล / รหัสผ่าน
        </button>
        <a href="logout.php" class="btn btn-sm btn-outline-danger" style="border-radius:10px;padding:8px 16px">
          <i class="bi bi-box-arrow-right" aria-hidden="true"></i> ออกจากระบบ
        </a>
      </div>
    </div>
  </div>

  <div class="collapse <?= $keepEditOpen ? 'show' : '' ?> mt-4 pt-4 border-top" id="editProfileBox">
    <div class="row g-4">
      <div class="col-lg-7">
        <form method="post">
          <input type="hidden" name="act" value="update_profile">
          <h2 class="h6 fw-bold mb-3">แก้ไขข้อมูลสมาชิก</h2>
          <?php if ($err && $postedAct === 'update_profile'): ?>
            <div role="alert" class="alert alert-danger py-2 small mb-3"><i class="bi bi-exclamation-circle me-1"></i> <?= h($err) ?></div>
          <?php endif; ?>
          <div class="row g-3">
            <div class="col-12">
              <label for="profFullName" class="form-label small fw-semibold">ชื่อที่ใช้แสดง</label>
              <input id="profFullName" name="full_name" class="form-control" value="<?= h($formFullName) ?>">
            </div>
            <div class="col-md-6">
              <label for="profPhone" class="form-label small fw-semibold">เบอร์โทรศัพท์</label>
              <input id="profPhone" name="phone" type="tel" data-digits-only="1" inputmode="numeric" pattern="[0-9]{9,10}" maxlength="10" class="form-control <?= $errField === 'phone' ? 'is-invalid' : '' ?>" placeholder="กรอกตัวเลข เช่น 0812345678" value="<?= h($formPhone) ?>">
            </div>
            <div class="col-md-6">
              <label for="profEmail" class="form-label small fw-semibold">อีเมล</label>
              <input id="profEmail" name="email" type="email" pattern="^[^\s@]+@[^\s@]+\.[^\s@]{2,}$" class="form-control <?= $errField === 'email' ? 'is-invalid' : '' ?>" placeholder="name@example.com" value="<?= h($formEmail) ?>">
            </div>
            <div class="col-12">
              <button class="btn btn-o">บันทึกข้อมูลส่วนตัว</button>
            </div>
          </div>
        </form>
      </div>
      <div class="col-lg-5">
        <form method="post">
          <input type="hidden" name="act" value="change_pass">
          <h2 class="h6 fw-bold mb-3">เปลี่ยนรหัสผ่าน</h2>
          <?php if ($err && $postedAct === 'change_pass'): ?>
            <div role="alert" class="alert alert-danger py-2 small mb-3"><i class="bi bi-exclamation-circle me-1"></i> <?= h($err) ?></div>
          <?php endif; ?>
          <div class="mb-3">
            <label for="profOldPass" class="form-label small fw-semibold">รหัสผ่านปัจจุบัน</label>
            <input id="profOldPass" name="old_password" type="password" class="form-control <?= $errField === 'old_password' ? 'is-invalid' : '' ?>" required>
          </div>
          <div class="mb-3">
            <label for="profNewPass" class="form-label small fw-semibold">รหัสผ่านใหม่ (8 ตัวอักษรขึ้นไป)</label>
            <input id="profNewPass" name="new_password" type="password" minlength="8" class="form-control <?= $errField === 'new_password' ? 'is-invalid' : '' ?>" placeholder="อย่างน้อย 8 ตัวอักษร" required>
          </div>
          <button class="btn btn-outline-o">อัปเดตรหัสผ่าน</button>
        </form>
      </div>
    </div>
  </div>
</div>

<div class="surface-card p-4 p-lg-5 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
      <h2 class="h5 fw-bold mb-1"><i class="bi bi-stars me-2" style="color:var(--o1)"></i>แต้มสะสมของฉัน</h2>
      <div class="small text-muted">ได้รับ 1 แต้มต่อเครื่องดื่ม 1 แก้ว หลังชำระเงินแล้ว</div>
    </div>
    <div class="text-md-end">
      <div class="small text-muted">แต้มคงเหลือ</div>
      <div class="fs-2 fw-bold" style="color:var(--o1)"><?= number_format($loyaltyBalance) ?> แต้ม</div>
      <div class="small text-muted">แลกรางวัลผ่านพนักงาน · วันนี้ใช้สิทธิ์ <?= $loyaltyTodayRedemptions ?>/2 ครั้ง</div>
    </div>
  </div>

  <h3 class="h6 fw-bold mb-3">รางวัลที่เปิดให้แลก</h3>
  <?php if (!$loyaltyRewards): ?>
    <div class="text-muted small mb-4">ขณะนี้ยังไม่มีรางวัลที่เปิดให้แลก</div>
  <?php else: ?>
    <div class="row g-2 mb-4">
      <?php foreach ($loyaltyRewards as $reward): ?>
        <div class="col-md-6 col-xl-4">
          <div class="border rounded-3 p-3 h-100">
            <div class="fw-semibold"><?= h($reward['name']) ?></div>
            <div class="small text-muted"><?= h($reward['description']) ?></div>
            <div class="small fw-bold mt-2" style="color:var(--o1)"><?= (int)$reward['points_cost'] ?> แต้ม</div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <h3 class="h6 fw-bold mb-3">ประวัติแต้มล่าสุด</h3>
  <?php if (!$loyaltyHistory): ?>
    <div class="text-muted small">ยังไม่มีประวัติแต้ม เมื่อมีการสะสมหรือแลกรางวัล รายการจะแสดงที่นี่</div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead class="table-light"><tr><th>วันที่</th><th>รายการ</th><th class="text-end">แต้ม</th></tr></thead>
        <tbody>
          <?php foreach ($loyaltyHistory as $entry): ?>
            <tr>
              <td class="small text-muted"><?= h($entry['created_at']) ?></td>
              <td><?= h($entry['description']) ?></td>
              <td class="text-end fw-bold <?= (int)$entry['points_delta'] < 0 ? 'text-danger' : 'text-success' ?>"><?= (int)$entry['points_delta'] > 0 ? '+' : '' ?><?= (int)$entry['points_delta'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="surface-card p-4 p-lg-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
      <h2 class="h5 fw-bold mb-0">ประวัติคำสั่งซื้อของฉัน</h2>
      <div class="small text-muted">แสดงรายการคำสั่งซื้อล่าสุด 30 รายการ</div>
    </div>
    <a href="index.php" class="btn btn-o btn-sm">+ สั่งเครื่องดื่มใหม่</a>
  </div>

  <?php if (!$orders): ?>
    <div class="text-muted text-center py-5 border rounded-3 bg-light">ยังไม่มีประวัติคำสั่งซื้อในระบบ</div>
  <?php else: ?>
    <div class="d-md-none d-flex flex-column gap-3">
      <?php foreach ($orders as $o):
        $reItems = $reorderByOrder[(int)$o['id']] ?? [];
      ?>
        <div class="p-3 rounded-3 border" style="background:var(--bg-page);border-color:var(--o-border)!important">
          <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
            <div>
              <b style="color:var(--o1)">#<?= h($o['code']) ?></b>
              <div class="small text-muted" style="font-size:.78rem"><?= h($o['created_at']) ?></div>
            </div>
            <span class="price">฿<?= baht($o['pay_amount']) ?></span>
          </div>
          <div class="small text-dark mb-2"><?= h($o['items_text']) ?></div>
          <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
            <div class="d-flex flex-wrap gap-1">
              <?php if ($o['status'] === 'pending' && ($o['slip_status'] ?? 'none') === 'uploaded'): ?>
                <span class="badge bg-info text-dark">รอตรวจสลิป</span>
              <?php else: ?>
                <span class="badge bg-<?= $o['status'] === 'paid' ? 'success' : ($o['status'] === 'pending' ? 'warning text-dark' : 'secondary') ?>">
                  <?= $payTh[$o['status']] ?? $o['status'] ?>
                </span>
              <?php endif; ?>
              <span class="badge bg-<?= $fulCls[$o['fulfillment_status']] ?? 'secondary' ?>">
                <?= $fulTh[$o['fulfillment_status']] ?? $o['fulfillment_status'] ?>
              </span>
            </div>
            <div class="d-flex gap-2">
              <?php if (!empty($reItems)): ?>
                <button type="button" class="btn btn-sm btn-outline-o reorder-btn" data-reorder="<?= h(json_encode($reItems, JSON_UNESCAPED_UNICODE)) ?>">สั่งซ้ำ</button>
              <?php endif; ?>
              <?php if ($o['status'] === 'pending'): ?>
                <a href="pay.php?c=<?= h($o['code']) ?>" class="btn btn-sm btn-o">ชำระเงิน</a>
              <?php else: ?>
                <a href="track.php?c=<?= h($o['code']) ?>" class="btn btn-sm btn-outline-o">ติดตาม</a>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="table-responsive d-none d-md-block">
      <table class="table align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="py-3">หมายเลขออเดอร์</th>
            <th class="py-3">รายการเครื่องดื่ม</th>
            <th class="py-3">ยอดชำระ</th>
            <th class="py-3">สถานะการชำระ</th>
            <th class="py-3">สถานะสินค้า</th>
            <th class="py-3 text-end">รายละเอียด</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o):
            $reItems = $reorderByOrder[(int)$o['id']] ?? [];
          ?>
            <tr>
              <td class="py-3">
                <b style="color:var(--o1)">#<?= h($o['code']) ?></b>
                <div class="small text-muted" style="font-size:.76rem"><?= h($o['created_at']) ?></div>
              </td>
              <td class="small py-3"><?= h($o['items_text']) ?></td>
              <td class="price py-3">฿<?= baht($o['pay_amount']) ?></td>
              <td class="py-3">
                <?php if ($o['status'] === 'pending' && ($o['slip_status'] ?? 'none') === 'uploaded'): ?>
                  <span class="badge bg-info text-dark">รอตรวจสลิป</span>
                <?php else: ?>
                  <span class="badge bg-<?= $o['status'] === 'paid' ? 'success' : ($o['status'] === 'pending' ? 'warning text-dark' : 'secondary') ?>">
                    <?= $payTh[$o['status']] ?? $o['status'] ?>
                  </span>
                <?php endif; ?>
              </td>
              <td class="py-3">
                <span class="badge bg-<?= $fulCls[$o['fulfillment_status']] ?? 'secondary' ?>">
                  <?= $fulTh[$o['fulfillment_status']] ?? $o['fulfillment_status'] ?>
                </span>
              </td>
              <td class="text-end py-3">
                <div class="d-inline-flex gap-2">
                  <?php if (!empty($reItems)): ?>
                    <button type="button" class="btn btn-sm btn-outline-o reorder-btn" data-reorder="<?= h(json_encode($reItems, JSON_UNESCAPED_UNICODE)) ?>">สั่งซ้ำ</button>
                  <?php endif; ?>
                  <?php if ($o['status'] === 'pending'): ?>
                    <a href="pay.php?c=<?= h($o['code']) ?>" class="btn btn-sm btn-o">ชำระเงิน</a>
                  <?php else: ?>
                    <a href="track.php?c=<?= h($o['code']) ?>" class="btn btn-sm btn-outline-o">ติดตามสถานะ</a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
</div>

<?php site_footer(); ?>
