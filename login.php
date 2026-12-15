<?php
require __DIR__ . '/includes/layout.php';
if (current_member()) {
    header('Location: profile.php');
    exit;
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim($_POST['username'] ?? '');
    $p = $_POST['password'] ?? '';
    $st = db()->prepare("SELECT * FROM users WHERE username=? AND role='member' LIMIT 1");
    $st->execute([$u]);
    $user = $st->fetch();
    if ($user && (int)$user['active'] === 0) {
        $err = 'บัญชีนี้ถูกระงับการใช้งาน กรุณาติดต่อร้านค้า';
    } elseif ($user && password_verify($p, $user['password_hash'])) {
        session_regenerate_id(true);
        claim_guest_orders_for_member((int)$user['id']);
        $_SESSION['member_id'] = (int)$user['id'];
        $next = ($_GET['next'] ?? '') === 'checkout' ? 'index.php?open_cart=1' : 'index.php';
        header('Location: ' . $next);
        exit;
    } else {
        $err = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
    }
}

site_header('เข้าสู่ระบบสมาชิก', 'login');
?>

<div class="row justify-content-center py-3 py-lg-4">
  <div class="col-12 col-md-8 col-lg-5">
    <div class="surface-card p-4 p-md-5">
      <div class="mb-4 pb-3 border-bottom">
        <h1 class="h4 fw-bold mb-1">เข้าสู่ระบบสมาชิก</h1>
        <div class="small text-muted">เข้าสู่ระบบเพื่อสั่งซื้อเครื่องดื่มและตรวจสอบประวัติออเดอร์</div>
      </div>

      <?php if ($err): ?>
        <div class="alert alert-danger py-2 small" role="alert"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i> <?= h($err) ?></div>
      <?php endif; ?>

      <form method="post">
        <div class="mb-3">
          <label for="loginUsername" class="form-label small fw-semibold">ชื่อผู้ใช้งาน (Username)</label>
          <input id="loginUsername" name="username" autocomplete="username" class="form-control" placeholder="ระบุชื่อผู้ใช้งาน" value="<?= h($_POST['username'] ?? '') ?>" required autofocus>
        </div>
        <div class="mb-4">
          <label for="loginPassword" class="form-label small fw-semibold">รหัสผ่าน (Password)</label>
          <div class="input-group">
            <input id="loginPassword" name="password" type="password" autocomplete="current-password" class="form-control" placeholder="ระบุรหัสผ่าน" required>
            <button type="button" class="btn btn-outline-secondary" data-toggle-password="loginPassword" aria-label="แสดงหรือซ่อนรหัสผ่าน">
              <i class="bi bi-eye" aria-hidden="true"></i>
            </button>
          </div>
        </div>
        <button class="btn btn-o w-100 py-2 mb-3">เข้าสู่ระบบ</button>
      </form>

      <div class="text-center small pt-2 border-top">
        ยังไม่มีบัญชีสมาชิก? <a href="register.php" class="fw-semibold text-decoration-none" style="color:var(--o1)">ลงทะเบียนสมาชิกใหม่</a>
      </div>
    </div>
  </div>
</div>

<?php site_footer(); ?>
