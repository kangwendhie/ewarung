<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Auth;
use App\Database;

if (Auth::check()) {
    redirect('/');
}

$errors = [];
if (is_post()) {
    verify_csrf();
    $name = (string) input('name');
    $email = strtolower((string) input('email'));
    $phone = (string) input('phone');
    $pass = (string) ($_POST['password'] ?? '');

    if (mb_strlen($name) < 2) $errors[] = 'Nama minimal 2 karakter.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email tidak valid.';
    if (!preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) $errors[] = 'Nomor HP tidak valid.';
    if (strlen($pass) < 8) $errors[] = 'Password minimal 8 karakter.';
    if (!$errors && Database::value('SELECT 1 FROM users WHERE email = ?', [$email])) $errors[] = 'Email sudah terdaftar.';

    if (!$errors) {
        $id = Database::insert(
            'INSERT INTO users (name, email, phone, password_hash) VALUES (?, ?, ?, ?)',
            [mb_substr($name, 0, 100), $email, $phone, password_hash($pass, PASSWORD_DEFAULT)]
        );
        Auth::login($id);
        flash('success', 'Pendaftaran berhasil. Selamat berbelanja!');
        redirect('/');
    }
}

render('layout/header', ['title' => 'Daftar']);
?>
<div class="auth-wrap">
  <div class="auth-inner">
    <div class="auth-pitch">
      <div class="big">🎉</div>
      <h1>Daftar Sekarang</h1>
      <p>Nikmati gratis ongkir, flash sale harian, dan pembayaran instan via QRIS.</p>
    </div>
    <div class="auth-card">
      <h2>Daftar</h2>
      <?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="form-group"><input class="input" name="name" placeholder="Nama lengkap" required maxlength="100" value="<?= e((string) input('name', '')) ?>"></div>
        <div class="form-group"><input class="input" type="email" name="email" placeholder="Email" required value="<?= e((string) input('email', '')) ?>"></div>
        <div class="form-group"><input class="input" name="phone" placeholder="Nomor HP (08xx)" inputmode="tel" required value="<?= e((string) input('phone', '')) ?>"></div>
        <div class="form-group"><input class="input" type="password" name="password" placeholder="Password (min. 8 karakter)" required minlength="8" autocomplete="new-password"></div>
        <button class="btn btn-primary btn-block btn-lg">DAFTAR</button>
      </form>
      <p class="small muted" style="text-align:center;margin-top:20px">Sudah punya akun? <a class="text-primary" href="<?= url('login.php') ?>">Log In</a></p>
    </div>
  </div>
</div>
<?php render('layout/footer');
