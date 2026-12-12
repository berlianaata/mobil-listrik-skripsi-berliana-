<?php
// ============================================================
// FILE: config/periksa_kesiapan.php
// FUNGSI: Pemeriksaan kesiapan sebelum tautan ngrok dibagikan.
// CARA PAKAI (hanya lewat terminal, tidak bisa dibuka dari browser):
//     C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\periksa_kesiapan.php
//     C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\periksa_kesiapan.php http://127.0.0.1:8080
// Argumen kedua (opsional) adalah alamat VirtualHost yang akan diuji aksesnya.
// Skrip hanya membaca; tidak mengubah data dan tidak menampilkan sandi.
// ============================================================
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/functions.php';

$gagal = 0;
function hasil($lulus, $uraian, $rincian = '') {
    global $gagal;
    if (!$lulus) $gagal++;
    echo ($lulus ? '[LULUS]  ' : '[GAGAL]  ') . $uraian . ($rincian !== '' ? ' -> ' . $rincian : '') . "\n";
}

echo "Pemeriksaan kesiapan SPK-EV\n\n";

// 1. Kredensial database
hasil(is_file(__DIR__ . '/config.local.php'), 'config/config.local.php ada');
hasil(DB_USER !== 'root', 'Aplikasi tidak memakai akun database root', 'akun: ' . DB_USER);
hasil(DB_PASS !== '', 'Akun database memakai sandi');

// 2. Koneksi dan data
try {
    $jml = function ($sql) { return (int)(fetchOne($sql)['n'] ?? 0); };
    hasil(true, 'Koneksi database berhasil');
    // Seluruh tabel harus sudah ada: pengguna database aplikasi tidak berhak CREATE.
    $wajib = ['users', 'kendaraan_ev', 'kriteria', 'matriks_ahp', 'bobot_ahp', 'responden_ahp',
              'hasil_ahp_pakar', 'hasil_topsis_pakar', 'preferensi_user', 'history_perhitungan', 'percobaan_login'];
    $hilang = [];
    foreach ($wajib as $tb) {
        if (!fetchOne("SHOW TABLES LIKE '" . $tb . "'")) $hilang[] = $tb;
    }
    hasil(!$hilang, 'Seluruh tabel aplikasi ada',
          $hilang ? 'hilang: ' . implode(', ', $hilang) . ' (jalankan config/tambah_tabel_percobaan_login.sql di phpMyAdmin sebagai root; untuk tabel lain impor bagian tabelnya dari config/init.sql)' : '');
    hasil($jml("SELECT COUNT(*) n FROM kendaraan_ev WHERE status = 'aktif'") === 43, 'Alternatif aktif berjumlah 43',
          'ditemukan ' . $jml("SELECT COUNT(*) n FROM kendaraan_ev WHERE status = 'aktif'"));
    hasil($jml("SELECT COUNT(*) n FROM kriteria") === 5, 'Kriteria berjumlah 5');

    // 3. Akun administrator
    $admin = fetchAll("SELECT email, password FROM users WHERE role = 'admin'");
    hasil(count($admin) >= 1, 'Ada akun administrator', count($admin) . ' akun');
    foreach ($admin as $a) {
        $belum = !preg_match('/^\$2[aby]\$/', $a['password']);
        $bawaan = !$belum && password_verify('admin123', $a['password']);
        hasil(!$belum && !$bawaan, 'Sandi administrator ' . $a['email'] . ' sudah diatur dan bukan admin123',
              $belum ? 'belum diatur: jalankan config/atur_admin.php' : ($bawaan ? 'masih admin123' : ''));
    }
    echo "\nData saat ini (periksa bahwa ini data yang Anda harapkan): pengguna "
        . $jml("SELECT COUNT(*) n FROM users WHERE role <> 'admin'") . ', responden pakar '
        . $jml("SELECT COUNT(*) n FROM responden_ahp") . ', riwayat '
        . $jml("SELECT COUNT(*) n FROM history_perhitungan") . "\n\n";
} catch (Throwable $e) {
    hasil(false, 'Koneksi atau pembacaan database', 'gagal (lihat log Apache/PHP)');
}

// 4. Akses dari luar (opsional)
$basis = $argv[1] ?? '';
if ($basis !== '') {
    $basis = rtrim($basis, '/');
    $jalur = ['/phpmyadmin/', '/dashboard/', '/.git/config', '/config/init.sql', '/config/database.php',
              '/config/config.local.php', '/docs/PANDUAN_XAMPP_VIRTUALHOST_NGROK.md', '/README.md', '/includes/functions.php'];
    foreach ($jalur as $j) {
        $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5, 'method' => 'GET']]);
        $isi = @file_get_contents($basis . $j, false, $ctx);
        $kode = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $kode = (int)$m[1];
        hasil(in_array($kode, [403, 404], true), 'Tertutup: ' . $j, 'status ' . ($kode ?: 'tidak ada respons'));
    }
} else {
    echo "Akses berkas sensitif tidak diuji (beri alamat VirtualHost sebagai argumen).\n";
}

echo "\nKetentuan: LULUS di sini hanya berarti pemeriksaan ini berhasil pada komputer ini; uji dari perangkat lain tetap diperlukan.\n";
exit($gagal > 0 ? 1 : 0);
