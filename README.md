# eWarung — Warung Online (PHP 8 + MySQL + Apache)

Aplikasi toko/warung online dengan tampilan marketplace kekinian (oranye, kartu produk, flash sale,
bottom navigation di HP) dan **pembayaran online yang langsung terhubung ke sistem**:

- **QRIS** (GoPay, OVO, DANA, ShopeePay, LinkAja, m-banking) — kode QR tampil langsung di halaman,
  status pesanan otomatis berubah menjadi *Dikemas* begitu pembayaran masuk.
- **Payment gateway Midtrans Snap** — Virtual Account (BCA, BNI, BRI, Mandiri, Permata), e-wallet, kartu kredit/debit.
- **COD** (bisa dimatikan).
- **Mode simulator** untuk uji coba tanpa akun gateway.

| Beranda | Bayar QRIS | Mobile | Admin |
|---|---|---|---|
| ![](docs/screenshots/beranda.png) | ![](docs/screenshots/bayar-qris.png) | ![](docs/screenshots/mobile.png) | ![](docs/screenshots/admin.png) |

## Fitur

**Pembeli:** beranda dengan banner, kategori, flash sale & rekomendasi · pencarian, filter kategori, urutkan ·
detail produk · keranjang (pilih item, ubah jumlah tanpa reload) · checkout (alamat, opsi kirim, gratis ongkir) ·
halaman bayar QRIS dengan hitung mundur & cek status otomatis · buat ulang QR bila kedaluwarsa ·
daftar pesanan bertab (Belum Bayar / Dikemas / Dikirim / Selesai) · lacak status & resi · konfirmasi pesanan diterima · akun & alamat.

**Admin (`/admin`):** dashboard penjualan & grafik 7 hari · kelola pesanan (kemas, kirim + resi, selesai, batal) ·
CRUD produk dengan upload foto · stok cepat · kategori · riwayat transaksi & log webhook gateway.

**Keamanan & keandalan:** prepared statement (PDO), CSRF token di semua form, password `bcrypt`,
session cookie HttpOnly/SameSite, validasi upload (MIME asli + re-encode GD), folder `uploads/` tidak bisa
menjalankan PHP, kunci stok `SELECT … FOR UPDATE` (anti-overselling), verifikasi **signature** webhook
+ konfirmasi ulang ke API gateway + cek nominal, webhook idempotent, pesanan tak dibayar otomatis kedaluwarsa & stok kembali.

## Kebutuhan

- PHP **8.1+** dengan ekstensi `pdo_mysql`, `curl`, `mbstring`, `gd` (gd opsional, untuk resize foto)
- MySQL 5.7+/8 atau MariaDB 10.4+
- Apache 2.4 dengan `mod_rewrite` (dan disarankan `mod_headers`)
- Tidak perlu Composer / Node.

## Instalasi

### 1. Salin file
Taruh folder ini di server, misalnya `htdocs/ewarung` (XAMPP/Laragon) atau `/var/www/ewarung`.

### 2. Buat database
```bash
mysql -u root -p -e "CREATE DATABASE ewarung CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```
```bash
mysql -u root -p ewarung < database/ewarung.sql
```
(Atau lewat phpMyAdmin: buat database `ewarung`, lalu *Import* `database/ewarung.sql`.)

### 3. Konfigurasi
```bash
cp config/config.example.php config/config.php
```
Edit `config/config.php`: isi `app.url`, koneksi `db`, dan `app.key` (string acak:
`php -r "echo bin2hex(random_bytes(32));"`).

### 4. Konfigurasi Apache
**Pilihan A — subfolder / shared hosting (paling mudah):** cukup pastikan `AllowOverride All` aktif.
File `.htaccess` di root meneruskan semua request ke `public/`, sehingga `app/`, `config/`, `database/`
tidak bisa diakses dari browser. Contoh `app.url`: `http://localhost/ewarung`.

**Pilihan B — VirtualHost (disarankan untuk produksi):** arahkan DocumentRoot ke folder `public/`.
```apache
<VirtualHost *:80>
    ServerName warungku.com
    DocumentRoot /var/www/ewarung/public
    <Directory /var/www/ewarung/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```
Contoh `app.url`: `https://warungku.com`.

Pastikan folder `public/uploads/` bisa ditulis oleh user Apache:
```bash
sudo chown -R www-data:www-data public/uploads
```

### 5. Login
| Peran | Email | Password |
|---|---|---|
| Admin | `admin@ewarung.test` | `admin123` |
| Pembeli demo | `pembeli@ewarung.test` | `pembeli123` |

**Segera ganti password admin** (menu Akun Saya) dan set `app.debug` ke `false` di produksi.

## Menghubungkan pembayaran Midtrans (QRIS & Snap)

1. Daftar di [midtrans.com](https://midtrans.com), buka **Dashboard Sandbox** untuk uji coba.
2. *Settings → Access Keys*: salin **Server Key** dan **Client Key** ke `config/config.php`:
   ```php
   'payment' => [
       'driver' => 'midtrans',
       'midtrans' => [
           'server_key'    => 'SB-Mid-server-....',
           'client_key'    => 'SB-Mid-client-....',
           'is_production' => false,      // true setelah akun production aktif
           'qris_acquirer' => 'gopay',
       ],
   ],
   ```
3. *Settings → Payment → Notification URL*, isi:
   `https://domain-anda/payment/notify.php`
   (Finish Redirect URL: `https://domain-anda/payment/finish.php`)
4. Aktifkan metode pembayaran (QRIS, GoPay, VA, dll.) di dashboard Midtrans.
5. Uji di sandbox: gunakan [Midtrans Payment Simulator](https://simulator.sandbox.midtrans.com) untuk
   "membayar" QRIS/VA. Status pesanan di eWarung akan berubah otomatis.
6. Untuk produksi: ganti ke key production dan `is_production => true`. Situs harus HTTPS.

> **Catatan localhost:** Midtrans tidak bisa mengirim webhook ke `localhost`. Aplikasi tetap
> mendeteksi pembayaran karena halaman bayar memeriksa status ke API Midtrans setiap beberapa detik.
> Untuk menguji webhook dari lokal, gunakan tunnel seperti ngrok / Cloudflare Tunnel.

### Alur pembayaran
```
Checkout ─► order (pending_payment, stok dikunci & dikurangi)
         ─► QRIS: Core API /v2/charge (payment_type=qris) → QR tampil di halaman
            atau Snap: /snap/v1/transactions → popup pembayaran
Pembeli bayar ─► Midtrans kirim webhook ke /payment/notify.php
         ─► verifikasi signature SHA512 + konfirmasi GET /v2/{order_id}/status + cek nominal
         ─► order = paid (Dikemas), produk "terjual" bertambah
Halaman bayar polling /api/order-status.php ─► tampil "Pembayaran Berhasil"
Tidak dibayar sampai batas waktu ─► order expired, stok dikembalikan
```

### Mode simulator
Default `payment.driver = 'simulator'`. QRIS dibuat dalam format EMVCo yang valid (bisa dipindai,
tapi tidak bisa dibayar sungguhan). Di halaman bayar ada tombol **Buka Simulator Pembayaran** yang
mengirim notifikasi bertanda tangan HMAC ke alur webhook yang sama dengan gateway asli.

### Menambah gateway lain
Buat kelas baru yang mengimplementasikan `app/Payment/GatewayInterface.php`
(mis. Xendit/Tripay/Duitku), lalu daftarkan di `PaymentManager::makeGateway()`.

## Cron (opsional, disarankan)
Pesanan kedaluwarsa juga diproses otomatis saat halaman dibuka, tetapi lebih rapi lewat cron:
```bash
*/5 * * * * php /var/www/ewarung/bin/expire-orders.php
```

## Pengaturan lain (`config/config.php`)
- `order.expiry_minutes` — batas waktu bayar pesanan (default 60 menit)
- `order.qris_expiry_minutes` — masa berlaku satu QR (default 15 menit, bisa dibuat ulang)
- `order.free_shipping_min` — minimal belanja gratis ongkir
- `shipping` — daftar opsi & tarif pengiriman
- `payment.cod_enabled` — aktif/nonaktifkan COD

## Struktur folder
```
app/            logika aplikasi (tidak bisa diakses publik)
  Payment/      GatewayInterface, MidtransGateway, SimulatorGateway, PaymentManager
  views/        layout & partial
  OrderService.php, Cart.php, Auth.php, Database.php, helpers.php
config/         config.example.php → salin ke config.php
database/       ewarung.sql (skema + data contoh)
bin/            skrip cron
public/         DocumentRoot: halaman toko, admin/, payment/ (webhook), api/, assets/, uploads/
```
