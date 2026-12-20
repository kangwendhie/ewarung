<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Auth;
use App\Cart;

$user = Auth::requireLogin();
$items = Cart::items((int) $user['id']);

render('layout/header', ['title' => 'Keranjang Belanja', 'active' => 'cart', 'backUrl' => url('/'), 'bodyClass' => 'has-back']);
?>
<div class="container">
  <h1 class="page-title"><?= icon('cart', 22) ?> Keranjang Belanja</h1>
  <?php if (!$items): ?>
    <div class="empty-state section">
      <div class="big">🛒</div>
      <p>Keranjang belanjamu masih kosong</p>
      <a href="<?= url('/') ?>" class="btn btn-primary">Belanja Sekarang</a>
    </div>
  <?php else: ?>
    <form method="post" action="<?= url('actions/cart.php') ?>" id="cart-form" data-update-url="<?= url('actions/cart.php') ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="checkout">
      <div class="cart-head">
        <label class="flex"><input type="checkbox" class="chk" data-check-all checked></label>
        <span>Produk</span><span>Harga Satuan</span><span>Kuantitas</span><span>Total Harga</span><span>Aksi</span>
      </div>
      <div class="cart-list">
        <?php foreach ($items as $it):
          $img = product_image($it);
          $unavailable = !$it['is_active'] || (int) $it['stock'] <= 0;
        ?>
          <div class="cart-row" data-row="<?= (int) $it['cart_id'] ?>" data-price="<?= (int) $it['price'] ?>">
            <label class="c-chk"><input type="checkbox" class="chk" name="items[]" value="<?= (int) $it['cart_id'] ?>" <?= $unavailable ? 'disabled' : 'checked' ?>></label>
            <a class="cart-prod" href="<?= url('product.php?slug=' . urlencode($it['slug'])) ?>">
              <span class="thumb-sm" style="background:<?= e(product_tint($it)) ?>"><?php if ($img): ?><img src="<?= e($img) ?>" alt=""><?php else: ?><?= e($it['emoji'] ?: '🛒') ?><?php endif; ?></span>
              <span>
                <span class="name"><?= e($it['name']) ?></span>
                <?php if ($unavailable): ?><span class="badge badge-danger mt-1">Stok habis</span><?php else: ?><span class="small muted">Stok: <?= (int) $it['stock'] ?></span><?php endif; ?>
              </span>
            </a>
            <div class="cart-price">
              <?php if (discount_percent($it) > 0): ?><span class="orig"><?= rupiah($it['original_price']) ?></span><?php endif; ?>
              <?= rupiah($it['price']) ?>
            </div>
            <div class="c-qty">
              <span class="qty">
                <button type="button" data-step="-1" aria-label="Kurangi"><?= icon('minus', 14) ?></button>
                <input type="number" data-qty value="<?= (int) $it['qty'] ?>" min="1" max="<?= max(1, (int) $it['stock']) ?>" aria-label="Jumlah">
                <button type="button" data-step="1" aria-label="Tambah"><?= icon('plus', 14) ?></button>
              </span>
            </div>
            <div class="cart-sub" data-row-sub><?= rupiah((int) $it['price'] * (int) $it['qty']) ?></div>
            <div class="c-del">
              <button type="submit" form="del-<?= (int) $it['cart_id'] ?>" class="linklike muted" aria-label="Hapus"><?= icon('trash', 18) ?></button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="cart-footer">
        <label class="flex"><input type="checkbox" class="chk" data-check-all checked> Pilih Semua</label>
        <div class="flex" style="gap:16px">
          <div class="cart-total">Total (<span data-count>0</span> produk): <b data-total>Rp0</b></div>
          <button type="submit" class="btn btn-primary btn-lg" data-checkout>Checkout</button>
        </div>
      </div>
    </form>
    <?php foreach ($items as $it): ?>
      <form method="post" action="<?= url('actions/cart.php') ?>" id="del-<?= (int) $it['cart_id'] ?>" data-confirm="Hapus produk ini dari keranjang?" class="hidden">
        <?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="cart_id" value="<?= (int) $it['cart_id'] ?>">
      </form>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php render('layout/footer', ['active' => 'cart']);
