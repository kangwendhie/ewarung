<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Auth;

if (is_post()) {
    verify_csrf();
    Auth::logout();
    session_start();
    flash('success', 'Kamu sudah keluar.');
}
redirect('/');
