<?php
require __DIR__ . '/../../app/bootstrap.php';

use App\Auth;
use App\Database;

Auth::requireAdmin();

$payments = Database::all(
    'SELECT p.*, o.order_number, o.id AS oid FROM payments p JOIN orders o ON o.id = p.order_id ORDER BY p.id DESC LIMIT 100'
);
$logs = Database::all('SELECT * FROM payment_logs ORDER BY id DESC LIMIT 50');
$notifyUrl = url('payment/notify.php');

render('admin/header', ['title' => 'Pembayaran', 'active' => 'payments']);
?>
<div class="panel" style="margin-top:0">
  <div class="panel-head"><h2>Konfigurasi Gateway</h2></div>
  <div class="panel-body">
    <dl class="kv" style="max-width:720px">
      <dt>Driver aktif</dt><dd><b><?= e(config('payment.driver')) ?></b></dd>
      <?php if (config('payment.driver') === 'midtrans'): ?>
        <dt>Mode</dt><dd><?= config('payment.midtrans.is_production') ? '<span class="badge badge-success">Production</span>' : '<span class="badge badge-warning">Sandbox</span>' ?></dd>
        <dt>Acquirer QRIS</dt><dd><?= e(config('payment.midtrans.qris_acquirer')) ?></dd>
      <?php endif; ?>
      <dt>Notification URL (webhook)</dt><dd><code><?= e($notifyUrl) ?></code></dd>
      <dt>Finish Redirect URL</dt><dd><code><?= e(url('payment/finish.php')) ?></code></dd>
    </dl>
    <?php if (config('payment.driver') === 'simulator'): ?>
      <div class="alert alert-warning mt-2 mb-0">Mode <b>simulator</b> aktif — pembayaran tidak sungguhan. Isi server key Midtrans dan ubah <code>payment.driver</code> menjadi <code>midtrans</code> di <code>config/config.php</code> untuk menerima pembayaran asli.</div>
    <?php endif; ?>
  </div>
</div>

<div class="panel">
  <div class="panel-head"><h2>Transaksi</h2></div>
  <div class="table-wrap">
    <table class="tbl">
      <tr><th>Referensi</th><th>Pesanan</th><th>Gateway</th><th>Metode</th><th class="num">Jumlah</th><th>Status</th><th>Dibuat</th><th>Dibayar</th></tr>
      <?php foreach ($payments as $p): ?>
        <tr>
          <td class="small"><?= e($p['reference']) ?><div class="muted"><?= e((string) $p['transaction_id']) ?></div></td>
          <td><a class="text-primary" href="<?= url('admin/order.php?id=' . $p['oid']) ?>"><?= e($p['order_number']) ?></a></td>
          <td><?= e($p['gateway']) ?></td><td><?= e(strtoupper($p['method'])) ?></td>
          <td class="num"><?= rupiah($p['amount']) ?></td>
          <td><span class="badge <?= $p['status'] === 'paid' ? 'badge-success' : ($p['status'] === 'pending' ? 'badge-warning' : 'badge-muted') ?>"><?= e($p['status']) ?></span></td>
          <td class="small"><?= e(format_date($p['created_at'])) ?></td>
          <td class="small"><?= e(format_date($p['paid_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$payments): ?><tr><td colspan="8" class="muted" style="text-align:center">Belum ada transaksi</td></tr><?php endif; ?>
    </table>
  </div>
</div>

<div class="panel">
  <div class="panel-head"><h2>Log Notifikasi Webhook (50 terakhir)</h2></div>
  <div class="table-wrap">
    <table class="tbl">
      <tr><th>Waktu</th><th>Gateway</th><th>Referensi</th><th>Event</th><th>Signature</th><th>Payload</th></tr>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td class="small"><?= e(format_date($l['created_at'])) ?></td>
          <td><?= e($l['gateway']) ?></td>
          <td class="small"><?= e((string) $l['reference']) ?></td>
          <td><?= e($l['event']) ?></td>
          <td><?= $l['signature_valid'] ? '<span class="badge badge-success">valid</span>' : '<span class="badge badge-danger">invalid</span>' ?></td>
          <td style="max-width:360px"><details><summary class="small text-primary" style="cursor:pointer">lihat</summary><pre class="json"><?= e(json_encode(json_decode((string) $l['payload']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre></details></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$logs): ?><tr><td colspan="6" class="muted" style="text-align:center">Belum ada notifikasi</td></tr><?php endif; ?>
    </table>
  </div>
</div>
<?php render('admin/footer');
