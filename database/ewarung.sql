-- =========================================================
-- eWarung - skema database MySQL 5.7+/8 atau MariaDB 10.4+
-- Import: mysql -u root -p ewarung < database/ewarung.sql
-- =========================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS payment_logs;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS cart_items;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  phone         VARCHAR(20)  NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  address       TEXT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(80) NOT NULL,
  slug       VARCHAR(100) NOT NULL,
  icon       VARCHAR(16) NOT NULL DEFAULT '🛒',
  sort_order INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_categories_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id    INT UNSIGNED NULL,
  name           VARCHAR(150) NOT NULL,
  slug           VARCHAR(180) NOT NULL,
  description    TEXT NULL,
  price          INT UNSIGNED NOT NULL,
  original_price INT UNSIGNED NULL,
  stock          INT NOT NULL DEFAULT 0,
  sold           INT UNSIGNED NOT NULL DEFAULT 0,
  rating         DECIMAL(2,1) NOT NULL DEFAULT 5.0,
  unit           VARCHAR(30) NOT NULL DEFAULT 'pcs',
  emoji          VARCHAR(16) NULL,
  image          VARCHAR(255) NULL,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_products_slug (slug),
  KEY idx_products_category (category_id),
  KEY idx_products_active (is_active),
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cart_items (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  qty        INT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cart_user_product (user_id, product_id),
  CONSTRAINT fk_cart_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_cart_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE orders (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number    VARCHAR(32) NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  status          ENUM('pending_payment','paid','processing','shipped','completed','cancelled','expired') NOT NULL DEFAULT 'pending_payment',
  payment_method  ENUM('qris','gateway','cod') NOT NULL,
  payment_status  ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'unpaid',
  subtotal        INT UNSIGNED NOT NULL,
  shipping_name   VARCHAR(60) NOT NULL,
  shipping_cost   INT UNSIGNED NOT NULL DEFAULT 0,
  total           INT UNSIGNED NOT NULL,
  recipient_name  VARCHAR(100) NOT NULL,
  phone           VARCHAR(20) NOT NULL,
  address         TEXT NOT NULL,
  note            VARCHAR(255) NULL,
  tracking_number VARCHAR(64) NULL,
  expires_at      DATETIME NULL,
  paid_at         DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_orders_number (order_number),
  KEY idx_orders_user_status (user_id, status),
  KEY idx_orders_status_expiry (status, expires_at),
  CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_items (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id     INT UNSIGNED NOT NULL,
  product_id   INT UNSIGNED NULL,
  product_name VARCHAR(150) NOT NULL,
  price        INT UNSIGNED NOT NULL,
  qty          INT UNSIGNED NOT NULL,
  subtotal     INT UNSIGNED NOT NULL,
  CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Satu pesanan bisa punya beberapa percobaan pembayaran (mis. QR kedaluwarsa lalu dibuat ulang).
-- "reference" adalah order_id yang dikirim ke payment gateway.
CREATE TABLE payments (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id        INT UNSIGNED NOT NULL,
  gateway         VARCHAR(20) NOT NULL,
  method          VARCHAR(20) NOT NULL,
  reference       VARCHAR(64) NOT NULL,
  transaction_id  VARCHAR(100) NULL,
  amount          INT UNSIGNED NOT NULL,
  status          ENUM('pending','paid','failed','expired','refunded') NOT NULL DEFAULT 'pending',
  qr_string       TEXT NULL,
  qr_url          VARCHAR(500) NULL,
  snap_token      VARCHAR(255) NULL,
  redirect_url    VARCHAR(500) NULL,
  expires_at      DATETIME NULL,
  paid_at         DATETIME NULL,
  last_checked_at DATETIME NULL,
  raw_response    MEDIUMTEXT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payments_reference (reference),
  KEY idx_payments_order (order_id),
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_logs (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  gateway         VARCHAR(20) NOT NULL,
  reference       VARCHAR(64) NULL,
  event           VARCHAR(40) NOT NULL,
  signature_valid TINYINT(1) NOT NULL DEFAULT 0,
  payload         MEDIUMTEXT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_logs_reference (reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- Data awal
-- =========================================================

-- Admin: admin@ewarung.test / admin123  (SEGERA ganti setelah instalasi)
-- Pembeli demo: pembeli@ewarung.test / pembeli123
INSERT INTO users (name, email, phone, password_hash, role, address) VALUES
('Admin Warung', 'admin@ewarung.test', '081200000000', '$2y$10$M2FLSUpFlCguuYy0o7amFe9gGvHZ8FuahSJ/5eijyah21EBb7jvvC', 'admin', NULL),
('Budi Pembeli', 'pembeli@ewarung.test', '081311112222', '$2y$10$B0ZwPGa7RvLU2B9ZHoLwaOZDhUjB8P2g06nx/9S5Y0Xud0Cjpuk16', 'customer', 'Jl. Melati No. 12, RT 03/RW 05, Kel. Sukamaju, Kec. Cibeunying, Bandung 40123');

INSERT INTO categories (id, name, slug, icon, sort_order) VALUES
(1, 'Sembako', 'sembako', '🍚', 1),
(2, 'Minuman', 'minuman', '🥤', 2),
(3, 'Makanan Ringan', 'makanan-ringan', '🍪', 3),
(4, 'Mie & Instan', 'mie-instan', '🍜', 4),
(5, 'Bumbu Dapur', 'bumbu-dapur', '🧂', 5),
(6, 'Kebutuhan Rumah', 'kebutuhan-rumah', '🧴', 6),
(7, 'Perawatan Diri', 'perawatan-diri', '🧼', 7),
(8, 'Ibu & Bayi', 'ibu-bayi', '🍼', 8),
(9, 'Frozen Food', 'frozen-food', '🧊', 9),
(10, 'Sayur & Buah', 'sayur-buah', '🥬', 10);

INSERT INTO products (category_id, name, slug, description, price, original_price, stock, sold, rating, unit, emoji) VALUES
(1, 'Beras Pandan Wangi Premium 5 kg', 'beras-pandan-wangi-5kg', 'Beras pulen dan wangi, cocok untuk nasi sehari-hari. Dikemas rapat, bebas kutu.', 74500, 82000, 40, 1250, 4.9, 'karung', '🍚'),
(1, 'Minyak Goreng Sawit 2 Liter', 'minyak-goreng-2l', 'Minyak goreng jernih, 2x penyaringan. Kemasan pouch 2 liter.', 36900, 39500, 60, 2310, 4.8, 'pouch', '🫗'),
(1, 'Gula Pasir Kristal Putih 1 kg', 'gula-pasir-1kg', 'Gula pasir murni kristal putih, manis alami.', 17500, NULL, 80, 980, 4.8, 'pack', '🍬'),
(1, 'Telur Ayam Negeri 1 kg', 'telur-ayam-1kg', 'Telur ayam segar isi ±16 butir. Dipilih satu per satu.', 28000, 30000, 35, 1540, 4.9, 'kg', '🥚'),
(1, 'Tepung Terigu Serbaguna 1 kg', 'tepung-terigu-1kg', 'Tepung terigu protein sedang untuk gorengan, kue, dan roti.', 13500, NULL, 50, 420, 4.7, 'pack', '🌾'),
(2, 'Air Mineral 600 ml (isi 24)', 'air-mineral-600ml-24', 'Air mineral pegunungan, 1 dus isi 24 botol.', 52000, 58000, 25, 760, 4.9, 'dus', '💧'),
(2, 'Kopi Susu Sachet (isi 10)', 'kopi-susu-sachet-10', 'Kopi instan 3-in-1 dengan krimer dan gula, praktis diseduh.', 15900, 17500, 70, 3120, 4.8, 'renceng', '☕'),
(2, 'Teh Celup Melati (isi 25)', 'teh-celup-melati-25', 'Teh hitam aroma melati, 25 kantong celup.', 7900, NULL, 90, 1880, 4.8, 'box', '🍵'),
(2, 'Susu UHT Cokelat 1 Liter', 'susu-uht-cokelat-1l', 'Susu UHT rasa cokelat, kaya kalsium.', 19900, 21900, 30, 640, 4.9, 'kotak', '🥛'),
(3, 'Keripik Singkong Balado 200 g', 'keripik-singkong-balado', 'Keripik singkong renyah dengan bumbu balado pedas manis.', 12500, 15000, 45, 890, 4.7, 'pack', '🌶️'),
(3, 'Biskuit Kelapa Kaleng 500 g', 'biskuit-kelapa-500g', 'Biskuit renyah rasa kelapa, cocok untuk teman ngeteh.', 32000, 36000, 20, 310, 4.8, 'kaleng', '🍪'),
(3, 'Kacang Atom Pedas 250 g', 'kacang-atom-pedas', 'Kacang tanah berlapis tepung renyah, rasa pedas.', 11000, NULL, 40, 520, 4.6, 'pack', '🥜'),
(4, 'Mie Goreng Instan (isi 5)', 'mie-goreng-instan-5', 'Mie goreng instan favorit, 1 pack isi 5 bungkus.', 15500, 16500, 120, 5420, 4.9, 'pack', '🍜'),
(4, 'Mie Kuah Rasa Soto (isi 5)', 'mie-kuah-soto-5', 'Mie kuah instan rasa soto ayam, 1 pack isi 5.', 14500, NULL, 100, 2980, 4.8, 'pack', '🍲'),
(4, 'Bubur Instan Ayam (isi 3)', 'bubur-instan-ayam-3', 'Bubur instan rasa ayam, siap dalam 3 menit.', 13000, 14500, 35, 270, 4.7, 'pack', '🥣'),
(5, 'Kecap Manis 520 ml', 'kecap-manis-520ml', 'Kecap manis kental dari kedelai hitam pilihan.', 21500, 23900, 40, 1130, 4.9, 'botol', '🍶'),
(5, 'Saus Sambal 335 ml', 'saus-sambal-335ml', 'Saus sambal pedas untuk gorengan dan mie.', 12900, NULL, 50, 870, 4.8, 'botol', '🌶️'),
(5, 'Garam Beryodium 500 g', 'garam-beryodium-500g', 'Garam halus beryodium untuk masakan sehari-hari.', 4500, NULL, 100, 640, 4.8, 'pack', '🧂'),
(6, 'Deterjen Bubuk 800 g', 'deterjen-bubuk-800g', 'Deterjen bubuk wangi, ampuh angkat noda membandel.', 23500, 26000, 30, 760, 4.8, 'pack', '🫧'),
(6, 'Sabun Cuci Piring 780 ml', 'sabun-cuci-piring-780ml', 'Sabun cuci piring jeruk nipis, cepat bersih dan tidak licin.', 14900, 16900, 45, 1320, 4.9, 'pouch', '🍋'),
(7, 'Sabun Mandi Batang (isi 4)', 'sabun-mandi-batang-4', 'Sabun mandi batang antibakteri, 4 x 85 g.', 16500, 18000, 50, 980, 4.8, 'pack', '🧼'),
(7, 'Pasta Gigi 190 g', 'pasta-gigi-190g', 'Pasta gigi dengan fluoride untuk gigi kuat.', 13900, NULL, 40, 610, 4.8, 'tube', '🪥'),
(8, 'Popok Bayi Celana M (isi 20)', 'popok-bayi-m-20', 'Popok celana ukuran M, lembut dan anti bocor.', 54900, 62000, 18, 240, 4.9, 'pack', '🍼'),
(9, 'Nugget Ayam 500 g', 'nugget-ayam-500g', 'Nugget ayam beku, tinggal goreng. Simpan di freezer.', 38500, 42000, 15, 430, 4.8, 'pack', '🍗'),
(9, 'Sosis Sapi 375 g', 'sosis-sapi-375g', 'Sosis sapi beku untuk bekal dan camilan.', 29900, NULL, 20, 350, 4.7, 'pack', '🌭'),
(10, 'Cabai Rawit Merah 250 g', 'cabai-rawit-250g', 'Cabai rawit segar dipetik hari ini.', 15000, 18000, 25, 690, 4.7, 'pack', '🌶️'),
(10, 'Bawang Merah 500 g', 'bawang-merah-500g', 'Bawang merah lokal, kering dan wangi.', 21000, NULL, 30, 810, 4.8, 'pack', '🧅'),
(10, 'Pisang Cavendish 1 sisir', 'pisang-cavendish', 'Pisang cavendish manis, ±1,2 kg per sisir.', 26000, 29000, 12, 280, 4.9, 'sisir', '🍌');
