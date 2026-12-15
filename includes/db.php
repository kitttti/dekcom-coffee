<?php
require_once __DIR__ . '/../config.php';
if (!defined('PROJECT_ROOT')) {
    define('PROJECT_ROOT', dirname(__DIR__));
}

function start_named_session(string $name): void
{
    if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name($name);
    session_set_cookie_params([
        'lifetime' => 86400,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    @ini_set('session.gc_maxlifetime', '86400');
    session_start();
}

function db(): PDO
{
    static $p;
    if (!$p) {
        $p = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
        ensure_schema($p);
    }
    return $p;
}

/**
 * Automatically migrate/seed tables & columns so upgrading an existing DB works seamlessly.
 */
function ensure_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(60) UNIQUE NOT NULL,
            full_name VARCHAR(120) NOT NULL,
            phone VARCHAR(30) DEFAULT '',
            email VARCHAR(120) DEFAULT '',
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('admin','staff','member') NOT NULL DEFAULT 'member',
            permissions TEXT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(64) PRIMARY KEY,
            setting_value TEXT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            order_code VARCHAR(16) NOT NULL,
            notif_type VARCHAR(30) DEFAULT 'paid',
            title VARCHAR(150) NOT NULL,
            message VARCHAR(255) NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX(is_read, created_at)
        ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS loyalty_rewards (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(64) NOT NULL UNIQUE,
            name VARCHAR(100) NOT NULL,
            description VARCHAR(255) DEFAULT '',
            points_cost INT NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS loyalty_ledger (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            member_id INT NOT NULL,
            member_username_snapshot VARCHAR(60) NOT NULL DEFAULT '',
            member_name_snapshot VARCHAR(120) NOT NULL DEFAULT '',
            points_delta INT NOT NULL,
            entry_type VARCHAR(20) NOT NULL,
            description VARCHAR(255) NOT NULL,
            order_id INT NULL,
            reward_id INT NULL,
            reward_name VARCHAR(100) DEFAULT NULL,
            staff_id INT NULL,
            staff_username_snapshot VARCHAR(60) NOT NULL DEFAULT '',
            staff_name_snapshot VARCHAR(120) NOT NULL DEFAULT '',
            idempotency_key CHAR(32) NULL UNIQUE,
            created_at DATETIME NOT NULL,
            UNIQUE KEY unique_order_entry (order_id, entry_type),
            INDEX member_history (member_id, created_at),
            INDEX type_history (entry_type, created_at),
            INDEX staff_history (staff_id, created_at)
        ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $loyaltyCols = $pdo->query("SHOW COLUMNS FROM loyalty_ledger")->fetchAll(PDO::FETCH_COLUMN);
        $loyaltyMigrations = [
            'member_username_snapshot' => "ALTER TABLE loyalty_ledger ADD COLUMN member_username_snapshot VARCHAR(60) NOT NULL DEFAULT '' AFTER member_id",
            'member_name_snapshot' => "ALTER TABLE loyalty_ledger ADD COLUMN member_name_snapshot VARCHAR(120) NOT NULL DEFAULT '' AFTER member_username_snapshot",
            'staff_username_snapshot' => "ALTER TABLE loyalty_ledger ADD COLUMN staff_username_snapshot VARCHAR(60) NOT NULL DEFAULT '' AFTER staff_id",
            'staff_name_snapshot' => "ALTER TABLE loyalty_ledger ADD COLUMN staff_name_snapshot VARCHAR(120) NOT NULL DEFAULT '' AFTER staff_username_snapshot",
            'idempotency_key' => "ALTER TABLE loyalty_ledger ADD COLUMN idempotency_key CHAR(32) NULL UNIQUE AFTER staff_name_snapshot",
        ];
        foreach ($loyaltyMigrations as $column => $sql) {
            if (!in_array($column, $loyaltyCols, true)) {
                $pdo->exec($sql);
            }
        }

        $pdo->prepare("INSERT IGNORE INTO loyalty_rewards (code, name, description, points_cost, is_active) VALUES (?,?,?,?,1)")
            ->execute(['free-drink-10', 'เครื่องดื่มฟรี 1 แก้ว', 'แลกเครื่องดื่มฟรี 1 แก้ว', 10]);

        $pdo->exec("CREATE TABLE IF NOT EXISTS stock_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            user_id INT NULL,
            change_qty INT NOT NULL,
            after_stock INT NOT NULL,
            reason VARCHAR(120) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX(product_id),
            INDEX(created_at)
        ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        // Upgrade notifications columns if needed
        $nCols = $pdo->query("SHOW COLUMNS FROM notifications")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('notif_type', $nCols)) {
            $pdo->exec("ALTER TABLE notifications ADD COLUMN notif_type VARCHAR(30) DEFAULT 'paid' AFTER order_code");
        }

        // Upgrade products columns
        $pCols = $pdo->query("SHOW COLUMNS FROM products")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('sku', $pCols)) $pdo->exec("ALTER TABLE products ADD COLUMN sku VARCHAR(30) DEFAULT '' AFTER id");
        if (!in_array('description', $pCols)) $pdo->exec("ALTER TABLE products ADD COLUMN description VARCHAR(255) DEFAULT '' AFTER category");
        if (!in_array('image', $pCols)) $pdo->exec("ALTER TABLE products ADD COLUMN image VARCHAR(255) DEFAULT '' AFTER price");
        if (!in_array('stock', $pCols)) $pdo->exec("ALTER TABLE products ADD COLUMN stock INT NOT NULL DEFAULT 50 AFTER icon");
        if (!in_array('low_stock_threshold', $pCols)) $pdo->exec("ALTER TABLE products ADD COLUMN low_stock_threshold INT NOT NULL DEFAULT 10 AFTER stock");
        if (!in_array('sweetness_options', $pCols)) $pdo->exec("ALTER TABLE products ADD COLUMN sweetness_options VARCHAR(100) DEFAULT '0%,25%,50%,75%,100%' AFTER low_stock_threshold");
        if (!in_array('created_at', $pCols)) $pdo->exec("ALTER TABLE products ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP");

        // Upgrade orders columns
        $oCols = $pdo->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_COLUMN);
        $pdo->exec("ALTER TABLE orders MODIFY COLUMN code VARCHAR(16) NOT NULL");
        if (!in_array('member_id', $oCols)) $pdo->exec("ALTER TABLE orders ADD COLUMN member_id INT NULL AFTER code");
        if (!in_array('customer_phone', $oCols)) $pdo->exec("ALTER TABLE orders ADD COLUMN customer_phone VARCHAR(30) DEFAULT '' AFTER customer_name");
        if (!in_array('fulfillment_status', $oCols)) $pdo->exec("ALTER TABLE orders ADD COLUMN fulfillment_status ENUM('waiting','preparing','ready','completed','cancelled') DEFAULT 'waiting' AFTER status");
        if (!in_array('slip_status', $oCols)) $pdo->exec("ALTER TABLE orders ADD COLUMN slip_status ENUM('none','uploaded','verified','rejected') DEFAULT 'none' AFTER fulfillment_status");
        if (!in_array('slip_image', $oCols)) $pdo->exec("ALTER TABLE orders ADD COLUMN slip_image VARCHAR(255) DEFAULT '' AFTER slip_status");
        if (!in_array('payment_method', $oCols)) $pdo->exec("ALTER TABLE orders ADD COLUMN payment_method VARCHAR(30) DEFAULT 'promptpay_qr' AFTER slip_image");
        if (!in_array('stock_deducted', $oCols)) $pdo->exec("ALTER TABLE orders ADD COLUMN stock_deducted TINYINT(1) NOT NULL DEFAULT 0 AFTER payment_method");

        // Upgrade order_items columns
        $oiCols = $pdo->query("SHOW COLUMNS FROM order_items")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('sweetness', $oiCols)) $pdo->exec("ALTER TABLE order_items ADD COLUMN sweetness VARCHAR(20) NOT NULL DEFAULT '50%' AFTER name");

        // Upgrade slips columns
        $slCols = $pdo->query("SHOW COLUMNS FROM slips")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('file_path', $slCols)) $pdo->exec("ALTER TABLE slips ADD COLUMN file_path VARCHAR(255) DEFAULT '' AFTER sha256");

        // Seed default Admin, Staff, and Member if users table is empty
        $uCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        if ($uCount === 0) {
            $st = $pdo->prepare("INSERT IGNORE INTO users (username, full_name, phone, email, password_hash, role, permissions, active) VALUES (?,?,?,?,?,?,?,1)");
            $st->execute([
                'admin',
                'ผู้ดูแลร้าน (Admin)',
                '0890000001',
                'admin@dekcomcoffee.com',
                '$2y$12$PRjehDAd9W2KzZZfVHlle.pAvlCCXhTk6FovrgP//CHjvAEr40.wW',
                'admin',
                json_encode(default_permissions('admin'))
            ]);
            $st->execute([
                'staff01',
                'พนักงานบาริสต้า 01',
                '0890000002',
                'staff01@dekcomcoffee.com',
                '$2y$12$8EuuWcw/UO8c1foNaAoHJufVpteO2iKxj1Bpzo5tk.1NkZzBBdFBS',
                'staff',
                json_encode(default_permissions('staff'))
            ]);
            $st->execute([
                'member01',
                'สมชาย ลูกค้าประจำ',
                '0891234567',
                'member01@dekcomcoffee.com',
                '$2y$12$K3I1ip4WgDNHjEsvS/V7F.Q96TqlstSQUlYorCDmRQUhKKJA8DVfe',
                'member',
                null
            ]);
        }

        // Seed default settings
        $defaults = [
            'shop_name' => 'เด็กคอมคอฟฟี่',
            'shop_brand_en' => 'dekcomcoffee',
            'shop_subtitle' => 'สวัสดี สั่งเครื่องดื่มได้เลย',
            'shop_open' => '1',
            'shop_announcement' => 'ชงสดทุกแก้ว ราคาประหยัด 20-25 บาท สแกนจ่ายรับคิวได้ทันที',
            'prep_time_min' => '5',
            'promptpay_id' => PROMPTPAY_ID,
            'account_name' => ACCOUNT_NAME,
            'order_ttl_min' => (string)ORDER_TTL_MIN,
            'allow_guest_order' => '1',
            'demo_payment_enabled' => '0',
        ];
        $ins = $pdo->prepare("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (?,?)");
        foreach ($defaults as $k => $v) {
            $ins->execute([$k, $v]);
        }

        // One-time harden migration: turn off live customer demo payment button by default
        $mig = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key='harden_demo_default_off'");
        $mig->execute();
        if (!$mig->fetchColumn()) {
            $pdo->exec("UPDATE settings SET setting_value='0' WHERE setting_key='demo_payment_enabled'");
            $pdo->exec("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('harden_demo_default_off', '1')");
        }

        // Enrich legacy products if they have blank image/description or old category names
        $legacyCount = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE image='' OR category='เมนูกาแฟ'")->fetchColumn();
        if ($legacyCount > 0) {
            enrich_default_products($pdo);
        }
    } catch (Throwable $e) {
        // Safe fallback
    }
}

function enrich_default_products(PDO $pdo): void
{
    $products = $pdo->query("SELECT * FROM products ORDER BY id")->fetchAll();
    $upd = $pdo->prepare("UPDATE products SET sku=?, category=?, description=?, image=?, price=LEAST(25, GREATEST(20, price)) WHERE id=?");
    foreach ($products as $idx => $p) {
        $name = $p['name'];
        $cat = $p['category'];
        $desc = $p['description'] ?: '';
        $img = $p['image'] ?: '';
        $sku = $p['sku'] ?: sprintf('DC-%03d', $p['id']);

        if ($cat === 'เมนูกาแฟ') {
            if (mb_strpos($name, 'ชา') !== false) {
                $cat = 'ชา';
            } elseif (mb_strpos($name, 'โกโก้') !== false || mb_strpos($name, 'นม') !== false) {
                $cat = 'นม/โกโก้';
            } else {
                $cat = 'กาแฟ';
            }
        }

        if ($img === '') {
            if (mb_strpos($name, 'ลาเต้') !== false || mb_strpos($name, 'คาปู') !== false) $img = 'assets/drinks/latte.svg';
            elseif (mb_strpos($name, 'ชาเขียว') !== false || mb_strpos($name, 'มัทฉะ') !== false) $img = 'assets/drinks/matcha.svg';
            elseif (mb_strpos($name, 'มะนาว') !== false || mb_strpos($name, 'เลม่อน') !== false) $img = 'assets/drinks/lemontea.svg';
            elseif (mb_strpos($name, 'ชา') !== false) $img = 'assets/drinks/thaitea.svg';
            elseif (mb_strpos($name, 'โกโก้') !== false) $img = 'assets/drinks/cocoa.svg';
            elseif (mb_strpos($name, 'ชมพู') !== false) $img = 'assets/drinks/pinkmilk.svg';
            elseif (mb_strpos($name, 'แดง') !== false) $img = 'assets/drinks/redsoda.svg';
            elseif (mb_strpos($name, 'บลู') !== false) $img = 'assets/drinks/bluesoda.svg';
            elseif (mb_strpos($name, 'องุ่น') !== false || mb_strpos($name, 'บ๊วย') !== false) $img = 'assets/drinks/plumsoda.svg';
            else $img = 'assets/drinks/coffee.svg';
        }

        if ($desc === '') {
            if ($cat === 'กาแฟ') $desc = 'กาแฟสดคั่วหอม ชงสดใหม่ทุกแก้ว';
            elseif ($cat === 'ชา') $desc = 'ชาสูตรเข้มข้น หอมละมุนกลมกล่อม';
            elseif ($cat === 'นม/โกโก้') $desc = 'เข้มข้นหอมนมสดแท้ นุ่มละมุน';
            else $desc = 'ซ่าสดชื่น เปรี้ยวหวานลงตัวคลายร้อน';
        }

        $upd->execute([$sku, $cat, $desc, $img, $p['id']]);
    }

    // Add popular tea/milk menus if missing so categories match storefront showcase
    $existingNames = array_column($products, 'name');
    $extras = [
        ['TE-101', 'ชานมไต้หวัน', 'ชา', 'ชาอัสสัมหอมมัน นุ่มละมุน', 25, 'assets/drinks/thaitea.svg', '🧋', 50],
        ['TE-102', 'ชามะนาวเย็น', 'ชา', 'ชาดำเปรี้ยวหวาน สดชื่นคลายร้อน', 25, 'assets/drinks/lemontea.svg', '🍋', 45],
        ['MK-101', 'นมชมพูเย็น', 'นม/โกโก้', 'นมสดสละหอมหวาน สีชมพูละมุน', 20, 'assets/drinks/pinkmilk.svg', '🍓', 50],
    ];
    $ins = $pdo->prepare("INSERT INTO products (sku, name, category, description, price, image, icon, stock, low_stock_threshold, sweetness_options, active, sort) VALUES (?,?,?,?,?,?,?,?,10,'0%,25%,50%,75%,100%',1,20)");
    foreach ($extras as $ex) {
        if (!in_array($ex[1], $existingNames, true)) {
            $ins->execute($ex);
        }
    }
}

function default_permissions(string $role): array
{
    if ($role === 'admin') {
        return [
            'dashboard' => true,
            'reports' => true,
            'products' => true,
            'stock' => true,
            'orders' => true,
            'payments' => true,
            'users' => true,
            'settings' => true,
        ];
    }
    if ($role === 'staff') {
        return [
            'dashboard' => true,
            'reports' => false,
            'products' => true,
            'stock' => true,
            'orders' => true,
            'payments' => true,
            'users' => false,
            'settings' => true,
        ];
    }
    return [];
}

function get_settings(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $cache = [
        'shop_name' => 'เด็กคอมคอฟฟี่',
        'shop_brand_en' => 'dekcomcoffee',
        'shop_subtitle' => 'สวัสดี สั่งเครื่องดื่มได้เลย',
        'shop_open' => '1',
        'shop_announcement' => '',
        'prep_time_min' => '5',
        'promptpay_id' => PROMPTPAY_ID,
        'account_name' => ACCOUNT_NAME,
        'order_ttl_min' => (string)ORDER_TTL_MIN,
        'allow_guest_order' => '1',
        'demo_payment_enabled' => '0',
    ];
    try {
        foreach (db()->query("SELECT setting_key, setting_value FROM settings") as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {
    }
    return $cache;
}

function setting(string $key, string $default = ''): string
{
    $all = get_settings();
    return $all[$key] ?? $default;
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/**
 * Returns a cache-busted asset URL relative to PROJECT_ROOT.
 */
function asset_url(string $subpath, string $prefix = ''): string
{
    $clean = ltrim($subpath, '/');
    $full = PROJECT_ROOT . '/' . $clean;
    $ver = is_file($full) ? (string)filemtime($full) : '1';
    return $prefix . $clean . '?v=' . $ver;
}

/**
 * Returns a <link rel="stylesheet"> tag for a file in assets/.
 * Use $prefix = '../' for pages inside admin/ or staff/.
 */
function css_asset(string $file, string $prefix = ''): string
{
    return '<link rel="stylesheet" href="' . h(asset_url('assets/' . ltrim($file, '/'), $prefix)) . '">';
}

/**
 * Returns a <script src> tag for a file in assets/js/.
 * Use $prefix = '../' for pages inside admin/ or staff/.
 */
function js_asset(string $file, string $prefix = ''): string
{
    return '<script src="' . h(asset_url('assets/js/' . ltrim($file, '/'), $prefix)) . '"></script>';
}

/**
 * Renders a <picture> with a WebP <source> when a .webp sibling exists on disk,
 * falling back to the original image with explicit width/height and decoding="async".
 */
function render_picture(string $relPath, string $alt, int $width, int $height, array $attrs = [], string $prefix = ''): string
{
    $clean = ltrim($relPath, '/');
    $webpRel = preg_replace('/\.(jpe?g|png)$/i', '.webp', $clean);
    $hasWebp = $webpRel !== $clean && is_file(PROJECT_ROOT . '/' . $webpRel);

    $imgAttrs = array_merge([
        'src' => $prefix . $clean,
        'alt' => $alt,
        'width' => (string)$width,
        'height' => (string)$height,
        'decoding' => 'async',
    ], $attrs);

    $attrStr = '';
    foreach ($imgAttrs as $k => $v) {
        if ($v === '' && $k !== 'alt') {
            continue;
        }
        $attrStr .= ' ' . $k . '="' . h((string)$v) . '"';
    }

    $imgTag = '<img' . $attrStr . '>';
    if (!$hasWebp) {
        return $imgTag;
    }

    return '<picture><source srcset="' . h($prefix . $webpRel) . '" type="image/webp">' . $imgTag . '</picture>';
}

/**
 * Outputs PHP data as a JSON block that external JS can read via
 * JSON.parse(document.getElementById($id).textContent).
 */
function js_data(string $id, $data): string
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    return '<script type="application/json" id="' . h($id) . '">' . $json . '</script>';
}

function baht($n): string
{
    return number_format((float)$n, 2);
}

function baht_int($n): string
{
    $f = (float)$n;
    return floor($f) == $f ? number_format($f, 0) : number_format($f, 2);
}

function json_out($a, int $c = 200): void
{
    http_response_code($c);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
    exit;
}

function log_stock_change(PDO $pdo, int $productId, int $changeQty, int $afterStock, string $reason = '', ?int $userId = null): void
{
    try {
        $st = $pdo->prepare("INSERT INTO stock_logs (product_id, user_id, change_qty, after_stock, reason, created_at) VALUES (?,?,?,?,?,NOW())");
        $st->execute([$productId, $userId, $changeQty, $afterStock, mb_substr($reason, 0, 120)]);
    } catch (Throwable $e) {
    }
}

function deduct_order_stock(PDO $pdo, int $orderId, string $orderCode = ''): void
{
    $st = $pdo->prepare("SELECT stock_deducted, code FROM orders WHERE id=?");
    $st->execute([$orderId]);
    $row = $st->fetch();
    if (!$row || (int)$row['stock_deducted'] === 1) return;
    $code = $orderCode ?: $row['code'];

    $items = $pdo->prepare("SELECT product_id, qty FROM order_items WHERE order_id=?");
    $items->execute([$orderId]);
    $upd = $pdo->prepare("UPDATE products SET stock = GREATEST(0, stock - ?) WHERE id=?");
    $sel = $pdo->prepare("SELECT stock FROM products WHERE id=?");
    foreach ($items->fetchAll() as $it) {
        $qty = (int)$it['qty'];
        $pid = (int)$it['product_id'];
        $upd->execute([$qty, $pid]);
        $sel->execute([$pid]);
        $after = (int)$sel->fetchColumn();
        log_stock_change($pdo, $pid, -$qty, $after, "ตัดสต๊อกออเดอร์ #{$code}");
    }
    $pdo->prepare("UPDATE orders SET stock_deducted=1 WHERE id=?")->execute([$orderId]);
}

function create_paid_notification(PDO $pdo, int $orderId, string $code, float $amount, string $customerName = '', string $type = 'paid'): void
{
    $who = $customerName ? "จากคุณ {$customerName} " : '';
    if ($type === 'slip_uploaded') {
        $title = "แจ้งโอนสลิปใหม่ ออเดอร์ #{$code}";
        $msg = "ลูกค้าอัปโหลดสลิปยอด " . number_format($amount, 2) . " บาท {$who}รอตรวจสอบ";
    } else {
        $title = "ออเดอร์ #{$code} ชำระเงินสำเร็จ!";
        $msg = "รับยอด " . number_format($amount, 2) . " บาท {$who}เรียบร้อย เตรียมชงเครื่องดื่มได้เลย";
    }
    $st = $pdo->prepare("INSERT INTO notifications (order_id, order_code, notif_type, title, message, is_read, created_at) VALUES (?,?,?,?,?,0,NOW())");
    $st->execute([$orderId, $code, $type, $title, $msg]);
}
