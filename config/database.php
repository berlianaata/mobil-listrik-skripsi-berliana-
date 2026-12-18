<?php
// Zona waktu aplikasi: WIB. Tanpa ini PHP memakai bawaan php.ini (di XAMPP sering Europe/Berlin), sehingga jam bergeser.
date_default_timezone_set('Asia/Jakarta');
// ============================================================
// FILE: config/database.php
// FUNGSI: Konfigurasi database, alamat aplikasi, penanganan error,
//         dan header keamanan HTTP.
//
// Nilai konfigurasi dibaca berurutan dari:
//   1. Environment variable (SPKEV_DB_HOST, SPKEV_DB_USER, SPKEV_DB_PASS,
//      SPKEV_DB_NAME, SPKEV_APP_URL)
//   2. File config/config.local.php (tidak ikut Git; lihat config.local.example.php)
//   3. Nilai bawaan di bawah ini
// ============================================================

// Error PHP dicatat ke log Apache, tidak ditampilkan ke pengunjung.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$konfigLokal = __DIR__ . '/config.local.php';
if (is_file($konfigLokal)) {
    require $konfigLokal;
}

function spkevEnv($nama, $bawaan) {
    $nilai = getenv($nama);
    return ($nilai !== false && $nilai !== '') ? $nilai : $bawaan;
}

// Apakah permintaan datang melalui HTTPS (langsung, atau lewat proxy lokal seperti ngrok).
// Header X-Forwarded-* hanya dipercaya bila permintaan berasal dari komputer ini sendiri.
function spkevDariProxyLokal() {
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

function spkevHttps() {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (spkevDariProxyLokal() && !empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        return strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https';
    }
    return false;
}

// Daftar host yang diizinkan menjadi alamat aplikasi.
//   - SPKEV_ALLOWED_HOSTS (environment) atau ALLOWED_HOSTS (config.local.php), dipisah koma.
//     Contoh: "abc-123.ngrok-free.app,spk.contoh.ac.id". Awalan "*." berarti semua subdomain.
//   - Bila daftar diisi, hanya host di daftar (ditambah localhost dan alamat IP) yang diterima.
//   - Bila kosong, bawaan: localhost, alamat IP, dan domain tunnel ngrok.
function spkevHostDiizinkan($hostPort) {
    $host = strtolower($hostPort);
    if ($host !== '' && $host[0] === '[') {
        $host = substr($host, 0, (int)strpos($host, ']') + 1);
    } else {
        $host = explode(':', $host)[0];
    }
    if ($host === 'localhost' || $host === '[::1]' || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return true;
    }
    $daftar = defined('ALLOWED_HOSTS') ? ALLOWED_HOSTS : spkevEnv('SPKEV_ALLOWED_HOSTS', '');
    $daftar = array_filter(array_map('trim', explode(',', strtolower($daftar))));
    if (!$daftar) {
        $daftar = ['*.ngrok-free.app', '*.ngrok-free.dev', '*.ngrok.app', '*.ngrok.dev', '*.ngrok.io'];
    }
    foreach ($daftar as $izin) {
        if ($izin === $host) {
            return true;
        }
        if (strncmp($izin, '*.', 2) === 0) {
            $akhiran = substr($izin, 1);
            if (strlen($host) > strlen($akhiran) && substr($host, -strlen($akhiran)) === $akhiran) {
                return true;
            }
        }
    }
    return false;
}

// Menyusun alamat dasar aplikasi dari permintaan yang sedang berjalan,
// sehingga tautan dan redirect benar baik di localhost, VirtualHost, maupun ngrok.
// Host dari X-Forwarded-Host (hanya dari proxy lokal) dan dari header Host dipakai bila
// lolos daftar host yang diizinkan; bila tidak, dipakai nama server Apache (ServerName).
// Untuk alamat yang sepenuhnya tetap, isi SPKEV_APP_URL atau APP_URL.
function spkevDeteksiUrl() {
    $kandidat = [];
    if (spkevDariProxyLokal() && !empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
        $kandidat[] = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_HOST'])[0]);
    }
    $kandidat[] = $_SERVER['HTTP_HOST'] ?? '';
    $host = '';
    foreach ($kandidat as $k) {
        if (preg_match('/^(\[[0-9a-f:]+\]|[a-z0-9.\-]+)(:\d{1,5})?$/i', $k) && spkevHostDiizinkan($k)) {
            $host = $k;
            break;
        }
    }
    if ($host === '') {
        $nama = $_SERVER['SERVER_NAME'] ?? 'localhost';
        $port = (int)($_SERVER['SERVER_PORT'] ?? 80);
        $host = preg_match('/^[a-z0-9.\-]+$/i', $nama) && spkevHostDiizinkan($nama) ? $nama : 'localhost';
        if ($port !== 80 && $port !== 443) {
            $host .= ':' . $port;
        }
    }

    // Folder aplikasi relatif terhadap alamat web: dicari dari lokasi skrip yang sedang berjalan.
    $akar   = str_replace('\\', '/', (string)realpath(__DIR__ . '/..'));
    $skrip  = str_replace('\\', '/', (string)realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $nama   = $_SERVER['SCRIPT_NAME'] ?? '';
    $path   = '';
    if ($skrip !== '' && $nama !== '' && stripos($skrip, $akar) === 0) {
        $relatif = substr($skrip, strlen($akar));
        if ($relatif !== '' && strlen($nama) >= strlen($relatif)
            && strcasecmp(substr($nama, -strlen($relatif)), $relatif) === 0) {
            $path = substr($nama, 0, strlen($nama) - strlen($relatif));
        }
    }
    return (spkevHttps() ? 'https' : 'http') . '://' . $host . rtrim($path, '/');
}

if (!defined('DB_HOST')) define('DB_HOST', spkevEnv('SPKEV_DB_HOST', '127.0.0.1'));
if (!defined('DB_USER')) define('DB_USER', spkevEnv('SPKEV_DB_USER', 'root'));
if (!defined('DB_PASS')) define('DB_PASS', spkevEnv('SPKEV_DB_PASS', ''));
if (!defined('DB_NAME')) define('DB_NAME', spkevEnv('SPKEV_DB_NAME', 'spk_ev_db'));
if (!defined('APP_NAME')) define('APP_NAME', 'SPK-EV');
if (!defined('APP_URL')) {
    $urlTetap = spkevEnv('SPKEV_APP_URL', '');
    define('APP_URL', $urlTetap !== '' ? rtrim($urlTetap, '/') : (PHP_SAPI === 'cli' ? 'http://localhost' : spkevDeteksiUrl()));
}

// Halaman galat umum: detail teknis hanya di log server, pengunjung hanya melihat kode rujukan.
set_exception_handler(function ($e) {
    $kode = strtoupper(bin2hex(random_bytes(3)));
    error_log("[SPK-EV $kode] " . get_class($e) . ': ' . $e->getMessage()
        . ' di ' . $e->getFile() . ':' . $e->getLine());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Galat sistem (kode $kode). Lihat log PHP.\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
       . '<title>Terjadi Kesalahan | SPK-EV</title></head>'
       . '<body style="font-family:system-ui,sans-serif;max-width:520px;margin:12vh auto;padding:0 20px;color:#1f2d3a">'
       . '<h1 style="font-size:1.3rem">Terjadi kesalahan pada sistem</h1>'
       . '<p>Permintaan Anda tidak dapat diproses. Silakan muat ulang halaman. '
       . 'Jika masalah berulang, sampaikan kode rujukan <strong>' . $kode . '</strong> kepada peneliti.</p>'
       . '</body></html>';
    exit;
});

// Header keamanan untuk setiap halaman yang dihasilkan PHP.
function spkevKirimHeaderKeamanan() {
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; "
         . "style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; "
         . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    if (spkevHttps()) {
        header('Strict-Transport-Security: max-age=86400');
    }
}
spkevKirimHeaderKeamanan();

function getDB() {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    } catch (mysqli_sql_exception $e) {
        error_log('Koneksi database gagal: ' . $e->getMessage());
        http_response_code(503);
        die('Layanan sedang tidak tersedia. Silakan coba beberapa saat lagi.');
    }
    $conn->set_charset('utf8mb4');
    $conn->query("SET time_zone = '+07:00'");   // NOW()/TIMESTAMP konsisten WIB, apa pun zona waktu server MySQL
    return $conn;
}

// Satu koneksi dipakai bersama selama satu permintaan.
function db() {
    static $conn = null;
    if ($conn === null) {
        $conn = getDB();
    }
    return $conn;
}
