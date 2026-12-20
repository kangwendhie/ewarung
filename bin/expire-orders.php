<?php
# Kedaluwarsakan pesanan yang lewat batas bayar & kembalikan stok.
# Opsional (halaman toko juga menjalankannya), tapi disarankan via cron setiap 5 menit:
#   */5 * * * *  php /path/ke/ewarung/bin/expire-orders.php
require __DIR__ . '/../app/bootstrap.php';

$n = App\OrderService::expireStale(200);
echo date('c') . " - $n pesanan dikedaluwarsakan\n";
