<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Auth;
use App\Database;
use App\OrderService;

$user = Auth::requireLogin();
OrderService::expireStale();

$tabs = [
    'all'     => ['Semua', null],
    'unpaid'  => ['Belum Bayar', ['pending_payment']],
    'packed'  => ['Dikemas', ['paid', 'processing']],
    'shipped' => ['Dikirim', ['shipped']],
    'done'    => ['Selesai', ['completed']],
    'cancel'  => ['Dibatalkan', ['cancelled', 'expired']],
];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'all';

$counts = [];
foreach (Database::all('SELECT status, COUNT(*) n FROM orders WHERE user_id = ? GROUP BY status', [$user['id']]) as $r) {
    $counts[$r['status']] = (int) $r['n'];
}

$sql = 'SELECT * FROM orders WHERE user_id = ?';
$params = [$user['id']];
if ($tabs[$tab][1]) {
    $sql .= ' AND status IN (' . implode(',', array_fill(0, count($tabs[$tab][1]), '?')) . ')';
    $params = array_merge($params, $tabs[$tab][1]);
}
$orders = Database::all($sql . ' ORDER BY created_at DESC LIMIT 50', $params);

render('layout/header', ['title' => 'Pesanan Saya', 'active' => 'orders']);
?>
<div class="container">
  <nav class="tabs">
    <?php foreach ($tabs as $k => [$label, $st]):
      $n = $st ? array_sum(array_map(fn ($s) => $counts[$s] ?? 0, $st)) : 0; ?>
      <a href="<?= url('orders.php?tab=' . $k) ?>" class="<?= $tab === $k ? 'active' : '' ?>"><?= e($label) ?><?php if ($n && in_array($k, ['unpaid', 'packed', 'shipped'], true)): ?> <span class="cnt">(<?= $n ?>)</span><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if (!$orders): ?>
    <div class="empty-state section"><div class="big">🧾</div><p>Belum ada pesanan</p><a class="btn btn-primary" href="<?= url('/') ?>">Mulai Belanja</a></div>
  <?php endif; ?>

  <?php foreach ($orders as $o):
    $items = OrderService::items((int) $o['id']); ?>
    <div class="order-card">
      <div class="order-card-head">
        <span class="flex"><?= icon('store', 18) ?> <b><?= e(config('app.name')) ?></b> <span class="muted small"><?= e($o['order_number']) ?></span></span>
        <span class="flex"><span class="small muted hide-m"><?= e(format_date($o['created_at'])) ?></span> <span class="badge <?= order_status_class($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></span>
      </div>
      <a class="order-card-body" href="<?= url('order.php?no=' . urlencode($o['order_number'])) ?>" style="display:block">
        <?php foreach (array_slice($items, 0, 2) as $it): $img = product_image($it); ?>
          <div class="order-line">
            <span class="thumb-sm thumb-xs" style="background:<?= e(product_tint(['slug' => $it['slug'] ?? $it['product_name']])) ?>"><?php if ($img): ?><img src="<?= e($img) ?>" alt=""><?php else: ?><?= e($it['emoji'] ?: '🛒') ?><?php endif; ?></span>
            <span class="grow"><?= e($it['product_name']) ?><br><span class="small muted">x<?= (int) $it['qty'] ?></span></span>
            <span class="text-primary"><?= rupiah($it['price']) ?></span>
          </div>
        <?php endforeach; ?>
        <?php if (count($items) > 2): ?><div class="small muted" style="padding:6px 0 10px">+<?= count($items) - 2 ?> produk lainnya</div><?php endif; ?>
      </a>
      <div class="order-card-foot">
        <span class="small muted"><?= e(payment_method_label($o['payment_method'])) ?></span>
        <span class="flex">
          <span class="order-total">Total Pesanan: <b><?= rupiah($o['total']) ?></b></span>
          <?php if ($o['status'] === 'pending_payment'): ?>
            <a class="btn btn-primary" href="<?= url('payment.php?no=' . urlencode($o['order_number'])) ?>">Bayar Sekarang</a>
          <?php else: ?>
            <a class="btn btn-ghost" href="<?= url('order.php?no=' . urlencode($o['order_number'])) ?>">Rincian</a>
          <?php endif; ?>
        </span>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php render('layout/footer', ['active' => 'orders']);
