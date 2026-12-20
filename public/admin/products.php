<?php
require __DIR__ . '/../../app/bootstrap.php';

use App\Auth;
use App\Database;

Auth::requireAdmin();

if (is_post()) {
    verify_csrf();
    $id = (int) input('id');
    switch (input('action')) {
        case 'toggle':
            Database::exec('UPDATE products SET is_active = 1 - is_active WHERE id = ?', [$id]);
            flash('success', 'Status produk diperbarui.');
            break;
        case 'stock':
            Database::exec('UPDATE products SET stock = GREATEST(0, ?) WHERE id = ?', [(int) input('stock'), $id]);
            flash('success', 'Stok diperbarui.');
            break;
        case 'delete':
            $used = (int) Database::value('SELECT COUNT(*) FROM order_items WHERE product_id = ?', [$id]);
            if ($used > 0) {
                // Produk yang pernah dipesan cukup dinonaktifkan agar riwayat pesanan tetap utuh.
                Database::exec('UPDATE products SET is_active = 0 WHERE id = ?', [$id]);
                flash('info', 'Produk pernah dipesan, jadi hanya dinonaktifkan.');
            } else {
                $img = Database::value('SELECT image FROM products WHERE id = ?', [$id]);
                Database::exec('DELETE FROM products WHERE id = ?', [$id]);
                if ($img && is_file(PUBLIC_PATH . '/uploads/' . basename((string) $img))) {
                    @unlink(PUBLIC_PATH . '/uploads/' . basename((string) $img));
                }
                flash('success', 'Produk dihapus.');
            }
            break;
    }
    back('admin/products.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$cat = (int) ($_GET['category'] ?? 0);
$sort = (string) ($_GET['sort'] ?? '');
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = 'p.name LIKE ?';
    $params[] = '%' . $q . '%';
}
if ($cat) {
    $where[] = 'p.category_id = ?';
    $params[] = $cat;
}
$order = match ($sort) {
    'stock' => 'p.stock ASC',
    'sold'  => 'p.sold DESC',
    default => 'p.created_at DESC, p.id DESC',
};
$products = Database::all(
    'SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id
     WHERE ' . implode(' AND ', $where) . " ORDER BY $order LIMIT 200",
    $params
);
$categories = Database::all('SELECT id, name FROM categories ORDER BY sort_order, name');

render('admin/header', ['title' => 'Produk', 'active' => 'products']);
?>
<div class="panel" style="margin-top:0">
  <div class="panel-head">
    <form class="filters" method="get">
      <input class="input" name="q" placeholder="Cari nama produk" value="<?= e($q) ?>">
      <select class="input" name="category" onchange="this.form.submit()">
        <option value="">Semua kategori</option>
        <?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>" <?= $cat === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
      </select>
      <select class="input" name="sort" onchange="this.form.submit()">
        <option value="">Terbaru</option><option value="stock" <?= $sort === 'stock' ? 'selected' : '' ?>>Stok terendah</option><option value="sold" <?= $sort === 'sold' ? 'selected' : '' ?>>Terlaris</option>
      </select>
      <button class="btn btn-ghost btn-sm"><?= icon('search', 16) ?></button>
    </form>
    <a class="btn btn-primary btn-sm" href="<?= url('admin/product-form.php') ?>"><?= icon('plus', 16) ?> Tambah Produk</a>
  </div>
  <div class="table-wrap">
    <table class="tbl">
      <tr><th>Produk</th><th>Kategori</th><th class="num">Harga</th><th>Stok</th><th class="num">Terjual</th><th>Status</th><th></th></tr>
      <?php foreach ($products as $p): ?>
        <tr>
          <td><div class="prod-cell"><span class="thumb-sm thumb-xs" style="width:44px;height:44px;font-size:22px;background:<?= e(product_tint($p)) ?>"><?php if ($p['image']): ?><img src="<?= e(product_image($p)) ?>" alt=""><?php else: ?><?= e($p['emoji'] ?: '📦') ?><?php endif; ?></span><span><?= e($p['name']) ?><div class="small muted">/<?= e($p['slug']) ?></div></span></div></td>
          <td><?= e($p['category_name'] ?? '-') ?></td>
          <td class="num"><?= rupiah($p['price']) ?><?php if (discount_percent($p)): ?><div class="small muted" style="text-decoration:line-through"><?= rupiah($p['original_price']) ?></div><?php endif; ?></td>
          <td>
            <form method="post" class="flex" style="gap:4px"><?= csrf_field() ?><input type="hidden" name="action" value="stock"><input type="hidden" name="id" value="<?= $p['id'] ?>">
              <input class="input" type="number" name="stock" value="<?= (int) $p['stock'] ?>" min="0" style="width:76px;padding:5px 8px"><button class="btn btn-ghost btn-sm" title="Simpan stok"><?= icon('check', 14) ?></button>
            </form>
          </td>
          <td class="num"><?= number_format((int) $p['sold'], 0, ',', '.') ?></td>
          <td>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $p['id'] ?>">
              <button class="linklike"><span class="badge <?= $p['is_active'] ? 'badge-success' : 'badge-muted' ?>"><?= $p['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></button>
            </form>
          </td>
          <td class="num">
            <a class="btn btn-ghost btn-sm" href="<?= url('admin/product-form.php?id=' . $p['id']) ?>">Edit</a>
            <form method="post" class="inline" data-confirm="Hapus produk ini?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-danger btn-sm"><?= icon('trash', 14) ?></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$products): ?><tr><td colspan="7" class="muted" style="text-align:center">Tidak ada produk</td></tr><?php endif; ?>
    </table>
  </div>
</div>
<?php render('admin/footer');
