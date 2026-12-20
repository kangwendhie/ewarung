<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Auth;
use App\Cart;
use App\OrderService;
use App\Payment\PaymentManager;

$user = Auth::requireLogin();
$ids = $_SESSION['checkout_items'] ?? [];
$items = $ids ? Cart::items((int) $user['id'], $ids) : [];
if (!$items) {
    flash('info', 'Pilih produk di keranjang terlebih dahulu.');
    redirect('cart.php');
}

$error = null;
if (is_post()) {
    verify_csrf();
    try {
        $order = OrderService::create($user, array_column($items, 'cart_id'), $_POST);
        unset($_SESSION['checkout_items']);
        if ($order['payment_method'] === 'cod') {
            flash('success', 'Pesanan COD berhasil dibuat. Siapkan uang pas saat kurir tiba ya!');
            redirect('order.php?no=' . urlencode($order['order_number']));
        }
        try {
            (new PaymentManager())->create($order);
        } catch (Throwable $e) {
            // Pesanan tetap tersimpan; pembeli bisa mencoba lagi dari halaman pembayaran.
            error_log('[ewarung] gagal membuat pembayaran: ' . $e->getMessage());
            flash('error', 'Gagal menghubungi payment gateway. Silakan coba lagi.');
        }
        redirect('payment.php?no=' . urlencode($order['order_number']));
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$subtotal = 0;
foreach ($items as $it) {
    $subtotal += (int) $it['price'] * (int) $it['qty'];
}
$shipping = OrderService::shippingOptions($subtotal);
$selShip = (string) ($_POST['shipping'] ?? array_key_first($shipping));
$methods = OrderService::availablePaymentMethods();
$selPay = (string) ($_POST['payment_method'] ?? 'qris');
$val = fn (string $k, string $d = '') => e($_POST[$k] ?? $d);

render('layout/header', ['title' => 'Checkout', 'backUrl' => url('cart.php'), 'bodyClass' => 'has-back']);
?>
<div class="container" style="max-width:1000px">
  <h1 class="page-title">Checkout</h1>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

  <form method="post" id="checkout-form" data-subtotal="<?= $subtotal ?>">
    <?= csrf_field() ?>
    <div class="ck-card addr">
      <h3><?= icon('pin', 18) ?> Alamat Pengiriman</h3>
      <div class="form-row">
        <div class="form-group"><label for="rn">Nama Penerima</label><input class="input" id="rn" name="recipient_name" required maxlength="100" value="<?= $val('recipient_name', $user['name']) ?>"></div>
        <div class="form-group"><label for="ph">Nomor HP</label><input class="input" id="ph" name="phone" required inputmode="tel" pattern="[0-9+\-\s]{8,20}" value="<?= $val('phone', (string) $user['phone']) ?>"></div>
      </div>
      <div class="form-group mb-0"><label for="ad">Alamat Lengkap</label><textarea class="input" id="ad" name="address" required placeholder="Nama jalan, nomor rumah, RT/RW, kelurahan, kecamatan, kota, kode pos"><?= $val('address', (string) $user['address']) ?></textarea></div>
    </div>

    <div class="ck-card">
      <h3><?= icon('box', 18) ?> Produk Dipesan</h3>
      <div class="ck-items">
        <?php foreach ($items as $it): $img = product_image($it); ?>
          <div class="ck-item">
            <div class="flex">
              <span class="thumb-sm thumb-xs" style="background:<?= e(product_tint($it)) ?>"><?php if ($img): ?><img src="<?= e($img) ?>" alt=""><?php else: ?><?= e($it['emoji'] ?: '🛒') ?><?php endif; ?></span>
              <span><?= e($it['name']) ?><br><span class="small muted">x<?= (int) $it['qty'] ?></span></span>
            </div>
            <span class="hide-m muted"><?= rupiah($it['price']) ?></span>
            <span class="hide-m muted">x<?= (int) $it['qty'] ?></span>
            <span style="text-align:right"><?= rupiah((int) $it['price'] * (int) $it['qty']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="form-group mt-2 mb-0"><label for="nt">Pesan untuk penjual (opsional)</label><input class="input" id="nt" name="note" maxlength="255" placeholder="Contoh: titip di pos satpam" value="<?= $val('note') ?>"></div>
    </div>

    <div class="ck-card">
      <h3><?= icon('truck', 18) ?> Opsi Pengiriman</h3>
      <div class="option-list">
        <?php foreach ($shipping as $key => $opt): ?>
          <label class="option">
            <input type="radio" name="shipping" value="<?= e($key) ?>" data-cost="<?= $opt['cost'] ?>" <?= $selShip === $key ? 'checked' : '' ?>>
            <span><span class="opt-title"><?= e($opt['name']) ?></span></span>
            <span class="opt-right">
              <?php if ($opt['cost'] < $opt['original_cost']): ?><span class="strike"><?= rupiah($opt['original_cost']) ?></span><b class="text-green">Gratis</b>
              <?php else: ?><b><?= rupiah($opt['cost']) ?></b><?php endif; ?>
            </span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="ck-card">
      <h3><?= icon('wallet', 18) ?> Metode Pembayaran</h3>
      <div class="option-list">
        <?php if (in_array('qris', $methods, true)): ?>
        <label class="option">
          <input type="radio" name="payment_method" value="qris" <?= $selPay === 'qris' ? 'checked' : '' ?>>
          <span class="opt-icon bg-qris"><?= icon('qr', 24) ?></span>
          <span><span class="opt-title">QRIS</span><br><span class="opt-sub">Scan pakai GoPay, OVO, DANA, ShopeePay, LinkAja, atau m-banking. Lunas otomatis.</span></span>
          <span class="opt-right"><span class="badge badge-success">Rekomendasi</span></span>
        </label>
        <?php endif; ?>
        <label class="option">
          <input type="radio" name="payment_method" value="gateway" <?= $selPay === 'gateway' ? 'checked' : '' ?>>
          <span class="opt-icon bg-gateway"><?= icon('wallet', 24) ?></span>
          <span><span class="opt-title">Virtual Account / E-Wallet / Kartu</span><br><span class="opt-sub">BCA, BNI, BRI, Mandiri, Permata VA, GoPay, ShopeePay, kartu kredit/debit.</span></span>
        </label>
        <?php if (in_array('cod', $methods, true)): ?>
        <label class="option">
          <input type="radio" name="payment_method" value="cod" <?= $selPay === 'cod' ? 'checked' : '' ?>>
          <span class="opt-icon bg-cod"><?= icon('cash', 24) ?></span>
          <span><span class="opt-title">Bayar di Tempat (COD)</span><br><span class="opt-sub">Bayar tunai ke kurir saat pesanan tiba.</span></span>
        </label>
        <?php endif; ?>
      </div>

      <div class="summary mt-3">
        <span>Subtotal untuk Produk</span><span><?= rupiah($subtotal) ?></span>
        <span>Subtotal Pengiriman</span><span data-ship-cost>-</span>
        <span>Total Pembayaran</span><span class="grand" data-grand><?= rupiah($subtotal) ?></span>
      </div>
      <div class="ck-bottom">
        <span class="small muted hide-m"><?= icon('shield', 14) ?> Dengan membuat pesanan, kamu menyetujui syarat &amp; ketentuan <?= e(config('app.name')) ?>.</span>
        <button type="submit" class="btn btn-primary btn-lg" style="min-width:210px">Buat Pesanan</button>
      </div>
    </div>
  </form>
</div>
<?php render('layout/footer');
