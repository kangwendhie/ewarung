<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Database;

$slug = (string) ($_GET['slug'] ?? '');
$p = Database::one(
    'SELECT p.*, c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon
     FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.slug = ? AND p.is_active = 1',
    [$slug]
);
if (!$p) {
    http_response_code(404);
    render('layout/header', ['title' => 'Produk tidak ditemukan']);
    echo '<div class="container"><div class="empty-state section"><div class="big">😕</div><p>Produk tidak ditemukan.</p><a class="btn btn-primary" href="' . url('/') . '">Kembali ke Beranda</a></div></div>';
    render('layout/footer');
    exit;
}
$related = Database::all(
    'SELECT p.*, c.icon AS category_icon FROM products p LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.is_active = 1 AND p.category_id <=> ? AND p.id <> ? ORDER BY p.sold DESC LIMIT 6',
    [$p['category_id'], $p['id']]
);
$disc = discount_percent($p);
$img = product_image($p);
$outOfStock = (int) $p['stock'] <= 0;

render('layout/header', ['title' => $p['name'], 'backUrl' => url('/'), 'bodyClass' => 'has-back']);
?>
<div class="container">
  <nav class="breadcrumb">
    <a href="<?= url('/') ?>"><?= e(config('app.name')) ?></a> <?= icon('chevron', 12) ?>
    <?php if ($p['category_slug']): ?><a href="<?= url('search.php?category=' . urlencode($p['category_slug'])) ?>"><?= e($p['category_name']) ?></a> <?= icon('chevron', 12) ?><?php endif; ?>
    <span><?= e($p['name']) ?></span>
  </nav>

  <div class="pd">
    <div class="pd-media" style="background:<?= e(product_tint($p)) ?>">
      <?php if ($img): ?><img src="<?= e($img) ?>" alt="<?= e($p['name']) ?>"><?php else: ?><span aria-hidden="true"><?= e($p['emoji'] ?: $p['category_icon']) ?></span><?php endif; ?>
    </div>
    <div class="pd-info">
      <h1 class="pd-title"><?php if ((int) $p['sold'] >= 1000): ?><span class="tag-star">Star+</span><?php endif; ?><?= e($p['name']) ?></h1>
      <div class="pd-meta">
        <span class="rating"><?= e(number_format((float) $p['rating'], 1)) ?> <?= str_repeat(icon('star', 14), (int) round((float) $p['rating'])) ?></span>
        <span class="vline"></span>
        <span><b style="color:var(--text)"><?= short_number((int) $p['sold']) ?></b> Terjual</span>
      </div>
      <div class="pd-pricebox">
        <?php if ($disc > 0): ?><span class="orig"><?= rupiah($p['original_price']) ?></span><?php endif; ?>
        <span class="now"><?= rupiah($p['price']) ?></span>
        <?php if ($disc > 0): ?><span class="off"><?= $disc ?>% OFF</span><?php endif; ?>
      </div>

      <div class="pd-row"><span class="label">Pembayaran</span><span class="flex" style="flex-wrap:wrap"><span class="pay-chip">QRIS</span><span class="pay-chip">E-Wallet</span><span class="pay-chip">VA Bank</span><?php if (config('payment.cod_enabled')): ?><span class="pay-chip">COD</span><?php endif; ?></span></div>
      <div class="pd-row"><span class="label">Pengiriman</span><span class="flex"><?= icon('truck', 18) ?> <?= (int) config('order.free_shipping_min') > 0 ? 'Gratis ongkir min. belanja ' . rupiah((int) config('order.free_shipping_min')) : 'Hemat, Reguler, Instan' ?></span></div>

      <form method="post" action="<?= url('actions/cart.php') ?>" id="buy-form">
        <?= csrf_field() ?>
        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
        <div class="pd-row">
          <span class="label">Kuantitas</span>
          <span class="flex">
            <span class="qty">
              <button type="button" data-step="-1" aria-label="Kurangi"><?= icon('minus', 14) ?></button>
              <input type="number" name="qty" value="1" min="1" max="<?= max(1, (int) $p['stock']) ?>" aria-label="Jumlah" <?= $outOfStock ? 'disabled' : '' ?>>
              <button type="button" data-step="1" aria-label="Tambah"><?= icon('plus', 14) ?></button>
            </span>
            <span class="muted">tersisa <?= (int) $p['stock'] ?> <?= e($p['unit']) ?></span>
          </span>
        </div>
        <div class="pd-actions">
          <?php if ($outOfStock): ?>
            <button class="btn btn-lg btn-ghost" disabled>Stok Habis</button>
          <?php else: ?>
            <button class="btn btn-lg btn-outline" name="action" value="add"><?= icon('cart', 18) ?> Masukkan Keranjang</button>
            <button class="btn btn-lg btn-primary" name="action" value="buy_now" style="min-width:180px">Beli Sekarang</button>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>

  <div class="pd-desc">
    <h3>Deskripsi Produk</h3>
    <p><?= e($p['description'] ?: 'Belum ada deskripsi.') ?></p>
  </div>

  <?php if ($related): ?>
    <div class="reco-head" style="position:static">Produk Serupa</div>
    <div class="product-grid"><?php foreach ($related as $r) render('partials/product-card', ['p' => $r]); ?></div>
  <?php endif; ?>
</div>
<?php render('layout/footer');
