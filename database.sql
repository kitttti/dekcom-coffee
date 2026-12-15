CREATE DATABASE IF NOT EXISTS dekcom_coffee CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE dekcom_coffee;

CREATE TABLE IF NOT EXISTS users (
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
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(30) DEFAULT '',
  name VARCHAR(100) NOT NULL,
  category VARCHAR(50) NOT NULL,
  description VARCHAR(255) DEFAULT '',
  price DECIMAL(8,2) NOT NULL,
  image VARCHAR(255) DEFAULT '',
  icon VARCHAR(16) DEFAULT '☕',
  stock INT NOT NULL DEFAULT 50,
  low_stock_threshold INT NOT NULL DEFAULT 10,
  sweetness_options VARCHAR(100) DEFAULT '0%,25%,50%,75%,100%',
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  user_id INT NULL,
  change_qty INT NOT NULL,
  after_stock INT NOT NULL,
  reason VARCHAR(120) DEFAULT '',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(product_id),
  INDEX(created_at)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(16) UNIQUE NOT NULL,
  member_id INT NULL,
  customer_name VARCHAR(100) DEFAULT '',
  customer_phone VARCHAR(30) DEFAULT '',
  note VARCHAR(255) DEFAULT '',
  base_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  pay_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('pending','paid','late','expired','cancelled') DEFAULT 'pending',
  fulfillment_status ENUM('waiting','preparing','ready','completed','cancelled') DEFAULT 'waiting',
  slip_status ENUM('none','uploaded','verified','rejected') DEFAULT 'none',
  slip_image VARCHAR(255) DEFAULT '',
  payment_method VARCHAR(30) DEFAULT 'promptpay_qr',
  stock_deducted TINYINT(1) NOT NULL DEFAULT 0,
  slip_attempts INT NOT NULL DEFAULT 0,
  created_at DATETIME,
  expires_at DATETIME,
  paid_at DATETIME NULL,
  payment_id INT NULL,
  INDEX(status, pay_amount),
  INDEX(member_id),
  INDEX(created_at)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  product_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  sweetness VARCHAR(20) NOT NULL DEFAULT '50%',
  price DECIMAL(8,2) NOT NULL,
  qty INT NOT NULL DEFAULT 1,
  INDEX(order_id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  amount DECIMAL(10,2),
  paid_at DATETIME,
  balance VARCHAR(20),
  trans_id VARCHAR(40),
  source VARCHAR(20),
  dedupe_key CHAR(40) UNIQUE,
  matched_order_id INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slips (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT,
  sha256 CHAR(64),
  file_path VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(sha256),
  INDEX(order_id)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  result VARCHAR(30),
  body TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(64) PRIMARY KEY,
  setting_value TEXT,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  order_code VARCHAR(16) NOT NULL,
  notif_type VARCHAR(30) DEFAULT 'paid',
  title VARCHAR(150) NOT NULL,
  message VARCHAR(255) NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(is_read, created_at)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS loyalty_rewards (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(64) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(255) DEFAULT '',
  points_cost INT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS loyalty_ledger (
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
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

INSERT IGNORE INTO loyalty_rewards (code, name, description, points_cost, is_active)
VALUES ('free-drink-10', 'เครื่องดื่มฟรี 1 แก้ว', 'แลกเครื่องดื่มฟรี 1 แก้ว', 10, 1);

-- Default Accounts:
-- Admin  : admin / admin1234
-- Staff  : staff01 / staff1234
-- Member : member01 / member1234
INSERT IGNORE INTO users (username, full_name, phone, email, password_hash, role, permissions, active) VALUES
('admin', 'ผู้ดูแลร้าน (Admin)', '0890000001', 'admin@dekcomcoffee.com', '$2y$12$PRjehDAd9W2KzZZfVHlle.pAvlCCXhTk6FovrgP//CHjvAEr40.wW', 'admin', '{"dashboard":true,"reports":true,"products":true,"stock":true,"orders":true,"payments":true,"users":true,"settings":true}', 1),
('staff01', 'พนักงานบาริสต้า 01', '0890000002', 'staff01@dekcomcoffee.com', '$2y$12$8EuuWcw/UO8c1foNaAoHJufVpteO2iKxj1Bpzo5tk.1NkZzBBdFBS', 'staff', '{"dashboard":true,"reports":false,"products":true,"stock":true,"orders":true,"payments":true,"users":false,"settings":true}', 1),
('member01', 'สมชาย ลูกค้าประจำ', '0891234567', 'member01@dekcomcoffee.com', '$2y$12$K3I1ip4WgDNHjEsvS/V7F.Q96TqlstSQUlYorCDmRQUhKKJA8DVfe', 'member', NULL, 1);

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('shop_name', 'เด็กคอมคอฟฟี่'),
('shop_brand_en', 'dekcomcoffee'),
('shop_subtitle', 'สวัสดี สั่งเครื่องดื่มได้เลย'),
('shop_open', '1'),
('shop_announcement', 'ชงสดทุกแก้ว ราคาประหยัด 20-25 บาท สแกนจ่ายรับคิวได้ทันที'),
('prep_time_min', '5'),
('promptpay_id', '004999225556090'),
('account_name', 'เด็กคอมคอฟฟี่ (dekcomcoffee)'),
('order_ttl_min', '15'),
('allow_guest_order', '1'),
('demo_payment_enabled', '1');

INSERT INTO products (sku, name, category, description, price, image, icon, stock, low_stock_threshold, sweetness_options, active, sort) VALUES
('CF-001', 'อเมริกาโน่เย็น', 'กาแฟ', 'กาแฟสดคั่วกลาง หอมเข้ม สดชื่น', 25, 'assets/drinks/coffee.svg', '☕', 60, 10, '0%,25%,50%,75%,100%', 1, 1),
('CF-002', 'คาปูชิโน่เย็น', 'กาแฟ', 'เอสเพรสโซ่ท็อปฟองนมนุ่มละมุน', 25, 'assets/drinks/latte.svg', '☕', 50, 10, '0%,25%,50%,75%,100%', 1, 2),
('CF-003', 'ลาเต้เย็น', 'กาแฟ', 'กาแฟสดผสานนมสดแท้ รสนุ่มกลมกล่อม', 25, 'assets/drinks/latte.svg', '🥛', 55, 10, '0%,25%,50%,75%,100%', 1, 3),
('CF-004', 'เอสเพรสโซ่เย็น', 'กาแฟ', 'เข้มข้นถึงใจ หอมมันสไตล์ไทย', 25, 'assets/drinks/coffee.svg', '☕', 45, 10, '0%,25%,50%,75%,100%', 1, 4),
('TE-001', 'ชาไทยเย็น', 'ชา', 'ชาไทยสูตรเข้มข้น หอมนม', 25, 'assets/drinks/thaitea.svg', '🧋', 70, 10, '0%,25%,50%,75%,100%', 1, 5),
('TE-002', 'ชาเขียวมัทฉะนม', 'ชา', 'มัทฉะแท้ ไม่หวานมาก หอมละมุน', 25, 'assets/drinks/matcha.svg', '🍵', 45, 10, '0%,25%,50%,75%,100%', 1, 6),
('TE-003', 'ชานมไต้หวัน', 'ชา', 'ชาอัสสัมหอมมัน นุ่มละมุน', 25, 'assets/drinks/thaitea.svg', '🧋', 50, 10, '0%,25%,50%,75%,100%', 1, 7),
('TE-004', 'ชามะนาวเย็น', 'ชา', 'ชาดำเปรี้ยวหวาน สดชื่นคลายร้อน', 25, 'assets/drinks/lemontea.svg', '🍋', 40, 10, '0%,25%,50%,75%,100%', 1, 8),
('MK-001', 'นมโกโก้เย็น', 'นม/โกโก้', 'โกโก้แท้เข้มข้น ผสมนมสดหอมมัน', 25, 'assets/drinks/cocoa.svg', '🍫', 55, 10, '0%,25%,50%,75%,100%', 1, 9),
('MK-002', 'นมชมพูเย็น', 'นม/โกโก้', 'นมสดสละหอมหวาน สีชมพูละมุน', 20, 'assets/drinks/pinkmilk.svg', '🍓', 50, 10, '0%,25%,50%,75%,100%', 1, 10),
('SD-001', 'แดงโซดา', 'อิตาเลียนโซดา', 'ซ่าสดชื่น หวานหอมกลิ่นสละ', 20, 'assets/drinks/redsoda.svg', '🥤', 60, 10, '0%,25%,50%,75%,100%', 1, 11),
('SD-002', 'บลูฮาวายโซดา', 'อิตาเลียนโซดา', 'เปรี้ยวซ่าสีฟ้าสดใส ชื่นใจ', 20, 'assets/drinks/bluesoda.svg', '🌊', 50, 10, '0%,25%,50%,75%,100%', 1, 12),
('SD-003', 'บลูเลม่อนโซดา', 'อิตาเลียนโซดา', 'เลม่อนซ่าจี๊ดจ๊าด สดชื่นเต็มร้อย', 20, 'assets/drinks/lemontea.svg', '🍋', 45, 10, '0%,25%,50%,75%,100%', 1, 13),
('SD-004', 'องุ่นบ๊วยโซดา', 'อิตาเลียนโซดา', 'หอมองุ่นผสานบ๊วยเค็มหวานซ่า', 20, 'assets/drinks/plumsoda.svg', '🍇', 40, 10, '0%,25%,50%,75%,100%', 1, 14);
