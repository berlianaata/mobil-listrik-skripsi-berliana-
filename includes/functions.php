<?php
// ============================================================
// FILE: includes/functions.php
// FUNGSI: Kumpulan fungsi bantu utama aplikasi (sesi, autentikasi,
//         keamanan, akses database, riwayat, dan ekspor CSV)
// ============================================================

require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => spkevHttps(),
    ]);
    session_start();
}

// ------------------------------------------------------------
// AUTENTIKASI DAN HAK AKSES
// ------------------------------------------------------------

// Data pengguna yang sedang login dimuat dari database pada setiap permintaan,
// sehingga akun yang dihapus atau perannya diubah admin langsung berlaku.
function sesiPengguna() {
    static $pengguna = false;
    if ($pengguna !== false) {
        return $pengguna;
    }
    $pengguna = null;
    if (isset($_SESSION['user_id'])) {
        $baris = fetchOne("SELECT id, nama, email, role FROM users WHERE id = ?",
                          [(int)$_SESSION['user_id']], 'i');
        if ($baris) {
            $_SESSION['user_name'] = $baris['nama'];
            $_SESSION['user_role'] = $baris['role'];
            $pengguna = $baris;
        } else {
            $_SESSION = [];
        }
    }
    return $pengguna;
}

function isLoggedIn() {
    return sesiPengguna() !== null;
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . '/auth/login.php');
        exit;
    }
    // Admin yang masih memakai sandi bawaan wajib menggantinya lebih dulu.
    if (!empty($_SESSION['wajib_ganti_sandi'])
        && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'profil.php') {
        setFlash('warning', 'Sandi bawaan harus diganti sebelum Anda dapat memakai fitur lain.');
        header('Location: ' . APP_URL . '/pages/profil.php');
        exit;
    }
}

function requireGuest() {
    if (isLoggedIn()) {
        header('Location: ' . APP_URL . '/pages/dashboard.php');
        exit;
    }
}

function currentUser() {
    if (!isLoggedIn()) return null;
    return fetchOne("SELECT * FROM users WHERE id = ?", [(int)$_SESSION['user_id']], 'i');
}

function isAdmin() {
    $pengguna = sesiPengguna();
    return $pengguna !== null && $pengguna['role'] === 'admin';
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        setFlash('danger', 'Halaman ini hanya untuk administrator.');
        header('Location: ' . APP_URL . '/pages/dashboard.php');
        exit;
    }
}

// Sandi disimpan dengan bcrypt (password_hash). Hash lama SHA-256 tetap bisa
// dipakai login dan otomatis diperbarui ke bcrypt (lihat auth/login.php).
function hashPassword($pw) {
    return password_hash($pw, PASSWORD_BCRYPT);
}

function isLegacyHash($hash) {
    return strpos($hash, '$2y$') !== 0;
}

function verifyPassword($pw, $hash) {
    if (isLegacyHash($hash)) {
        return hash_equals($hash, hash('sha256', $pw . 'spk_ev_salt_2024'));
    }
    return password_verify($pw, $hash);
}

// ------------------------------------------------------------
// PEMBATASAN PERCOBAAN LOGIN
// Setelah BATAS_GAGAL kali gagal dalam JENDELA_MENIT menit, login ditunda.
// Dihitung per email dan per alamat IP; tabel dibuat otomatis bila belum ada.
// ------------------------------------------------------------

const LOGIN_BATAS_GAGAL   = 5;
const LOGIN_BATAS_IP      = 25;
const LOGIN_JENDELA_MENIT = 15;

function alamatIpKlien() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    // Di belakang ngrok, alamat asli pengunjung ada pada X-Forwarded-For.
    if (spkevDariProxyLokal() && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $kandidat = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($kandidat, FILTER_VALIDATE_IP)) {
            $ip = $kandidat;
        }
    }
    return $ip;
}

function siapkanTabelPercobaanLogin() {
    static $siap = false;
    if ($siap) return;
    // Pengecekan memakai SHOW TABLES agar pengguna database berhak minimal tetap bisa bekerja
    // setelah tabel dibuat (lewat init.sql atau otomatis oleh akun yang berhak CREATE).
    if (fetchOne("SHOW TABLES LIKE 'percobaan_login'")) {
        $siap = true;
        return;
    }
    db()->query("CREATE TABLE IF NOT EXISTS percobaan_login (
        id    INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(100) NOT NULL,
        ip    VARCHAR(45)  NOT NULL,
        waktu TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_email_waktu (email, waktu),
        INDEX idx_ip_waktu (ip, waktu)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $siap = true;
}

// Mengembalikan jumlah menit sisa penundaan, atau 0 bila login boleh dicoba.
function sisaMenitTunda($email) {
    siapkanTabelPercobaanLogin();
    $email = mb_strtolower(mb_substr($email, 0, 100));
    $ip    = alamatIpKlien();
    $jendela = LOGIN_JENDELA_MENIT;

    foreach ([['email', $email, LOGIN_BATAS_GAGAL], ['ip', $ip, LOGIN_BATAS_IP]] as [$kolom, $nilai, $batas]) {
        $baris = fetchOne(
            "SELECT COUNT(*) AS jml, MIN(waktu) AS tertua FROM percobaan_login
             WHERE $kolom = ? AND waktu > (NOW() - INTERVAL $jendela MINUTE)",
            [$nilai], 's'
        );
        if ((int)$baris['jml'] >= $batas) {
            $sisa = fetchOne("SELECT TIMESTAMPDIFF(SECOND, NOW(), ? + INTERVAL $jendela MINUTE) AS detik",
                             [$baris['tertua']], 's');
            return max(1, (int)ceil(((int)$sisa['detik']) / 60));
        }
    }
    return 0;
}

function catatLoginGagal($email) {
    siapkanTabelPercobaanLogin();
    executeQuery("INSERT INTO percobaan_login (email, ip) VALUES (?, ?)",
                 [mb_strtolower(mb_substr($email, 0, 100)), alamatIpKlien()], 'ss');
    executeQuery("DELETE FROM percobaan_login WHERE waktu < (NOW() - INTERVAL 1 DAY)");
}

function hapusCatatanLogin($email) {
    siapkanTabelPercobaanLogin();
    executeQuery("DELETE FROM percobaan_login WHERE email = ?",
                 [mb_strtolower(mb_substr($email, 0, 100))], 's');
}

// -----------------------------------------
// CSRF
// -----------------------------------------

function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_verify($token = null) {
    $token = $token ?? ($_POST['csrf'] ?? '');
    if (empty($_SESSION['csrf']) || !is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403);
        die('Sesi formulir tidak valid atau kedaluwarsa. Silakan muat ulang halaman dan coba lagi.');
    }
}

// -----------------------------------------
// SANITASI & VALIDASI
// -----------------------------------------

function clean($val) {
    if (!is_scalar($val) && $val !== null) {
        return '';
    }
    return htmlspecialchars(trim((string)$val), ENT_QUOTES, 'UTF-8');
}

// Mengambil parameter sebagai teks. Nilai berbentuk array (?x[]=1) diabaikan
// agar tidak menyebabkan galat; panjang dibatasi.
function paramTeks(array $sumber, $kunci, $bawaan = '', $maks = 100) {
    $nilai = $sumber[$kunci] ?? $bawaan;
    if (!is_string($nilai)) {
        return $bawaan;
    }
    return mb_substr(trim($nilai), 0, $maks);
}

// True bila teks mengandung karakter kontrol (baris baru, tab, NUL, dan sejenisnya).
function adaKarakterKontrol($teks) {
    return preg_match('/[\x00-\x1F\x7F]/', (string)$teks) === 1;
}

// Memisahkan nama alternatif ("Merek Model") menjadi [merek, model].
// Merek yang terdiri dari beberapa kata (misalnya "Mercedes Benz") dikenali dari
// daftar merek di database; bila tidak cocok, dipisah pada spasi pertama.
function pecahNamaKendaraan($nama) {
    static $merek = null;
    $nama = (string)$nama;
    if ($merek === null) {
        $merek = [];
        foreach (fetchAll("SELECT DISTINCT brand FROM kendaraan_ev WHERE brand LIKE '% %'") as $b) {
            $merek[] = $b['brand'];
        }
        usort($merek, fn($a, $b) => strlen($b) <=> strlen($a));
    }
    foreach ($merek as $m) {
        if (strncmp($nama, $m . ' ', strlen($m) + 1) === 0) {
            return [$m, substr($nama, strlen($m) + 1)];
        }
    }
    $p = explode(' ', $nama, 2);
    return [$p[0], $p[1] ?? ''];
}

// Mengambil nilai teks apa adanya (tanpa trim dan tanpa dipotong), misalnya kata sandi.
// Nilai yang bukan teks menjadi string kosong.
function paramMentah(array $sumber, $kunci) {
    $nilai = $sumber[$kunci] ?? '';
    return is_string($nilai) ? $nilai : '';
}

// Mengambil daftar (array) dari formulir; bila bukan array hasilnya array kosong.
function paramDaftar(array $sumber, $kunci) {
    $nilai = $sumber[$kunci] ?? [];
    return is_array($nilai) ? $nilai : [];
}

/**
 * Mengurai isian nilai perbandingan berpasangan: desimal ("0,333", "0.5", "3") atau
 * pecahan ("1/6", "1/3", "1,5/3"). Pecahan dihitung langsung, tidak dievaluasi sebagai kode.
 * Hasil dibulatkan ke 10 desimal (presisi simpan responden). Mengembalikan null bila format
 * tidak valid, pembagi nol, atau bukan bilangan positif.
 */
function parseNilaiSkala(string $teks): ?float {
    $t = preg_replace('/\s+/u', '', trim($teks));
    $angka = '(?:\d{1,6}(?:[.,]\d{1,20})?|[.,]\d{1,20})';
    if (preg_match('/^(' . $angka . ')$/', $t, $m)) {
        $v = (float)str_replace(',', '.', $m[1]);
    } elseif (preg_match('/^(' . $angka . ')\/(' . $angka . ')$/', $t, $m)) {
        $a = (float)str_replace(',', '.', $m[1]);
        $b = (float)str_replace(',', '.', $m[2]);
        if ($b <= 0) return null;
        $v = $a / $b;
    } else {
        return null;
    }
    if (!is_finite($v) || $v <= 0) return null;
    return round($v, 10);
}

/**
 * Menampilkan nilai perbandingan untuk isian: bilangan bulat ("3"), pecahan ("1/3"), atau desimal 3 angka.
 * Hanya tampilan; nilai yang disimpan dan dihitung tidak diubah.
 */
function tampilNilaiSkala(float $v): string {
    if ($v <= 0) return '1';
    if (abs($v - round($v)) < 1e-6 && round($v) >= 1) return (string)(int)round($v);
    $k = (int)round(1 / $v);
    if ($k >= 2 && abs(1 / $v - $k) < 1e-4) return '1/' . $k;
    return number_format($v, 3, '.', '');
}

/**
 * Saran revisi penilaian AHP yang tidak konsisten (hanya petunjuk tampilan; TIDAK mengubah
 * rumus, bobot, maupun CR). Untuk tiap pasangan (i<j), nilai "yang sejalan dengan bobot" adalah
 * w_i / w_j. Pasangan dengan selisih terbesar antara isian dan nilai itu disarankan diubah ke
 * nilai skala Saaty terdekat (1–9 atau 1/2–1/9).
 *
 * @param array $matriks   [kode_i][kode_j] => nilai isian pengguna
 * @param array $bobot     [kode] => bobot hasil AHP
 * @param array $urutKode  daftar kode kriteria berurutan (C1..C5)
 * @return array daftar saran, paling menyimpang lebih dulu
 */
/** Kata untuk tiap nilai Saaty; sama dengan pilihan pada dropdown AHP. */
function kataSkalaSaaty(): array {
    return [9 => 'mutlak lebih penting', 8 => 'hampir mutlak lebih penting', 7 => 'sangat lebih penting',
            6 => 'jelas lebih penting',  5 => 'lebih penting',             4 => 'cukup lebih penting',
            3 => 'sedikit lebih penting', 2 => 'agak lebih penting'];
}

/**
 * Arti sebuah nilai perbandingan "I dibanding J" dalam bahasa sederhana.
 * Mengembalikan ['label' => 'Daya Motor cukup lebih penting (1/4)'-gaya pilihan dropdown, 'arti' => kalimat penjelasan].
 * Nilai di luar skala (mis. 0,3) dikembalikan sebagai "nilai khusus".
 */
function jelaskanNilaiSkala(float $v, string $namaI, string $namaJ): array {
    $kata = kataSkalaSaaty();
    $teks = tampilNilaiSkala($v);
    if (abs($v - 1) < 1e-3) {
        return ['label' => "Sama penting ($teks)", 'arti' => "$namaI dan $namaJ dianggap sama penting."];
    }
    $k = $v > 1 ? (int)round($v) : (int)round(1 / $v);
    if ($k < 2 || $k > 9 || (abs(($v > 1 ? $v : 1 / $v) - $k) > 1e-3)) {
        return ['label' => "Nilai khusus ($teks)", 'arti' => "Nilai di luar pilihan standar; pilih salah satu pilihan yang tersedia."];
    }
    $kurang = str_replace('lebih penting', 'kurang penting', $kata[$k]);
    if ($v > 1) {
        return ['label' => "$namaI {$kata[$k]} ($teks)", 'arti' => "$namaI dianggap {$kata[$k]} dibandingkan $namaJ."];
    }
    return ['label' => "$namaJ {$kata[$k]} ($teks)", 'arti' => "$namaI dianggap $kurang dibandingkan $namaJ."];
}

function saranRevisiAHP(array $matriks, array $bobot, array $urutKode, int $maks = 3): array {
    $skala = [9,8,7,6,5,4,3,2,1,1/2,1/3,1/4,1/5,1/6,1/7,1/8,1/9];
    $n = count($urutKode);
    $kand = [];
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $ki = $urutKode[$i]; $kj = $urutKode[$j];
            $a  = (float)($matriks[$ki][$kj] ?? 0);
            $wi = (float)($bobot[$ki] ?? 0); $wj = (float)($bobot[$kj] ?? 0);
            if ($a <= 0 || $wi <= 0 || $wj <= 0) continue;
            $ideal = $wi / $wj;
            $selisih = max($a / $ideal, $ideal / $a);          // >= 1; makin besar makin menyimpang
            $dekat = $skala[0]; $jarak = INF;
            foreach ($skala as $v) {
                $d = abs(log($v) - log($ideal));
                if ($d < $jarak) { $jarak = $d; $dekat = $v; }
            }
            if (abs($dekat - $a) < 1e-3) continue;              // isian sudah setara nilai saran
            $kand[] = ['i' => $i, 'j' => $j, 'ki' => $ki, 'kj' => $kj,
                       'isian' => $a, 'saran' => $dekat, 'selisih' => $selisih];
        }
    }
    usort($kand, fn($x, $y) => $y['selisih'] <=> $x['selisih']);
    return array_slice($kand, 0, $maks);
}

// Mengambil parameter sebagai bilangan bulat; selain bilangan bulat dianggap $bawaan.
function paramInt(array $sumber, $kunci, $bawaan = 0) {
    $nilai = $sumber[$kunci] ?? null;
    if (!is_string($nilai) && !is_int($nilai)) {
        return $bawaan;
    }
    $hasil = filter_var($nilai, FILTER_VALIDATE_INT);
    return $hasil === false ? $bawaan : (int)$hasil;
}

// -----------------------------------------
// DATABASE HELPERS
// -----------------------------------------

function fetchAll($sql, $params = [], $types = '') {
    $conn = db();
    if (empty($params)) {
        $res = $conn->query($sql);
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    }
    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function fetchOne($sql, $params = [], $types = '') {
    $rows = fetchAll($sql, $params, $types);
    return $rows[0] ?? null;
}

function executeQuery($sql, $params = [], $types = '') {
    $conn = db();
    if (empty($params)) {
        return $conn->query($sql);
    }
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;
    $stmt->bind_param($types, ...$params);
    return $stmt->execute();
}

// -----------------------------------------
// KRITERIA HELPERS
// -----------------------------------------

function getKriteria($aktifSaja = true) {
    $where = $aktifSaja ? 'WHERE aktif = 1' : '';
    return fetchAll("SELECT * FROM kriteria $where ORDER BY kode ASC");
}

// -----------------------------------------
// KENDARAAN HELPERS
// -----------------------------------------

/** Filter alternatif dari baris preferensi pengguna (null/kosong = tanpa batas). */
function filterDariPref($pref): array {
    return [
        'tipe'         => $pref['filter_tipe']        ?? null,
        'bodi'         => $pref['filter_bodi']        ?? null,
        'kursi_min'    => $pref['filter_kursi_min']   ?? null,
        'anggaran_max' => $pref['filter_anggaran_max'] ?? null,
    ];
}

/** Jumlah mobil yang benar-benar lolos filter (hasil query aktual, bukan angka tetap). */
function jumlahAlternatif(array $filter, $limit = 50): int {
    return count(getKendaraanFiltered($filter, $limit));
}

/** Pesan untuk jumlah alternatif: null bila cukup (>= 2). */
function pesanJumlahAlternatif(int $n): ?string {
    if ($n === 0) return 'Tidak ada mobil yang sesuai. Silakan ubah pilihan Anda.';
    if ($n === 1) return 'Hanya ada 1 mobil yang sesuai. Tambahkan pilihan lain agar mobil dapat dibandingkan.';
    return null;
}

/**
 * Halaman penjelasan bila alternatif < 2 (menggantikan pengalihan berulang ke Preferensi).
 * Tidak ada perhitungan atau penyimpanan; pengguna bisa langsung mengubah preferensi.
 */
function tampilkanAlternatifKurang(int $n, string $halaman): void {
    global $pageTitle;
    $GLOBALS['currentPath'] = $_SERVER['PHP_SELF'];   // navbar membacanya sebagai variabel global
    include __DIR__ . '/header.php';
    include __DIR__ . '/navbar.php';
    ?>
<div class="card fade-up mb-4" style="border-left:4px solid #c2410c">
  <div class="card-header"><h3>Mobil listrik belum cukup untuk dibandingkan</h3><span class="badge badge-red"><?= (int)$n ?> mobil</span></div>
  <div class="card-body" style="font-size:.92rem;line-height:1.7">
    <p><?= clean(pesanJumlahAlternatif($n)) ?></p>
    <p class="text-muted" style="font-size:.85rem">Pilihan mobil belum cukup untuk dibandingkan. <?= clean($halaman) ?> butuh minimal 2 mobil. Bobot AHP Anda tidak berubah.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
      <a class="btn btn-primary btn-lg" href="<?= APP_URL ?>/pages/preferensi.php">Ubah Preferensi</a>
      <a class="btn btn-outline" href="<?= APP_URL ?>/pages/dashboard.php">Kembali ke Dashboard</a>
    </div>
  </div>
</div>
<?php
    include __DIR__ . '/footer.php';
    exit;
}

function getKendaraanFiltered($filter = [], $limit = 50) {
    $conn  = db();
    $where = ["k.status = 'aktif'",
              "k.harga_rp_juta IS NOT NULL",
              "k.range_km IS NOT NULL",
              "k.battery_capacity_kwh IS NOT NULL",
              "k.waktu_isi_menit IS NOT NULL",
              "k.daya_kw IS NOT NULL",
              "k.seats IS NOT NULL"];
    $params = [];
    $types  = '';

    // Pilihan kebutuhan pengguna: 'pribadi' (Pribadi) atau 'kantor' (Kantor/Niaga)
    if (!empty($filter['tipe'])) {
        $where[]  = "k.tipe_penggunaan = ?";
        $params[] = $filter['tipe'];
        $types   .= 's';
    }

    // Filter jenis bodi (SUV, Sedan, Hatchback, MPV, dll)
    if (!empty($filter['bodi'])) {
        $where[]  = "k.tipe_bodi = ?";
        $params[] = $filter['bodi'];
        $types   .= 's';
    }
    // Filter jumlah kursi minimum
    if (!empty($filter['kursi_min'])) {
        $where[]  = "k.seats >= ?";
        $params[] = (int)$filter['kursi_min'];
        $types   .= 'i';
    }
    // Filter anggaran maksimum (Rp juta)
    if (!empty($filter['anggaran_max'])) {
        $where[]  = "k.harga_rp_juta <= ?";
        $params[] = (float)$filter['anggaran_max'];
        $types   .= 'd';
    }

    $whereStr = implode(' AND ', $where);
    $sql = "SELECT * FROM kendaraan_ev k WHERE $whereStr ORDER BY k.harga_rp_juta ASC LIMIT ?";
    $params[] = (int)$limit;
    $types   .= 'i';

    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function getFilterOptions() {
    $bodi = array_column(fetchAll("SELECT DISTINCT tipe_bodi FROM kendaraan_ev WHERE status='aktif' AND tipe_bodi IS NOT NULL ORDER BY tipe_bodi"), 'tipe_bodi');
    return [
        'bodi' => $bodi,
        'tipe' => [
            ['value' => 'pribadi', 'label' => 'Pribadi'],
            ['value' => 'kantor',  'label' => 'Kantor/Niaga'],
        ],
    ];
}

// -----------------------------------------
// MATRIKS AHP HELPERS
// -----------------------------------------

function getMatriksAHP($userId) {
    return fetchAll(
        "SELECT * FROM matriks_ahp WHERE user_id = ?",
        [$userId], 'i'
    );
}

function saveMatriksAHP($userId, $ki, $kj, $nilai) {
    $conn = db();
    $stmt = $conn->prepare("
        INSERT INTO matriks_ahp (user_id, kriteria_i, kriteria_j, nilai)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)
    ");
    $stmt->bind_param('issd', $userId, $ki, $kj, $nilai);
    return $stmt->execute();
}

function getBobotAHP($userId) {
    return fetchAll(
        "SELECT ba.*, k.kode, k.nama, k.tipe, k.satuan
         FROM bobot_ahp ba
         JOIN kriteria k ON k.id = ba.kriteria_id
         WHERE ba.user_id = ?
         ORDER BY k.kode",
        [$userId], 'i'
    );
}

/**
 * Status penilaian AHP pengguna. Bobot dengan CR > 0,1 boleh tersimpan sebagai
 * data penilaian, tetapi TIDAK boleh dipakai untuk TOPSIS pribadi.
 * Konsisten hanya bila penanda tersimpan = 1 dan CR <= 0,1 pada semua baris.
 */
function statusBobotPengguna($userId): array {
    $b = getBobotAHP($userId);
    if (empty($b)) return ['ada' => false, 'konsisten' => false, 'cr' => null, 'bobot' => []];
    $konsisten = true;
    foreach ($b as $r) {
        if ((int)$r['konsisten'] !== 1 || (float)$r['cr'] > 0.1) { $konsisten = false; break; }
    }
    return ['ada' => true, 'konsisten' => $konsisten, 'cr' => (float)$b[0]['cr'], 'bobot' => $b];
}

/**
 * Penjaga halaman TOPSIS pribadi: tanpa bobot atau bobot tidak konsisten,
 * pengguna dikembalikan ke halaman Penilaian AHP. Mengembalikan bobot bila lolos.
 */
function wajibBobotKonsisten($userId, string $halaman = 'halaman ini'): array {
    $st = statusBobotPengguna($userId);
    if (!$st['ada'] || !$st['konsisten']) {
        tampilkanGerbangAHP($st, $halaman);   // menampilkan penjelasan + tombol, lalu berhenti
    }
    return $st['bobot'];
}

/**
 * Status tahapan alur pengguna (preferensi -> AHP -> konsisten -> TOPSIS -> hasil -> riwayat)
 * beserta satu "langkah berikutnya". Hanya membaca data; tidak mengubah apa pun.
 */
function statusAlur($userId, string $halaman = ''): array {
    $userId = (int)$userId;
    $pref   = getPreferensiUser($userId);
    $st     = statusBobotPengguna($userId);
    $n      = (int)(fetchOne("SELECT COUNT(*) c FROM history_perhitungan WHERE user_id = ?", [$userId], 'i')['c'] ?? 0);
    $terbaru = false;
    if ($n > 0 && $st['ada'] && $st['konsisten']) {
        $t  = fetchOne("SELECT bobot_json, filter_json FROM history_perhitungan WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$userId], 'i');
        $bj = json_decode((string)($t['bobot_json'] ?? ''), true) ?: [];
        $cocok = count($bj) > 0;
        foreach ($st['bobot'] as $b) {
            if (!isset($bj[$b['kode']]) || abs((float)$bj[$b['kode']] - (float)$b['bobot']) > 1e-6) { $cocok = false; break; }
        }
        $filterNow = ['tipe' => $pref['filter_tipe'] ?? null, 'bodi' => $pref['filter_bodi'] ?? null,
                      'kursi_min' => $pref['filter_kursi_min'] ?? null, 'anggaran_max' => $pref['filter_anggaran_max'] ?? null];
        $terbaru = $cocok && (json_decode((string)($t['filter_json'] ?? ''), true) == $filterNow);
    }
    $nAlt = $pref ? jumlahAlternatif(filterDariPref($pref), $pref['jumlah_alt'] ?? 50) : null;
    $crTeks = $st['cr'] !== null ? number_format((float)$st['cr'], 4, '.', '') : '';

    $langkah = [
        ['judul' => 'Preferensi', 'status' => $pref ? (($nAlt !== null && $nAlt < 2) ? 'perlu' : 'selesai') : 'belum',
         'teks' => $pref ? ('Tersimpan, ' . $nAlt . ' mobil sesuai' . (($nAlt !== null && $nAlt < 2) ? ' (minimal 2). Ubah preferensi' : ''))
                        : 'Belum disimpan (tanpa ini, semua mobil dipakai)'],
        ['judul' => 'AHP dihitung', 'status' => $st['ada'] ? 'selesai' : 'belum',
         'teks' => $st['ada'] ? 'Sudah dihitung' : 'Belum dihitung. Isi Penilaian AHP dulu'],
        ['judul' => 'AHP konsisten', 'status' => !$st['ada'] ? 'belum' : ($st['konsisten'] ? 'selesai' : 'perlu'),
         'teks' => !$st['ada'] ? 'Menunggu AHP dihitung' : ($st['konsisten'] ? "Konsisten (CR = $crTeks)" : "Belum konsisten (CR = $crTeks, batas 0,1). Perbaiki dulu")],
        ['judul' => 'TOPSIS', 'status' => $terbaru ? 'selesai' : (($n > 0 && $st['konsisten']) ? 'perlu' : 'belum'),
         'teks' => $terbaru ? 'Sudah dijalankan' : (($n > 0 && $st['konsisten']) ? 'Perlu dihitung ulang (bobot atau preferensi berubah)'
                  : ($st['ada'] && $st['konsisten'] ? 'Belum dijalankan. Tekan Mulai Perhitungan TOPSIS' : 'Belum bisa. AHP harus konsisten dulu'))],
        ['judul' => 'Hasil rekomendasi', 'status' => $terbaru ? 'selesai' : 'belum',
         'teks' => $terbaru ? 'Tersedia' : 'Tersedia setelah TOPSIS selesai'],
        ['judul' => 'Riwayat', 'status' => $n > 0 ? 'selesai' : 'belum',
         'teks' => $n > 0 ? "$n perhitungan tersimpan" : 'Belum ada. Tercatat otomatis setelah TOPSIS selesai'],
    ];

    if ($pref && $nAlt !== null && $nAlt < 2) $next = ['Ubah Preferensi', '/pages/preferensi.php', (string)pesanJumlahAlternatif($nAlt)];
    elseif (!$pref && !$st['ada'])              $next = ['Simpan Preferensi dan Lanjut ke AHP', '/pages/preferensi.php', 'Mulai dari memilih jenis mobil yang ingin dibandingkan.'];
    elseif (!$st['ada'])                    $next = ['Isi Penilaian AHP', '/pages/ahp.php', 'Bandingkan tingkat kepentingan kriteria, lalu hitung bobotnya.'];
    elseif (!$st['konsisten'])              $next = ['Perbaiki Penilaian AHP', '/pages/ahp.php', 'Penilaian belum konsisten, jadi belum bisa lanjut ke TOPSIS.'];
    elseif (!$terbaru)                      $next = ['Lanjut ke TOPSIS', '/pages/topsis.php', 'Penilaian AHP sudah konsisten. Saatnya menghitung peringkat mobil.'];
    elseif ($halaman === 'hasil')           $next = ['Lihat Riwayat Perhitungan', '/pages/history.php', 'Hasil ini sudah tercatat di Riwayat.'];
    elseif ($halaman === 'history')         $next = ['Hitung dengan Bobot Baru', '/pages/ahp.php', 'Ubah penilaian AHP bila ingin membandingkan hasil lain.'];
    else                                    $next = ['Lihat Hasil Rekomendasi', '/pages/hasil.php', 'TOPSIS sudah selesai; lihat peringkat mobil untuk Anda.'];

    return ['pref' => (bool)$pref, 'ahp_ada' => $st['ada'], 'konsisten' => $st['konsisten'], 'cr' => $st['cr'],
            'riwayat_n' => $n, 'topsis_terbaru' => $terbaru, 'langkah' => $langkah,
            'next' => ['label' => $next[0], 'url' => $next[1], 'alasan' => $next[2]]];
}

/**
 * Halaman penjelasan (bukan pengalihan diam-diam) saat AHP belum diisi / belum konsisten.
 * Selalu berhenti setelah menampilkan halaman; tidak ada perhitungan atau penyimpanan.
 */
function tampilkanGerbangAHP(array $st, string $halaman): void {
    global $pageTitle;
    $GLOBALS['currentPath'] = $_SERVER['PHP_SELF'];   // navbar membacanya sebagai variabel global
    $pakar  = bobotPakar();
    include __DIR__ . '/header.php';
    include __DIR__ . '/navbar.php';
    $belumAda = !$st['ada'];
    ?>
<div class="card fade-up mb-4" style="border-left:4px solid #c2410c">
  <div class="card-header"><h3><?= $belumAda ? 'Selesaikan Penilaian AHP terlebih dahulu' : 'Penilaian AHP Anda belum konsisten' ?></h3>
    <?php if (!$belumAda): ?><span class="badge badge-red">CR = <?= formatAngka((float)$st['cr'], 4) ?> (batas 0,1)</span><?php endif; ?></div>
  <div class="card-body" style="font-size:.92rem;line-height:1.7">
    <p><strong><?= clean($halaman) ?></strong> memakai bobot kriteria dari Penilaian AHP Anda, sehingga AHP harus dihitung dan konsisten lebih dulu.
       Urutan yang benar: <strong>Set Preferensi → Penilaian AHP → Perhitungan TOPSIS → Hasil Rekomendasi → Riwayat</strong>.</p>
    <?php if ($belumAda): ?>
      <p>Anda belum menghitung AHP. Klik tombol di bawah untuk mengisi perbandingan kriteria, lalu tekan <strong>Hitung Bobot AHP</strong>.</p>
    <?php else: ?>
      <p>Konsisten berarti penilaian Anda tidak saling bertentangan. Klik tombol di bawah; halaman AHP akan menandai kotak yang perlu ditinjau,
         lalu tekan <strong>Hitung Ulang AHP</strong> sampai CR ≤ 0,1. Tidak ada riwayat yang dicatat sebelum itu.</p>
    <?php endif; ?>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
      <a class="btn btn-primary btn-lg" href="<?= APP_URL ?>/pages/ahp.php"><?= $belumAda ? 'Isi Penilaian AHP' : 'Perbaiki Penilaian AHP' ?></a>
      <?php if ($pakar): ?><a class="btn btn-outline" href="<?= APP_URL ?>/pages/hasil.php?sumber=pakar">Lihat Rekomendasi Pakar</a><?php endif; ?>
      <a class="btn btn-outline" href="<?= APP_URL ?>/pages/dashboard.php">Kembali ke Dashboard</a>
    </div>
  </div>
</div>
<?php
    $halamanStatus = 'gerbang'; $statusTombol = false;
    include __DIR__ . '/status_alur.php';
    include __DIR__ . '/footer.php';
    exit;
}

function saveBobotAHP($userId, $kriteriaId, $bobot, $lambdaMax, $ci, $cr, $konsisten) {
    $conn = db();
    $stmt = $conn->prepare("
        INSERT INTO bobot_ahp (user_id, kriteria_id, bobot, lambda_max, ci, cr, konsisten)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            bobot = VALUES(bobot),
            lambda_max = VALUES(lambda_max),
            ci = VALUES(ci), cr = VALUES(cr),
            konsisten = VALUES(konsisten)
    ");
    $stmt->bind_param('iiddddi',
        $userId, $kriteriaId, $bobot,
        $lambdaMax, $ci, $cr, $konsisten
    );
    return $stmt->execute();
}

// -----------------------------------------
// PREFERENSI USER
// -----------------------------------------

function getPreferensiUser($userId) {
    return fetchOne(
        "SELECT * FROM preferensi_user WHERE user_id = ?",
        [$userId], 'i'
    );
}

function savePreferensiUser($userId, $data) {
    $conn = db();
    $tipe = in_array($data['tipe'] ?? null, ['pribadi','kantor'], true) ? $data['tipe'] : null;
    $jml  = isset($data['jumlah_alt']) ? (int)$data['jumlah_alt'] : 50;
    $bodi  = !empty($data['bodi']) ? substr((string)$data['bodi'], 0, 20) : null;
    $kursi = !empty($data['kursi_min']) ? (int)$data['kursi_min'] : null;
    $ang   = !empty($data['anggaran_max']) ? (float)$data['anggaran_max'] : null;

    $stmt = $conn->prepare("
        INSERT INTO preferensi_user (user_id, filter_tipe, filter_bodi, filter_kursi_min, filter_anggaran_max, jumlah_alt)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            filter_tipe = VALUES(filter_tipe),
            filter_bodi = VALUES(filter_bodi),
            filter_kursi_min = VALUES(filter_kursi_min),
            filter_anggaran_max = VALUES(filter_anggaran_max),
            jumlah_alt  = VALUES(jumlah_alt)
    ");
    $stmt->bind_param('issidi', $userId, $tipe, $bodi, $kursi, $ang, $jml);
    return $stmt->execute();
}

// -----------------------------------------
// HISTORY PERHITUNGAN
// -----------------------------------------

// Riwayat tidak disimpan ulang bila hasilnya sama persis dengan riwayat terakhir
// (misalnya halaman TOPSIS dimuat ulang tanpa perubahan bobot atau filter).
function saveHistory($userId, $data) {
    $terakhir = fetchOne(
        "SELECT filter_json, bobot_json, ranking_json, jumlah_alt
         FROM history_perhitungan WHERE user_id = ? ORDER BY id DESC LIMIT 1",
        [$userId], 'i'
    );
    if ($terakhir
        && $terakhir['filter_json']  === $data['filter_json']
        && $terakhir['bobot_json']   === $data['bobot_json']
        && $terakhir['ranking_json'] === $data['ranking_json']
        && (int)$terakhir['jumlah_alt'] === (int)($data['jumlah_alt'] ?? 0)) {
        return false;
    }
    $conn = db();
    $stmt = $conn->prepare("
        INSERT INTO history_perhitungan
            (user_id, nama_sesi, filter_json, bobot_json, ahp_json,
             topsis_json, ranking_json, cr_value, konsisten, jumlah_alt)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $cr       = isset($data['cr']) ? (float)$data['cr'] : 0;
    $konsiten = isset($data['konsisten']) ? (int)$data['konsisten'] : 0;
    $jml      = isset($data['jumlah_alt']) ? (int)$data['jumlah_alt'] : 0;
    $stmt->bind_param(
        'issssssdii',
        $userId,
        $data['nama_sesi'],
        $data['filter_json'],
        $data['bobot_json'],
        $data['ahp_json'],
        $data['topsis_json'],
        $data['ranking_json'],
        $cr, $konsiten, $jml
    );
    return $stmt->execute();
}

/**
 * Nilai CR untuk tampilan riwayat. Riwayat yang dicatat sebelum perbaikan tipe data menyimpan
 * cr_value = 0; nilai aslinya masih ada di ahp_json, sehingga ditampilkan dari sana (data tidak diubah).
 */
function crRiwayat(array $h): float {
    $cr = (float)($h['cr_value'] ?? 0);
    if ($cr > 0) return $cr;
    $a = json_decode((string)($h['ahp_json'] ?? ''), true);
    if (is_array($a) && isset($a[0]['cr']) && (float)$a[0]['cr'] > 0) return (float)$a[0]['cr'];
    return $cr;
}

function getHistoryUser($userId, $limit = 10) {
    $rows = fetchAll(
        "SELECT * FROM history_perhitungan WHERE user_id = ? ORDER BY created_at DESC LIMIT ?",
        [$userId, $limit], 'ii'
    );
    foreach ($rows as &$r) $r['cr_value'] = crRiwayat($r);
    return $rows;
}

function getHistoryDetail($histId, $userId) {
    $r = fetchOne(
        "SELECT * FROM history_perhitungan WHERE id = ? AND user_id = ?",
        [$histId, $userId], 'ii'
    );
    if ($r) $r['cr_value'] = crRiwayat($r);
    return $r;
}

// -----------------------------------------
// EKSPOR CSV (F-08)
// -----------------------------------------

function exportRankingCsv($filename, array $ranking, array $bobot, array $meta = []) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
    fputcsv($out, ['Hasil Perangkingan AHP-TOPSIS']);
    foreach ($meta as $k => $v) fputcsv($out, [$k, $v]);
    fputcsv($out, []);
    fputcsv($out, ['Bobot Kriteria (AHP)']);
    foreach ($bobot as $kode => $w) fputcsv($out, [$kode, round((float)$w, 6)]);
    fputcsv($out, []);
    $kodeKrit = !empty($ranking[0]['data_krit']) ? array_keys($ranking[0]['data_krit']) : [];
    fputcsv($out, array_merge(['Peringkat', 'Alternatif', 'Nilai Preferensi (Vi)', 'D+', 'D-'], $kodeKrit));
    foreach ($ranking as $r) {
        $row = [$r['rank'], $r['nama'], $r['CC'], $r['D_plus'] ?? '', $r['D_minus'] ?? ''];
        foreach ($kodeKrit as $k) $row[] = $r['data_krit'][$k] ?? '';
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// -----------------------------------------
// FLASH MESSAGE
// -----------------------------------------

function setFlash($type, $msg) {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function getFlash() {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function showFlash() {
    $f = getFlash();
    if (!$f) return;
    $icon = $f['type'] === 'success' ? '' : ($f['type'] === 'warning' ? '' : '');
    $role = in_array($f['type'], ['danger','warning'], true) ? 'alert' : 'status';
    echo "<div class=\"alert alert-{$f['type']}\" role=\"$role\">$icon " . clean($f['msg']) . "</div>";
}

// -----------------------------------------
// FORMAT HELPERS
// -----------------------------------------

function formatAngka($val, $desimal = 2) {
    return number_format((float)$val, $desimal, '.', ',');
}

// Format angka gaya Indonesia (koma desimal, titik ribuan), nol di belakang koma dibuang
function angkaId($v, $maksDesimal = 2) {
    $s = number_format((float)$v, $maksDesimal, ',', '.');
    return strpos($s, ',') !== false ? rtrim(rtrim($s, '0'), ',') : $s;
}

// Format harga (nilai dalam Rp juta) menjadi teks rupiah yang mudah dibaca
function formatRupiahJuta($juta) {
    $juta = (float)$juta;
    if ($juta >= 1000) {
        return 'Rp ' . number_format($juta / 1000, 2, ',', '.') . ' miliar';
    }
    return 'Rp ' . number_format($juta, 2, ',', '.') . ' juta';
}

function formatPersen($val, $desimal = 2) {
    return number_format((float)$val * 100, $desimal) . '%';
}

function tglIndonesia($datetime) {
    $bulan = ['', 'Januari','Februari','Maret','April','Mei','Juni',
              'Juli','Agustus','September','Oktober','November','Desember'];
    $ts = strtotime($datetime);
    return date('d', $ts) . ' ' . $bulan[(int)date('m', $ts)] . ' ' . date('Y', $ts);
}

/** Tanggal + jam, selalu dalam WIB (zona waktu aplikasi), mis. "17 Desember 2026, 14.33 WIB". */
function waktuIndonesia($datetime): string {
    if ($datetime === null || $datetime === '' || strpos((string)$datetime, '0000-00-00') === 0) return '-';
    $ts = strtotime((string)$datetime);
    if ($ts === false) return '-';
    return tglIndonesia($datetime) . ', ' . date('H.i', $ts) . ' WIB';
}

/** Nama sesi riwayat; nama lama bergaya "Perhitungan dd/mm/yyyy HH:ii" ditampilkan ulang dari waktu tersimpan (data tidak diubah). */
function namaSesiTampil(array $h): string {
    $n = (string)($h['nama_sesi'] ?? '');
    if ($n === '') return 'Sesi #' . (int)($h['id'] ?? 0);
    if (preg_match('#^Perhitungan \d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $n) && !empty($h['created_at'])) {
        return 'Perhitungan ' . date('d/m/Y H:i', strtotime($h['created_at']));
    }
    return $n;
}

/** Ikon info kecil dengan penjelasan singkat istilah teknis (hover/fokus/sentuh; lihat assets/js/script.js). */
function tip(string $kunci): string {
    static $t = [
        'CR' => ['CR (Consistency Ratio)', 'Menunjukkan tingkat konsistensi jawaban perbandingan AHP. CR ≤ 0,1 berarti penilaian memenuhi batas konsistensi.'],
        'CC' => ['CC (Closeness Coefficient)', 'Kedekatan relatif mobil terhadap solusi ideal. Semakin mendekati 1, semakin tinggi prioritas rekomendasinya.'],
        'D+' => ['D⁺ (Jarak Solusi Ideal Positif)', 'Jarak mobil dari solusi ideal terbaik. Semakin kecil nilainya, semakin baik.'],
        'D-' => ['D⁻ (Jarak Solusi Ideal Negatif)', 'Jarak mobil dari solusi ideal terburuk. Semakin besar nilainya, semakin baik.'],
    ];
    if (!isset($t[$kunci])) return '';
    [$judul, $isi] = $t[$kunci];
    return '<button type="button" class="tip-btn" data-tip="' . htmlspecialchars($judul . ': ' . $isi, ENT_QUOTES, 'UTF-8')
         . '" aria-label="Penjelasan ' . htmlspecialchars($judul, ENT_QUOTES, 'UTF-8') . '">i</button>';
}

function badgeTipe($tipe) {
    if ($tipe === 'benefit') {
        return '<span class="badge badge-green">↑ Benefit</span>';
    }
    return '<span class="badge badge-red">↓ Cost</span>';
}

function badgeKonsisten($cr) {
    if ($cr <= 0.1) {
        return '<span class="badge badge-green">Konsisten (CR=' . formatAngka($cr,4) . ')</span>';
    }
    return '<span class="badge badge-red">Tidak Konsisten (CR=' . formatAngka($cr,4) . ')</span>';
}

// -----------------------------------------
// STATISTIK DASHBOARD
// -----------------------------------------

function getStatistikDB() {
    return [
        'total_ev'      => fetchOne("SELECT COUNT(*) c FROM kendaraan_ev WHERE status='aktif'")['c'] ?? 0,
        'total_brand'   => fetchOne("SELECT COUNT(DISTINCT brand) c FROM kendaraan_ev WHERE status='aktif'")['c'] ?? 0,
        'total_user'    => fetchOne("SELECT COUNT(*) c FROM users WHERE role='user'")['c'] ?? 0,
        'total_history' => fetchOne("SELECT COUNT(*) c FROM history_perhitungan")['c'] ?? 0,
        'max_range'     => fetchOne("SELECT MAX(range_km) c FROM kendaraan_ev WHERE status='aktif'")['c'] ?? 0,
        'avg_range'     => fetchOne("SELECT ROUND(AVG(range_km)) c FROM kendaraan_ev WHERE status='aktif'")['c'] ?? 0,
        'total_pribadi' => fetchOne("SELECT COUNT(*) c FROM kendaraan_ev WHERE status='aktif' AND tipe_penggunaan='pribadi'")['c'] ?? 0,
        'total_kantor'  => fetchOne("SELECT COUNT(*) c FROM kendaraan_ev WHERE status='aktif' AND tipe_penggunaan='kantor'")['c'] ?? 0,
    ];
}

// ============================================================
// BOBOT PAKAR (agregasi kelompok menurut Teknomo, 2006):
// 1) hitung bobot (priority vector) tiap responden dari matriksnya sendiri,
// 2) rata-rata geometrik bobot antar responden:  g_c = (w_c(1) x ... x w_c(K))^(1/K),
// 3) normalisasi  w_c = g_c / jumlah g.
// Hanya responden dengan CR <= 0,1 yang ikut. Mengembalikan null bila belum ada.
// ============================================================
function bobotPakar() {
    // Satu sumber perhitungan: includes/pakar.php (sama dengan halaman Validasi dan Hasil Pakar)
    require_once __DIR__ . '/pakar.php';
    $p = pakarHitung(false);
    if (!$p['K']) return null;
    $kode = $p['kode']; $n = count($kode); $bobot = $p['bobot'];
    $crMaks = 0.0;
    foreach ($p['responden'] as $r) if ($r['konsisten']) $crMaks = max($crMaks, $r['CR']);
    // Matriks perkiraan w_i/w_j (dibatasi 1/9..9) hanya untuk mengisi awal formulir AHP pengguna
    $mat = [];
    for ($i = 0; $i < $n; $i++) for ($j = 0; $j < $n; $j++)
        $mat[$i][$j] = ($i === $j) ? 1.0 : round(max(1 / 9, min(9, $bobot[$i] / $bobot[$j])), 3);
    return ['K' => $p['K'], 'kode' => $kode, 'geo' => $p['geo'], 'bobot' => $bobot, 'cr_maks' => $crMaks, 'matriks' => $mat,
            'hasil' => ['bobot' => $bobot, 'CR' => $crMaks, 'CI' => null, 'lambda_max' => null]];
}

?>
