<?php
require_once __DIR__ . '/../backoffice_layout.php';
$portal = defined('CURRENT_PORTAL') ? CURRENT_PORTAL : 'staff';
$staff = require_portal_user($portal);
if (!has_perm('products') && !has_perm('stock')) {
    require_portal_user($portal, 'products');
}
$pdo = db();
$act = $_GET['act'] ?? 'list';
$editId = (int)($_GET['id'] ?? 0);
$selId = (int)($_GET['sel'] ?? 0);
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAct = $_POST['post_act'] ?? '';

    if ($postAct === 'toggle_active' && has_perm('products')) {
        $id = (int)$_POST['id'];
        $pdo->prepare("UPDATE products SET active = 1 - active WHERE id=?")->execute([$id]);
        header('Location: products.php?sel=' . $id . (isset($_GET['cat']) ? '&cat=' . urlencode($_GET['cat']) : ''));
        exit;
    }

    if ($postAct === 'quick_panel_save' && (has_perm('products') || has_perm('stock'))) {
        $id = (int)$_POST['id'];
        $stock = max(0, (int)($_POST['stock'] ?? 0));
        $sweets = $_POST['sweetness'] ?? ['0%', '25%', '50%', '75%', '100%'];
        $sweetStr = implode(',', array_map('trim', (array)$sweets));
        if ($sweetStr === '') {
            $sweetStr = '0%,25%,50%,75%,100%';
        }

        if (has_perm('stock')) {
            $stOld = $pdo->prepare("SELECT stock FROM products WHERE id=?");
            $stOld->execute([$id]);
            $oldStk = (int)$stOld->fetchColumn();
            $pdo->prepare("UPDATE products SET stock=? WHERE id=?")->execute([$stock, $id]);
            if ($stock !== $oldStk) {
                log_stock_change($pdo, $id, $stock - $oldStk, $stock, 'ปรับสต๊อกหน้าจัดการสินค้า', (int)$staff['id']);
            }
        }
        if (has_perm('products')) {
            $price = (float)($_POST['price'] ?? 25);
            if ($price > 0) {
                $pdo->prepare("UPDATE products SET price=?, sweetness_options=? WHERE id=?")->execute([$price, $sweetStr, $id]);
            }
        }
        header('Location: products.php?sel=' . $id . '&msg=saved');
        exit;
    }

    if ($postAct === 'delete' && is_admin()) {
        $id = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM products WHERE id=?")->execute([$id]);
        header('Location: products.php?msg=deleted');
        exit;
    }

    if ($postAct === 'save' && has_perm('products')) {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $cat = trim($_POST['category'] ?? 'กาแฟ');
        $sku = trim($_POST['sku'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $price = (float)($_POST['price'] ?? 25);
        $stock = max(0, (int)($_POST['stock'] ?? 50));
        $low = max(0, (int)($_POST['low_stock_threshold'] ?? 10));
        $active = isset($_POST['active']) ? 1 : 0;
        $icon = trim($_POST['icon'] ?? '☕');
        $sweets = $_POST['sweetness'] ?? ['0%', '25%', '50%', '75%', '100%'];
        $sweetStr = implode(',', array_map('trim', (array)$sweets));
        if ($sweetStr === '') {
            $sweetStr = '0%,25%,50%,75%,100%';
        }

        $imgPath = trim($_POST['existing_image'] ?? '');
        if (!empty($_FILES['image']['tmp_name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $f = $_FILES['image'];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && $f['size'] <= 5 * 1024 * 1024) {
                $ext = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
                $dir = PROJECT_ROOT . '/storage/products';
                if (!is_dir($dir)) {
                    mkdir($dir, 0775, true);
                }
                $fname = 'prod_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (move_uploaded_file($f['tmp_name'], $dir . '/' . $fname)) {
                    $dest = $dir . '/' . $fname;
                    if (function_exists('imagecreatefromstring')) {
                        $srcImg = @imagecreatefromstring((string)file_get_contents($dest));
                        if ($srcImg) {
                            $sw = imagesx($srcImg);
                            $sh = imagesy($srcImg);
                            $side = min($sw, $sh);
                            $dstImg = imagecreatetruecolor(240, 240);
                            imagefill($dstImg, 0, 0, imagecolorallocate($dstImg, 255, 255, 255));
                            imagecopyresampled($dstImg, $srcImg, 0, 0, (int)(($sw - $side) / 2), (int)(($sh - $side) / 2), 240, 240, $side, $side);
                            if ($ext === 'png') {
                                imagepng($dstImg, $dest, 6);
                            } elseif ($ext === 'webp' && function_exists('imagewebp')) {
                                imagewebp($dstImg, $dest, 82);
                            } else {
                                imageinterlace($dstImg, true);
                                imagejpeg($dstImg, $dest, 82);
                            }
                            if ($ext !== 'webp' && function_exists('imagewebp')) {
                                imagewebp($dstImg, preg_replace('/\.(jpe?g|png)$/i', '.webp', $dest), 82);
                            }
                            imagedestroy($srcImg);
                            imagedestroy($dstImg);
                        }
                    }
                    $imgPath = 'storage/products/' . $fname;
                }
            } else {
                $err = 'ไฟล์รูปต้องเป็น JPG, PNG หรือ WEBP ขนาดไม่เกิน 5 MB';
            }
        } elseif ($imgPath === '') {
            $defaultMap = [
                'กาแฟ' => 'assets/drinks/coffee.svg',
                'ชา' => 'assets/drinks/thaitea.svg',
                'นม/โกโก้' => 'assets/drinks/cocoa.svg',
                'อิตาเลียนโซดา' => 'assets/drinks/redsoda.svg',
                'ปั่น' => 'assets/drinks/latte.svg',
            ];
            $imgPath = $defaultMap[$cat] ?? 'assets/drinks/coffee.svg';
        }

        if ($err === '') {
            if ($name === '' || $price <= 0) {
                $err = 'กรุณากรอกชื่อสินค้าและราคาที่ถูกต้อง';
            } elseif ($id > 0) {
                $pdo->prepare("UPDATE products SET sku=?, name=?, category=?, description=?, price=?, image=?, icon=?, stock=?, low_stock_threshold=?, sweetness_options=?, active=? WHERE id=?")
                    ->execute([$sku, $name, $cat, $desc, $price, $imgPath, $icon, $stock, $low, $sweetStr, $active, $id]);
                header('Location: products.php?sel=' . $id . '&msg=saved');
                exit;
            } else {
                $pdo->prepare("INSERT INTO products (sku, name, category, description, price, image, icon, stock, low_stock_threshold, sweetness_options, active, sort) VALUES (?,?,?,?,?,?,?,?,?,?,?,10)")
                    ->execute([$sku, $name, $cat, $desc, $price, $imgPath, $icon, $stock, $low, $sweetStr, $active]);
                $newId = (int)$pdo->lastInsertId();
                log_stock_change($pdo, $newId, $stock, $stock, 'เพิ่มสินค้าใหม่เข้าสต๊อก', (int)$staff['id']);
                header('Location: products.php?sel=' . $newId . '&msg=saved');
                exit;
            }
        }
        $act = $id > 0 ? 'edit' : 'add';
        $editId = $id;
    }
}

$catFilter = $_GET['cat'] ?? 'all';
$products = $pdo->query("SELECT * FROM products ORDER BY sort ASC, id ASC")->fetchAll();
$categories = ['กาแฟ', 'ชา', 'นม/โกโก้', 'อิตาเลียนโซดา', 'ปั่น'];

$editProduct = [
    'id' => 0,
    'sku' => '',
    'name' => '',
    'category' => 'กาแฟ',
    'description' => '',
    'price' => '25',
    'image' => '',
    'icon' => '☕',
    'stock' => 50,
    'low_stock_threshold' => 10,
    'sweetness_options' => '0%,25%,50%,75%,100%',
    'active' => 1,
];
if ($act === 'edit' && $editId > 0) {
    $st = $pdo->prepare("SELECT * FROM products WHERE id=?");
    $st->execute([$editId]);
    if ($found = $st->fetch()) {
        $editProduct = $found;
    }
}

admin_header($act === 'add' ? 'เพิ่มสินค้า' : ($act === 'edit' ? 'แก้ไขสินค้า' : 'จัดการสินค้า'), 'products');
?>

<?php if (isset($_GET['msg'])): ?>
  <div class="alert alert-success rounded-3 py-2 small">
    <?= $_GET['msg'] === 'deleted' ? 'ลบสินค้าเรียบร้อยแล้ว' : 'บันทึกข้อมูลสินค้าเรียบร้อยแล้ว' ?>
  </div>
<?php endif; ?>
<?php if ($err): ?>
  <div class="alert alert-danger rounded-3 py-2 small"><?= h($err) ?></div>
<?php endif; ?>

<?php if (($act === 'add' || $act === 'edit') && has_perm('products')):
  $selSweets = array_map('trim', explode(',', $editProduct['sweetness_options'] ?: '0%,25%,50%,75%,100%'));
?>
  <div class="d-flex align-items-center gap-3 mb-3">
    <a href="products.php" class="btn btn-sm bg-white rounded-pill px-3 border fw-medium"><i class="bi bi-chevron-left"></i> กลับ</a>
    <span class="small text-muted">จัดการเมนู &gt; <b style="color:var(--o1)"><?= $act === 'add' ? 'เพิ่มสินค้า' : 'แก้ไขสินค้า' ?></b></span>
  </div>

  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="post_act" value="save">
    <input type="hidden" name="id" value="<?= (int)$editProduct['id'] ?>">
    <input type="hidden" name="existing_image" value="<?= h($editProduct['image']) ?>">

    <div class="row g-3">
      <div class="col-12 col-lg-8">
        <div class="panel-card h-100">
          <h6 class="fw-bold mb-3"><i class="bi bi-cup-hot-fill me-1" style="color:var(--o1)"></i> ข้อมูลสินค้า</h6>

          <div class="row g-3">
            <div class="col-md-7">
              <label class="form-label small fw-semibold">ชื่อสินค้า *</label>
              <input name="name" id="pNameInput" class="form-control" placeholder="เช่น กาแฟสด, ชาไทยเย็น" value="<?= h($editProduct['name']) ?>" required>
            </div>
            <div class="col-md-5">
              <label class="form-label small fw-semibold">หมวดหมู่ *</label>
              <select name="category" class="form-select">
                <?php foreach ($categories as $c): ?>
                  <option value="<?= h($c) ?>" <?= $editProduct['category'] === $c ? 'selected' : '' ?>><?= h($c) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-4">
              <label class="form-label small fw-semibold">ราคา (บาท) * <span class="text-muted">(20–25 ฿)</span></label>
              <div class="input-group">
                <span class="input-group-text bg-white fw-bold" style="color:var(--o1)">฿</span>
                <input name="price" id="pPriceInput" type="number" step="1" min="1" max="200" class="form-control" value="<?= h(baht_int($editProduct['price'])) ?>" required>
              </div>
              <div class="d-flex gap-1 mt-1">
                <button type="button" class="btn btn-sm btn-light border rounded-pill py-0 px-2 small" onclick="setPrice(20)">฿20</button>
                <button type="button" class="btn btn-sm btn-light border rounded-pill py-0 px-2 small" onclick="setPrice(25)">฿25</button>
              </div>
            </div>

            <div class="col-md-4">
              <label class="form-label small fw-semibold">สถานะการขาย</label>
              <div class="form-check form-switch mt-2">
                <input class="form-check-input" type="checkbox" name="active" id="activeSw" style="width:2.6em;height:1.35em" <?= $editProduct['active'] ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold text-success ms-1" for="activeSw">เปิดขาย</label>
              </div>
            </div>

            <div class="col-md-4">
              <label class="form-label small fw-semibold">รหัสสินค้า</label>
              <input name="sku" class="form-control" placeholder="เช่น CF-001" value="<?= h($editProduct['sku']) ?>">
            </div>

            <div class="col-md-6">
              <label class="form-label small fw-semibold">จำนวนสต๊อกคงเหลือ (แก้ว)</label>
              <input name="stock" type="number" min="0" class="form-control" value="<?= (int)$editProduct['stock'] ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">แจ้งเตือนสต๊อกใกล้หมดเมื่อเหลือน้อยกว่า (แก้ว)</label>
              <input name="low_stock_threshold" type="number" min="0" class="form-control" value="<?= (int)$editProduct['low_stock_threshold'] ?>">
            </div>

            <div class="col-12">
              <label class="form-label small fw-semibold">รายละเอียดสินค้า</label>
              <textarea name="description" class="form-control" rows="2" placeholder="อธิบายเมนูสั้นๆ เช่น กาแฟคั่วกลาง หอมนุ่ม ชงสดทุกแก้ว"><?= h($editProduct['description']) ?></textarea>
            </div>

            <div class="col-12">
              <label class="form-label small fw-semibold">รูปสินค้า</label>
              <label class="upload-dropzone d-block" for="imgFile" id="dropZone">
                <input type="file" name="image" id="imgFile" accept="image/jpeg,image/png,image/webp" class="d-none">
                <div class="mx-auto mb-2 d-inline-flex align-items-center justify-content-center rounded-4" style="width:58px;height:72px;border:2px dashed var(--o-brand);background:#fff;color:var(--o1);font-size:1.8rem;font-weight:700">+</div>
                <div class="fw-semibold">ลากรูปมาวาง หรือ <span style="color:var(--o1);text-decoration:underline">เลือกไฟล์รูปเครื่องดื่ม</span></div>
                <div class="small text-muted">รองรับ JPG, PNG, WEBP ขนาดไม่เกิน 5 MB</div>
                <div id="fileChosenText" class="small fw-semibold text-success mt-1"></div>
              </label>
            </div>
          </div>
        </div>
      </div>

      <div class="col-12 col-lg-4">
        <div class="panel-card h-100 d-flex flex-column justify-content-between">
          <div>
            <h6 class="fw-bold mb-3"><i class="bi bi-sliders me-1" style="color:var(--o1)"></i> ตัวเลือกสินค้า</h6>

            <div class="mb-4">
              <label class="form-label small fw-semibold mb-2">ระดับความหวาน (เลือกระดับที่เปิดให้ลูกค้าสั่ง)</label>
              <div class="d-flex flex-wrap gap-2">
                <?php foreach (['0%', '25%', '50%', '75%', '100%'] as $sw): ?>
                  <label class="sweet-chip <?= in_array($sw, $selSweets, true) ? 'active' : '' ?>" style="cursor:pointer">
                    <input type="checkbox" name="sweetness[]" value="<?= $sw ?>" class="d-none sw-chk" <?= in_array($sw, $selSweets, true) ? 'checked' : '' ?>>
                    <?= $sw ?>
                  </label>
                <?php endforeach; ?>
              </div>
              <div class="text-muted mt-2" style="font-size:.78rem">* เลือกเฉพาะระดับความหวาน (ขนาดแก้วเดียวมาตรฐาน ราคา 20–25 บาท)</div>
            </div>

            <div class="small fw-semibold mb-2">ตัวอย่างการแสดงผลหน้าร้าน</div>
            <div class="p-4 rounded-3 border text-center" style="background:var(--o-soft);border-style:dashed!important;border-color:var(--o-border)!important">
              <?php $hasExistingImg = !empty($editProduct['image']) && file_exists(PROJECT_ROOT . '/' . $editProduct['image']); ?>
              <?= render_picture(
                  $hasExistingImg ? $editProduct['image'] : 'assets/drinks/coffee.svg',
                  $editProduct['name'] ?: 'ตัวอย่างสินค้า',
                  105,
                  105,
                  ['id' => 'previewImg', 'class' => 'rounded-4 mb-2 shadow-sm', 'style' => 'width:105px;height:105px;object-fit:cover'],
                  '../'
              ) ?>
              <div class="fw-bold fs-6 mt-1" id="previewName"><?= h($editProduct['name'] ?: 'ชื่อสินค้า') ?></div>
              <div class="fw-bold fs-5" style="color:var(--o1)" id="previewPrice">฿<?= h(baht_int($editProduct['price'])) ?></div>
            </div>
          </div>

          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-o flex-grow-1 py-2">บันทึกสินค้า</button>
            <a href="products.php" class="btn bg-white border rounded-3 px-4 py-2">ยกเลิก</a>
          </div>
        </div>
      </div>
    </div>
  </form>

<?php else:
  $filtered = array_values(array_filter($products, fn($p) => $catFilter === 'all' || $p['category'] === $catFilter));
  $selectedProd = null;
  foreach ($filtered as $fp) {
    if ((int)$fp['id'] === $selId) {
      $selectedProd = $fp;
      break;
    }
  }
  if (!$selectedProd && !empty($filtered)) {
    $selectedProd = $filtered[0];
  }
?>

  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2">
      <a href="products.php" class="btn btn-sm rounded-pill px-3 <?= $catFilter === 'all' ? 'btn-o' : 'bg-white border' ?>">ทั้งหมด <?= count($products) ?></a>
      <?php foreach ($categories as $c): ?>
        <a href="products.php?cat=<?= urlencode($c) ?>" class="btn btn-sm rounded-pill px-3 <?= $catFilter === $c ? 'btn-o' : 'bg-white border' ?>"><?= h($c) ?></a>
      <?php endforeach; ?>
    </div>
    <?php if (has_perm('products')): ?>
      <a href="products.php?act=add" class="btn btn-o px-4">+ เพิ่มสินค้า</a>
    <?php endif; ?>
  </div>

  <div class="row g-3">
    <div class="col-12 col-lg-8">
      <div class="panel-card">
        <h6 class="fw-bold mb-3"><i class="bi bi-box-seam me-1" style="color:var(--o1)"></i> รายการสินค้า</h6>
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead>
              <tr class="small text-muted">
                <th></th>
                <th>ชื่อสินค้า</th>
                <th>หมวดหมู่</th>
                <th>ราคา</th>
                <th>สต๊อก</th>
                <th>สถานะการขาย</th>
                <th>แก้ไข</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($filtered as $p):
                $isSel = $selectedProd && (int)$selectedProd['id'] === (int)$p['id'];
                $hasImg = !empty($p['image']) && file_exists(PROJECT_ROOT . '/' . $p['image']);
              ?>
                <tr class="<?= $isSel ? 'table-warning bg-opacity-25' : '' ?>" style="cursor:pointer"
                  onclick="location.href='products.php?sel=<?= (int)$p['id'] ?><?= $catFilter !== 'all' ? '&cat=' . urlencode($catFilter) : '' ?>'">
                  <td style="width:52px">
                    <?php if ($hasImg): ?>
                      <?= render_picture($p['image'], $p['name'], 42, 42, ['class' => 'rounded-3', 'loading' => 'lazy', 'style' => 'width:42px;height:42px;object-fit:cover'], '../') ?>
                    <?php else: ?>
                      <span class="prod-fallback-thumb" style="width:42px;height:42px;font-size:1.1rem" aria-hidden="true"><i class="bi bi-cup-hot-fill"></i></span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="fw-bold"><?= h($p['name']) ?></div>
                    <?php if ($p['sku']): ?><div class="text-muted" style="font-size:.74rem"><?= h($p['sku']) ?></div><?php endif; ?>
                  </td>
                  <td class="small"><?= h($p['category']) ?></td>
                  <td class="fw-bold" style="color:var(--o1)">฿<?= baht_int($p['price']) ?></td>
                  <td>
                    <span class="badge rounded-pill bg-<?= (int)$p['stock'] <= 0 ? 'danger' : ((int)$p['stock'] <= (int)$p['low_stock_threshold'] ? 'warning text-dark' : 'light text-dark border') ?>">
                      <?= (int)$p['stock'] ?>
                    </span>
                  </td>
                  <td onclick="event.stopPropagation()">
                    <?php if (has_perm('products')): ?>
                      <form method="post" class="d-inline">
                        <input type="hidden" name="post_act" value="toggle_active">
                        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                        <div class="form-check form-switch d-inline-flex align-items-center gap-2 mb-0">
                          <input class="form-check-input" type="checkbox" onchange="this.form.submit()" style="cursor:pointer;width:2.4em;height:1.25em" <?= $p['active'] ? 'checked' : '' ?>>
                          <span class="small text-muted"><?= $p['active'] ? 'เปิดขาย' : 'ปิดขาย' ?></span>
                        </div>
                      </form>
                    <?php else: ?>
                      <span class="badge bg-<?= $p['active'] ? 'success' : 'secondary' ?>"><?= $p['active'] ? 'เปิดขาย' : 'ปิดขาย' ?></span>
                    <?php endif; ?>
                  </td>
                  <td onclick="event.stopPropagation()">
                    <?php if (has_perm('products')): ?>
                      <a href="products.php?act=edit&id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-light border rounded-circle" title="แก้ไขรายละเอียด/รูปภาพ">
                        <i class="bi bi-pencil"></i>
                      </a>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="col-12 col-lg-4">
      <div class="panel-card">
        <?php if ($selectedProd):
          $spSweets = array_map('trim', explode(',', $selectedProd['sweetness_options'] ?: '0%,25%,50%,75%,100%'));
          $spHasImg = !empty($selectedProd['image']) && file_exists(PROJECT_ROOT . '/' . $selectedProd['image']);
        ?>
          <h6 class="fw-bold mb-3"><i class="bi bi-sliders me-1" style="color:var(--o1)"></i> ตัวเลือกสินค้า · <?= h($selectedProd['name']) ?></h6>

          <div class="d-flex align-items-center gap-3 p-3 rounded-3 border mb-3" style="background:var(--o-soft);border-color:var(--o-border)!important">
            <?php if ($spHasImg): ?>
              <?= render_picture($selectedProd['image'], $selectedProd['name'], 60, 60, ['class' => 'rounded-3', 'style' => 'width:60px;height:60px;object-fit:cover'], '../') ?>
            <?php else: ?>
              <span class="prod-fallback-thumb" style="width:60px;height:60px;font-size:1.5rem" aria-hidden="true"><i class="bi bi-cup-hot-fill"></i></span>
            <?php endif; ?>
            <div>
              <div class="fw-bold"><?= h($selectedProd['name']) ?></div>
              <div class="small text-muted"><?= h($selectedProd['description'] ?: $selectedProd['category']) ?></div>
              <?php if (has_perm('products')): ?>
                <a href="products.php?act=edit&id=<?= (int)$selectedProd['id'] ?>" class="small fw-semibold" style="color:var(--o1)">เปลี่ยนรูปภาพ / แก้ไขเต็มรูปแบบ →</a>
              <?php endif; ?>
            </div>
          </div>

          <form method="post">
            <input type="hidden" name="post_act" value="quick_panel_save">
            <input type="hidden" name="id" value="<?= (int)$selectedProd['id'] ?>">

            <div class="mb-3">
              <label class="form-label small fw-semibold">ระดับความหวาน</label>
              <div class="d-flex flex-wrap gap-2">
                <?php foreach (['0%', '25%', '50%', '75%', '100%'] as $sw): ?>
                  <label class="sweet-chip <?= in_array($sw, $spSweets, true) ? 'active' : '' ?>" style="cursor:pointer">
                    <input type="checkbox" name="sweetness[]" value="<?= $sw ?>" class="d-none sw-chk2" <?= in_array($sw, $spSweets, true) ? 'checked' : '' ?> <?= has_perm('products') ? '' : 'disabled' ?>>
                    <?= $sw ?>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="row g-2 mb-3">
              <div class="col-6">
                <label class="form-label small fw-semibold">ราคาขาย (บาท)</label>
                <input type="number" name="price" value="<?= h(baht_int($selectedProd['price'])) ?>" min="1" class="form-control" <?= has_perm('products') ? '' : 'readonly' ?>>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">สต๊อกคงเหลือ (แก้ว)</label>
                <input type="number" name="stock" value="<?= (int)$selectedProd['stock'] ?>" min="0" class="form-control" <?= has_perm('stock') ? '' : 'readonly' ?>>
              </div>
            </div>

            <div class="d-flex gap-2 mt-3">
              <button type="submit" class="btn btn-o flex-grow-1 py-2">บันทึก</button>
              <?php if (is_admin()): ?>
                <button type="submit" name="post_act" value="delete" class="btn bg-white border border-danger text-danger rounded-3 px-3 py-2"
                  onclick="return confirm('ยืนยันลบเมนู <?= h($selectedProd['name']) ?> ?')">ลบสินค้า</button>
              <?php endif; ?>
            </div>
          </form>
        <?php else: ?>
          <div class="text-muted text-center py-4">ไม่มีรายการสินค้าในหมวดนี้</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php admin_footer(); ?>
