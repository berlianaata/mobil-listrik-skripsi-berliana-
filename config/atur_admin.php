<?php
// ============================================================
// FILE: config/atur_admin.php
// FUNGSI: Mengatur (atau mengganti) kata sandi akun administrator.
// CARA PAKAI (hanya lewat terminal, tidak bisa dibuka dari browser):
//     C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\atur_admin.php
// Skrip meminta email admin (bawaan admin@spkev.com) dan sandi baru.
// ============================================================
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/functions.php';

function tanya($pertanyaan) {
    echo $pertanyaan;
    return trim((string)fgets(STDIN));
}

$email = tanya('Email administrator [admin@spkev.com]: ');
if ($email === '') {
    $email = 'admin@spkev.com';
}
$admin = fetchOne("SELECT id FROM users WHERE email = ? AND role = 'admin'", [$email], 's');
if (!$admin) {
    fwrite(STDERR, "Akun administrator dengan email tersebut tidak ditemukan.\n");
    exit(1);
}

$sandi  = tanya('Sandi baru (minimal 8 karakter, maksimal 72): ');
$ulangi = tanya('Ulangi sandi baru: ');
if ($sandi !== $ulangi) {
    fwrite(STDERR, "Kedua sandi tidak sama. Tidak ada yang diubah.\n");
    exit(1);
}
if (strlen($sandi) < 8 || strlen($sandi) > 72 || $sandi === 'admin123') {
    fwrite(STDERR, "Sandi harus 8 sampai 72 karakter dan tidak boleh admin123. Tidak ada yang diubah.\n");
    exit(1);
}

executeQuery("UPDATE users SET password = ? WHERE id = ?", [hashPassword($sandi), $admin['id']], 'si');
echo "Sandi administrator berhasil diperbarui.\n";
