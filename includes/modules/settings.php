<?php
require_once __DIR__ . '/../backoffice_layout.php';
$portal = defined('CURRENT_PORTAL') ? CURRENT_PORTAL : 'staff';
$staff = require_portal_user($portal, 'settings');
$pdo = db();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? 'shop';

    if ($formType === 'profile') {
        $fullName = trim($_POST['my_full_name'] ?? '');
        $phone = trim($_POST['my_phone'] ?? '');
        $newPass = $_POST['my_new_password'] ?? '';

        if ($fullName === '') {
            $err = 'กรุณากรอกชื่อ-นามสกุล';
        } elseif ($phone !== '' && !preg_match('/^[0-9]{9,10}$/', $phone)) {
            $err = 'เบอร์โทรติดต่อต้องเป็นตัวเลข 9-10 หลักเท่านั้น';
        } else {
            $pdo->prepare("UPDATE users SET full_name=?, phone=? WHERE id=?")->execute([$fullName, $phone, $staff['id']]);
            if ($newPass !== '') {
                if (mb_strlen($newPass) < 8) {
                    $err = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษรขึ้นไป';
                } else {
                    $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")
                        ->execute([password_hash($newPass, PASSWORD_DEFAULT), $staff['id']]);
                }
            }
            if ($err === '') {
                $msg = 'บันทึกการตั้งค่าบัญชีผู้ใช้ของคุณเรียบร้อยแล้ว';
            }
        }
    } else {
        $upsert = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");

        $upsert->execute(['shop_open', isset($_POST['shop_open']) ? '1' : '0']);
        $upsert->execute(['shop_subtitle', trim($_POST['shop_subtitle'] ?? 'สวัสดี สั่งเครื่องดื่มได้เลย')]);
        $upsert->execute(['shop_announcement', trim($_POST['shop_announcement'] ?? '')]);
        $upsert->execute(['prep_time_min', (string)max(1, (int)($_POST['prep_time_min'] ?? 5))]);

        if (is_admin()) {
            $ppId = trim($_POST['promptpay_id'] ?? PROMPTPAY_ID);
            if (!preg_match('/^[0-9]{10,15}$/', $ppId)) {
                $err = 'เลข PromptPay รับเงินต้องเป็นตัวเลข 10-15 หลักเท่านั้น';
            } else {
                $upsert->execute(['promptpay_id', $ppId]);
            }
            $upsert->execute(['shop_name', trim($_POST['shop_name'] ?? 'เด็กคอมคอฟฟี่')]);
            $upsert->execute(['shop_brand_en', trim($_POST['shop_brand_en'] ?? 'dekcomcoffee')]);
            $upsert->execute(['account_name', trim($_POST['account_name'] ?? ACCOUNT_NAME)]);
            $upsert->execute(['order_ttl_min', (string)max(5, (int)($_POST['order_ttl_min'] ?? 15))]);
            $upsert->execute(['allow_guest_order', isset($_POST['allow_guest_order']) ? '1' : '0']);
            $upsert->execute(['demo_payment_enabled', isset($_POST['demo_payment_enabled']) ? '1' : '0']);
        }
        if ($err === '') {
            $msg = 'บันทึกการตั้งค่าร้านเรียบร้อยแล้ว';
        }
    }
}

$s = get_settings(true);
$stMe = $pdo->prepare("SELECT * FROM users WHERE id=?");
$stMe->execute([$staff['id']]);
$me = $stMe->fetch() ?: $staff;

admin_header(is_admin() ? 'ตั้งค่าระบบร้านค้า' : 'ตั้งค่าหน้าร้าน & บัญชีส่วนตัว', 'settings');
?>

<?php if ($msg): ?><div class="alert alert-success rounded-3 py-2 small"><i class="bi bi-check-circle"></i> <?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger rounded-3 py-2 small"><i class="bi bi-exclamation-circle"></i> <?= h($err) ?></div><?php endif; ?>

<div class="row g-4">
  <div class="col-12 col-lg-6 d-flex flex-column gap-4">
    <form method="post" class="panel-card">
      <input type="hidden" name="form_type" value="shop">
      <h6 class="fw-bold mb-3"><i class="bi bi-shop me-1" style="color:var(--o1)"></i> ตั้งค่าหน้าร้านประจำวัน</h6>

      <div class="p-3 rounded-3 border mb-3" style="background:var(--o-soft);border-color:var(--o-border)!important">
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="shop_open" id="shopOpenSw" style="width:2.6em;height:1.35em" <?= ($s['shop_open'] ?? '1') === '1' ? 'checked' : '' ?>>
          <label class="form-check-label fw-bold ms-2" for="shopOpenSw">เปิดรับคำสั่งซื้อออนไลน์หน้าร้าน</label>
        </div>
        <div class="small text-muted mt-1">หากปิดสวิตช์ ลูกค้าจะยังดูเมนูได้แต่ไม่สามารถกดสั่งซื้อได้ชั่วคราว</div>
      </div>

      <div class="row g-2 mb-3">
        <div class="col-md-8">
          <label class="form-label small fw-semibold">ข้อความทักทายหน้าร้าน</label>
          <input name="shop_subtitle" class="form-control" value="<?= h($s['shop_subtitle'] ?? '') ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">เวลาชงต่อแก้ว (นาที)</label>
          <input name="prep_time_min" type="number" min="1" max="60" class="form-control" value="<?= h($s['prep_time_min'] ?? '5') ?>">
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label small fw-semibold">ประกาศแจ้งลูกค้าหน้าร้าน</label>
        <textarea name="shop_announcement" class="form-control" rows="2"><?= h($s['shop_announcement'] ?? '') ?></textarea>
      </div>

      <?php if (!is_admin()): ?>
        <button class="btn btn-o w-100 py-2">บันทึกการตั้งค่าหน้าร้าน</button>
      <?php endif; ?>

      <?php if (is_admin()): ?>
        <hr class="my-4">
        <h6 class="fw-bold mb-3"><i class="bi bi-qr-code me-1" style="color:var(--o1)"></i> ตั้งค่าแบรนด์ & QR PromptPay (เฉพาะ Admin)</h6>

        <div class="row g-2 mb-2">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">ชื่อร้าน (ภาษาไทย)</label>
            <input name="shop_name" class="form-control" value="<?= h($s['shop_name'] ?? 'เด็กคอมคอฟฟี่') ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">ชื่อร้านภาษาอังกฤษ (Brand)</label>
            <input name="shop_brand_en" class="form-control" value="<?= h($s['shop_brand_en'] ?? 'dekcomcoffee') ?>">
          </div>
        </div>

        <div class="row g-2 mb-2">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">เลข PromptPay รับเงิน</label>
            <input name="promptpay_id" type="tel" data-digits-only="1" inputmode="numeric" pattern="[0-9]{10,15}" maxlength="15" class="form-control" placeholder="ตัวเลข 10, 13 หรือ 15 หลัก" value="<?= h($s['promptpay_id'] ?? PROMPTPAY_ID) ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">ชื่อบัญชีพร้อมเพย์</label>
            <input name="account_name" class="form-control" value="<?= h($s['account_name'] ?? ACCOUNT_NAME) ?>">
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-semibold">เวลาหมดอายุ QR ชำระเงิน (นาที)</label>
          <input name="order_ttl_min" type="number" min="5" max="60" class="form-control" value="<?= h($s['order_ttl_min'] ?? '15') ?>">
        </div>

        <div class="form-check form-switch mb-2">
          <input class="form-check-input" type="checkbox" name="allow_guest_order" id="guestSw" <?= ($s['allow_guest_order'] ?? '1') === '1' ? 'checked' : '' ?>>
          <label class="form-check-label small fw-semibold" for="guestSw">อนุญาตให้ลูกค้าทั่วไปสั่งโดยไม่ต้องล็อกอินสมาชิก</label>
        </div>

        <div class="form-check form-switch mb-3">
          <input class="form-check-input" type="checkbox" name="demo_payment_enabled" id="demoSw" <?= ($s['demo_payment_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
          <label class="form-check-label small fw-semibold" for="demoSw">เปิดปุ่มจำลองชำระเงินสำเร็จ (ใช้เฉพาะทดสอบระบบเท่านั้น ควรปิดเมื่อเปิดหน้าร้านจริง)</label>
        </div>

        <button class="btn btn-o w-100 py-2">บันทึกการตั้งค่าร้านทั้งหมด</button>
      <?php endif; ?>
    </form>
  </div>

  <div class="col-12 col-lg-6 d-flex flex-column gap-4">
    <form method="post" class="panel-card">
      <input type="hidden" name="form_type" value="profile">
      <h6 class="fw-bold mb-3"><i class="bi bi-person-gear me-1" style="color:var(--o1)"></i> ตั้งค่าบัญชีส่วนตัว (<?= h($me['username']) ?>)</h6>

      <div class="mb-2">
        <label class="form-label small fw-semibold">รหัสผู้ใช้</label>
        <input class="form-control bg-light" value="<?= h($me['username']) ?> (<?= strtoupper($me['role']) ?>)" disabled>
      </div>
      <div class="mb-2">
        <label class="form-label small fw-semibold">ชื่อ-นามสกุลที่แสดงบนระบบ *</label>
        <input name="my_full_name" class="form-control" value="<?= h($me['full_name']) ?>" required>
      </div>
      <div class="mb-2">
        <label class="form-label small fw-semibold">เบอร์โทรติดต่อ</label>
        <input name="my_phone" type="tel" data-digits-only="1" inputmode="numeric" pattern="[0-9]{9,10}" maxlength="10" class="form-control" placeholder="กรอกตัวเลข เช่น 0812345678" value="<?= h($me['phone']) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">เปลี่ยนรหัสผ่านใหม่ (เว้นว่างไว้หากไม่ต้องการเปลี่ยน)</label>
        <input name="my_new_password" type="password" minlength="8" class="form-control" placeholder="กรอกรหัสผ่านใหม่อย่างน้อย 8 ตัวอักษร">
      </div>
      <button class="btn btn-o w-100 py-2">บันทึกข้อมูลส่วนตัว</button>
    </form>

    <?php if (!is_admin()): ?>
      <div class="panel-card" style="background:var(--o-soft)">
        <h6 class="fw-bold mb-2"><i class="bi bi-shield-lock" style="color:var(--o1)" aria-hidden="true"></i> ข้อมูลการรับเงินของร้าน (ดูอย่างเดียว)</h6>
        <div class="small text-muted mb-1">ชื่อร้าน: <b><?= h($s['shop_name']) ?> (<?= h($s['shop_brand_en']) ?>)</b></div>
        <div class="small text-muted mb-1">พร้อมเพย์รับเงิน: <b><?= h($s['promptpay_id']) ?></b></div>
        <div class="small text-muted">ชื่อบัญชี: <b><?= h($s['account_name']) ?></b></div>
        <div class="text-muted mt-2" style="font-size:.78rem">* การแก้ไขเลขบัญชี PromptPay และชื่อแบรนด์สงวนสิทธิ์เฉพาะผู้ดูแลร้าน (Admin)</div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php admin_footer(); ?>
