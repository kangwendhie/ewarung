<?php
require __DIR__ . '/../../app/bootstrap.php';

use App\Auth;
use App\Database;

Auth::requireAdmin();

if (is_post()) {
    verify_csrf();
    $id = (int) input('id');
    $name = trim((string) input('name'));
    $icon = mb_substr(trim((string) input('icon')), 0, 8) ?: '🛒';
    $sort = (int) input('sort_order');
    switch (input('action')) {
        case 'save':
            if (mb_strlen($name) < 2) {
                flash('error', 'Nama kategori minimal 2 karakter.');
                break;
            }
            $slug = slugify($name);
            if (Database::value('SELECT 1 FROM categories WHERE slug = ? AND id <> ?', [$slug, $id])) {
                $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
            }
            if ($id) {
                Database::exec('UPDATE categories SET name = ?, slug = ?, icon = ?, sort_order = ? WHERE id = ?', [$name, $slug, $icon, $sort, $id]);
            } else {
                Database::insert('INSERT INTO categories (name, slug, icon, sort_order) VALUES (?, ?, ?, ?)', [$name, $slug, $icon, $sort]);
            }
            flash('success', 'Kategori disimpan.');
            break;
        case 'delete':
            Database::exec('DELETE FROM categories WHERE id = ?', [$id]);
            flash('success', 'Kategori dihapus. Produk di dalamnya menjadi tanpa kategori.');
            break;
    }
    redirect('admin/categories.php');
}

$cats = Database::all('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS n FROM categories c ORDER BY sort_order, name');
render('admin/header', ['title' => 'Kategori', 'active' => 'categories']);
?>
<div class="panel" style="margin-top:0">
  <div class="panel-head"><h2>Tambah Kategori</h2></div>
  <div class="panel-body">
    <form method="post" class="filters">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <input class="input" name="icon" placeholder="Emoji" style="min-width:0;width:80px" maxlength="8">
      <input class="input" name="name" placeholder="Nama kategori" required>
      <input class="input" type="number" name="sort_order" placeholder="Urutan" style="min-width:0;width:100px" value="<?= count($cats) + 1 ?>">
      <button class="btn btn-primary btn-sm"><?= icon('plus', 16) ?> Tambah</button>
    </form>
  </div>
</div>
<div class="panel">
  <div class="table-wrap">
    <table class="tbl">
      <tr><th>Ikon</th><th>Nama</th><th>Urutan</th><th class="num">Produk</th><th></th></tr>
      <?php foreach ($cats as $c): ?>
        <tr>
          <td colspan="3">
            <form method="post" class="filters" id="cat-<?= $c['id'] ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $c['id'] ?>">
              <input class="input" name="icon" value="<?= e($c['icon']) ?>" style="min-width:0;width:70px;font-size:18px">
              <input class="input" name="name" value="<?= e($c['name']) ?>" required>
              <input class="input" type="number" name="sort_order" value="<?= (int) $c['sort_order'] ?>" style="min-width:0;width:90px">
              <button class="btn btn-ghost btn-sm">Simpan</button>
            </form>
          </td>
          <td class="num"><?= (int) $c['n'] ?></td>
          <td class="num"><form method="post" data-confirm="Hapus kategori &quot;<?= e($c['name']) ?>&quot;?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-danger btn-sm"><?= icon('trash', 14) ?></button></form></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>
<?php render('admin/footer');
