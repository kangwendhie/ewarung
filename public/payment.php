<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Auth;
use App\OrderService;
use App\Payment\PaymentManager;

$user = Auth::requireLogin();
OrderService::expireStale();

$order = OrderService::findByNumber((string) ($_GET['no'] ?? ''), (int) $user['id']);
if (!$order) {
    http_response_code(404);
    exit('Pesanan tidak ditemukan.');
}
if ($order['status'] !== 'pending_payment') {
    redirect('order.php?no=' . urlencode($order['order_number']));
}

$pm = new PaymentManager();
$payment = PaymentManager::latest((int) $order['id']);

// Pembayaran sebelumnya gagal / QR kedaluwarsa -> buat percobaan baru.
if (is_post() && input('action') === 'retry') {
    verify_csrf();
    $paymentUsable = $payment && $payment['status'] === 'pending' && strtotime((string) $payment['expires_at']) > time();
    if (!$paymentUsable) {
        try {
            if ($payment && $payment['status'] === 'pending') {
                $pm->sync($payment, true);
            }
            $order = OrderService::find((int) $order['id']);
            if ($order['status'] === 'pending_payment') {
                $pm->create($order);
            }
        } catch (Throwable $e) {
            flash('error', 'Gagal membuat pembayaran: ' . $e->getMessage());
        }
    }
    redirect('payment.php?no=' . urlencode($order['order_number']));
}

$gateway = $pm->gateway();
$isPending = $payment && $payment['status'] === 'pending' && strtotime((string) $payment['expires_at']) > time();
$extraHead = [];
if ($isPending && $payment['method'] === 'checkout' && $gateway->name() === 'midtrans') {
    $fe = $gateway->frontend();
    $extraHead[] = '<script src="' . e($fe['snap_js']) . '" data-client-key="' . e($fe['client_key']) . '"></script>';
}

render('layout/header', ['title' => 'Pembayaran ' . $order['order_number'], 'extraHead' => $extraHead, 'backUrl' => url('orders.php'), 'bodyClass' => 'has-back']);
?>
<div class="container">
  <div class="pay-wrap">
    <div class="pay-card" id="pay-card">
      <div class="pay-head">
        <div class="small">Total Pembayaran</div>
        <div class="amount"><?= rupiah($order['total']) ?></div>
        <div class="timer"><?= icon('clock', 14) ?> Bayar dalam <b data-countdown="<?= strtotime((string) ($isPending ? min($payment['expires_at'], $order['expires_at']) : $order['expires_at'])) ?>" id="pay-timer">--:--</b></div>
        <div class="small mt-1" style="opacity:.9">No. Pesanan <?= e($order['order_number']) ?></div>
      </div>

      <div class="pay-body" id="pay-body">
        <?php if (!$isPending): ?>
          <div class="empty-state" style="padding:24px 0">
            <div class="big">⏱️</div>
            <p><?= $payment ? 'Kode pembayaran sebelumnya sudah tidak berlaku.' : 'Pembayaran belum dibuat.' ?><br>Pesanan masih bisa dibayar sebelum batas waktu.</p>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="retry">
              <button class="btn btn-primary btn-lg"><?= icon('qr', 18) ?> <?= $order['payment_method'] === 'qris' ? 'Buat QRIS Baru' : 'Lanjutkan Pembayaran' ?></button>
            </form>
          </div>

        <?php elseif ($payment['method'] === 'qris'): ?>
          <div class="qris-box">
            <div class="qris-brand"><span class="qris-logo">QR<span>IS</span></span><span class="gpn">GPN</span></div>
            <div id="qr-canvas" data-qr="<?= e((string) $payment['qr_string']) ?>" data-qr-url="<?= e((string) $payment['qr_url']) ?>"></div>
            <div class="qr-merchant"><?= e(strtoupper((string) config('app.name'))) ?></div>
            <div class="small muted">NMID: <?= e($gateway->name() === 'simulator' ? 'SIMULATOR' : 'via ' . ucfirst($gateway->name())) ?></div>
          </div>
          <div class="flex mt-2" style="justify-content:center">
            <a href="#" class="btn btn-ghost btn-sm" id="qr-download"><?= icon('download', 16) ?> Simpan QR</a>
          </div>
          <ol class="steps">
            <li>Buka aplikasi e-wallet atau m-banking yang mendukung QRIS.</li>
            <li>Pilih menu <b>Scan / Bayar</b>, lalu pindai kode QR di atas.</li>
            <li>Pastikan nama merchant &amp; nominal <b><?= rupiah($order['total']) ?></b> sesuai, lalu konfirmasi.</li>
            <li>Halaman ini akan otomatis berubah setelah pembayaran diterima.</li>
          </ol>

        <?php else: ?>
          <div style="padding:10px 0 6px">
            <div style="font-size:56px">💳</div>
            <p>Pilih bank (Virtual Account), e-wallet, atau kartu di jendela pembayaran.</p>
            <?php if ($payment['snap_token'] && $gateway->name() === 'midtrans'): ?>
              <button class="btn btn-primary btn-lg" id="snap-pay" data-token="<?= e($payment['snap_token']) ?>">Bayar Sekarang</button>
            <?php else: ?>
              <a class="btn btn-primary btn-lg" href="<?= e((string) $payment['redirect_url']) ?>">Bayar Sekarang</a>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($isPending): ?>
          <div class="pay-status" id="pay-status"><span class="spinner"></span> Menunggu pembayaran...</div>
          <?php if ($gateway->name() === 'simulator'): ?>
            <div class="sim-box">
              <b>Mode Simulator</b>
              <p class="small muted mt-1 mb-0">Belum terhubung ke payment gateway sungguhan. Klik untuk mensimulasikan pembayaran berhasil (melalui webhook bertanda tangan).</p>
              <a class="btn btn-outline btn-sm mt-1" href="<?= url('payment/simulator.php?ref=' . urlencode($payment['reference'])) ?>" target="_blank" rel="noopener">Buka Simulator Pembayaran</a>
            </div>
          <?php endif; ?>
        <?php endif; ?>

        <dl class="kv mt-3">
          <dt>Metode</dt><dd><?= e(payment_method_label($order['payment_method'])) ?></dd>
          <dt>Batas bayar pesanan</dt><dd><?= e(format_date($order['expires_at'])) ?> WIB</dd>
        </dl>
      </div>
    </div>

    <div class="flex mt-2" style="justify-content:space-between">
      <a href="<?= url('order.php?no=' . urlencode($order['order_number'])) ?>" class="btn btn-ghost" style="background:#fff">Rincian Pesanan</a>
      <form method="post" action="<?= url('order.php?no=' . urlencode($order['order_number'])) ?>" data-confirm="Batalkan pesanan ini?">
        <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
        <button class="btn btn-danger">Batalkan Pesanan</button>
      </form>
    </div>
  </div>
</div>

<script src="<?= asset('vendor/qrcode.js') ?>"></script>
<script>
(function () {
  const statusUrl = <?= json_encode(url('api/order-status.php?no=' . urlencode($order['order_number']))) ?>;
  const orderUrl = <?= json_encode(url('order.php?no=' . urlencode($order['order_number']))) ?>;
  const isPending = <?= $isPending ? 'true' : 'false' ?>;

  // Render QRIS dari qr_string (fallback ke gambar dari gateway)
  const box = document.getElementById('qr-canvas');
  if (box) {
    const str = box.dataset.qr, imgUrl = box.dataset.qrUrl;
    if (str) {
      const qr = qrcode(0, 'M');
      qr.addData(str);
      qr.make();
      box.innerHTML = qr.createSvgTag({ cellSize: 6, margin: 0, scalable: true });
      document.getElementById('qr-download').addEventListener('click', function (e) {
        e.preventDefault();
        const a = document.createElement('a');
        a.href = qr.createDataURL(10, 4);
        a.download = 'QRIS-<?= e($order['order_number']) ?>.gif';
        a.click();
      });
    } else if (imgUrl) {
      box.innerHTML = '<img alt="QRIS" src="' + imgUrl.replace(/"/g, '') + '">';
      document.getElementById('qr-download').href = imgUrl;
      document.getElementById('qr-download').target = '_blank';
    }
  }

  // Midtrans Snap popup
  const snapBtn = document.getElementById('snap-pay');
  if (snapBtn && window.snap) {
    const open = () => window.snap.pay(snapBtn.dataset.token, {
      onSuccess: check, onPending: check, onClose: check,
      onError: () => window.ewarung.toast('Pembayaran gagal, silakan coba lagi.', 'error')
    });
    snapBtn.addEventListener('click', open);
    open();
  }

  function showPaid() {
    document.getElementById('pay-card').innerHTML =
      '<div class="pay-success"><div class="check"><?= str_replace("'", "\\'", icon('check', 44)) ?></div>' +
      '<h2 style="margin:0 0 6px">Pembayaran Berhasil</h2><p class="muted">Terima kasih! Pesananmu segera dikemas.</p>' +
      '<a class="btn btn-primary btn-lg mt-2" href="' + orderUrl + '">Lihat Pesanan</a></div>';
    setTimeout(() => { location.href = orderUrl; }, 3500);
  }

  let timer = null;
  function check() {
    fetch(statusUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
      .then((r) => r.json())
      .then((d) => {
        if (d.order_status && d.order_status !== 'pending_payment') {
          clearInterval(timer);
          if (d.payment_status === 'paid') showPaid(); else location.href = orderUrl;
        } else if (d.payment && d.payment.status !== 'pending') {
          clearInterval(timer);
          location.reload();
        }
      }).catch(() => {});
  }
  if (isPending) {
    timer = setInterval(check, 3000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
  }
  const t = document.getElementById('pay-timer');
  if (t && parseInt(t.dataset.countdown, 10) * 1000 > Date.now()) {
    t.addEventListener('countdown:end', () => setTimeout(() => location.reload(), 1500));
  }
})();
</script>
<?php render('layout/footer');
