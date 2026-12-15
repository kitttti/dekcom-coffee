<?php
require_once __DIR__ . '/../backoffice_layout.php';
require_once __DIR__ . '/../paynoi.php';

$portal = defined('CURRENT_PORTAL') ? CURRENT_PORTAL : 'staff';
$staff = require_portal_user($portal, 'orders');
$pdo = db();
$t = $_GET['t'] ?? 'orders';
$filter = $_GET['f'] ?? 'all';
$codeSearch = trim($_GET['code'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['sync'])) {
        @paynoi_pull();
        paynoi_match();
    }
    if (isset($_POST['id'], $_POST['act'])) {
        $oid = (int)$_POST['id'];
        $act = $_POST['act'];
        if ($act === 'confirm' && has_perm('payments')) {
            $ord = $pdo->prepare("SELECT * FROM orders WHERE id=?");
            $ord->execute([$oid]);
            if ($row = $ord->fetch()) {
                $pdo->prepare("UPDATE orders SET status='paid', slip_status=IF(slip_status='uploaded','verified',slip_status), paid_at=COALESCE(paid_at, NOW()) WHERE id=?")->execute([$oid]);
                deduct_order_stock($pdo, $oid, $row['code']);
                create_paid_notification($pdo, $oid, $row['code'], (float)$row['pay_amount'], (string)$row['customer_name'], 'paid');
            }
        } elseif ($act === 'reject_slip' && has_perm('payments')) {
            $pdo->prepare("UPDATE orders SET slip_status='rejected' WHERE id=?")->execute([$oid]);
        } elseif ($act === 'cancel') {
            $pdo->prepare("UPDATE orders SET status='cancelled', fulfillment_status='cancelled' WHERE id=?")->execute([$oid]);
        } elseif (in_array($act, ['waiting', 'preparing', 'ready', 'completed'], true)) {
            $pdo->prepare("UPDATE orders SET fulfillment_status=? WHERE id=?")->execute([$act, $oid]);
        }
    }
    header('Location: orders.php?t=' . urlencode($t) . '&f=' . urlencode($filter) . ($codeSearch ? '&code=' . urlencode($codeSearch) : ''));
    exit;
}

paynoi_match();

$verifyCnt = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending','late')")->fetchColumn();
$queueCnt = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status='paid' AND fulfillment_status IN ('waiting','preparing','ready')")->fetchColumn();

$badge = ['pending' => 'warning text-dark', 'paid' => 'success', 'late' => 'info text-dark', 'expired' => 'secondary', 'cancelled' => 'dark'];
$th = ['pending' => 'รอชำระเงิน', 'paid' => 'ชำระเงินแล้ว', 'late' => 'โอนหลังหมดเวลา', 'expired' => 'หมดเวลา', 'cancelled' => 'ยกเลิก'];
$fulTh = ['waiting' => 'รอคิวชง', 'preparing' => 'กำลังชง', 'ready' => 'พร้อมรับสินค้า', 'completed' => 'รับสินค้าแล้ว', 'cancelled' => 'ยกเลิก'];
$fulBadge = ['waiting' => 'secondary', 'preparing' => 'warning text-dark', 'ready' => 'success', 'completed' => 'success', 'cancelled' => 'dark'];

admin_header('คำสั่งซื้อ & ตรวจสอบชำระเงิน', 'orders');
?>

<div class="pos-toolbar-strip">
  <ul class="nav nav-pills gap-1">
    <li class="nav-item">
      <a class="nav-link rounded-pill <?= $t === 'orders' ? 'active' : 'bg-white text-dark border' ?>" style="<?= $t === 'orders' ? 'background:var(--o1)' : '' ?>" href="?t=orders">
        <i class="bi bi-cup-hot me-1"></i>คิวออเดอร์หน้าร้าน
      </a>
    </li>
    <?php if (has_perm('payments')): ?>
      <li class="nav-item">
        <a class="nav-link rounded-pill <?= $t === 'payments' ? 'active' : 'bg-white text-dark border' ?>" style="<?= $t === 'payments' ? 'background:var(--o1)' : '' ?>" href="?t=payments">
          <i class="bi bi-cash-coin me-1"></i>ประวัติยอดเงินเข้า
        </a>
      </li>
    <?php endif; ?>
    <?php if (is_admin()): ?>
      <li class="nav-item">
        <a class="nav-link rounded-pill <?= $t === 'logs' ? 'active' : 'bg-white text-dark border' ?>" style="<?= $t === 'logs' ? 'background:var(--o1)' : '' ?>" href="?t=logs">
          <i class="bi bi-activity me-1"></i>Webhook Log
        </a>
      </li>
    <?php endif; ?>
  </ul>

  <div class="d-flex flex-wrap gap-2">
    <form method="get" class="d-flex gap-1">
      <input type="hidden" name="t" value="<?= h($t) ?>">
      <input name="code" class="form-control form-control-sm rounded-pill px-3" placeholder="ค้นหารหัสออเดอร์ / ชื่อลูกค้า..." value="<?= h($codeSearch) ?>">
      <button class="btn btn-sm bg-white border rounded-pill px-3">ค้นหา</button>
    </form>
    <?php if (has_perm('payments')): ?>
      <form method="post">
        <button name="sync" class="btn btn-sm btn-o px-3"><i class="bi bi-arrow-repeat me-1"></i>ซิงก์ยอดเงินเข้า</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($t === 'orders'): ?>
  <div class="d-flex flex-wrap gap-2 mb-3">
    <?php
    $filters = [
        'all' => 'ทั้งหมด',
        'verify' => 'รอตรวจสลิป / ยอดโอน' . ($verifyCnt > 0 ? " ({$verifyCnt})" : ''),
        'queue' => 'คิวชงเครื่องดื่ม' . ($queueCnt > 0 ? " ({$queueCnt})" : ''),
        'done' => 'รับสินค้าเสร็จสิ้น',
    ];
    foreach ($filters as $fk => $fl): ?>
      <a href="?t=orders&f=<?= $fk ?>" class="btn btn-sm rounded-pill px-3 <?= $filter === $fk ? 'btn-dark' : 'bg-white border' ?>"><?= h($fl) ?></a>
    <?php endforeach; ?>
  </div>

  <?php
  $where = [];
  $params = [];
  if ($codeSearch !== '') {
      $where[] = "(o.code LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)";
      $params = ["%{$codeSearch}%", "%{$codeSearch}%", "%{$codeSearch}%"];
  }
  if ($filter === 'verify') {
      $where[] = "(o.status IN ('pending','late'))";
  } elseif ($filter === 'queue') {
      $where[] = "(o.status='paid' AND o.fulfillment_status IN ('waiting','preparing','ready'))";
  } elseif ($filter === 'done') {
      $where[] = "(o.fulfillment_status='completed')";
  }
  $sql = "SELECT o.*, u.username AS member_username,
          (SELECT GROUP_CONCAT(CONCAT(name,' (หวาน ',sweetness,') ×',qty) SEPARATOR '||') FROM order_items WHERE order_id=o.id) it,
          (SELECT sha256 FROM slips WHERE order_id=o.id ORDER BY id DESC LIMIT 1) slip_sha
          FROM orders o
          LEFT JOIN users u ON u.id = o.member_id "
          . ($where ? " WHERE " . implode(' AND ', $where) : '')
          . " ORDER BY o.id DESC LIMIT 100";
  $st = $pdo->prepare($sql);
  $st->execute($params);
  $orderRows = $st->fetchAll();
  ?>

  <?php if (!$orderRows): ?>
    <div class="panel-card text-center text-muted py-5">ไม่พบรายการคำสั่งซื้อตามเงื่อนไขที่เลือก</div>
  <?php else: ?>
    <div class="pos-order-grid">
      <?php foreach ($orderRows as $o):
        $slipFile = '';
        if (!empty($o['slip_image']) && file_exists(PROJECT_ROOT . '/' . $o['slip_image'])) {
            $slipFile = '../' . $o['slip_image'];
        } elseif (!empty($o['slip_sha'])) {
            foreach (['jpg', 'png', 'webp'] as $ext) {
                if (file_exists(PROJECT_ROOT . '/storage/slips/' . $o['slip_sha'] . '.' . $ext)) {
                    $slipFile = '../storage/slips/' . $o['slip_sha'] . '.' . $ext;
                    break;
                }
            }
        }
        $isReadyCard = $o['status'] === 'paid' && $o['fulfillment_status'] === 'ready';
        $isVerifyCard = $o['status'] === 'pending' && ($o['slip_status'] ?? 'none') === 'uploaded';
        $itemLines = array_filter(explode('||', (string)$o['it']));
      ?>
        <article class="pos-order-card <?= $isReadyCard ? 'is-ready' : ($isVerifyCard ? 'is-verify' : '') ?>">
          <div>
            <div class="pos-order-head">
              <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                  <span class="pos-order-code">#<?= h($o['code']) ?></span>
                  <span class="fw-semibold text-dark"><?= h($o['customer_name'] ?: 'ลูกค้าทั่วไป') ?></span>
                  <?php if (!empty($o['member_username'])): ?>
                    <span class="badge rounded-pill" style="background:var(--o-soft);color:var(--o-dark);font-size:.72rem">@<?= h($o['member_username']) ?></span>
                  <?php endif; ?>
                </div>
                <div class="text-muted small mt-1">
                  <?= h($o['created_at']) ?>
                  <?= $o['customer_phone'] ? ' · <i class="bi bi-telephone"></i> ' . h($o['customer_phone']) : '' ?>
                </div>
              </div>
              <div class="text-end">
                <div class="fw-bold fs-5" style="color:var(--o1)">฿<?= baht($o['pay_amount']) ?></div>
                <div class="text-muted" style="font-size:.75rem">ราคาสินค้า ฿<?= baht_int($o['base_amount']) ?></div>
              </div>
            </div>

            <div class="pos-order-items my-2">
              <?php foreach ($itemLines as $line): ?>
                <div class="d-flex align-items-center gap-2">
                  <i class="bi bi-cup-hot-fill" style="color:var(--o1);font-size:.82rem"></i>
                  <span class="fw-medium"><?= h($line) ?></span>
                </div>
              <?php endforeach; ?>
              <?php if ($o['note']): ?>
                <div class="small text-danger fw-medium mt-1 px-2 py-1 rounded-2 bg-danger bg-opacity-10">
                  <i class="bi bi-chat-dots me-1"></i><?= h($o['note']) ?>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <div class="pos-order-foot">
            <div class="d-flex flex-wrap align-items-center gap-1">
              <?php if ($o['status'] === 'pending' && ($o['slip_status'] ?? 'none') === 'uploaded'): ?>
                <span class="badge bg-primary rounded-pill"><i class="bi bi-file-earmark-image me-1"></i>แนบสลิป · รอตรวจ</span>
              <?php elseif (($o['slip_status'] ?? 'none') === 'rejected' && $o['status'] !== 'paid'): ?>
                <span class="badge bg-danger rounded-pill">สลิปไม่ถูกต้อง</span>
              <?php else: ?>
                <span class="badge bg-<?= $badge[$o['status']] ?? 'secondary' ?> rounded-pill"><?= $th[$o['status']] ?? $o['status'] ?></span>
              <?php endif; ?>

              <span class="badge bg-<?= $fulBadge[$o['fulfillment_status']] ?? 'secondary' ?> rounded-pill">
                <?= $fulTh[$o['fulfillment_status']] ?? $o['fulfillment_status'] ?>
              </span>

              <?php if ($slipFile): ?>
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill py-0 px-2"
                        onclick="openSlipModal('<?= h($slipFile) ?>', '<?= h($o['code']) ?>', '<?= baht($o['pay_amount']) ?>', <?= (int)$o['id'] ?>, '<?= h($o['status']) ?>')">
                  <i class="bi bi-zoom-in me-1"></i>ดูสลิป
                </button>
              <?php endif; ?>
            </div>

            <form method="post" class="d-flex flex-wrap gap-1 justify-content-end">
              <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
              <?php if (in_array($o['status'], ['pending', 'late', 'expired'], true) && has_perm('payments')): ?>
                <button name="act" value="confirm" class="btn btn-success btn-sm rounded-pill px-3"
                        onclick="return confirm('ยืนยันรับยอดชำระ ฿<?= baht($o['pay_amount']) ?> ของออเดอร์ #<?= h($o['code']) ?> ?')">
                  <i class="bi bi-check-lg me-1"></i>ยืนยันชำระเงิน
                </button>
              <?php endif; ?>

              <?php if ($o['status'] === 'paid'): ?>
                <?php if ($o['fulfillment_status'] === 'waiting'): ?>
                  <button name="act" value="preparing" class="btn btn-warning btn-sm rounded-pill px-3">เริ่มชงเครื่องดื่ม</button>
                <?php elseif ($o['fulfillment_status'] === 'preparing'): ?>
                  <button name="act" value="ready" class="btn btn-success btn-sm rounded-pill px-3"><i class="bi bi-bell-fill me-1"></i>แจ้งพร้อมรับ!</button>
                <?php elseif ($o['fulfillment_status'] === 'ready'): ?>
                  <button name="act" value="completed" class="btn btn-outline-success btn-sm rounded-pill px-3"><i class="bi bi-check2-circle me-1"></i>ลูกค้ารับแล้ว</button>
                <?php endif; ?>
              <?php endif; ?>

              <?php if (!in_array($o['status'], ['cancelled', 'paid'], true)): ?>
                <button name="act" value="cancel" class="btn btn-outline-danger btn-sm rounded-pill"
                        onclick="return confirm('ยกเลิกออเดอร์ #<?= h($o['code']) ?> ?')">ยกเลิก</button>
              <?php endif; ?>
            </form>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

<?php else: ?>
  <div class="panel-card">
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <?php if ($t === 'payments' && has_perm('payments')): ?>
          <thead><tr><th>วันที่โอน</th><th>ยอดเงินเข้า</th><th>เลขอ้างอิง</th><th>ช่องทาง</th><th>จับคู่ออเดอร์</th></tr></thead>
          <tbody>
            <?php foreach ($pdo->query("SELECT p.*, o.code FROM payments p LEFT JOIN orders o ON o.id=p.matched_order_id ORDER BY p.paid_at DESC LIMIT 100") as $p): ?>
              <tr>
                <td><?= h($p['paid_at']) ?></td>
                <td class="fw-bold" style="color:var(--o1)">฿<?= baht($p['amount']) ?></td>
                <td class="small text-muted"><?= h($p['trans_id'] ?: '-') ?></td>
                <td><span class="badge bg-light text-dark border rounded-pill"><?= h($p['source']) ?></span></td>
                <td><?= $p['code'] ? '<a href="?t=orders&code=' . h($p['code']) . '" class="fw-bold" style="color:var(--o1)">#' . h($p['code']) . '</a>' : '-' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>

        <?php elseif ($t === 'logs' && is_admin()): ?>
          <thead><tr><th>เวลา</th><th>ผลลัพธ์</th><th>ข้อมูล Webhook</th></tr></thead>
          <tbody>
            <?php foreach ($pdo->query("SELECT * FROM webhook_logs ORDER BY id DESC LIMIT 100") as $l): ?>
              <tr>
                <td class="small"><?= h($l['created_at']) ?></td>
                <td><span class="badge bg-<?= $l['result'] === 'BAD_SIGNATURE' ? 'danger' : 'secondary' ?>"><?= h($l['result']) ?></span></td>
                <td class="small text-break"><?= h(mb_substr($l['body'], 0, 180)) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        <?php endif; ?>
      </table>
    </div>
  </div>
<?php endif; ?>

<div class="modal fade" id="slipModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg" style="border-radius:20px">
      <div class="modal-header border-0 pb-0">
        <h6 class="modal-title fw-bold">ตรวจสอบสลิปออเดอร์ #<span id="slipCode"></span> (ยอด ฿<span id="slipAmt"></span>)</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center">
        <div id="slipPreviewContainer" class="mb-3"></div>
        <?php if (has_perm('payments')): ?>
          <form method="post" id="slipVerifyForm" class="d-flex gap-2 justify-content-center">
            <input type="hidden" name="id" id="slipOrderId">
            <button name="act" value="confirm" class="btn btn-success rounded-pill px-4" id="slipApproveBtn">
              <i class="bi bi-check-circle me-1"></i>อนุมัติยอดชำระเงิน
            </button>
            <button name="act" value="reject_slip" class="btn btn-outline-danger rounded-pill px-3" id="slipRejectBtn">
              สลิปไม่ถูกต้อง
            </button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php admin_footer(); ?>
