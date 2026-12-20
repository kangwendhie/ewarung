<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Auth;
use App\Database;

$user = Auth::requireLogin();
$errors = [];

if (is_post()) {
    verify_csrf();
    if (input('action') === 'profile') {
        $name = (string) input('name');
        $phone = (string) input('phone');
        $address = (string) input('address');
        if (mb_strlen($name) < 2) $errors[] = 'Nama minimal 2 karakter.';
        if ($phone !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) $errors[] = 'Nomor HP tidak valid.';
        if (!$errors) {
            Database::exec('UPDATE users SET name = ?, phone = ?, address = ? WHERE id = ?', [mb_substr($name, 0, 100), $phone ?: null, $address ?: null, $user['id']]);
            flash('success', 'Profil disimpan.');
            redirect('account.php');
        }
    } elseif (input('action') === 'password') {
        $row = Database::one('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
        $new = (string) ($_POST['new_password'] ?? '');
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $row['password_hash'])) $errors[] = 'Password lama salah.';
        if (strlen($new) < 8) $errors[] = 'Password baru minimal 8 karakter.';
        if (!$errors) {
            Database::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            flash('success', 'Password diperbarui.');
            redirect('account.php');
        }
    }
}

$stats = Database::one(
    "SELECT COUNT(*) total, SUM(status = 'pending_payment') unpaid, SUM(status IN ('paid','processing')) packed, SUM(status = 'shipped') shipped
     FROM orders WHERE user_id = ?",
    [$user['id']]
);

render('layout/header', ['title' => 'Akun Saya', 'active' => 'account']);
?>
<div class="container">
  <div class="acc-grid">
    <aside class="acc-side">
      <div class="who"><span class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span><div><b><?= e($user['name']) ?></b><div class="small muted"><?= e($user['email']) ?></div></div></div>
      <nav>
        <a href="<?= url('account.php') ?>" class="active"><?= icon('user', 18) ?> Akun Saya</a>
        <a href="<?= url('orders.php') ?>"><?= icon('receipt', 18) ?> Pesanan Saya</a>
        <?php if ($user['role'] === 'admin'): ?><a href="<?= url('admin/') ?>"><?= icon('store', 18) ?> Panel Admin</a><?php endif; ?>
      </nav>
    </aside>
    <div>
      <div class="ck-card" style="margin-top:0">
        <div class="flex-between">
          <div class="flex"><span class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span><div><b><?= e($user['name']) ?></b><div class="small muted"><?= e($user['email']) ?></div></div></div>
          <form method="post" action="<?= url('logout.php') ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm"><?= icon('logout', 16) ?> Keluar</button></form>
        </div>
        <div class="features mt-2" style="padding:12px 0 0">
          <a class="feature" href="<?= url('orders.php?tab=unpaid') ?>"><span class="fi" style="background:#ff9f00"><?= icon('wallet', 20) ?></span>Belum Bayar <b><?= (int) $stats['unpaid'] ?></b></a>
          <a class="feature" href="<?= url('orders.php?tab=packed') ?>"><span class="fi" style="background:#0b74e5"><?= icon('box', 20) ?></span>Dikemas <b><?= (int) $stats['packed'] ?></b></a>
          <a class="feature" href="<?= url('orders.php?tab=shipped') ?>"><span class="fi" style="background:#ee4d2d"><?= icon('truck', 20) ?></span>Dikirim <b><?= (int) $stats['shipped'] ?></b></a>
          <a class="feature" href="<?= url('orders.php') ?>"><span class="fi" style="background:#00a85a"><?= icon('receipt', 20) ?></span>Semua <b><?= (int) $stats['total'] ?></b></a>
        </div>
      </div>

      <?php foreach ($errors as $er): ?><div class="alert alert-error mt-2"><?= e($er) ?></div><?php endforeach; ?>

      <div class="ck-card">
        <h3>Profil Saya</h3>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="profile">
          <div class="form-row">
            <div class="form-group"><label>Nama</label><input class="input" name="name" value="<?= e($user['name']) ?>" required></div>
            <div class="form-group"><label>Nomor HP</label><input class="input" name="phone" value="<?= e((string) $user['phone']) ?>"></div>
          </div>
          <div class="form-group"><label>Alamat Utama</label><textarea class="input" name="address"><?= e((string) $user['address']) ?></textarea></div>
          <button class="btn btn-primary">Simpan</button>
        </form>
      </div>

      <div class="ck-card">
        <h3>Ubah Password</h3>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="password">
          <div class="form-row">
            <div class="form-group"><label>Password Lama</label><input class="input" type="password" name="current_password" required autocomplete="current-password"></div>
            <div class="form-group"><label>Password Baru</label><input class="input" type="password" name="new_password" required minlength="8" autocomplete="new-password"></div>
          </div>
          <button class="btn btn-ghost">Ubah Password</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php render('layout/footer', ['active' => 'account']);
