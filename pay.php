<?php
require __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/promptpay.php';

$pdo = db();
$curMem = current_member();
$code = strtoupper(trim($_GET['c'] ?? ($_POST['c'] ?? '')));
$o = null;
$foreignBlocked = false;

if ($code !== '') {
    $s = $pdo->prepare('SELECT * FROM orders WHERE code=?');
    $s->execute([$code]);
    $cand = $s->fetch();
    if ($cand) {
        if (!empty($cand['member_id'])) {
            if ($curMem && (int)$cand['member_id'] === (int)$curMem['id']) {
                $o = $cand;
            } else {
                $foreignBlocked = true;
            }
        } else {
            $o = $cand;
        }
    }
}

if (!$o) {
    $httpCode = $foreignBlocked ? 403 : 404;
    $errMsg = $foreignBlocked
        ? 'คำสั่งซื้อนี้ผูกกับบัญชีสมาชิกท่านอื่น ไม่สามารถเข้าถึงข้ามบัญชีได้'
        : 'ไม่พบข้อมูลคำสั่งซื้อหมายเลขที่ระบุ อาจพิมพ์รหัสไม่ถูกต้องหรือรายการถูกลบแล้ว';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        json_out(['error' => $errMsg], $httpCode);
    }

    http_response_code($httpCode);
    site_header('ไม่พบข้อมูลคำสั่งซื้อ', '');
    ?>
    <div class="row justify-content-center py-4">
      <div class="col-12 col-md-8 col-lg-6">
        <div class="surface-card p-4 p-md-5 text-center">
          <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle"
               style="width:68px;height:68px;background:#fef2f2;color:#dc2626;font-size:1.8rem">
            <i class="bi <?= $foreignBlocked ? 'bi-shield-lock-fill' : 'bi-exclamation-circle-fill' ?>"></i>
          </div>
          <h1 class="h4 fw-bold mb-2"><?= $foreignBlocked ? 'ไม่สามารถเข้าถึงคำสั่งซื้อนี้ได้' : 'ไม่พบหมายเลขออเดอร์นี้' ?></h1>
          <p class="small text-muted mb-4"><?= h($errMsg) ?></p>
          <div class="d-flex flex-wrap gap-2 justify-content-center">
            <a href="track.php" class="btn btn-outline-o px-4">
              <i class="bi bi-search me-1"></i> ค้นหาสถานะออเดอร์
            </a>
            <a href="index.php" class="btn btn-o px-4">
              <i class="bi bi-grid me-1"></i> กลับหน้าเมนูเครื่องดื่ม
            </a>
          </div>
        </div>
      </div>
    </div>
    <?php
    site_footer();
    exit;
}

// Cancel unpaid pending order and return items to restore into client cart
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'cancel_and_edit') {
    if ($o['status'] !== 'pending') {
        json_out(['error' => 'ไม่สามารถยกเลิกหรือแก้ไขได้ เนื่องจากสถานะคำสั่งซื้อเปลี่ยนไปแล้ว'], 400);
    }
    if (($o['slip_status'] ?? 'none') === 'uploaded') {
        json_out(['error' => 'คำสั่งซื้อนี้อยู่ระหว่างรอเจ้าหน้าที่ตรวจสอบสลิป ไม่สามารถยกเลิกได้'], 400);
    }

    $itSt = $pdo->prepare("
        SELECT oi.product_id AS id, oi.name, oi.price, oi.sweetness, oi.qty, COALESCE(p.stock, 20) AS stock
        FROM order_items oi
        LEFT JOIN products p ON p.id = oi.product_id
        WHERE oi.order_id = ?
    ");
    $itSt->execute([$o['id']]);
    $restoreCart = [];
    foreach ($itSt->fetchAll() as $r) {
        $maxStock = max(1, (int)$r['stock']);
        $restoreCart[] = [
            'id' => (int)$r['id'],
            'name' => (string)$r['name'],
            'price' => (float)$r['price'],
            'sweetness' => (string)$r['sweetness'],
            'qty' => min((int)$r['qty'], $maxStock),
            'stock' => $maxStock,
        ];
    }

    $pdo->prepare("UPDATE orders SET status='cancelled', fulfillment_status='cancelled' WHERE id=? AND status='pending'")
        ->execute([$o['id']]);

    if (!$curMem && !empty($_SESSION['guest_order_codes']) && is_array($_SESSION['guest_order_codes'])) {
        $_SESSION['guest_order_codes'] = array_values(array_filter(
            $_SESSION['guest_order_codes'],
            fn($x) => strtoupper((string)$x) !== $o['code']
        ));
    }

    json_out([
        'ok' => true,
        'restore_cart' => $restoreCart,
        'customer' => [
            'name' => (string)$o['customer_name'],
            'phone' => (string)$o['customer_phone'],
            'note' => (string)$o['note'],
        ],
    ]);
}

// Handle Demo / Test PromptPay instant confirmation (disabled by default; Admin opt-in only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'demo_pay') {
    if (setting('demo_payment_enabled', '0') !== '1') {
        json_out(['error' => 'โหมดจำลองการชำระเงินถูกปิดอยู่'], 403);
    }
    if ($o['status'] === 'pending' || $o['status'] === 'late') {
        $now = date('Y-m-d H:i:s');
        $dedupe = sha1('demo|' . $o['id'] . '|' . $o['code']);
        $pdo->prepare("INSERT IGNORE INTO payments (amount, paid_at, balance, trans_id, source, dedupe_key, matched_order_id) VALUES (?,?, '0.00', ?, 'qr_promptpay', ?, ?)")
            ->execute([$o['pay_amount'], $now, 'QR-' . $o['code'], $dedupe, $o['id']]);
        $payId = (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE orders SET status='paid', paid_at=?, payment_id=COALESCE(NULLIF(?,0), payment_id), payment_method='promptpay_qr', slip_status=IF(slip_status='uploaded','verified',slip_status) WHERE id=?")
            ->execute([$now, $payId, $o['id']]);
        deduct_order_stock($pdo, (int)$o['id'], $o['code']);
        create_paid_notification($pdo, (int)$o['id'], $o['code'], (float)$o['pay_amount'], (string)$o['customer_name'], 'paid');
    }
    json_out(['ok' => true, 'status' => 'paid', 'code' => $o['code']]);
}

$it = $pdo->prepare('SELECT * FROM order_items WHERE order_id=?');
$it->execute([$o['id']]);
$items = $it->fetchAll();

$totalCups = 0;
foreach ($items as $itRow) {
    $totalCups += (int)$itRow['qty'];
}

$ppId = setting('promptpay_id', PROMPTPAY_ID);
$accName = setting('account_name', ACCOUNT_NAME);
$qrPayload = promptpay_payload($ppId, (float)$o['pay_amount']);
$demoEnabled = setting('demo_payment_enabled', '0') === '1';
$slipStatus = $o['slip_status'] ?? 'none';

site_header('ชำระเงินออเดอร์ #' . $o['code'], '');
?>

<div class="pay-shell py-1">

  <!-- Pending Payment View: All-in-One 2-Column Desktop QR Workspace -->
  <div id="wait" style="display:<?= $o['status'] === 'pending' ? 'block' : 'none' ?>">
    <div class="pay-desktop-grid">

      <!-- Left Column: Official Thai QR Payment · PromptPay Formal Card -->
      <section class="thaiqr-card" aria-label="คิวอาร์โค้ดมาตรฐาน Thai QR Payment พร้อมเพย์">
        <div class="thaiqr-header">
          <svg width="28" height="28" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <rect width="36" height="36" rx="7" fill="#ffffff"/>
            <rect x="5" y="5" width="10" height="10" rx="2" stroke="#113566" stroke-width="2.6"/>
            <rect x="8.2" y="8.2" width="3.6" height="3.6" rx="0.8" fill="#113566"/>
            <rect x="21" y="5" width="10" height="10" rx="2" stroke="#113566" stroke-width="2.6"/>
            <rect x="24.2" y="8.2" width="3.6" height="3.6" rx="0.8" fill="#00a6e6"/>
            <rect x="5" y="21" width="10" height="10" rx="2" stroke="#113566" stroke-width="2.6"/>
            <rect x="8.2" y="24.2" width="3.6" height="3.6" rx="0.8" fill="#113566"/>
            <path d="M21 21h4v4h-4v-4zm6 0h4v10h-4V21zm-6 6h4v4h-4v-4z" fill="#fc642d"/>
          </svg>
          <span class="thaiqr-header-title">THAI QR PAYMENT</span>
        </div>

        <div class="thaiqr-promptpay-bar">
          <div class="thaiqr-promptpay-badge" aria-label="PromptPay พร้อมเพย์">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <rect x="1.5" y="2.5" width="21" height="19" rx="4" stroke="#003d6b" stroke-width="2"/>
              <path d="M7 8.5h5.2l3.3 3.5-3.3 3.5H7l3.2-3.5L7 8.5z" fill="#003d6b"/>
              <path d="M12.2 8.5h3.3L18.8 12l-3.3 3.5h-3.3l3.3-3.5-3.3-3.5z" fill="#00a6e6"/>
            </svg>
            <span style="font-weight:700;color:#003d6b;font-size:.9rem;letter-spacing:.02em">PromptPay</span>
            <span style="color:#94a3b8">|</span>
            <span style="font-weight:700;color:#003d6b;font-size:.88rem">พร้อมเพย์</span>
          </div>
        </div>

        <div class="thaiqr-body">
          <div class="thaiqr-viewfinder">
            <span class="thaiqr-corner tl" aria-hidden="true"></span>
            <span class="thaiqr-corner tr" aria-hidden="true"></span>
            <span class="thaiqr-corner bl" aria-hidden="true"></span>
            <span class="thaiqr-corner br" aria-hidden="true"></span>
            <div id="qrCanvasWrap"></div>
          </div>

          <div class="thaiqr-merchant-box">
            <div class="small fw-bold text-dark d-flex align-items-center justify-content-center gap-1">
              <i class="bi bi-patch-check-fill text-success" aria-hidden="true"></i>
              <span>ชื่อบัญชี: <?= h($accName) ?></span>
            </div>
            <div class="small text-secondary d-flex flex-wrap align-items-center justify-content-center gap-2 mt-1">
              <span>รหัสพร้อมเพย์: <b class="text-dark"><?= h($ppId) ?></b></span>
              <button type="button" class="btn btn-sm btn-white bg-white border rounded-pill px-2 py-0" style="font-size:.75rem" data-copy-code="<?= h($ppId) ?>" aria-label="คัดลอกเลขพร้อมเพย์ <?= h($ppId) ?>">
                <i class="bi bi-clipboard" aria-hidden="true"></i> คัดลอก
              </button>
            </div>
            <div class="text-muted mt-1" style="font-size:.76rem">รหัสอ้างอิงร้านค้า (Ref): <b class="text-dark">#<?= h($o['code']) ?></b></div>
          </div>

          <div class="w-100">
            <div class="small text-muted" style="font-size:.78rem">ยอดชำระสุทธิ (บาท)</div>
            <div class="thaiqr-amount mb-1">฿<?= baht($o['pay_amount']) ?></div>
            <?php if ((float)$o['pay_amount'] !== (float)$o['base_amount']): ?>
              <div class="pay-satang-pill d-inline-block mb-2">
                <i class="bi bi-shield-check me-1" aria-hidden="true"></i>โอนตรงยอดรวมเศษสตางค์เพื่อยืนยันอัตโนมัติ
              </div>
            <?php endif; ?>

            <div class="thaiqr-bank-strip">
              <i class="bi bi-bank2" style="color:#113566" aria-hidden="true"></i>
              <span>รองรับสแกนจ่ายผ่าน Mobile Banking ทุกธนาคาร</span>
            </div>

            <button type="button" id="downloadQrBtn" class="btn btn-outline-o w-100 py-2">
              <i class="bi bi-download me-1" aria-hidden="true"></i> บันทึกรูป Thai QR PromptPay
            </button>
            <div id="dlMsg" role="status" aria-live="polite" class="small text-success fw-medium mt-2 d-none">
              <i class="bi bi-check-circle-fill" aria-hidden="true"></i> บันทึกรูป QR แล้ว เปิดแอปธนาคารสแกนจากอัลบั้มได้เลย
            </div>
          </div>
        </div>
      </section>

      <!-- Right Column: Order Code, Countdown, Verification Guide, Drinks List & Actions -->
      <section class="surface-card pay-detail-card" aria-label="รายละเอียดคำสั่งซื้อและสถานะการชำระเงิน">
        <div class="pay-header-row">
          <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
              <h1 class="h4 fw-bold mb-0">ชำระเงินออเดอร์ #<?= h($o['code']) ?></h1>
              <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 py-0 small" data-copy-code="<?= h($o['code']) ?>" aria-label="คัดลอกรหัสออเดอร์ <?= h($o['code']) ?>" title="คัดลอกรหัสออเดอร์">
                <i class="bi bi-clipboard" aria-hidden="true"></i> คัดลอกรหัส
              </button>
            </div>
            <div class="small text-muted mt-1">
              ผู้สั่ง: <b class="text-dark"><?= h($o['customer_name'] ?: 'ลูกค้าหน้าร้าน') ?></b>
              <?= !empty($o['customer_phone']) ? ' · โทร ' . h($o['customer_phone']) : '' ?>
              · สั่งเมื่อ <?= date('H:i น.', strtotime($o['created_at'])) ?>
            </div>
          </div>

          <div class="pay-timer-pill" role="status" aria-live="polite">
            <div class="spinner-border spinner-border-sm" style="color:var(--o1)" aria-hidden="true"></div>
            <span class="fw-medium" id="waitLabel">
              <?php
              if ($slipStatus === 'uploaded') {
                  echo 'รอตรวจสลิป';
              } elseif ($slipStatus === 'rejected') {
                  echo 'สลิปไม่ผ่าน · แนบใหม่ภายใน';
              } else {
                  echo 'ชำระภายใน';
              }
              ?>
            </span>
            <b id="cd" style="color:var(--o1)"></b>
          </div>
        </div>

        <div id="slipRejectedAlert" role="alert" class="alert alert-danger rounded-3 text-start small mb-0 <?= $slipStatus === 'rejected' ? '' : 'd-none' ?>">
          <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i> สลิปการโอนเงินไม่ผ่านการตรวจสอบ</div>
          <div>กรุณาตรวจสอบยอดโอนให้ตรง <b>฿<?= baht($o['pay_amount']) ?></b> แล้วแนบรูปสลิปที่ชัดเจนใหม่อีกครั้งด้านล่าง</div>
        </div>

        <div class="pay-trust-steps" aria-label="ขั้นตอนการชำระเงินที่ปลอดภัย">
          <div class="pay-trust-step">
            <b><i class="bi bi-qr-code-scan me-1" aria-hidden="true"></i>สแกนแอปธนาคาร</b>
            เปิดแอปธนาคารใดก็ได้เพื่อสแกน QR
          </div>
          <div class="pay-trust-step">
            <b><i class="bi bi-person-check me-1" aria-hidden="true"></i>เช็กชื่อและยอดโอน</b>
            ตรวจชื่อบัญชีและยอด ฿<?= baht($o['pay_amount']) ?>
          </div>
          <div class="pay-trust-step">
            <b><i class="bi bi-lightning-charge me-1" aria-hidden="true"></i>รับคิวชงอัตโนมัติ</b>
            โอนสำเร็จหน้าจอเปลี่ยนเป็นบัตรคิวทันที
          </div>
        </div>

        <div class="pay-items-section">
          <div class="d-flex justify-content-between align-items-center small fw-bold text-dark mb-2 pb-2 border-bottom">
            <span><i class="bi bi-cup-hot me-1" style="color:var(--o1)" aria-hidden="true"></i>รายการเครื่องดื่ม (<?= count($items) ?> รายการ · <?= $totalCups ?> แก้ว)</span>
            <span class="text-muted fw-normal">ค่าเครื่องดื่ม ฿<?= baht_int($o['base_amount']) ?></span>
          </div>
          <div class="pay-items-list">
            <?php foreach ($items as $i): ?>
              <div class="d-flex justify-content-between align-items-center small text-secondary py-1">
                <span><b class="text-dark"><?= h($i['name']) ?></b> (หวาน <?= h($i['sweetness']) ?>) × <?= (int)$i['qty'] ?></span>
                <span class="fw-semibold text-dark">฿<?= baht_int($i['price'] * $i['qty']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
          <?php if (!empty($o['note'])): ?>
            <div class="small text-muted mt-2 pt-2 border-top">
              <i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>หมายเหตุถึงบาริสต้า: <?= h($o['note']) ?>
            </div>
          <?php endif; ?>
          <div class="pt-2 mt-2 border-top">
            <?php if ((float)$o['pay_amount'] !== (float)$o['base_amount']): ?>
              <div class="d-flex justify-content-between align-items-center small text-muted mb-1">
                <span>เศษสตางค์ยืนยันยอดโอนอัตโนมัติ</span>
                <span>+฿<?= number_format((float)$o['pay_amount'] - (float)$o['base_amount'], 2) ?></span>
              </div>
            <?php endif; ?>
            <div class="d-flex justify-content-between align-items-center fw-bold">
              <span>ยอดโอนตาม QR PromptPay สุทธิ</span>
              <span class="price fs-5">฿<?= baht($o['pay_amount']) ?></span>
            </div>
          </div>
        </div>

        <div class="pay-footer-group">
          <div class="pay-actions-row">
            <div id="cancelEditWrap" class="<?= $slipStatus === 'uploaded' ? 'd-none' : '' ?>">
              <button type="button" id="cancelEditOrderBtn" class="btn btn-sm btn-outline-danger rounded-3 px-3 py-2">
                <i class="bi bi-arrow-left-circle me-1" aria-hidden="true"></i> ยกเลิก / กลับไปแก้ไขตะกร้า
              </button>
              <div id="cancelEditErr" role="alert" aria-live="assertive" class="small text-danger mt-1"></div>
            </div>
            <?php if ($demoEnabled): ?>
              <button type="button" id="demoPayBtn" class="btn btn-sm btn-outline-secondary py-2 px-3">
                <i class="bi bi-wrench-adjustable me-1" aria-hidden="true"></i> จำลองชำระสำเร็จ (Sandbox)
              </button>
            <?php endif; ?>
          </div>

          <div>
            <details id="slipAccordion" class="pay-slip-disclosure" <?= in_array($slipStatus, ['uploaded', 'rejected'], true) ? 'open' : '' ?>>
              <summary class="small fw-semibold" style="cursor:pointer;color:var(--o1)">
                <i class="bi bi-file-earmark-image me-1" aria-hidden="true"></i>โอนเงินแล้วแต่ระบบยังไม่ตัดยอด? แนบสลิปธนาคารที่นี่
              </summary>
              <form id="sf" class="mt-2 pt-1">
                <label for="slipFileInput" class="small fw-medium text-muted mb-1">เลือกรูปสลิป (JPG, PNG, WEBP ไม่เกิน 5MB)</label>
                <div class="d-flex gap-2">
                  <input type="file" id="slipFileInput" name="slip" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm" required>
                  <input type="hidden" name="c" value="<?= h($o['code']) ?>">
                  <button type="submit" id="slipSubmitBtn" class="btn btn-sm btn-outline-o text-nowrap">อัปโหลดสลิป</button>
                </div>
                <div id="slipPreviewWrap" class="mt-2 d-none"></div>
                <div id="sm" role="status" aria-live="polite" class="small mt-2 fw-medium"></div>
              </form>
            </details>

            <details class="small text-muted mt-2">
              <summary class="fw-medium" style="cursor:pointer">หากเผลอโอนหลัง QR หมดเวลา หรือปิดหน้านี้ไปแล้วทำอย่างไร?</summary>
              <div class="mt-1">ไม่ต้องกังวล หากโอนเงินแล้วสามารถแจ้งรหัส <b>#<?= h($o['code']) ?></b> กับพนักงานหน้าเคาน์เตอร์ หรือเปิดหน้า "ติดตามออเดอร์" เพื่อตรวจสอบสถานะได้ตลอดเวลา</div>
            </details>
          </div>
        </div>
      </section>

    </div>
  </div>

  <!-- Paid / Success View: Clean 2-Column Desktop Confirmation -->
  <div id="ok" role="status" aria-live="polite" style="display:<?= $o['status'] === 'paid' ? 'block' : 'none' ?>">
    <div class="pay-success-grid">
      <section class="surface-card p-4 text-center">
        <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle bg-success bg-opacity-10 text-success" style="width:68px;height:68px;font-size:1.9rem" aria-hidden="true">
          <i class="bi bi-check-lg"></i>
        </div>
        <h1 class="h3 fw-bold text-success mb-1">ชำระเงินเรียบร้อยแล้ว</h1>
        <div class="small text-muted mb-3">ส่งคำสั่งซื้อไปยังฝ่ายเตรียมเครื่องดื่มแล้ว</div>

        <div class="p-3 rounded-3" style="background:var(--o-soft)">
          <div class="small fw-semibold text-secondary">หมายเลขออเดอร์สำหรับรับสินค้า</div>
          <div class="display-5 fw-bold price my-1" id="paidOrderCode">#<?= h($o['code']) ?></div>
          <button type="button" class="btn btn-sm btn-outline-o rounded-pill px-3 mt-1" data-copy-code="<?= h($o['code']) ?>" aria-label="คัดลอกรหัสออเดอร์ <?= h($o['code']) ?>">
            <i class="bi bi-clipboard me-1" aria-hidden="true"></i> คัดลอกรหัส #<?= h($o['code']) ?>
          </button>
          <div class="small text-muted mt-2">แจ้งหมายเลขนี้เมื่อสถานะเป็น <b>พร้อมรับสินค้า</b></div>
        </div>
      </section>

      <section class="surface-card p-4">
        <h2 class="h6 fw-bold mb-3 pb-2 border-bottom">รายการที่ชำระแล้ว (<?= $totalCups ?> แก้ว)</h2>
        <ul class="list-unstyled small mb-3">
          <?php foreach ($items as $i): ?>
            <li class="d-flex justify-content-between py-2 border-bottom">
              <span><b><?= h($i['name']) ?></b> <span class="text-muted">(ความหวาน <?= h($i['sweetness']) ?>)</span></span>
              <b>× <?= (int)$i['qty'] ?> แก้ว</b>
            </li>
          <?php endforeach ?>
          <li class="d-flex justify-content-between pt-3 fw-bold fs-6">
            <span>ยอดชำระสุทธิ</span>
            <span class="price">฿<?= baht($o['pay_amount']) ?></span>
          </li>
        </ul>

        <div class="d-grid gap-2">
          <a href="track.php?c=<?= h($o['code']) ?>" class="btn btn-o py-2">
            <i class="bi bi-clock-history me-1" aria-hidden="true"></i> ตรวจสอบสถานะการเตรียมเครื่องดื่ม
          </a>
          <a href="index.php" class="btn btn-outline-o py-2">กลับหน้าเมนูเครื่องดื่ม</a>
        </div>
      </section>
    </div>
  </div>

  <!-- Expired / Cancelled View -->
  <div id="bad" role="alert" aria-live="polite" style="display:<?= in_array($o['status'], ['expired', 'late', 'cancelled'], true) ? 'block' : 'none' ?>">
    <div class="row justify-content-center">
      <div class="col-12 col-md-8 col-lg-6">
        <section class="surface-card p-4 p-md-5 text-center">
          <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle bg-secondary bg-opacity-10 text-secondary" style="width:68px;height:68px;font-size:1.8rem" aria-hidden="true">
            <i class="bi bi-clock-history"></i>
          </div>
          <h1 class="h5 fw-bold">ไม่สามารถทำรายการต่อได้</h1>
          <p id="badtxt" class="text-muted small mb-4">
            <?= $o['status'] === 'late'
                ? 'ตรวจพบการโอนหลังเวลาที่กำหนด กรุณารอเจ้าหน้าที่ตรวจสอบยืนยัน'
                : ($o['status'] === 'cancelled' ? 'คำสั่งซื้อนี้ถูกยกเลิกแล้ว' : 'คำสั่งซื้อหมดเวลาชำระเงิน กรุณาทำรายการสั่งซื้อใหม่อีกครั้ง') ?>
          </p>
          <div class="d-flex gap-2 justify-content-center">
            <a href="track.php?c=<?= h($o['code']) ?>" class="btn btn-outline-o">ตรวจสอบสถานะ</a>
            <a href="index.php" class="btn btn-o">สร้างคำสั่งซื้อใหม่</a>
          </div>
        </section>
      </div>
    </div>
  </div>

</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<?= js_data('payData', [
  'code' => $o['code'],
  'qrPayload' => $qrPayload,
  'shopTitle' => setting('shop_name', 'เด็กคอมคอฟฟี่') . ' (' . setting('shop_brand_en', 'dekcomcoffee') . ')',
  'ppId' => $ppId,
  'accName' => $accName,
  'payAmount' => baht($o['pay_amount']),
  'expiresAt' => date('c', strtotime($o['expires_at'])),
  'slipStatus' => $slipStatus,
]) ?>

<?php site_footer(); ?>
