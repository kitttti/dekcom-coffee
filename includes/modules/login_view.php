<?php
require_once __DIR__ . '/../backoffice_auth.php';
$portal = defined('CURRENT_PORTAL') ? CURRENT_PORTAL : 'staff';
init_portal_session($portal);

$existingUser = current_staff();
$e = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim($_POST['u'] ?? '');
    $p = $_POST['p'] ?? '';
    $s = db()->prepare("SELECT * FROM users WHERE username=? AND role IN ('admin','staff') LIMIT 1");
    $s->execute([$u]);
    $user = $s->fetch();
    if ($user && (int)$user['active'] === 0) {
        $e = 'บัญชีนี้ถูกระงับการใช้งานชั่วคราว';
    } elseif ($user && password_verify($p, $user['password_hash'])) {
        // Log user into the exact isolated portal matching their role ('admin' -> ../admin/, 'staff' -> ../staff/)
        $redirectUrl = login_into_role_portal($user);
        header('Location: ' . $redirectUrl);
        exit;
    } else {
        $e = 'รหัสผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง';
    }
}

$shopName = setting('shop_name', 'เด็กคอมคอฟฟี่');
$brandEn = setting('shop_brand_en', 'dekcomcoffee');
$isAdminLogin = $portal === 'admin';
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= $isAdminLogin ? 'เข้าสู่ระบบผู้ดูแล (Admin)' : 'เข้าสู่ระบบพนักงาน (Staff)' ?> | <?= h($shopName) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <?= css_asset('common.css', '../') ?>
  <?= css_asset('admin.css', '../') ?>
</head>
<body class="login-page">
  <main class="w-100 d-flex justify-content-center">
  <div class="login-card">
    <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom">
      <!-- ใส่หรือแก้ไขรูปโลโก้หน้าล็อกอินหลังบ้านในโค้ดตรงนี้ -->
      <?= render_picture('assets/logo/logo2.jpg', '', 52, 52, ['class' => 'border p-1 rounded-3 bg-white flex-shrink-0', 'style' => 'height:52px;width:52px;object-fit:contain'], '../') ?>
      <div class="min-width-0">
        <h1 class="h4 fw-bold mb-1"><?= $isAdminLogin ? 'เข้าสู่ระบบผู้ดูแลร้าน (Admin)' : 'เข้าสู่ระบบพนักงาน (Staff)' ?></h1>
        <div class="small text-muted">
          <?= $isAdminLogin ? 'จัดการระบบร้าน รายงานยอดขาย และสิทธิ์ผู้ใช้งาน' : 'จัดการคำสั่งซื้อหน้าร้าน คิวชง และคลังสต๊อก' ?>
        </div>
      </div>
    </div>

    <?php if ($existingUser): ?>
      <div class="alert alert-warning rounded-3 py-2 px-3 small d-flex justify-content-between align-items-center gap-2 mb-3">
        <span>ล็อกอินค้างอยู่: <b><?= h($existingUser['username']) ?></b></span>
        <div class="d-flex gap-1">
          <a href="index.php" class="btn btn-sm btn-o py-1 px-2">เข้าหน้าหลัก</a>
          <a href="logout.php" class="btn btn-sm btn-outline-danger py-1 px-2">ออก</a>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($e): ?>
      <div class="alert alert-danger py-2 small" role="alert"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i> <?= h($e) ?></div>
    <?php endif; ?>

    <form method="post">
      <div class="mb-3">
        <label for="portalUsername" class="form-label small fw-semibold">รหัสผู้ใช้งาน (<?= $isAdminLogin ? 'Admin Username' : 'iduser พนักงาน' ?>)</label>
        <input id="portalUsername" name="u" autocomplete="username" class="form-control" placeholder="<?= $isAdminLogin ? 'เช่น admin' : 'เช่น staff01' ?>" required autofocus>
      </div>
      <div class="mb-4">
        <label for="portalPassword" class="form-label small fw-semibold">รหัสผ่าน (Password)</label>
        <div class="input-group">
          <input id="portalPassword" name="p" type="password" autocomplete="current-password" class="form-control" placeholder="ระบุรหัสผ่าน" required>
          <button type="button" class="btn btn-outline-secondary" data-toggle-password="portalPassword" aria-label="แสดงหรือซ่อนรหัสผ่าน">
            <i class="bi bi-eye" aria-hidden="true"></i>
          </button>
        </div>
      </div>
      <button class="btn btn-o w-100 py-2">เข้าสู่ระบบ</button>
    </form>

    <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top small">
      <?php if ($isAdminLogin): ?>
        <a href="../staff/login.php" class="text-decoration-none fw-semibold" style="color:var(--o1)"><i class="bi bi-person-badge me-1" aria-hidden="true"></i>ไปหน้าล็อกอินพนักงาน</a>
      <?php else: ?>
        <a href="../admin/login.php" class="text-decoration-none fw-semibold" style="color:var(--o1)"><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>สำหรับผู้ดูแลระบบ (Admin)</a>
      <?php endif; ?>
      <a href="../index.php" class="text-secondary text-decoration-none">หน้าร้าน →</a>
    </div>
  </div>
  </main>
  <?= js_asset('common.js', '../') ?>
</body>
</html>
