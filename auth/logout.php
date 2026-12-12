<?php
// ============================================================
// FILE: auth/logout.php
// FUNGSI: Mengakhiri sesi pengguna. Hanya menerima permintaan POST
//         dengan token CSRF agar tidak bisa dipicu lewat tautan.
// ============================================================
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . APP_URL . (isLoggedIn() ? '/pages/dashboard.php' : '/auth/login.php'));
    exit;
}

csrf_verify();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $c = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $c['path'], $c['domain'], $c['secure'], $c['httponly']);
}
session_destroy();
header('Location: ' . APP_URL . '/auth/login.php');
exit;
