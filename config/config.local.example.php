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

// Host yang boleh dipakai sebagai alamat aplikasi (untuk deteksi otomatis). Tanpa baris ini,
// bawaannya localhost, alamat IP, dan domain tunnel ngrok. Untuk paling ketat, isi persis domain ngrok
// yang sedang dipakai (akun gratis: berubah tiap ngrok dijalankan, kecuali memakai domain tetap):
// define('ALLOWED_HOSTS', 'abc-123.ngrok-free.app');
