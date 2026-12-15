<?php
require __DIR__ . '/includes/layout.php';

$pdo = db();
$member = current_member();
$active = get_customer_active_orders();
$paidWaiting = $active['paid_waiting'];
$pendingList = $active['pending'];

$requestedCode = ltrim(strtoupper(trim($_GET['c'] ?? '')), '#');
$autoSelected = false;

// Always default to the latest paid order waiting for drink pickup
if ($requestedCode === '') {
    if (!empty($paidWaiting)) {
        $requestedCode = $paidWaiting[0]['code'];
        $autoSelected = true;
    } elseif (!empty($pendingList)) {
        $requestedCode = $pendingList[0]['code'];
        $autoSelected = true;
    }
}

$code = $requestedCode;
$order = null;
$items = [];
$totalCups = 0;
$aheadCount = 0;
$foreignOrderBlocked = false;

if ($code !== '') {
    $st = $pdo->prepare("SELECT * FROM orders WHERE code=?");
    $st->execute([$code]);
    $cand = $st->fetch();
    if ($cand) {
        // Strict isolation: an order owned by a member cannot be viewed by guests or other members
        if (!empty($cand['member_id'])) {
            if ($member && (int)$cand['member_id'] === (int)$member['id']) {
                $order = $cand;
            } else {
                $foreignOrderBlocked = true;
            }
        } else {
            // Guest order: if logged in as a member, do not mix guest orders unless explicitly searched
            if (!$member || !$autoSelected) {
                $order = $cand;
            }
        }

        if ($order) {
            $it = $pdo->prepare("SELECT * FROM order_items WHERE order_id=?");
            $it->execute([$order['id']]);
            $items = $it->fetchAll();
            foreach ($items as $rowIt) {
                $totalCups += (int)$rowIt['qty'];
            }
            if ($order['status'] === 'paid' && in_array($order['fulfillment_status'], ['waiting', 'preparing'], true)) {
                $qKey = $order['paid_at'] ?: $order['created_at'];
                $ahSt = $pdo->prepare("
                    SELECT COUNT(*) FROM orders
                    WHERE status='paid'
                      AND fulfillment_status IN ('waiting','preparing')
                      AND id <> ?
                      AND (COALESCE(paid_at, created_at) < ? OR (COALESCE(paid_at, created_at) = ? AND id < ?))
                ");
                $ahSt->execute([(int)$order['id'], $qKey, $qKey, (int)$order['id']]);
                $aheadCount = (int)$ahSt->fetchColumn();
            }
        }
    }
}

$fulSteps = [
    'waiting' => ['label' => 'รับคำสั่งซื้อ', 'icon' => 'bi-receipt'],
    'preparing' => ['label' => 'กำลังปรุงเครื่องดื่ม', 'icon' => 'bi-cup-hot-fill'],
    'ready' => ['label' => 'พร้อมรับสินค้า', 'icon' => 'bi-bell-fill'],
    'completed' => ['label' => 'ส่งมอบเรียบร้อย', 'icon' => 'bi-check2-circle'],
];
$stepOrder = ['waiting' => 1, 'preparing' => 2, 'ready' => 3, 'completed' => 4];
$curStep = $order ? ($stepOrder[$order['fulfillment_status']] ?? 0) : 0;

if (isset($_GET['ajax'])) {
    if (!$order) {
        json_out(['error' => 'not_found'], 404);
    }
    json_out([
        'status' => $order['status'],
        'fulfillment_status' => $order['fulfillment_status'],
        'slip_status' => $order['slip_status'] ?? 'none',
        'step' => $curStep,
    ]);
}

$shopName = setting('shop_name', 'เด็กคอมคอฟฟี่');
$openTicketOnLoad = isset($_GET['ticket']) && $_GET['ticket'] === '1' && $order && $order['status'] === 'paid';

site_header('ติดตามสถานะคำสั่งซื้อ', 'track');
?>

<div class="track-shell py-1">
  <div class="surface-card p-4 mb-3">
    <div class="track-header-bar">
      <div>
        <h1 class="h4 fw-bold mb-1">ติดตามสถานะคำสั่งซื้อ</h1>
        <p class="small text-muted mb-0">แสดงออเดอร์ล่าสุดที่คุณชำระเงินแล้วและกำลังรอรับเครื่องดื่มอัตโนมัติ</p>
      </div>

      <form method="get" class="track-search-form" role="search">
        <label for="trackCodeInput" class="visually-hidden">ค้นหาด้วยหมายเลขออเดอร์</label>
        <input id="trackCodeInput" name="c" class="form-control" placeholder="ค้นหารหัสออเดอร์ เช่น DC9050A" value="<?= h($autoSelected ? '' : $code) ?>">
        <button class="btn btn-o px-4 text-nowrap"><i class="bi bi-search me-1" aria-hidden="true"></i> ค้นหา</button>
      </form>
    </div>

    <?php if (!empty($paidWaiting) || !empty($pendingList)): ?>
      <div class="mt-3 pt-3 border-top">
        <div class="small text-muted mb-2">
          <?= $member ? 'ออเดอร์ที่กำลังดำเนินการของบัญชี @' . h($member['username']) . ':' : 'ออเดอร์ที่กำลังดำเนินการในเซสชันนี้:' ?>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <?php foreach ($paidWaiting as $pw):
            $isCur = $order && $order['code'] === $pw['code'];
            $isReadyChip = $pw['fulfillment_status'] === 'ready';
          ?>
            <a href="track.php?c=<?= urlencode($pw['code']) ?>"
               class="order-track-chip <?= $isCur ? 'active' : '' ?> <?= $isReadyChip ? 'chip-ready' : '' ?>">
              <?php if ($isReadyChip): ?>
                <span class="ready-dot-pulse"></span>
                <i class="bi bi-bell-fill"></i>
              <?php else: ?>
                <i class="bi bi-cup-hot-fill"></i>
              <?php endif; ?>
              <span>#<?= h($pw['code']) ?></span>
              <small><?= $isReadyChip ? 'พร้อมรับ!' : ($pw['fulfillment_status'] === 'preparing' ? 'กำลังชง' : 'รอคิว') ?></small>
            </a>
          <?php endforeach; ?>

          <?php foreach ($pendingList as $pl):
            $isCur = $order && $order['code'] === $pl['code'];
            $isRejChip = ($pl['slip_status'] ?? 'none') === 'rejected';
          ?>
            <a href="track.php?c=<?= urlencode($pl['code']) ?>"
               class="order-track-chip chip-pending <?= $isCur ? 'active' : '' ?>"
               style="<?= $isRejChip && !$isCur ? 'background:#fef2f2;color:#b91c1c;border-color:#fca5a5' : '' ?>">
              <i class="bi <?= $isRejChip ? 'bi-exclamation-triangle-fill' : 'bi-qr-code' ?>"></i>
              <span>#<?= h($pl['code']) ?></span>
              <small><?= $isRejChip ? 'สลิปไม่ผ่าน!' : 'รอชำระเงิน' ?></small>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($foreignOrderBlocked): ?>
    <div class="alert alert-danger rounded-3 text-center py-3" role="alert">
      <i class="bi bi-shield-lock me-1" aria-hidden="true"></i> หมายเลขออเดอร์ <b>#<?= h($code) ?></b> เป็นของบัญชีสมาชิกท่านอื่น ไม่สามารถเข้าดูข้ามบัญชีได้
    </div>
  <?php elseif ($code !== '' && !$order): ?>
    <div class="alert alert-warning rounded-3 text-center py-3" role="alert">
      ไม่พบข้อมูลคำสั่งซื้อหมายเลข <b>#<?= h($code) ?></b> กรุณาตรวจสอบรหัสอีกครั้ง
    </div>
  <?php elseif (!$order): ?>
    <div class="surface-card p-4 p-md-5 text-center">
      <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle" style="width:66px;height:66px;background:var(--o-soft);color:var(--o1);font-size:1.75rem" aria-hidden="true">
        <i class="bi bi-cup-straw"></i>
      </div>
      <h2 class="h5 fw-bold mb-1">ยังไม่มีออเดอร์ที่รอรับเครื่องดื่มในขณะนี้</h2>
      <p class="small text-muted mb-3">เมื่อคุณสั่งซื้อและชำระเงินเรียบร้อย ออเดอร์ล่าสุดจะแสดงที่หน้านี้โดยอัตโนมัติ</p>
      <a href="index.php" class="btn btn-o px-4"><i class="bi bi-grid me-1" aria-hidden="true"></i> เลือกสั่งเครื่องดื่ม</a>
    </div>
  <?php else: ?>
    <div class="track-desktop-grid">

      <!-- Left Column: Live Fulfillment Progress & Queue Callout -->
      <section class="surface-card p-4" aria-label="สถานะคิวและขั้นตอนการเตรียมเครื่องดื่ม">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 pb-3 border-bottom">
          <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
              <h2 class="h3 fw-bold mb-0 price">#<?= h($order['code']) ?></h2>
              <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 py-0 small" data-copy-code="<?= h($order['code']) ?>" aria-label="คัดลอกรหัสออเดอร์ <?= h($order['code']) ?>">
                <i class="bi bi-clipboard" aria-hidden="true"></i> คัดลอกรหัส
              </button>
              <?php if ($order['status'] === 'paid' && in_array($order['fulfillment_status'], ['waiting', 'preparing', 'ready'], true)): ?>
                <span class="badge rounded-pill" style="background:var(--o-soft);color:var(--o-dark)">ออเดอร์รอรับเครื่องดื่ม</span>
              <?php endif; ?>
            </div>
            <div class="small text-muted">ผู้สั่งซื้อ: <b class="text-dark"><?= h($order['customer_name'] ?: 'ลูกค้าทั่วไป') ?></b> · สั่งเมื่อ <?= h($order['created_at']) ?></div>
          </div>
          <div id="payStatusBadge" role="status" aria-live="polite">
            <?php if ($order['status'] === 'paid'): ?>
              <span class="badge bg-success px-3 py-2"><i class="bi bi-check-circle me-1" aria-hidden="true"></i> ชำระเงินเรียบร้อย</span>
            <?php elseif ($order['status'] === 'pending' && ($order['slip_status'] ?? 'none') === 'rejected'): ?>
              <span class="badge bg-danger px-3 py-2"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i> สลิปไม่ผ่านการตรวจสอบ</span>
            <?php elseif ($order['status'] === 'pending' && ($order['slip_status'] ?? 'none') === 'uploaded'): ?>
              <span class="badge bg-info text-dark px-3 py-2"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i> รอตรวจสอบสลิป</span>
            <?php elseif ($order['status'] === 'pending'): ?>
              <span class="badge bg-warning text-dark px-3 py-2">รอชำระเงิน</span>
            <?php else: ?>
              <span class="badge bg-secondary px-3 py-2"><?= h($order['status']) ?></span>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($order['status'] === 'pending'): ?>
          <?php if (($order['slip_status'] ?? 'none') === 'rejected'): ?>
            <div role="alert" class="alert alert-danger rounded-3 mt-3 mb-0 small d-flex justify-content-between align-items-center flex-wrap gap-2">
              <div>
                <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i> สลิปการโอนเงินไม่ผ่านการตรวจสอบ</div>
                <div>กรุณาตรวจสอบยอดโอนให้ตรงตามจำนวน แล้วกดไปหน้าชำระเงินเพื่อแนบรูปสลิปที่ชัดเจนใหม่อีกครั้ง</div>
              </div>
              <a href="pay.php?c=<?= h($order['code']) ?>" class="btn btn-sm btn-danger text-nowrap">
                <i class="bi bi-upload me-1" aria-hidden="true"></i> แนบสลิปใหม่อีกครั้ง
              </a>
            </div>
          <?php else: ?>
            <div class="alert alert-warning rounded-3 mt-3 mb-0 small d-flex justify-content-between align-items-center flex-wrap gap-2">
              <span>
                <?= ($order['slip_status'] ?? 'none') === 'uploaded'
                  ? 'ระบบได้รับหลักฐานสลิปแล้ว อยู่ระหว่างรอเจ้าหน้าที่ตรวจสอบยืนยัน'
                  : 'คำสั่งซื้อนี้ยังไม่ได้ชำระเงิน กรุณาชำระผ่าน QR PromptPay เพื่อเริ่มคิวชง' ?>
              </span>
              <a href="pay.php?c=<?= h($order['code']) ?>" class="btn btn-sm btn-o">ไปหน้าชำระเงิน</a>
            </div>
          <?php endif; ?>
        <?php elseif ($order['fulfillment_status'] === 'cancelled'): ?>
          <div class="alert alert-danger rounded-3 mt-3 mb-0" role="alert">คำสั่งซื้อนี้ถูกยกเลิก</div>
        <?php else: ?>

          <?php if ($order['fulfillment_status'] === 'ready'): ?>
            <div id="readyAlertBox" class="pickup-ready-spotlight mt-3" role="status" aria-live="polite">
              <div class="pickup-ready-icon">
                <i class="bi bi-bell-fill" aria-hidden="true"></i>
              </div>
              <div class="flex-grow-1">
                <div class="fw-bold fs-5 text-success mb-1">เครื่องดื่มของคุณพร้อมเสิร์ฟแล้ว!</div>
                <div class="small text-dark">เชิญไปรับเครื่องดื่มที่เคาน์เตอร์ และกดปุ่มด้านล่างเพื่อแสดงหมายเลขออเดอร์ให้พนักงาน</div>
              </div>
              <button type="button" class="btn btn-pickup-pass" data-bs-toggle="modal" data-bs-target="#pickupTicketModal">
                <i class="bi bi-ticket-detailed-fill me-1" aria-hidden="true"></i> เปิดหน้าหมายเลขออเดอร์ยื่นให้พนักงาน
              </button>
            </div>
          <?php elseif (in_array($order['fulfillment_status'], ['waiting', 'preparing'], true)): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 p-3 rounded-3" style="background:var(--o-soft)">
              <div class="small">
                <i class="bi bi-cup-hot-fill me-1" style="color:var(--o1)" aria-hidden="true"></i>
                <b><?= $order['fulfillment_status'] === 'preparing' ? 'บาริสต้ากำลังชงเครื่องดื่มของคุณ...' : 'รับออเดอร์แล้ว กำลังรอคิวชงเครื่องดื่ม' ?></b>
                <div class="text-muted">
                  <?= $aheadCount > 0 ? "ยังมีคิวก่อนหน้าคุณ {$aheadCount} ออเดอร์ · " : 'กำลังถึงคิวของคุณแล้ว · ' ?>เมื่อเสร็จระบบจะแจ้งเตือนให้มารับทันที
                </div>
              </div>
              <button type="button" class="btn btn-sm btn-outline-o" data-bs-toggle="modal" data-bs-target="#pickupTicketModal">
                <i class="bi bi-ticket-perforated me-1" aria-hidden="true"></i> ดูบัตรคิว #<?= h($order['code']) ?>
              </button>
            </div>
          <?php elseif ($order['fulfillment_status'] === 'completed'): ?>
            <div class="alert alert-secondary rounded-3 text-center mt-3 mb-2 small">
              <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> ส่งมอบเครื่องดื่มออเดอร์ <b>#<?= h($order['code']) ?></b> เรียบร้อยแล้ว ขอบคุณที่ใช้บริการครับ
            </div>
          <?php endif; ?>

          <div class="track-steps mb-1" id="stepWrap">
            <?php $i = 1;
            foreach ($fulSteps as $k => $info):
              $cls = $curStep > $i ? 'done' : ($curStep === $i ? 'active' : '');
            ?>
              <div class="track-step <?= $cls ?> <?= ($k === 'ready' && $order['fulfillment_status'] === 'ready') ? 'step-ready-now' : '' ?>" data-step="<?= $i ?>">
                <div class="track-dot"><i class="bi <?= $curStep > $i ? 'bi-check-lg' : $info['icon'] ?>" aria-hidden="true"></i></div>
                <div class="small fw-semibold lh-sm px-1"><?= h($info['label']) ?></div>
              </div>
            <?php $i++;
            endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <!-- Right Column: Sticky Order Breakdown & Quick Ticket CTA -->
      <aside class="surface-card p-4" aria-label="รายละเอียดเครื่องดื่มที่สั่ง">
        <h3 class="h6 fw-bold mb-3 pb-2 border-bottom">รายละเอียดเครื่องดื่ม (<?= $totalCups ?> แก้ว)</h3>
        <ul class="list-unstyled mb-3">
          <?php foreach ($items as $it): ?>
            <li class="d-flex justify-content-between py-2 border-bottom small">
              <span><b class="text-dark"><?= h($it['name']) ?></b> <span class="text-muted">(หวาน <?= h($it['sweetness']) ?>)</span> × <?= (int)$it['qty'] ?></span>
              <span class="fw-semibold text-dark">฿<?= baht_int($it['price'] * $it['qty']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if (!empty($order['note'])): ?>
          <div class="small text-muted mb-2"><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>หมายเหตุ: <?= h($order['note']) ?></div>
        <?php endif; ?>
        <div class="d-flex justify-content-between align-items-center fw-bold pt-2 mb-3">
          <span>ยอดชำระสุทธิ</span>
          <span class="price fs-5">฿<?= baht($order['pay_amount']) ?></span>
        </div>

        <div class="d-grid gap-2">
          <?php if ($order['status'] === 'paid' && $order['fulfillment_status'] !== 'cancelled'): ?>
            <button type="button" class="btn <?= $order['fulfillment_status'] === 'ready' ? 'btn-success' : 'btn-o' ?>" data-bs-toggle="modal" data-bs-target="#pickupTicketModal">
              <i class="bi bi-ticket-detailed-fill me-1" aria-hidden="true"></i> เปิดหน้าบัตรคิว #<?= h($order['code']) ?>
            </button>
          <?php elseif ($order['status'] === 'pending'): ?>
            <a href="pay.php?c=<?= h($order['code']) ?>" class="btn btn-o">
              <i class="bi bi-qr-code-scan me-1" aria-hidden="true"></i> ไปหน้าชำระเงิน
            </a>
          <?php endif; ?>
          <a href="index.php" class="btn btn-outline-o">สั่งเครื่องดื่มเพิ่ม</a>
        </div>
      </aside>

    </div>

    <?php if ($order['status'] === 'paid' && $order['fulfillment_status'] !== 'cancelled'): ?>
      <!-- Digital Pickup Ticket Modal for handing / showing to Staff -->
      <div class="modal fade" id="pickupTicketModal" tabindex="-1" aria-hidden="true" aria-labelledby="pickupTicketTitle">
        <div class="modal-dialog modal-dialog-centered" style="max-width:440px">
          <div class="modal-content border-0 shadow-lg overflow-hidden" style="border-radius:22px">
            <div class="pickup-ticket-head <?= $order['fulfillment_status'] === 'ready' ? 'is-ready' : '' ?>">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="badge bg-white text-dark px-3 py-1 rounded-pill">
                  <i class="bi bi-cup-hot-fill me-1" style="color:var(--o1)" aria-hidden="true"></i> <?= h($shopName) ?>
                </span>
                <button type="button" class="btn-close btn-close-white modal-close-btn" data-bs-dismiss="modal" aria-label="ปิด"></button>
              </div>
              <div class="pickup-ticket-status" id="pickupTicketTitle">
                <?php if ($order['fulfillment_status'] === 'ready'): ?>
                  <i class="bi bi-bell-fill me-1"></i> พร้อมรับเครื่องดื่มแล้ว · ยื่นหน้าจอนี้ให้พนักงาน
                <?php elseif ($order['fulfillment_status'] === 'preparing'): ?>
                  <i class="bi bi-hourglass-split me-1"></i> กำลังชงเครื่องดื่ม · รอเรียกคิว
                <?php elseif ($order['fulfillment_status'] === 'completed'): ?>
                  <i class="bi bi-check2-circle me-1"></i> รับเครื่องดื่มเรียบร้อยแล้ว
                <?php else: ?>
                  <i class="bi bi-receipt me-1"></i> บัตรคิวรับเครื่องดื่ม (ชำระเงินแล้ว)
                <?php endif; ?>
              </div>
            </div>

            <div class="modal-body p-4 text-center bg-white">
              <div class="small text-muted fw-semibold">หมายเลขออเดอร์รับสินค้า</div>
              <div class="pickup-ticket-code my-1">#<?= h($order['code']) ?></div>
              <div class="mb-2">
                <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 small" data-copy-code="<?= h($order['code']) ?>" aria-label="คัดลอกรหัสออเดอร์ <?= h($order['code']) ?>">
                  <i class="bi bi-clipboard me-1" aria-hidden="true"></i> คัดลอกรหัส #<?= h($order['code']) ?>
                </button>
              </div>
              <?php if (in_array($order['fulfillment_status'], ['ready', 'completed'], true)): ?>
                <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill small mb-3" style="background:#f0fdf4;color:#15803d">
                  <i class="bi bi-patch-check-fill" aria-hidden="true"></i> <?= $order['fulfillment_status'] === 'ready' ? 'พร้อมรับแล้ว!' : 'ส่งมอบแล้ว' ?> · ฿<?= baht($order['pay_amount']) ?> · รวม <?= $totalCups ?> แก้ว
                </div>
              <?php else: ?>
                <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill small mb-3" style="background:var(--o-soft);color:var(--o-dark)">
                  <i class="bi bi-hourglass-split" aria-hidden="true"></i> ยังไม่ถึงคิวรับ · กรุณารอสักครู่ (<?= $totalCups ?> แก้ว)
                </div>
              <?php endif; ?>

              <div class="text-start p-3 rounded-3 mb-3" style="background:var(--o-soft)">
                <div class="d-flex justify-content-between small text-muted mb-2 pb-1 border-bottom">
                  <span>ผู้รับ: <b class="text-dark"><?= h($order['customer_name'] ?: 'ลูกค้าทั่วไป') ?></b></span>
                  <span><?= date('H:i น.', strtotime($order['created_at'])) ?></span>
                </div>
                <?php foreach ($items as $it): ?>
                  <div class="d-flex justify-content-between align-items-center py-1 small">
                    <span><b><?= h($it['name']) ?></b> <span class="text-muted">(หวาน <?= h($it['sweetness']) ?>)</span></span>
                    <span class="badge rounded-pill" style="background:var(--o1);color:#fff">× <?= (int)$it['qty'] ?></span>
                  </div>
                <?php endforeach; ?>
                <?php if (!empty($order['note'])): ?>
                  <div class="small text-danger mt-2 pt-1 border-top"><i class="bi bi-chat-dots me-1"></i> <?= h($order['note']) ?></div>
                <?php endif; ?>
              </div>

              <button type="button" class="btn btn-outline-secondary w-100 rounded-pill py-2" data-bs-dismiss="modal">
                ปิดหน้าต่างบัตรคิว
              </button>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>

  <?php endif; ?>
</div>

<?php if ($order && $order['fulfillment_status'] !== 'completed' && $order['fulfillment_status'] !== 'cancelled'): ?>
  <?= js_data('trackData', [
      'code' => $order['code'],
      'status' => $order['status'],
      'slipStatus' => $order['slip_status'] ?? 'none',
      'step' => (int)$curStep,
      'openTicket' => $openTicketOnLoad,
  ]) ?>
<?php elseif ($openTicketOnLoad): ?>
  <?= js_data('trackData', [
      'code' => $order['code'],
      'status' => $order['status'],
      'slipStatus' => $order['slip_status'] ?? 'none',
      'step' => (int)$curStep,
      'openTicket' => true,
      'noPoll' => true,
  ]) ?>
<?php endif; ?>

<?php site_footer(); ?>
