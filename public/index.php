<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Database;

$categories = Database::all('SELECT * FROM categories ORDER BY sort_order, name');
$flash = Database::all(
    'SELECT p.*, c.icon AS category_icon FROM products p LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.is_active = 1 AND p.original_price > p.price AND p.stock > 0
     ORDER BY (p.original_price - p.price) / p.original_price DESC LIMIT 12'
);
$products = Database::all(
    'SELECT p.*, c.icon AS category_icon FROM products p LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.is_active = 1 ORDER BY (p.stock > 0) DESC, p.sold DESC LIMIT 48'
);
$flashEnd = strtotime('tomorrow') - 1;

render('layout/header', ['active' => 'home']);
?>
<div class="container">
  <section class="hero">
    <div class="carousel" data-carousel>
      <div class="slides">
        <div class="slide slide-1">
          <h3>Belanja Bulanan Lebih Hemat</h3>
          <p>Sembako lengkap, diskon s.d. 20% &amp; gratis ongkir min. belanja <?= rupiah((int) config('order.free_shipping_min')) ?>.</p>
          <a href="<?= url('search.php?category=sembako') ?>" class="slide-cta">Belanja Sekarang</a>
          <span class="slide-art">🛒</span>
        </div>
        <div class="slide slide-2">
          <h3>Scan QRIS, Langsung Lunas</h3>
          <p>Bayar pakai GoPay, OVO, DANA, ShopeePay atau m-banking. Pesanan otomatis diproses.</p>
          <a href="<?= url('search.php') ?>" class="slide-cta">Lihat Produk</a>
          <span class="slide-art">📱</span>
        </div>
        <div class="slide slide-3">
          <h3>Dikirim dari Warung Terdekat</h3>
          <p>Pilih pengiriman Instan, sampai dalam 2-3 jam.</p>
          <a href="<?= url('search.php?sort=terlaris') ?>" class="slide-cta">Produk Terlaris</a>
          <span class="slide-art">🛵</span>
        </div>
      </div>
      <div class="dots"><button aria-label="Slide 1"></button><button aria-label="Slide 2"></button><button aria-label="Slide 3"></button></div>
    </div>
    <div class="hero-side">
      <a class="promo-card promo-a" href="<?= url('search.php?category=minuman') ?>"><b>Minuman Dingin</b><span>Mulai Rp7.900</span><span class="art">🥤</span></a>
      <a class="promo-card promo-b" href="<?= url('search.php?category=mie-instan') ?>"><b>Stok Mie Instan</b><span>Beli banyak lebih hemat</span><span class="art">🍜</span></a>
    </div>
  </section>

  <section class="features">
    <div class="feature"><span class="fi" style="background:#e3262f"><?= icon('qr', 22) ?></span>Bayar QRIS</div>
    <div class="feature"><span class="fi" style="background:#ff9f00"><?= icon('zap', 22) ?></span>Flash Sale</div>
    <div class="feature"><span class="fi" style="background:#00a85a"><?= icon('truck', 22) ?></span>Gratis Ongkir</div>
    <div class="feature"><span class="fi" style="background:#0b74e5"><?= icon('shield', 22) ?></span>Pasti Aman</div>
  </section>

  <section class="section">
    <div class="section-head"><h2>Kategori</h2></div>
    <div class="cat-grid">
      <?php foreach ($categories as $c): ?>
        <a class="cat-item" href="<?= url('search.php?category=' . urlencode($c['slug'])) ?>">
          <span class="cat-icon"><?= e($c['icon']) ?></span><?= e($c['name']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <?php if ($flash): ?>
  <section class="section">
    <div class="section-head flash-head">
      <h2><?= icon('zap', 20) ?> Flash Sale <span class="countdown" data-countdown="<?= $flashEnd ?>" data-format="boxes"></span></h2>
      <a class="see-all" href="<?= url('search.php?sort=diskon') ?>">Lihat Semua <?= icon('chevron', 16) ?></a>
    </div>
    <div class="flash-row">
      <?php foreach ($flash as $p):
        $img = product_image($p);
        // Bar = sisa stok promo (makin sedikit stok, makin penuh).
        $pct = min(95, max(15, 100 - (int) $p['stock'] * 2));
      ?>
        <a class="flash-item" href="<?= url('product.php?slug=' . urlencode($p['slug'])) ?>">
          <div class="fthumb" style="background:<?= e(product_tint($p)) ?>">
            <?php if ($img): ?><img src="<?= e($img) ?>" alt="<?= e($p['name']) ?>" loading="lazy"><?php else: ?><?= e($p['emoji'] ?: $p['category_icon']) ?><?php endif; ?>
            <span class="pc-discount">-<?= discount_percent($p) ?>%</span>
          </div>
          <div class="fprice"><?= rupiah($p['price']) ?></div>
          <div class="flash-bar"><i style="width:<?= $pct ?>%"></i><b><?= (int) $p['stock'] <= 15 ? 'Segera Habis' : short_number((int) $p['sold']) . ' terjual' ?></b></div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <div class="reco-head">Rekomendasi Untukmu</div>
  <?php if ($products): ?>
    <div class="product-grid">
      <?php foreach ($products as $p) render('partials/product-card', ['p' => $p]); ?>
    </div>
    <div style="text-align:center;margin-top:20px"><a href="<?= url('search.php') ?>" class="btn btn-ghost" style="background:#fff;min-width:260px">Lihat Lainnya</a></div>
  <?php else: ?>
    <div class="empty-state section"><div class="big">📦</div><p>Belum ada produk. Tambahkan dari panel admin.</p></div>
  <?php endif; ?>
</div>
<?php render('layout/footer', ['active' => 'home']);
