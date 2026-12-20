<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Auth;

if (Auth::check()) {
    redirect('/');
}

$error = null;
if (is_post()) {
    verify_csrf();
    // Batasi percobaan login per sesi untuk menahan brute force sederhana.
    $_SESSION['login_attempts'] = array_filter($_SESSION['login_attempts'] ?? [], fn ($t) => $t > time() - 600);
    if (count($_SESSION['login_attempts']) >= 8) {
        $error = 'Terlalu banyak percobaan. Coba lagi dalam 10 menit.';
    } elseif (Auth::attempt((string) input('email'), (string) ($_POST['password'] ?? ''))) {
        unset($_SESSION['login_attempts']);
        $to = $_SESSION['intended'] ?? '';
        unset($_SESSION['intended']);
        flash('success', 'Selamat datang kembali, ' . Auth::user()['name'] . '!');
        if (Auth::isAdmin() && !$to) {
            redirect('admin/');
        }
        $base = rtrim((string) config('app.url'), '/');
        $path = parse_url($base, PHP_URL_PATH) ?: '';
        if ($to && (str_starts_with($to, $base) || ($to[0] === '/' && !str_starts_with($to, '//') && str_starts_with($to, $path . '/')))) {
            header('Location: ' . $to);
            exit;
        }
        redirect('/');
    } else {
        $_SESSION['login_attempts'][] = time();
        $error = 'Email atau password salah.';
    }
}

render('layout/header', ['title' => 'Log In']);
?>
<div class="auth-wrap">
  <div class="auth-inner">
    <div class="auth-pitch">
      <div class="big">🛍️</div>
      <h1><?= e(config('app.name')) ?></h1>
      <p><?= e(config('app.tagline')) ?>. Belanja hemat, bayar cepat, langsung dikirim.</p>
    </div>
    <div class="auth-card">
      <h2>Log In</h2>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="form-group"><input class="input" type="email" name="email" placeholder="Email" required autocomplete="email" value="<?= e((string) input('email', '')) ?>"></div>
        <div class="form-group"><input class="input" type="password" name="password" placeholder="Password" required autocomplete="current-password"></div>
        <button class="btn btn-primary btn-block btn-lg">LOG IN</button>
      </form>
      <p class="small muted" style="text-align:center;margin-top:20px">Baru di <?= e(config('app.name')) ?>? <a class="text-primary" href="<?= url('register.php') ?>">Daftar</a></p>
      <?php if (config('app.debug')): ?>
        <div class="demo-hint">Akun demo: <b>pembeli@ewarung.test</b> / pembeli123<br>Admin: <b>admin@ewarung.test</b> / admin123</div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php render('layout/footer');
