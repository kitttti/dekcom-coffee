<?php
require_once __DIR__ . '/backoffice_auth.php';

function admin_header(string $title, string $active = 'dashboard'): void
{
    $staff = current_staff();
    $isAdminPortal = is_admin();
    $roleLabel = $isAdminPortal ? 'ผู้ดูแลระบบ (Admin)' : 'พนักงานร้าน (Staff)';
    $portalTitleSuffix = $isAdminPortal ? 'Admin Console' : 'Staff Workspace';
    $shopName = setting('shop_name', 'เด็กคอมคอฟฟี่');
    $unreadCount = (int)db()->query("SELECT COUNT(*) FROM notifications WHERE is_read=0")->fetchColumn();
    $pendingPayCount = (int)db()->query("SELECT COUNT(*) FROM orders WHERE (status='pending' AND slip_status='uploaded') OR status='late'")->fetchColumn();
    ?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= h($title) ?> | <?= h($portalTitleSuffix) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <?= css_asset('common.css', '../') ?>
  <?= css_asset('admin.css', '../') ?>
  <noscript><style>#pageLoader{display:none!important}</style></noscript>
</head>
<body>
<script>try{if(window.innerWidth>=992&&localStorage.getItem('dekcom_sidebar_collapsed')==='1'){document.body.classList.add('sidebar-collapsed');}}catch(_){}</script>
<div id="topRouteProgress" class="top-route-progress" aria-hidden="true"></div>
<div id="pageLoader" class="page-loader" role="status" aria-live="polite" aria-label="กำลังโหลดระบบหลังบ้าน">
  <div class="page-loader-spinner" aria-hidden="true">
    <div class="page-loader-ring"></div>
    <?= render_picture('assets/logo/logo2.jpg', '', 52, 52, ['class' => 'page-loader-logo', 'fetchpriority' => 'high'], '../') ?>
  </div>
  <div class="page-loader-title"><?= h($shopName) ?> · <?= h($portalTitleSuffix) ?></div>
  <div class="page-loader-sub">กำลังโหลดข้อมูลร้าน...</div>
  <div class="page-loader-bar" aria-hidden="true"><div class="page-loader-bar-fill"></div></div>
</div>
<div class="admin-layout">
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

  <aside class="admin-sidebar" id="adminSidebar" aria-label="แถบเมนูระบบหลังบ้าน">
    <div class="admin-sidebar-inner">
      <div class="sidebar-logo">
        <div class="sidebar-brand-group">
          <!-- ใส่หรือแก้ไขรูปโลโก้แถบเมนูหลังบ้านในโค้ดตรงนี้ -->
          <?= render_picture('assets/logo/logo2.jpg', '', 40, 40, ['class' => 'sidebar-logo-img'], '../') ?>
          <div class="text-truncate">
            <div class="fw-bold lh-sm text-dark text-truncate"><?= h($shopName) ?></div>
            <div class="mt-1">
              <span class="portal-role-pill <?= $isAdminPortal ? 'portal-role-admin' : 'portal-role-staff' ?>">
                <?= $isAdminPortal ? 'ADMIN PORTAL' : 'STAFF PORTAL' ?>
              </span>
            </div>
          </div>
        </div>
        <button type="button" class="btn btn-sm btn-light border rounded-3 d-lg-none" id="sidebarCloseMobileBtn" aria-label="ซ่อนแถบเมนู" title="ซ่อนแถบเมนู">
          <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
      </div>

      <div class="sidebar-section-label"><?= $isAdminPortal ? 'เมนูผู้ดูแลระบบ (Admin)' : 'เมนูปฏิบัติงานพนักงาน (Staff)' ?></div>
      <nav class="sidebar-nav mb-4">
        <?php if (has_perm('dashboard')): ?>
          <a href="index.php" class="sidebar-link <?= $active === 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-bar-chart-line-fill"></i> ภาพรวม & คลังสต๊อก
          </a>
        <?php endif; ?>
        <?php if (has_perm('products') || has_perm('stock')): ?>
          <a href="products.php" class="sidebar-link <?= $active === 'products' ? 'active' : '' ?>">
            <i class="bi bi-box-seam"></i> จัดการรายการสินค้า
          </a>
        <?php endif; ?>
        <?php if (has_perm('orders')): ?>
          <a href="orders.php" class="sidebar-link <?= $active === 'orders' ? 'active' : '' ?> justify-content-between">
            <span class="d-flex align-items-center gap-2"><i class="bi bi-receipt-cutoff"></i> คำสั่งซื้อ & การชำระเงิน</span>
            <?php if ($pendingPayCount > 0): ?>
              <span class="badge bg-danger rounded-pill"><?= $pendingPayCount ?></span>
            <?php endif; ?>
          </a>
          <a href="loyalty.php" class="sidebar-link <?= $active === 'loyalty' ? 'active' : '' ?>">
            <i class="bi bi-stars"></i> ระบบสะสมแต้ม
          </a>
        <?php endif; ?>
        <?php if ($isAdminPortal): ?>
          <a href="users.php" class="sidebar-link <?= $active === 'users' ? 'active' : '' ?>">
            <i class="bi bi-people-fill"></i> พนักงาน & สมาชิก
          </a>
        <?php endif; ?>
        <?php if (has_perm('settings')): ?>
          <a href="settings.php" class="sidebar-link <?= $active === 'settings' ? 'active' : '' ?>">
            <i class="bi bi-gear-fill"></i> <?= $isAdminPortal ? 'ตั้งค่าระบบร้านค้า' : 'ตั้งค่าหน้าร้าน & บัญชี' ?>
          </a>
        <?php endif; ?>
      </nav>

      <div class="sidebar-section-label">ทางลัดระบบ</div>
      <nav class="sidebar-nav">
        <a href="../index.php" target="_blank" class="sidebar-link">
          <i class="bi bi-box-arrow-up-right"></i> เปิดดูหน้าเว็บไซต์ลูกค้า
        </a>
        <a href="logout.php" class="sidebar-link text-danger">
          <i class="bi bi-box-arrow-left"></i> ออกจากระบบ (<?= h($staff['username']) ?>)
        </a>
      </nav>
    </div>

    <div class="sidebar-footer admin-sidebar-inner">
      <div class="fw-bold" style="color:var(--o-dark)"><i class="bi bi-person-check-fill me-1" aria-hidden="true"></i> <?= h($staff['username']) ?></div>
      <div><?= h($roleLabel) ?></div>
    </div>
  </aside>

  <main class="admin-main">
    <div class="admin-topbar">
      <div class="topbar-left">
        <button type="button" class="sidebar-toggle-btn" id="sidebarToggleBtn" aria-label="ซ่อนแถบเมนูด้านซ้าย" title="เปิด / ปิดแถบเมนูด้านซ้าย" aria-expanded="true" aria-controls="adminSidebar">
          <i class="bi bi-list" id="sidebarToggleIcon" aria-hidden="true"></i>
        </button>
        <h1 class="page-title-heading"><?= h($title) ?></h1>
      </div>

      <div class="topbar-right">
        <?php if (has_perm('orders')): ?>
          <form action="orders.php" method="get" class="topbar-search d-none d-xl-flex" role="search">
            <i class="bi bi-search text-muted" aria-hidden="true"></i>
            <label for="adminTopSearchInput" class="visually-hidden">ค้นหารหัสออเดอร์หรือชื่อลูกค้า</label>
            <input id="adminTopSearchInput" name="code" placeholder="ค้นหารหัสออเดอร์ / ชื่อลูกค้า..." value="<?= h($_GET['code'] ?? '') ?>">
          </form>
        <?php endif; ?>

        <div class="dropdown">
          <button type="button" class="notif-btn" id="notifBellBtn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="การแจ้งเตือนระบบ" title="การแจ้งเตือนระบบ">
            <i class="bi bi-bell" aria-hidden="true"></i>
            <span class="notif-badge <?= $unreadCount > 0 ? '' : 'd-none' ?>" id="notifCountBadge" aria-live="polite"><?= $unreadCount ?></span>
          </button>
          <div class="dropdown-menu dropdown-menu-end p-3 shadow-lg border" style="width:min(340px, calc(100vw - 24px));border-radius:14px" id="notifDropdown">
            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
              <b class="small">การแจ้งเตือนคำสั่งซื้อ</b>
              <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" style="color:var(--o1)" id="markReadBtn">อ่านทั้งหมด</button>
            </div>
            <div id="notifList" class="small" style="max-height:280px;overflow-y:auto">
              <div class="text-muted text-center py-2">กำลังโหลดข้อมูล...</div>
            </div>
          </div>
        </div>

        <a href="<?= has_perm('settings') ? 'settings.php' : 'index.php' ?>" class="user-pill text-decoration-none">
          <i class="bi bi-person-badge fs-5" style="color:var(--o1)"></i>
          <div class="d-none d-md-block text-start">
            <div class="lh-1"><?= h($staff['full_name']) ?></div>
            <div class="text-muted" style="font-size:.75rem">@<?= h($staff['username']) ?> · <?= $isAdminPortal ? 'Admin' : 'Staff' ?></div>
          </div>
        </a>
      </div>
    </div>

    <div class="admin-content">
      <div class="position-fixed bottom-0 end-0 p-3 p-md-4" style="z-index:1090" id="toastContainer" aria-live="polite" aria-atomic="false"></div>
    <?php
}

function admin_footer(): void
{
    ?>
    </div>
  </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?= js_asset('common.js', '../') ?>
<?= js_asset('admin.js', '../') ?>
</body>
</html>
    <?php
}
