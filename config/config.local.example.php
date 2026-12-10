<?php
// ============================================================
// Salin file ini menjadi config/config.local.php lalu isi sesuai komputer Anda.
// File config.local.php tidak ikut Git sehingga sandi tidak tersimpan di repositori.
// ============================================================

define('DB_HOST', '127.0.0.1');
define('DB_USER', 'spkev_app');           // pengguna MySQL khusus aplikasi (bukan root)
define('DB_PASS', 'ISI_SANDI_DATABASE');
define('DB_NAME', 'spk_ev_db');

// Alamat aplikasi dideteksi otomatis. Isi hanya bila ingin menetapkannya sendiri,
// misalnya: define('APP_URL', 'https://contoh.ngrok-free.app');
