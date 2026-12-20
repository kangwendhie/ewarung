<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Database;

$q = trim((string) ($_GET['q'] ?? ''));
$catSlug = (string) ($_GET['category'] ?? '');
$sort = (string) ($_GET['sort'] ?? 'terkait');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;

$categories = Database::all('SELECT * FROM categories ORDER BY sort_order, name');
$category = null;
foreach ($categories as $c) {
    if ($c['slug'] === $catSlug) {
        $category = $c;
    }
}

$where = ['p.is_active = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.description LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($category) {
    $where[] = 'p.category_id = ?';
    $params[] = $category['id'];
}
$order = match ($sort) {
    'terbaru'  => 'p.created_at DESC',
    'terlaris' => 'p.sold DESC',
    'termurah' => 'p.price ASC',
    'termahal' => 'p.price DESC',
    'diskon'   => '(COALESCE(p.original_price, p.price) - p.price) / COALESCE(p.original_price, p.price) DESC',
    default    => '(p.stock > 0) DESC, p.sold DESC',
};
$whereSql = implode(' AND ', $where);
$total = (int) Database::value("SELECT COUNT(*) FROM products p WHERE $whereSql", $params);
$pages = max(1, (int) ceil($total / $perPage));
$offset = ($page - 1) * $perPage;
$products = Database::all(
    "SELECT p.*, c.icon AS category_icon FROM products p LEFT JOIN categories c ON c.id = p.category_id
     WHERE $whereSql ORDER BY $order, p.id DESC LIMIT $perPage OFFSET $offset",
    $params
);

$link = function (array $over) use ($q, $catSlug, $sort): string {
    $p = array_filter(array_merge(['q' => $q, 'category' => $catSlug, 'sort' => $sort], $over), fn ($v) => $v !== '' && $v !== null);
    return url('search.php' . ($p ? '?' . http_build_query($p) : ''));
};

$title = $q !== '' ? "Hasil pencarian \"$q\"" : ($category['name'] ?? 'Semua Produk');
render('layout/header', ['title' => $title, 'active' => 'search']);
?>
<div class="container">
  <div class="search-layout">
    <aside class="filter-side">
      <h4><?= icon('grid', 18) ?> Semua Kategori</h4>
      <div class="cats">
        <a href="<?= $link(['category' => '', 'page' => null]) ?>" class="<?= !$category ? 'active' : '' ?>">Semua</a>
        <?php foreach ($categories as $c): ?>
          <a href="<?= $link(['category' => $c['slug'], 'page' => null]) ?>" class="<?= ($category['id'] ?? 0) == $c['id'] ? 'active' : '' ?>"><?= e($c['icon'] . ' ' . $c['name']) ?></a>
        <?php endforeach; ?>
      </div>
    </aside>
    <div>
      <?php if ($q !== ''): ?>
        <p class="muted mt-0"><?= icon('search', 16) ?> Hasil pencarian untuk '<span class="text-primary"><?= e($q) ?></span>' (<?= $total ?> produk)</p>
      <?php endif; ?>
      <div class="sortbar">
        <span class="label muted">Urutkan</span>
        <?php foreach (['terkait' => 'Terkait', 'terbaru' => 'Terbaru', 'terlaris' => 'Terlaris', 'diskon' => 'Diskon', 'termurah' => 'Harga ↑', 'termahal' => 'Harga ↓'] as $k => $label): ?>
          <a href="<?= $link(['sort' => $k, 'page' => null]) ?>" class="btn <?= $sort === $k ? 'active' : '' ?>"><?= $label ?></a>
        <?php endforeach; ?>
      </div>
      <?php if ($products): ?>
        <div class="product-grid search-grid">
          <?php foreach ($products as $p) render('partials/product-card', ['p' => $p]); ?>
        </div>
        <?php if ($pages > 1): ?>
          <div class="flex mt-3" style="justify-content:center">
            <?php for ($i = 1; $i <= $pages; $i++): ?>
              <a class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?>" href="<?= $link(['page' => $i]) ?>"><?= $i ?></a>
            <?php endfor; ?>
          </div>
        <?php endif; ?>
      <?php else: ?>
        <div class="empty-state section"><div class="big">🔍</div><p>Produk tidak ditemukan.<br>Coba kata kunci lain.</p></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php render('layout/footer', ['active' => 'search']);
