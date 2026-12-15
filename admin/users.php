<?php
define('CURRENT_PORTAL', 'admin');
require __DIR__ . '/../includes/backoffice_layout.php';
$staff = require_portal_user('admin', 'users');
$pdo = db();
$tab = $_GET['tab'] ?? 'staff';
$q = trim($_GET['q'] ?? '');
$msg = '';
$err = '';

$permLabels = [
    'dashboard' => 'เข้าหน้า Dashboard ภาพรวม',
    'reports' => 'ดูยอดขายรายสัปดาห์ & รายเดือน (กราฟการเงิน)',
    'products' => 'เพิ่ม / แก้ไขเมนูสินค้าและรูปภาพ',
    'stock' => 'เช็คและปรับสต๊อกสินค้า',
    'orders' => 'ดูรายการคำสั่งซื้อและเปลี่ยนสถานะชง',
    'payments' => 'ตรวจสอบการชำระเงิน / ยืนยันสลิป',
    'settings' => 'เข้าหน้าตั้งค่าร้าน (ส่วนพนักงาน)',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';

    if ($act === 'create_user') {
        $u = trim($_POST['username'] ?? '');
        $name = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $pass = $_POST['password'] ?? '';
        $role = in_array($_POST['role'] ?? 'staff', ['staff', 'member', 'admin'], true) ? $_POST['role'] : 'staff';

        $perms = null;
        if ($role !== 'member') {
            $pArr = [];
            foreach (array_keys($permLabels) as $pk) {
                $pArr[$pk] = $role === 'admin' ? true : !empty($_POST['perms'][$pk]);
            }
            $perms = json_encode($pArr);
        }

        if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $u)) {
            $err = 'รหัสผู้ใช้ (iduser / Username) ต้องเป็นภาษาอังกฤษหรือตัวเลข 3-30 ตัวอักษร';
        } elseif ($phone !== '' && !preg_match('/^[0-9]{9,10}$/', $phone)) {
            $err = 'เบอร์โทรต้องเป็นตัวเลข 9-10 หลักเท่านั้น';
        } elseif ($name === '' || mb_strlen($pass) < 8) {
            $err = 'กรุณากรอกชื่อ-นามสกุล และรหัสผ่านอย่างน้อย 8 ตัวอักษรขึ้นไป';
        } else {
            $chk = $pdo->prepare("SELECT id FROM users WHERE username=?");
            $chk->execute([$u]);
            if ($chk->fetch()) {
                $err = "รหัสผู้ใช้ \"{$u}\" ถูกใช้งานแล้วในระบบ";
            } else {
                $pdo->prepare("INSERT INTO users (username, full_name, phone, email, password_hash, role, permissions, active) VALUES (?,?,?,?,?,?,?,1)")
                    ->execute([$u, $name, $phone, $email, password_hash($pass, PASSWORD_DEFAULT), $role, $perms]);
                $msg = "สร้างบัญชี {$u} ({$role}) เรียบร้อยแล้ว";
            }
        }
        $tab = $role === 'member' ? 'members' : 'staff';
    }

    if ($act === 'update_perms') {
        $uid = (int)$_POST['id'];
        $perms = [];
        foreach (array_keys($permLabels) as $pk) {
            $perms[$pk] = !empty($_POST['perms'][$pk]);
        }
        $pdo->prepare("UPDATE users SET permissions=? WHERE id=? AND role='staff'")->execute([json_encode($perms), $uid]);
        $msg = 'บันทึกการกำหนดสิทธิ์พนักงานเรียบร้อยแล้ว';
        $tab = 'staff';
    }

    if ($act === 'change_role') {
        $uid = (int)$_POST['id'];
        $newRole = $_POST['new_role'] ?? '';
        if ($uid === (int)$staff['id']) {
            $err = 'ไม่สามารถเปลี่ยนระดับสิทธิ์ของบัญชีตัวเองได้';
        } elseif (in_array($newRole, ['admin', 'staff', 'member'], true)) {
            $defPerms = $newRole === 'member' ? null : json_encode(default_permissions($newRole));
            $pdo->prepare("UPDATE users SET role=?, permissions=? WHERE id=?")->execute([$newRole, $defPerms, $uid]);
            $msg = 'เปลี่ยนประเภทสิทธิ์ผู้ใช้เรียบร้อยแล้ว';
        }
        $tab = $_POST['back_tab'] ?? 'staff';
    }

    if ($act === 'toggle_active') {
        $uid = (int)$_POST['id'];
        if ($uid === (int)$staff['id']) {
            $err = 'ไม่สามารถระงับบัญชีตัวเองได้';
        } else {
            $pdo->prepare("UPDATE users SET active = 1 - active WHERE id=?")->execute([$uid]);
            $msg = 'อัปเดตสถานะการใช้งานบัญชีเรียบร้อยแล้ว';
        }
        $tab = $_POST['back_tab'] ?? 'staff';
    }

    if ($act === 'reset_pass') {
        $uid = (int)$_POST['id'];
        $np = $_POST['new_password'] ?? '';
        if (mb_strlen($np) >= 8) {
            $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($np, PASSWORD_DEFAULT), $uid]);
            $msg = 'รีเซ็ตรหัสผ่านเรียบร้อยแล้ว';
        } else {
            $err = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษรขึ้นไป';
        }
        $tab = $_POST['back_tab'] ?? 'staff';
    }

    if ($act === 'delete_user') {
        $uid = (int)$_POST['id'];
        if ($uid === (int)$staff['id']) {
            $err = 'ไม่สามารถลบบัญชีตัวเองได้';
        } else {
            $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$uid]);
            $msg = 'ลบบัญชีผู้ใช้เรียบร้อยแล้ว';
        }
        $tab = $_POST['back_tab'] ?? 'staff';
    }
}

$staffList = $pdo->query("SELECT * FROM users WHERE role IN ('admin','staff') ORDER BY role ASC, id ASC")->fetchAll();
$memSql = "SELECT u.*, (SELECT COUNT(*) FROM orders WHERE member_id=u.id) ord_cnt, (SELECT COALESCE(SUM(pay_amount),0) FROM orders WHERE member_id=u.id AND status='paid') ord_sum FROM users u WHERE u.role='member'";
$memParams = [];
if ($q !== '' && $tab === 'members') {
    $memSql .= " AND (u.username LIKE ? OR u.full_name LIKE ? OR u.phone LIKE ?)";
    $memParams = ["%{$q}%", "%{$q}%", "%{$q}%"];
}
$memSql .= " ORDER BY u.id DESC";
$stMem = $pdo->prepare($memSql);
$stMem->execute($memParams);
$memberList = $stMem->fetchAll();

admin_header('จัดการพนักงาน & สมาชิก', 'users');
?>

<?php if ($msg): ?><div class="alert alert-success rounded-3 py-2 small"><i class="bi bi-check-circle me-1" aria-hidden="true"></i> <?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger rounded-3 py-2 small"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i> <?= h($err) ?></div><?php endif; ?>

<ul class="nav nav-pills gap-2 mb-3">
  <li class="nav-item">
    <a class="nav-link rounded-pill <?= $tab === 'staff' ? 'active' : 'bg-white text-dark border' ?>" style="<?= $tab === 'staff' ? 'background:var(--o1)' : '' ?>" href="?tab=staff">
      <i class="bi bi-person-badge"></i> พนักงาน & กำหนดสิทธิ์ (<?= count($staffList) ?>)
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link rounded-pill <?= $tab === 'members' ? 'active' : 'bg-white text-dark border' ?>" style="<?= $tab === 'members' ? 'background:var(--o1)' : '' ?>" href="?tab=members">
      <i class="bi bi-people"></i> สมาชิก Member (<?= count($memberList) ?>)
    </a>
  </li>
</ul>

<?php if ($tab === 'staff'): ?>
  <div class="row g-3">
    <!-- Create Staff iduser -->
    <div class="col-12 col-lg-4">
      <div class="panel-card">
        <h6 class="fw-bold mb-3"><i class="bi bi-person-plus-fill me-1" style="color:var(--o1)"></i> สร้าง iduser สำหรับพนักงาน</h6>
        <form method="post">
          <input type="hidden" name="act" value="create_user">
          <div class="mb-2">
            <label for="newStaffUser" class="form-label small fw-semibold">รหัสพนักงาน (iduser) *</label>
            <input id="newStaffUser" name="username" class="form-control" placeholder="เช่น staff02" required>
          </div>
          <div class="mb-2">
            <label for="newStaffName" class="form-label small fw-semibold">ชื่อ-นามสกุลพนักงาน *</label>
            <input id="newStaffName" name="full_name" class="form-control" placeholder="เช่น น้องบีม บาริสต้า" required>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label for="newStaffPhone" class="form-label small fw-semibold">เบอร์โทร</label>
              <input id="newStaffPhone" name="phone" type="tel" data-digits-only="1" inputmode="numeric" pattern="[0-9]{9,10}" maxlength="10" class="form-control" placeholder="เช่น 0812345678">
            </div>
            <div class="col-6">
              <label for="newRoleSel" class="form-label small fw-semibold">ระดับบัญชี</label>
              <select name="role" class="form-select" id="newRoleSel">
                <option value="staff" selected>Staff (พนักงาน)</option>
                <option value="admin">Admin (ผู้ดูแล)</option>
              </select>
            </div>
          </div>
          <div class="mb-3">
            <label for="newStaffPass" class="form-label small fw-semibold">รหัสผ่าน (อย่างน้อย 8 ตัว) *</label>
            <input id="newStaffPass" name="password" type="password" minlength="8" class="form-control" placeholder="อย่างน้อย 8 ตัวอักษร" required>
          </div>
          <div class="mb-3 p-3 rounded-3 border" style="background:var(--bg-page);border-color:var(--o-border)!important" id="newPermBox">
            <label class="form-label small fw-bold mb-2">กำหนดสิทธิ์การเข้าถึงเมนู</label>
            <?php foreach ($permLabels as $pk => $pl): ?>
              <div class="form-check mb-1">
                <input class="form-check-input" type="checkbox" name="perms[<?= $pk ?>]" id="new_<?= $pk ?>"
                  <?= in_array($pk, ['dashboard', 'products', 'stock', 'orders', 'payments', 'settings'], true) ? 'checked' : '' ?>>
                <label class="form-check-label small" for="new_<?= $pk ?>"><?= h($pl) ?></label>
              </div>
            <?php endforeach; ?>
          </div>
          <button class="btn btn-o w-100 py-2">สร้างบัญชี iduser พนักงาน</button>
        </form>
      </div>
    </div>

    <!-- Staff & Admin Permission Control -->
    <div class="col-12 col-lg-8">
      <div class="panel-card">
        <h6 class="fw-bold mb-3"><i class="bi bi-shield-check me-1" style="color:var(--o1)"></i> ควบคุมสิทธิ์ Users พนักงาน & Admin</h6>
        <div class="d-flex flex-column gap-3">
          <?php foreach ($staffList as $u):
            $uPerms = json_decode((string)$u['permissions'], true) ?: default_permissions($u['role']);
            $isSelf = (int)$u['id'] === (int)$staff['id'];
          ?>
            <div class="p-3 rounded-3 border bg-white">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                  <span class="badge bg-<?= $u['role'] === 'admin' ? 'danger' : 'warning text-dark' ?> rounded-pill me-1"><?= strtoupper($u['role']) ?></span>
                  <b><?= h($u['full_name']) ?></b>
                  <span class="text-muted small">(iduser: <b><?= h($u['username']) ?></b><?= $u['phone'] ? ' · ' . h($u['phone']) : '' ?>)</span>
                </div>

                <?php if (!$isSelf): ?>
                  <div class="d-flex flex-wrap gap-1 align-items-center">
                    <form method="post" class="d-inline">
                      <input type="hidden" name="act" value="change_role">
                      <input type="hidden" name="back_tab" value="staff">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <select name="new_role" class="form-select form-select-sm rounded-pill" onchange="this.form.submit()">
                        <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>สิทธิ์: Admin</option>
                        <option value="staff" <?= $u['role'] === 'staff' ? 'selected' : '' ?>>สิทธิ์: Staff พนักงาน</option>
                        <option value="member">ย้ายเป็น Member</option>
                      </select>
                    </form>
                    <form method="post" class="d-inline">
                      <input type="hidden" name="act" value="toggle_active">
                      <input type="hidden" name="back_tab" value="staff">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <button class="btn btn-sm rounded-pill <?= $u['active'] ? 'btn-success' : 'btn-secondary' ?>">
                        <?= $u['active'] ? 'เปิดใช้งาน' : 'ระงับบัญชี' ?>
                      </button>
                    </form>
                    <form method="post" class="d-inline" onsubmit="return confirm('ลบบัญชี <?= h($u['username']) ?> ?')">
                      <input type="hidden" name="act" value="delete_user">
                      <input type="hidden" name="back_tab" value="staff">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <button class="btn btn-sm btn-outline-danger rounded-pill"><i class="bi bi-trash"></i></button>
                    </form>
                  </div>
                <?php else: ?>
                  <span class="badge bg-light text-dark border rounded-pill">บัญชีของคุณ</span>
                <?php endif; ?>
              </div>

              <?php if ($u['role'] === 'staff'): ?>
                <form method="post" class="mt-2 pt-2 border-top">
                  <input type="hidden" name="act" value="update_perms">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <div class="row g-1 mb-2">
                    <?php foreach ($permLabels as $pk => $pl): ?>
                      <div class="col-12 col-md-6">
                        <label class="small d-flex align-items-center gap-2">
                          <input type="checkbox" class="form-check-input mt-0" name="perms[<?= $pk ?>]" <?= !empty($uPerms[$pk]) ? 'checked' : '' ?>>
                          <span><?= h($pl) ?></span>
                        </label>
                      </div>
                    <?php endforeach; ?>
                  </div>
                  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                    <button class="btn btn-sm btn-o px-3">บันทึกสิทธิ์พนักงาน</button>
                  </div>
                </form>
              <?php else: ?>
                <div class="small text-muted">บัญชี Admin มีสิทธิ์ควบคุมทุกส่วนของเว็บไซต์โดยอัตโนมัติ</div>
              <?php endif; ?>

              <form method="post" class="d-flex gap-2 align-items-center mt-2 pt-2 border-top" style="max-width:320px">
                <input type="hidden" name="act" value="reset_pass">
                <input type="hidden" name="back_tab" value="staff">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <input name="new_password" type="password" minlength="8" class="form-control form-control-sm rounded-pill" placeholder="ตั้งรหัสผ่านใหม่ (8 ตัวขึ้นไป)" required>
                <button class="btn btn-sm btn-outline-secondary rounded-pill text-nowrap">เปลี่ยนรหัส</button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

<?php else: ?>
  <div class="panel-card">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <h6 class="fw-bold mb-0"><i class="bi bi-people-fill me-1" style="color:var(--o1)"></i> จัดการสมาชิกและสิทธิ์ Member</h6>
      <form method="get" class="d-flex gap-1">
        <input type="hidden" name="tab" value="members">
        <input name="q" class="form-control form-control-sm rounded-pill px-3" placeholder="ค้นหาชื่อ / Username / เบอร์โทร..." value="<?= h($q) ?>">
        <button class="btn btn-sm btn-o px-3">ค้นหา</button>
      </form>
    </div>

    <?php if (!$memberList): ?>
      <div class="text-muted text-center py-4">ไม่พบรายชื่อสมาชิก</div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr class="small text-muted">
              <th>ชื่อสมาชิก / Username</th>
              <th>ข้อมูลติดต่อ</th>
              <th>ประวัติสั่งซื้อ</th>
              <th>ระดับสิทธิ์</th>
              <th>สถานะบัญชี</th>
              <th>รีเซ็ตรหัสผ่าน / ลบ</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($memberList as $m): ?>
              <tr>
                <td>
                  <b><?= h($m['full_name']) ?></b>
                  <div class="small text-muted">@<?= h($m['username']) ?></div>
                </td>
                <td class="small">
                  <div><?= h($m['phone'] ?: '-') ?></div>
                  <div class="text-muted"><?= h($m['email'] ?: '') ?></div>
                </td>
                <td>
                  <div><b><?= (int)$m['ord_cnt'] ?></b> ออเดอร์</div>
                  <div class="small fw-semibold" style="color:var(--o1)">฿<?= baht($m['ord_sum']) ?></div>
                </td>
                <td>
                  <form method="post">
                    <input type="hidden" name="act" value="change_role">
                    <input type="hidden" name="back_tab" value="members">
                    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                    <select name="new_role" class="form-select form-select-sm rounded-pill" style="width:135px" onchange="this.form.submit()">
                      <option value="member" selected>Member สมาชิก</option>
                      <option value="staff">เลื่อนเป็น Staff</option>
                    </select>
                  </form>
                </td>
                <td>
                  <form method="post">
                    <input type="hidden" name="act" value="toggle_active">
                    <input type="hidden" name="back_tab" value="members">
                    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                    <button class="btn btn-sm rounded-pill <?= $m['active'] ? 'btn-success' : 'btn-danger' ?>">
                      <?= $m['active'] ? 'ใช้งานปกติ' : 'ระงับสิทธิ์' ?>
                    </button>
                  </form>
                </td>
                <td>
                  <div class="d-flex gap-1 align-items-center">
                    <form method="post" class="d-flex gap-1" style="max-width:205px">
                      <input type="hidden" name="act" value="reset_pass">
                      <input type="hidden" name="back_tab" value="members">
                      <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                      <input name="new_password" type="password" minlength="8" class="form-control form-control-sm rounded-pill" placeholder="รหัสใหม่ (8+)" required>
                      <button class="btn btn-sm btn-outline-secondary rounded-pill">ตั้ง</button>
                    </form>
                    <form method="post" onsubmit="return confirm('ลบสมาชิก @<?= h($m['username']) ?> ?')">
                      <input type="hidden" name="act" value="delete_user">
                      <input type="hidden" name="back_tab" value="members">
                      <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                      <button class="btn btn-sm btn-outline-danger rounded-pill"><i class="bi bi-trash"></i></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php admin_footer(); ?>
