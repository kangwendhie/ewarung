<?php
use App\Auth;

$admin = Auth::requireAdmin();
$active = $active ?? '';
$menu = [
    'dashboard'  => ['Dashboard', 'admin/', 'chart'],
    'orders'     => ['Pesanan', 'admin/orders.php', 'receipt'],
    'products'   => ['Produk', 'admin/products.php', 'box'],
    'categories' => ['Kategori', 'admin/categories.php', 'tag'],
    'payments'   => ['Pembayaran', 'admin/payments.php', 'wallet'],
];
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="robots" content="noindex">
<title><?= e(($title ?? 'Admin') . ' | Admin ' . config('app.name')) ?></title>
<link rel="stylesheet" href="<?= asset('css/style.css') ?>">
</head>
<body class="admin">
<aside class="adm-side">
  <a class="adm-logo" href="<?= url('admin/') ?>"><span class="logo-mark"><?= icon('store', 22) ?></span> <span><?= e(config('app.name')) ?> <small>Seller</small></span></a>
  <nav>
    <?php foreach ($menu as $k => [$label, $href, $ic]): ?>
      <a href="<?= url($href) ?>" class="<?= $active === $k ? 'active' : '' ?>"><?= icon($ic, 18) ?> <span><?= $label ?></span></a>
    <?php endforeach; ?>
    <a href="<?= url('/') ?>" target="_blank"><?= icon('home', 18) ?> <span>Lihat Toko</span></a>
  </nav>
  <div class="adm-gw small">Gateway: <b><?= e(config('payment.driver')) ?></b><?= config('payment.driver') === 'midtrans' ? (config('payment.midtrans.is_production') ? ' (production)' : ' (sandbox)') : '' ?></div>
</aside>
<div class="adm-main">
  <header class="adm-top">
    <h1><?= e($title ?? 'Dashboard') ?></h1>
    <div class="flex">
      <span class="avatar" style="width:32px;height:32px;font-size:14px"><?= e(mb_strtoupper(mb_substr($admin['name'], 0, 1))) ?></span>
      <span class="hide-m"><?= e($admin['name']) ?></span>
      <form method="post" action="<?= url('logout.php') ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm"><?= icon('logout', 16) ?></button></form>
    </div>
  </header>
  <div class="toasts" id="toasts">
  <?php foreach (get_flashes() as $f): ?><div class="toast toast-<?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endforeach; ?>
  </div>
  <div class="adm-content">
