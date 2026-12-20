<?php
/** @var string $title */
use App\Auth;
use App\Cart;

$user = Auth::user();
$cartCount = $user ? Cart::count((int) $user['id']) : 0;
$pageTitle = isset($title) ? $title . ' | ' . config('app.name') : config('app.name') . ' - ' . config('app.tagline');
$active = $active ?? '';
$q = (string) ($_GET['q'] ?? '');
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#ee4d2d">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($pageTitle) ?></title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='22' fill='%23ee4d2d'/><text x='50' y='70' font-size='60' text-anchor='middle' fill='white' font-family='Arial' font-weight='bold'>W</text></svg>">
<link rel="stylesheet" href="<?= asset('css/style.css') ?>">
<?php foreach (($extraHead ?? []) as $h) echo $h, "\n"; ?>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<header class="site-header">
  <div class="topbar container">
    <div class="topbar-left">
      <span><?= icon('zap', 14) ?> Gratis ongkir min. belanja <?= rupiah((int) config('order.free_shipping_min')) ?></span>
      <span class="sep">|</span>
      <span><?= icon('qr', 14) ?> Bayar pakai QRIS</span>
    </div>
    <div class="topbar-right">
      <?php if ($user): ?>
        <?php if ($user['role'] === 'admin'): ?><a href="<?= url('admin/') ?>"><?= icon('store', 14) ?> Panel Admin</a><span class="sep">|</span><?php endif; ?>
        <a href="<?= url('account.php') ?>"><?= icon('user', 14) ?> <?= e($user['name']) ?></a>
        <span class="sep">|</span>
        <form method="post" action="<?= url('logout.php') ?>" class="inline"><?= csrf_field() ?><button type="submit" class="linklike">Keluar</button></form>
      <?php else: ?>
        <a href="<?= url('register.php') ?>">Daftar</a><span class="sep">|</span><a href="<?= url('login.php') ?>">Log In</a>
      <?php endif; ?>
    </div>
  </div>
  <div class="mainbar container">
    <?php if (!empty($backUrl)): ?>
      <a class="mobile-back" href="<?= e($backUrl) ?>" aria-label="Kembali"><?= icon('back', 24) ?></a>
    <?php endif; ?>
    <a href="<?= url('/') ?>" class="logo" aria-label="<?= e(config('app.name')) ?>">
      <span class="logo-mark"><?= icon('store', 26) ?></span>
      <span class="logo-text"><?= e(config('app.name')) ?></span>
    </a>
    <form class="searchbar" action="<?= url('search.php') ?>" method="get" role="search">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari beras, minyak, kopi, mie..." aria-label="Cari produk">
      <button type="submit" aria-label="Cari"><?= icon('search', 18) ?></button>
      <div class="search-hints">
        <?php foreach (['Beras', 'Minyak Goreng', 'Telur', 'Kopi', 'Mie Instan', 'Deterjen'] as $hint): ?>
          <a href="<?= url('search.php?q=' . urlencode($hint)) ?>"><?= e($hint) ?></a>
        <?php endforeach; ?>
      </div>
    </form>
    <a href="<?= url('cart.php') ?>" class="cart-btn" aria-label="Keranjang">
      <?= icon('cart', 28) ?>
      <?php if ($cartCount > 0): ?><span class="cart-badge" data-cart-count><?= $cartCount > 99 ? '99+' : $cartCount ?></span><?php endif; ?>
    </a>
  </div>
</header>

<div class="toasts" id="toasts">
<?php foreach (get_flashes() as $f): ?>
  <div class="toast toast-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>
</div>

<main class="site-main">
