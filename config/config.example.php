<?php
/**
 * Salin file ini menjadi config/config.php lalu sesuaikan isinya.
 * config/config.php TIDAK ikut di-commit (berisi password & server key).
 */
return [
    'app' => [
        'name'     => 'eWarung',
        'tagline'  => 'Belanja kebutuhan harian, bayar pakai QRIS',
        // URL publik TANPA garis miring di akhir.
        // - DocumentRoot diarahkan ke folder public/ : 'https://warungku.com'
        // - Diletakkan di htdocs/ewarung (pakai .htaccess root): 'http://localhost/ewarung'
        'url'      => 'http://localhost/ewarung',
        // String acak panjang untuk tanda tangan internal (simulator, dll).
        // Buat dengan: php -r "echo bin2hex(random_bytes(32));"
        'key'      => 'ganti-dengan-string-acak-panjang',
        'debug'    => true,
        'timezone' => 'Asia/Jakarta',
    ],

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'ewarung',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    'store' => [
        'address'  => 'Jl. Contoh No. 1, Bandung',
        'phone'    => '0812-0000-0000',
        'city'     => 'BANDUNG',
    ],

    'order' => [
        // Batas waktu pembayaran pesanan (menit). Lewat dari ini pesanan otomatis kedaluwarsa & stok kembali.
        'expiry_minutes'      => 60,
        // Masa berlaku satu kode QRIS (menit). Bisa dibuat ulang selama pesanan belum kedaluwarsa.
        'qris_expiry_minutes' => 15,
        // Gratis ongkir untuk subtotal >= nilai ini (0 = nonaktif).
        'free_shipping_min'   => 100000,
    ],

    'shipping' => [
        'hemat'   => ['name' => 'Hemat (2-3 hari)',   'cost' => 7000],
        'reguler' => ['name' => 'Reguler (1-2 hari)', 'cost' => 10000],
        'instan'  => ['name' => 'Instan (2-3 jam)',   'cost' => 20000],
    ],

    'payment' => [
        // 'simulator' = uji coba tanpa akun gateway (tombol "simulasikan bayar").
        // 'midtrans'  = pembayaran sungguhan lewat Midtrans (QRIS + Snap).
        'driver'      => 'simulator',
        'cod_enabled' => true,

        'midtrans' => [
            // Dashboard Midtrans > Settings > Access Keys
            'server_key'    => 'SB-Mid-server-xxxxxxxxxxxxxxxx',
            'client_key'    => 'SB-Mid-client-xxxxxxxxxxxxxxxx',
            'is_production' => false,
            // Acquirer QRIS di Core API: 'gopay' (default) atau 'airpay shopee'
            'qris_acquirer' => 'gopay',
        ],
    ],
];
