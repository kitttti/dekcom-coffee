<?php
require_once __DIR__ . '/../backoffice_layout.php';
$portal = defined('CURRENT_PORTAL') ? CURRENT_PORTAL : 'staff';
$staff = require_portal_user($portal, 'dashboard');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_perm('stock')) {
    if (isset($_POST['restock_id'], $_POST['add_qty'])) {
        $pid = (int)$_POST['restock_id'];
        $add = (int)$_POST['add_qty'];
        if ($add !== 0) {
            $pdo->prepare("UPDATE products SET stock = GREATEST(0, stock + ?) WHERE id=?")->execute([$add, $pid]);
            $stAfter = $pdo->prepare("SELECT stock FROM products WHERE id=?");
            $stAfter->execute([$pid]);
            $after = (int)$stAfter->fetchColumn();
            log_stock_change($pdo, $pid, $add, $after, 'เติม/ปรับสต๊อกหน้า Dashboard', (int)$staff['id']);
        }
        header('Location: index.php?stock_saved=1');
        exit;
    }
    if (isset($_POST['set_stock_id'], $_POST['exact_stock'])) {
        $pid = (int)$_POST['set_stock_id'];
        $exact = max(0, (int)$_POST['exact_stock']);
        $stOld = $pdo->prepare("SELECT stock FROM products WHERE id=?");
        $stOld->execute([$pid]);
        $old = (int)$stOld->fetchColumn();
        $pdo->prepare("UPDATE products SET stock=? WHERE id=?")->execute([$exact, $pid]);
        log_stock_change($pdo, $pid, $exact - $old, $exact, 'ตั้งค่าสต๊อกคงเหลือ', (int)$staff['id']);
        header('Location: index.php?stock_saved=1');
        exit;
    }
}

$todaySales = (float)$pdo->query("SELECT COALESCE(SUM(pay_amount),0) FROM orders WHERE status='paid' AND DATE(COALESCE(paid_at,created_at))=CURDATE()")->fetchColumn();
$todayOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at)=CURDATE()")->fetchColumn();
$queueCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status='paid' AND fulfillment_status IN ('waiting','preparing')")->fetchColumn();
$readyCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status='paid' AND fulfillment_status='ready'")->fetchColumn();
$lowStockCount = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE active=1 AND stock <= low_stock_threshold")->fetchColumn();

$canSeeReports = has_perm('reports');
$weekSales = 0;
$monthSales = 0;
$weeklyData = [];
$monthlyData = [];
$topDrinks = [];

if ($canSeeReports) {
    $weekSales = (float)$pdo->query("SELECT COALESCE(SUM(pay_amount),0) FROM orders WHERE status='paid' AND COALESCE(paid_at,created_at) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)")->fetchColumn();
    $monthSales = (float)$pdo->query("SELECT COALESCE(SUM(pay_amount),0) FROM orders WHERE status='paid' AND YEAR(COALESCE(paid_at,created_at))=YEAR(CURDATE()) AND MONTH(COALESCE(paid_at,created_at))=MONTH(CURDATE())")->fetchColumn();

    $wRows = $pdo->query("SELECT DATE(COALESCE(paid_at,created_at)) d, COALESCE(SUM(pay_amount),0) s FROM orders WHERE status='paid' AND COALESCE(paid_at,created_at) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(COALESCE(paid_at,created_at))")->fetchAll(PDO::FETCH_KEY_PAIR);
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $weeklyData[] = ['label' => date('d/m', strtotime($d)), 'value' => (float)($wRows[$d] ?? 0)];
    }

    $mRows = $pdo->query("SELECT DATE_FORMAT(COALESCE(paid_at,created_at),'%Y-%m') m, COALESCE(SUM(pay_amount),0) s FROM orders WHERE status='paid' AND COALESCE(paid_at,created_at) >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH) GROUP BY DATE_FORMAT(COALESCE(paid_at,created_at),'%Y-%m')")->fetchAll(PDO::FETCH_KEY_PAIR);
    for ($i = 5; $i >= 0; $i--) {
        $m = date('Y-m', strtotime("-{$i} months"));
        $monthlyData[] = ['label' => date('m/Y', strtotime($m . '-01')), 'value' => (float)($mRows[$m] ?? 0)];
    }

    $topDrinks = $pdo->query("
        SELECT oi.name, SUM(oi.qty) AS total_cups, SUM(oi.qty * oi.price) AS total_rev
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        WHERE o.status='paid'
        GROUP BY oi.name
        ORDER BY total_cups DESC
        LIMIT 5
    ")->fetchAll();
}

$stockView = $_GET['stock_view'] ?? 'all';
$stockProducts = $stockView === 'low'
    ? $pdo->query("SELECT * FROM products WHERE stock <= low_stock_threshold ORDER BY stock ASC, id ASC")->fetchAll()
    : $pdo->query("SELECT * FROM products ORDER BY stock ASC, sort ASC, id ASC")->fetchAll();

$recentOrders = $pdo->query("SELECT o.*, (SELECT GROUP_CONCAT(CONCAT(name,' (',sweetness,') ×',qty) SEPARATOR ', ') FROM order_items WHERE order_id=o.id) it FROM orders o ORDER BY id DESC LIMIT 8")->fetchAll();

admin_header(is_admin() ? 'แดชบอร์ดผู้ดูแลระบบ (Admin)' : 'แดชบอร์ดพนักงาน (Staff)', 'dashboard');
?>

<?php if (isset($_GET['stock_saved'])): ?>
  <div class="alert alert-success rounded-3 py-2 small"><i class="bi bi-check-circle-fill"></i> อัปเดตสต๊อกสินค้าเรียบร้อยแล้ว</div>
<?php endif; ?>

<div class="pos-toolbar-strip">
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <span class="badge px-3 py-2" style="background:var(--o1)">
      <?= is_admin() ? 'ผู้ดูแลระบบ: ' . h($staff['username']) : 'พนักงาน: ' . h($staff['username']) ?>
    </span>
    <span class="small text-secondary">
      <?= $queueCount > 0 ? "มีคิวรอชง {$queueCount} ออเดอร์" : 'ไม่มีคิวรอชงในขณะนี้' ?>
      <?= $readyCount > 0 ? " · พร้อมรับ {$readyCount} คิว" : '' ?>
    </span>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if (has_perm('orders')): ?>
      <a href="orders.php?f=queue" class="btn btn-sm btn-outline-secondary rounded-pill px-3"><i class="bi bi-cup-hot me-1"></i> เปิดคิวชงเครื่องดื่ม</a>
    <?php endif; ?>
    <?php if (has_perm('products')): ?>
      <a href="products.php?act=add" class="btn btn-sm btn-o px-3"><i class="bi bi-plus-lg me-1"></i> เพิ่มสินค้าใหม่</a>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="stat-card">
      <div class="stat-card-head">
        <span class="small text-muted">ออเดอร์วันนี้ / คิวชง</span>
        <span class="stat-icon"><i class="bi bi-receipt"></i></span>
      </div>
      <div class="stat-value"><?= $todayOrders ?> <span class="fs-6 fw-normal text-muted">(คิว <?= $queueCount ?>)</span></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="stat-card">
      <div class="stat-card-head">
        <span class="small text-muted">สินค้าใกล้หมดสต๊อก</span>
        <span class="stat-icon"><i class="bi bi-box-seam"></i></span>
      </div>
      <div class="stat-value <?= $lowStockCount > 0 ? 'text-danger' : 'text-success' ?>">
        <?= $lowStockCount ?> <span class="fs-6 fw-normal text-muted">เมนู</span>
      </div>
    </div>
  </div>
  <?php if ($canSeeReports): ?>
    <div class="col-6 col-xl-3">
      <div class="stat-card">
        <div class="stat-card-head">
          <span class="small text-muted">ยอดขาย 7 วันล่าสุด</span>
          <span class="stat-icon"><i class="bi bi-graph-up-arrow"></i></span>
        </div>
        <div class="stat-value">฿<?= baht($weekSales) ?></div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="stat-card">
        <div class="stat-card-head">
          <span class="small text-muted">ยอดขายเดือนนี้</span>
          <span class="stat-icon"><i class="bi bi-cash-stack"></i></span>
        </div>
        <div class="stat-value text-success">฿<?= baht($monthSales) ?></div>
      </div>
    </div>
  <?php else: ?>
    <div class="col-6 col-xl-3">
      <div class="stat-card">
        <div class="stat-card-head">
          <span class="small text-muted">ออเดอร์พร้อมรับหน้าร้าน</span>
          <span class="stat-icon"><i class="bi bi-bell-fill"></i></span>
        </div>
        <div class="stat-value text-success"><?= $readyCount ?> <span class="fs-6 fw-normal text-muted">คิว</span></div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="stat-card">
        <div class="stat-card-head">
          <span class="small text-muted">ยอดรับชำระวันนี้</span>
          <span class="stat-icon"><i class="bi bi-cash-coin"></i></span>
        </div>
        <div class="stat-value">฿<?= baht($todaySales) ?></div>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php if ($canSeeReports): ?>
  <div class="row g-3 mb-4">
    <div class="col-12 col-lg-5">
      <div class="panel-card h-100">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart-fill me-1" style="color:var(--o1)"></i> ยอดขายรายสัปดาห์ (7 วันล่าสุด)</h6>
          <span class="badge rounded-pill" style="background:var(--o-soft);color:var(--o-dark)">รวม ฿<?= baht($weekSales) ?></span>
        </div>
        <canvas id="weeklyChart" height="175"></canvas>
      </div>
    </div>
    <div class="col-12 col-lg-4">
      <div class="panel-card h-100">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h6 class="fw-bold mb-0"><i class="bi bi-graph-up me-1" style="color:var(--o1)"></i> ยอดขายรายเดือน (6 เดือน)</h6>
          <span class="badge bg-success bg-opacity-10 text-success rounded-pill">เดือนนี้ ฿<?= baht($monthSales) ?></span>
        </div>
        <canvas id="monthlyChart" height="195"></canvas>
      </div>
    </div>
    <div class="col-12 col-lg-3">
      <div class="panel-card h-100">
        <h6 class="fw-bold mb-3"><i class="bi bi-trophy-fill" style="color:var(--o1)" aria-hidden="true"></i> เมนูขายดี</h6>
        <?php if (!$topDrinks): ?>
          <div class="text-muted small py-4 text-center">ยังไม่มีข้อมูลการขาย</div>
        <?php else: ?>
          <?php foreach ($topDrinks as $idx => $td): ?>
            <div class="d-flex justify-content-between align-items-center py-2 border-bottom small">
              <div>
                <b class="me-1" style="color:var(--o1)">#<?= $idx + 1 ?></b>
                <span class="fw-semibold"><?= h($td['name']) ?></span>
              </div>
              <span class="badge rounded-pill bg-light text-dark border"><?= (int)$td['total_cups'] ?> แก้ว</span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-xl-7">
    <div class="panel-card h-100">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-box-seam-fill" style="color:var(--o1)"></i> เช็คและจัดการสต๊อกสินค้า</h6>
        <div class="d-flex gap-1 flex-wrap">
          <a href="index.php?stock_view=all" class="btn btn-sm rounded-pill <?= $stockView === 'all' ? 'btn-o' : 'btn-light border' ?>">ทั้งหมด</a>
          <a href="index.php?stock_view=low" class="btn btn-sm rounded-pill <?= $stockView === 'low' ? 'btn-o' : 'btn-light border' ?>">ใกล้หมด (<?= $lowStockCount ?>)</a>
          <?php if (has_perm('products')): ?>
            <a href="products.php?act=add" class="btn btn-sm btn-outline-secondary rounded-pill">+ เพิ่มเมนู</a>
          <?php endif; ?>
        </div>
      </div>

      <div class="table-responsive" style="max-height:380px;overflow-y:auto">
        <table class="table table-sm align-middle mb-0">
          <thead class="table-light table-sticky-head">
            <tr>
              <th>เมนูเครื่องดื่ม</th>
              <th>ราคา</th>
              <th>คงเหลือ</th>
              <th>เติม / ปรับสต๊อก</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$stockProducts): ?>
              <tr><td colspan="4" class="text-center text-muted py-4">ไม่มีรายการสินค้าใกล้หมดสต๊อก</td></tr>
            <?php endif; ?>
            <?php foreach ($stockProducts as $p):
              $isLow = (int)$p['stock'] <= (int)$p['low_stock_threshold'];
              $hasImg = !empty($p['image']) && file_exists(PROJECT_ROOT . '/' . $p['image']);
            ?>
              <tr>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <?php if ($hasImg): ?>
                      <?= render_picture($p['image'], $p['name'], 36, 36, ['class' => 'rounded-3', 'loading' => 'lazy', 'style' => 'width:36px;height:36px;object-fit:cover'], '../') ?>
                    <?php else: ?>
                      <span class="prod-fallback-thumb" style="width:36px;height:36px" aria-hidden="true"><i class="bi bi-cup-hot-fill"></i></span>
                    <?php endif; ?>
                    <div>
                      <div class="fw-semibold lh-sm"><?= h($p['name']) ?></div>
                      <div class="text-muted" style="font-size:.75rem"><?= h($p['category']) ?></div>
                    </div>
                  </div>
                </td>
                <td class="fw-semibold" style="color:var(--o1)">฿<?= baht_int($p['price']) ?></td>
                <td>
                  <span class="badge rounded-pill bg-<?= (int)$p['stock'] <= 0 ? 'danger' : ($isLow ? 'warning text-dark' : 'success bg-opacity-10 text-success') ?>">
                    <?= (int)$p['stock'] ?> แก้ว
                  </span>
                </td>
                <td>
                  <?php if (has_perm('stock')): ?>
                    <div class="d-flex flex-wrap align-items-center gap-1">
                      <form method="post" class="d-inline-flex gap-1">
                        <input type="hidden" name="restock_id" value="<?= (int)$p['id'] ?>">
                        <button name="add_qty" value="10" class="btn btn-sm btn-outline-success rounded-pill py-0 px-2">+10</button>
                        <button name="add_qty" value="30" class="btn btn-sm btn-outline-primary rounded-pill py-0 px-2">+30</button>
                      </form>
                      <form method="post" class="d-inline-flex gap-1" style="width:110px">
                        <input type="hidden" name="set_stock_id" value="<?= (int)$p['id'] ?>">
                        <input type="number" name="exact_stock" value="<?= (int)$p['stock'] ?>" min="0" class="form-control form-control-sm rounded-pill text-center px-1 py-0">
                        <button class="btn btn-sm btn-light border rounded-pill py-0 px-2">ตั้ง</button>
                      </form>
                    </div>
                  <?php else: ?>
                    <span class="text-muted small">ดูอย่างเดียว</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-12 col-xl-5">
    <div class="panel-card h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-clock-history" style="color:var(--o1)" aria-hidden="true"></i> คำสั่งซื้อล่าสุด</h6>
        <?php if (has_perm('orders')): ?>
          <a href="orders.php" class="btn btn-sm btn-outline-secondary rounded-pill">จัดการออเดอร์ทั้งหมด</a>
        <?php endif; ?>
      </div>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>รหัส</th><th>รายการ</th><th>ยอด</th><th>สถานะ</th></tr></thead>
          <tbody>
            <?php foreach ($recentOrders as $o): ?>
              <tr>
                <td>
                  <a href="orders.php?code=<?= h($o['code']) ?>" class="fw-bold text-decoration-none" style="color:var(--o1)">#<?= h($o['code']) ?></a>
                  <div class="text-muted" style="font-size:.72rem"><?= h($o['customer_name'] ?: 'ลูกค้าหน้าร้าน') ?></div>
                </td>
                <td class="small"><?= h($o['it']) ?></td>
                <td class="fw-semibold">฿<?= baht($o['pay_amount']) ?></td>
                <td>
                  <?php if ($o['status'] === 'pending' && ($o['slip_status'] ?? 'none') === 'uploaded'): ?>
                    <span class="badge bg-info text-dark rounded-pill">รอตรวจสลิป</span>
                  <?php else: ?>
                    <span class="badge bg-<?= $o['status'] === 'paid' ? 'success' : ($o['status'] === 'pending' ? 'warning text-dark' : 'secondary') ?> rounded-pill">
                      <?= $o['status'] === 'paid' ? 'ชำระแล้ว' : ($o['status'] === 'pending' ? 'รอโอน' : h($o['status'])) ?>
                    </span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php if ($canSeeReports): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<?= js_data('dashboardData', ['weekly' => $weeklyData, 'monthly' => $monthlyData]) ?>
<?php endif; ?>

<?php admin_footer(); ?>
