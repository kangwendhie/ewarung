<?php
require __DIR__ . '/../../app/bootstrap.php';

use App\Auth;
use App\Cart;

if (!is_post()) {
    redirect('cart.php');
}
verify_csrf();
$isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

$user = Auth::user();
if (!$user) {
    if ($isAjax) {
        json_response(['message' => 'Silakan login.'], 401);
    }
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $_SESSION['intended'] = str_starts_with($ref, rtrim((string) config('app.url'), '/')) ? $ref : '';
    flash('info', 'Masuk dulu untuk mulai belanja.');
    redirect('login.php');
}
$uid = (int) $user['id'];
$action = (string) input('action', 'add');

try {
    switch ($action) {
        case 'add':
        case 'buy_now':
            $cartId = Cart::add($uid, (int) input('product_id'), (int) input('qty', 1));
            if ($action === 'buy_now') {
                $_SESSION['checkout_items'] = [$cartId];
                redirect('checkout.php');
            }
            flash('success', 'Produk berhasil ditambahkan ke keranjang');
            back('cart.php');

        case 'update':
            $cartId = (int) input('cart_id');
            Cart::update($uid, $cartId, (int) input('qty', 1));
            $qty = (int) \App\Database::value('SELECT qty FROM cart_items WHERE id = ? AND user_id = ?', [$cartId, $uid]);
            if ($isAjax) {
                json_response(['ok' => true, 'qty' => $qty, 'count' => Cart::count($uid)]);
            }
            redirect('cart.php');

        case 'remove':
            Cart::remove($uid, (int) input('cart_id'));
            flash('success', 'Produk dihapus dari keranjang');
            redirect('cart.php');

        case 'checkout':
            $ids = array_map('intval', (array) ($_POST['items'] ?? []));
            if (!$ids) {
                flash('error', 'Pilih produk yang ingin di-checkout.');
                redirect('cart.php');
            }
            $_SESSION['checkout_items'] = $ids;
            redirect('checkout.php');

        default:
            redirect('cart.php');
    }
} catch (RuntimeException $e) {
    if ($isAjax) {
        json_response(['ok' => false, 'message' => $e->getMessage()], 422);
    }
    flash('error', $e->getMessage());
    back('cart.php');
}
