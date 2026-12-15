<?php
require __DIR__ . '/includes/layout.php';

$settings = get_settings();
$member = current_member();
$shopOpen = ($settings['shop_open'] ?? '1') === '1';

$products = db()->query("SELECT * FROM products WHERE active=1 ORDER BY sort ASC, id ASC")->fetchAll();
$groupedProducts = [];
foreach ($products as $p) {
    $groupedProducts[$p['category']][] = $p;
}
$categories = array_keys($groupedProducts);

site_header('สั่งเครื่องดื่มออนไลน์', 'home');
?>

<div class="app-order-workspace">
  <!-- Left Workspace: Store Status Strip, Sticky Filters & Categorized Drink Grid -->
  <div class="app-menu-pane">
    <section class="store-status-strip" aria-label="สถานะร้านและการสั่งซื้อ">
      <div class="store-status-main">
        <h1 class="store-headline"><?= h($settings['shop_name']) ?> — <?= h($settings['shop_subtitle']) ?></h1>
        <p class="store-subcopy">
          <?= !empty($settings['shop_announcement']) ? h($settings['shop_announcement']) : 'ชงสดใหม่แก้วต่อแก้ว ราคาประหยัด 20–25 บาท สั่งล่วงหน้าและรับคิวทันที' ?>
        </p>
      </div>
      <div class="store-status-meta">
        <?php if (!$shopOpen): ?>
          <span class="badge bg-danger px-3 py-2"><i class="bi bi-clock-history me-1" aria-hidden="true"></i> ขณะนี้ร้านปิดรับออเดอร์ชั่วคราว</span>
        <?php else: ?>
          <div class="store-live-pill">
            <span class="shop-open-dot" aria-hidden="true"></span>
            <span class="store-open-text">เปิดให้บริการ</span>
            <span class="text-muted">· เตรียม ~<?= (int)($settings['prep_time_min'] ?? 5) ?> นาที</span>
          </div>
        <?php endif; ?>
        <div class="store-flow-cues d-none d-md-flex" aria-label="ขั้นตอนการสั่งซื้อ">
          <span><i class="bi bi-cup-straw me-1" aria-hidden="true"></i>เลือกเมนูและความหวาน</span>
          <span><i class="bi bi-qr-code-scan me-1" aria-hidden="true"></i>สแกนจ่าย PromptPay</span>
          <span><i class="bi bi-bell me-1" aria-hidden="true"></i>รับแจ้งเตือนคิว</span>
        </div>
      </div>
    </section>

    <section class="toolbar-card sticky-filter-bar" aria-label="ค้นหาและกรองเมนูเครื่องดื่ม">
      <div class="row g-2 align-items-center">
        <div class="col-12 col-xl-4">
          <div class="search-box">
            <i class="bi bi-search text-muted" aria-hidden="true"></i>
            <label for="searchInput" class="visually-hidden">ค้นหาชื่อเมนู หรือหมวดหมู่เครื่องดื่ม</label>
            <input id="searchInput" type="search" placeholder="ค้นหาเมนู เช่น ลาเต้, ชาเย็น...">
          </div>
        </div>
        <div class="col-12 col-xl-8">
          <div class="cat-scroll justify-content-xl-end" id="catBar" role="group" aria-label="กรองตามหมวดหมู่เครื่องดื่ม">
            <button type="button" class="cat-pill active" data-cat="all" aria-pressed="true">ทั้งหมด (<?= count($products) ?>)</button>
            <?php foreach ($categories as $cat): ?>
              <button type="button" class="cat-pill" data-cat="<?= h($cat) ?>" aria-pressed="false">
                <?= h($cat) ?> (<?= count($groupedProducts[$cat]) ?>)
              </button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>

    <section aria-labelledby="menuSectionHeading" id="menuGrid">
      <h2 id="menuSectionHeading" class="visually-hidden">รายการเมนูเครื่องดื่ม</h2>

      <?php $cardIdx = 0; foreach ($groupedProducts as $catName => $catProducts): ?>
        <div class="menu-cat-section" data-cat-section="<?= h($catName) ?>">
          <div class="menu-cat-header">
            <h3 class="menu-cat-title"><?= h($catName) ?></h3>
            <span class="menu-cat-count"><?= count($catProducts) ?> รายการ</span>
          </div>
          <div class="row g-3">
            <?php foreach ($catProducts as $p):
              $inStock = (int)$p['stock'] > 0;
              $canOrder = $shopOpen && $inStock;
              $hasImg = !empty($p['image']) && file_exists(__DIR__ . '/' . $p['image']);
              $imgAttrs = ['loading' => $cardIdx < 4 ? 'eager' : 'lazy'];
              if ($cardIdx < 4) {
                  $imgAttrs['fetchpriority'] = 'high';
              }
              $modalImg = '';
              if ($hasImg) {
                  $webpCand = preg_replace('/\.(jpe?g|png)$/i', '.webp', $p['image']);
                  $modalImg = ($webpCand !== $p['image'] && is_file(__DIR__ . '/' . $webpCand)) ? $webpCand : $p['image'];
              }
              $cardIdx++;
            ?>
              <div class="col-12 col-md-6 menu-col"
                data-cat="<?= h($p['category']) ?>"
                data-name="<?= h(mb_strtolower($p['name'] . ' ' . $p['description'] . ' ' . $p['category'])) ?>">
                <div class="menu-card <?= $inStock ? '' : 'out-of-stock' ?>">
                  <div class="menu-thumb">
                    <?php if ($hasImg): ?>
                      <?= render_picture($p['image'], $p['name'], 86, 86, $imgAttrs) ?>
                    <?php else: ?>
                      <i class="bi bi-cup-straw" aria-hidden="true"></i>
                    <?php endif; ?>
                  </div>
                  <div class="menu-info">
                    <h4 class="menu-title mt-0"><?= h($p['name']) ?></h4>
                    <p class="menu-desc"><?= h($p['description'] ?: 'ชงสดใหม่แก้วต่อแก้ว เลือกระดับความหวานได้') ?></p>
                    <div class="d-flex align-items-center flex-wrap gap-2">
                      <span class="menu-price">฿<?= baht_int($p['price']) ?></span>
                      <span class="menu-cart-badge d-none" data-cart-badge="<?= (int)$p['id'] ?>"></span>
                      <?php if (!$inStock): ?>
                        <span class="badge bg-secondary">สินค้าหมด</span>
                      <?php elseif ((int)$p['stock'] <= (int)$p['low_stock_threshold']): ?>
                        <span class="badge bg-warning text-dark">เหลือ <?= (int)$p['stock'] ?> แก้ว</span>
                      <?php endif; ?>
                    </div>
                  </div>
                  <button type="button"
                    class="btn-add-circle add-btn"
                    <?= $canOrder ? '' : 'disabled' ?>
                    data-id="<?= (int)$p['id'] ?>"
                    data-name="<?= h($p['name']) ?>"
                    data-desc="<?= h($p['description'] ?: $p['category']) ?>"
                    data-img="<?= h($modalImg) ?>"
                    data-price="<?= (float)$p['price'] ?>"
                    data-stock="<?= (int)$p['stock'] ?>"
                    data-sweet="<?= h($p['sweetness_options'] ?: '0%,25%,50%,75%,100%') ?>"
                    aria-label="เพิ่ม <?= h($p['name']) ?> ราคา <?= baht_int($p['price']) ?> บาท ลงตะกร้า"
                    title="เลือกรายการนี้">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                  </button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>

      <div id="emptyMenu" class="surface-card text-center text-muted p-5 d-none mt-3" role="status" aria-live="polite">
        <i class="bi bi-search fs-2 d-block mb-2" style="color:var(--o1)" aria-hidden="true"></i>
        <div class="fw-semibold text-dark">ไม่พบรายการเครื่องดื่มที่ค้นหา</div>
        <div class="small mb-3">กรุณาลองเปลี่ยนคำค้นหาหรือเลือกหมวดหมู่อื่น</div>
        <button type="button" id="resetFilterBtn" class="btn btn-sm btn-outline-o px-3">
          <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> ดูเมนูทั้งหมด
        </button>
      </div>
    </section>
  </div>

  <!-- Right Workspace: Sticky Live Order Tray (Desktop) / Slide-Up Checkout Sheet (Mobile) -->
  <div class="order-tray-backdrop" id="orderTrayBackdrop"></div>
  <aside class="order-tray-panel" id="orderTrayPanel" aria-label="สรุปรายการสั่งซื้อและชำระเงิน">
    <div class="order-tray-head">
      <div class="d-flex align-items-center gap-2 min-width-0">
        <i class="bi bi-bag-check-fill fs-5" style="color:var(--o1)" aria-hidden="true"></i>
        <h2 class="h6 fw-bold mb-0">ออเดอร์ของคุณ</h2>
        <span class="order-tray-cup-pill" id="modalCupCount">0</span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn-clear-cart d-none" id="clearCartBtn">ล้างรายการ</button>
        <button type="button" class="btn-close d-lg-none" id="closeOrderTrayBtn" aria-label="ปิดหน้าต่างตะกร้า"></button>
      </div>
    </div>

    <div class="order-tray-body">
      <div id="cartItemsList" class="order-tray-items" aria-live="polite"></div>
    </div>

    <div class="order-tray-foot">
      <div class="order-tray-summary">
        <div class="d-flex justify-content-between align-items-center">
          <span class="fw-bold text-dark">ยอดรวมสุทธิ</span>
          <span class="price fs-4">฿<span id="modalTotal">0</span></span>
        </div>
        <div class="small text-muted mt-1" style="font-size:.8rem">
          <i class="bi bi-qr-code me-1" aria-hidden="true"></i>ระบบจะสุ่มเพิ่มเศษสตางค์ 0.01–0.99 บาทตอนสร้าง QR เพื่อยืนยันยอดอัตโนมัติ
        </div>
      </div>

      <?php if (!$member): ?>
        <div class="order-tray-member-hint">
          <span><i class="bi bi-person-circle me-1" style="color:var(--o1)" aria-hidden="true"></i> สมาชิกเก็บประวัติออเดอร์อัตโนมัติ</span>
          <a href="login.php?next=checkout" class="fw-semibold text-decoration-none" style="color:var(--o-dark)">เข้าสู่ระบบ</a>
        </div>
      <?php endif; ?>

      <div class="row g-2 mb-2">
        <div class="col-6">
          <label for="custName" class="form-label small fw-semibold mb-1">ชื่อผู้รับ</label>
          <input id="custName" class="form-control form-control-sm" placeholder="ชื่อเล่น / ชื่อผู้รับ"
            value="<?= h($member['full_name'] ?? $member['username'] ?? '') ?>">
        </div>
        <div class="col-6">
          <label for="custPhone" class="form-label small fw-semibold mb-1">เบอร์โทร</label>
          <input id="custPhone" type="tel" data-digits-only="1" inputmode="numeric" pattern="[0-9]*" maxlength="10" class="form-control form-control-sm" placeholder="0812345678"
            value="<?= h($member['phone'] ?? '') ?>">
        </div>
        <div class="col-12">
          <label for="custNote" class="form-label small fw-semibold mb-1">หมายเหตุถึงบาริสต้า</label>
          <div class="note-quick-checks mb-2" role="group" aria-label="ตัวเลือกเพิ่มเติมยอดนิยม">
            <label class="note-check-chip" for="noteOptSeparateIce">
              <input class="form-check-input note-opt-chk m-0" type="checkbox" id="noteOptSeparateIce" value="แยกน้ำแข็ง">
              <span>แยกน้ำแข็ง</span>
            </label>
            <label class="note-check-chip" for="noteOptNoStraw">
              <input class="form-check-input note-opt-chk m-0" type="checkbox" id="noteOptNoStraw" value="ไม่รับหลอด">
              <span>ไม่รับหลอด</span>
            </label>
          </div>
          <input id="custNote" class="form-control form-control-sm" placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)...">
        </div>
      </div>

      <div id="cartErr" class="text-danger small mb-2 fw-semibold" role="alert" aria-live="assertive"></div>
      <button type="button" id="checkoutBtn" class="btn btn-o w-100 py-2">
        <i class="bi bi-qr-code-scan me-1" aria-hidden="true"></i> สั่งซื้อและชำระผ่าน QR PromptPay
      </button>
    </div>
  </aside>
</div>

<!-- Mobile Floating Bottom Cart Summary Bar (< 992px) -->
<div class="cart-float-wrap d-lg-none" id="cartFloatWrap" style="display:none">
  <button type="button" class="cart-float-bar" id="cartFloatBtn" aria-controls="orderTrayPanel" aria-label="เปิดตะกร้าคำสั่งซื้อ">
    <span class="d-flex align-items-center gap-3">
      <span class="cart-count-pill" id="cartCountBadge">0</span>
      <span>
        <span class="d-block fw-semibold lh-sm">ดูออเดอร์ (<span id="cartCount">0</span> แก้ว)</span>
        <span class="d-block small" style="font-size:.78rem;color:#ffe6dc">แตะเพื่อตรวจสอบและชำระเงิน</span>
      </span>
    </span>
    <span class="fw-bold fs-5 d-flex align-items-center gap-2">
      <span>฿<span id="cartTotal">0</span></span>
      <i class="bi bi-arrow-up-short fs-4" aria-hidden="true"></i>
    </span>
  </button>
</div>

<!-- Sweetness Selection Modal -->
<div class="modal fade" id="sweetModal" tabindex="-1" aria-labelledby="sweetModalTitle">
  <div class="modal-dialog modal-dialog-centered" style="max-width:440px">
    <div class="modal-content border-0 shadow-lg" style="border-radius:16px">
      <div class="modal-header border-bottom px-4 py-3">
        <h2 class="modal-title h6 fw-bold" id="sweetModalTitle">เลือกระดับความหวานและจำนวน</h2>
        <button type="button" class="btn-close modal-close-btn" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <div class="modal-body p-4">
        <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom">
          <div class="menu-thumb" style="width:68px;height:68px;border-radius:12px" id="swThumbWrap">
            <i class="bi bi-cup-straw" aria-hidden="true"></i>
          </div>
          <div>
            <h3 class="h5 fw-bold mb-1" id="swName">ชื่อเมนู</h3>
            <div class="small text-muted mb-1" id="swDesc"></div>
            <div class="price fs-5" id="swPrice">฿25</div>
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-2">
          <span class="fw-semibold small text-secondary">ระดับความหวาน</span>
          <span class="badge" style="background:var(--o-soft);color:var(--o-dark);border:1px solid var(--o-border)">ขนาดมาตรฐาน</span>
        </div>
        <div class="d-flex flex-wrap gap-2 mb-2" id="swOptions" role="group" aria-label="เลือกระดับความหวาน"></div>
        <div id="swTierDesc" class="small text-muted mb-3"></div>

        <div class="d-flex justify-content-between align-items-center p-3 rounded-3 border mb-2" style="background:var(--bg-page)">
          <div>
            <div class="fw-semibold">จำนวนที่ต้องการสั่ง</div>
            <div class="small text-muted" id="swStockHint" aria-live="polite"></div>
          </div>
          <div class="d-flex align-items-center gap-3">
            <button type="button" class="btn btn-outline-o px-3 py-1" id="swMinus" aria-label="ลดจำนวน">−</button>
            <b class="fs-5" id="swQty" aria-live="polite">1</b>
            <button type="button" class="btn btn-outline-o px-3 py-1" id="swPlus" aria-label="เพิ่มจำนวน">+</button>
          </div>
        </div>
        <div id="swModalErr" class="small text-danger fw-medium mb-3" role="alert" aria-live="assertive"></div>

        <button type="button" id="swConfirm" class="btn btn-o w-100 py-2 fs-6">
          <i class="bi bi-bag-plus me-1" aria-hidden="true"></i> เพิ่มลงออเดอร์ · ฿<span id="swSubtotal">25</span>
        </button>
      </div>
    </div>
  </div>
</div>

<?php site_footer(); ?>
