<?php
require __DIR__ . '/includes/layout.php';
if (current_member()) {
    header('Location: profile.php');
    exit;
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $pass = $_POST['password'] ?? '';
    $pass2 = $_POST['password2'] ?? '';

    if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        $err = 'ชื่อผู้ใช้ต้องเป็นภาษาอังกฤษหรือตัวเลข 3-30 ตัวอักษร';
    } elseif (!preg_match('/^[0-9]{9,10}$/', $phone)) {
        $err = 'กรุณากรอกหมายเลขโทรศัพท์เป็นตัวเลข 9-10 หลักเท่านั้น';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/', $email)) {
        $err = 'กรุณากรอกอีเมลให้อยู่ในรูปแบบที่ถูกต้อง เช่น name@example.com';
    } elseif (mb_strlen($pass) < 8) {
        $err = 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษรขึ้นไป';
    } elseif ($pass !== $pass2) {
        $err = 'รหัสผ่านทั้งสองช่องไม่ตรงกัน';
    } else {
        $chk = db()->prepare("SELECT id FROM users WHERE username=?");
        $chk->execute([$username]);
        if ($chk->fetch()) {
            $err = 'ชื่อผู้ใช้นี้ถูกใช้งานแล้ว';
        } else {
            $st = db()->prepare("INSERT INTO users (username, full_name, phone, email, password_hash, role, active) VALUES (?,?,?,?,?,'member',1)");
            $st->execute([$username, $username, $phone, $email, password_hash($pass, PASSWORD_DEFAULT)]);
            $newMemberId = (int)db()->lastInsertId();
            session_regenerate_id(true);
            claim_guest_orders_for_member($newMemberId);
            $_SESSION['member_id'] = $newMemberId;
            header('Location: index.php');
            exit;
        }
    }
}

site_header('ลงทะเบียนสมาชิกใหม่', 'register');
?>

<div class="row justify-content-center py-3 py-lg-4">
  <div class="col-12 col-md-9 col-lg-6">
    <div class="surface-card p-4 p-md-5">
      <div class="mb-4 pb-3 border-bottom">
        <h1 class="h4 fw-bold mb-1">ลงทะเบียนสมาชิกใหม่</h1>
        <div class="small text-muted">สร้างบัญชีสมาชิกเพื่อความสะดวกในการสั่งซื้อและติดตามสถานะออเดอร์</div>
      </div>

      <?php if ($err): ?>
        <div class="alert alert-danger py-2 small" role="alert"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i> <?= h($err) ?></div>
      <?php endif; ?>

      <form method="post">
        <div class="row g-3">
          <div class="col-12">
            <label for="regUsername" class="form-label small fw-semibold">ชื่อผู้ใช้งาน (Username) *</label>
            <input id="regUsername" name="username" autocomplete="username" class="form-control" placeholder="ภาษาอังกฤษหรือตัวเลข 3-30 ตัวอักษร" pattern="[a-zA-Z0-9_]{3,30}" minlength="3" maxlength="30" value="<?= h($_POST['username'] ?? '') ?>" required>
          </div>
          <div class="col-md-6">
            <label for="regPhone" class="form-label small fw-semibold">หมายเลขโทรศัพท์ *</label>
            <input id="regPhone" name="phone" type="tel" autocomplete="tel" data-digits-only="1" inputmode="numeric" pattern="[0-9]{9,10}" minlength="9" maxlength="10" class="form-control" placeholder="กรอกตัวเลข เช่น 0812345678" title="กรอกเฉพาะตัวเลข 9-10 หลัก" value="<?= h($_POST['phone'] ?? '') ?>" required>
          </div>
          <div class="col-md-6">
            <label for="regEmail" class="form-label small fw-semibold">อีเมล *</label>
            <input id="regEmail" name="email" type="email" autocomplete="email" pattern="^[^\s@]+@[^\s@]+\.[^\s@]{2,}$" class="form-control" placeholder="name@example.com" title="กรุณากรอกอีเมลให้ถูกต้อง เช่น name@example.com" value="<?= h($_POST['email'] ?? '') ?>" required>
          </div>
          <div class="col-md-6">
            <label for="regPassword" class="form-label small fw-semibold">รหัสผ่าน (อย่างน้อย 8 ตัวอักษร) *</label>
            <input id="regPassword" name="password" type="password" autocomplete="new-password" minlength="8" class="form-control" placeholder="อย่างน้อย 8 ตัวอักษร" required>
          </div>
          <div class="col-md-6">
            <label for="regPassword2" class="form-label small fw-semibold">ยืนยันรหัสผ่านอีกครั้ง *</label>
            <input id="regPassword2" name="password2" type="password" autocomplete="new-password" minlength="8" class="form-control" placeholder="กรอกรหัสผ่านซ้ำอีกครั้ง" required>
          </div>
          <div class="col-12 mt-4">
            <button class="btn btn-o w-100 py-2">ยืนยันการสมัครสมาชิก</button>
          </div>
        </div>
      </form>

      <div class="text-center small mt-4 pt-3 border-top">
        มีบัญชีสมาชิกอยู่แล้ว? <a href="login.php" class="fw-semibold text-decoration-none" style="color:var(--o1)">เข้าสู่ระบบที่นี่</a>
      </div>
    </div>
  </div>
</div>

<?php site_footer(); ?>
