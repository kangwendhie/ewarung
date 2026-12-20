<?php
use App\Auth;
$active = $active ?? '';
?>
</main>

<footer class="site-footer">
  <div class="container footer-grid">
    <div>
      <h4>Layanan Pelanggan</h4>
      <p><?= icon('pin', 14) ?> <?= e(config('store.address')) ?></p>
      <p><?= icon('user', 14) ?> <?= e(config('store.phone')) ?></p>
    </div>
    <div>
      <h4>Pembayaran</h4>
      <div class="pay-logos">
        <span class="pay-chip">QRIS</span><span class="pay-chip">GoPay</span><span class="pay-chip">OVO</span>
        <span class="pay-chip">DANA</span><span class="pay-chip">ShopeePay</span><span class="pay-chip">VA Bank</span>
        <?php if (config('payment.cod_enabled')): ?><span class="pay-chip">COD</span><?php endif; ?>
      </div>
    </div>
    <div>
      <h4>Belanja Aman</h4>
      <p><?= icon('shield', 14) ?> Pembayaran diverifikasi otomatis oleh payment gateway.</p>
    </div>
  </div>
  <div class="container copyright">&copy; <?= date('Y') ?> <?= e(config('app.name')) ?>. Semua hak dilindungi.</div>
</footer>

<nav class="bottom-nav" aria-label="Navigasi utama">
  <a href="<?= url('/') ?>" class="<?= $active === 'home' ? 'active' : '' ?>"><?= icon('home', 22) ?><span>Beranda</span></a>
  <a href="<?= url('search.php') ?>" class="<?= $active === 'search' ? 'active' : '' ?>"><?= icon('grid', 22) ?><span>Kategori</span></a>
  <a href="<?= url('cart.php') ?>" class="<?= $active === 'cart' ? 'active' : '' ?>"><?= icon('cart', 22) ?><span>Keranjang</span></a>
  <a href="<?= url('orders.php') ?>" class="<?= $active === 'orders' ? 'active' : '' ?>"><?= icon('receipt', 22) ?><span>Pesanan</span></a>
  <a href="<?= url(Auth::check() ? 'account.php' : 'login.php') ?>" class="<?= $active === 'account' ? 'active' : '' ?>"><?= icon('user', 22) ?><span>Saya</span></a>
</nav>

<script src="<?= asset('js/app.js') ?>"></script>
<?php foreach (($extraScripts ?? []) as $s) echo $s, "\n"; ?>
</body>
</html>
