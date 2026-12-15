<?php
// ============================================================
// FILE: config/impor_galeri.php
// FUNGSI: Mengisi foto galeri (eksterior, interior, dan foto per warna) ke kolom
//         kendaraan_ev.galeri_json dari berkas JSON yang Anda kumpulkan sendiri.
// CARA PAKAI (hanya lewat terminal, tidak bisa dibuka dari browser):
//   1. Uji dulu (TIDAK mengubah apa pun, hanya menampilkan laporan):
//        C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\impor_galeri.php C:\data\galeri_oto.json
//   2. Bila laporan sudah benar, tulis ke database (meminta Anda mengetik YA):
//        C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\impor_galeri.php C:\data\galeri_oto.json --tulis
//   Opsi: --timpa  mengganti galeri yang sudah terisi (bawaan: mobil yang sudah punya galeri dilewati).
//
// Yang diubah hanya kolom galeri_json. Rumus AHP/TOPSIS, data 43 alternatif, kriteria, dan
// struktur tabel tidak disentuh. Alamat foto tidak dikarang: hanya yang ada di berkas Anda dan
// lolos pemeriksaan (https, host imgcdn.oto.com, berkas gambar) yang disimpan.
// Sebelum menulis, isi lama galeri_json disimpan ke berkas cadangan di folder yang sama dengan
// berkas JSON Anda.
// Format berkas JSON: lihat docs/PANDUAN_GALERI_FOTO.md
// ============================================================
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/functions.php';

const GALERI_HOST_FOTO   = ['imgcdn.oto.com'];
const GALERI_HOST_SUMBER = ['oto.com', 'www.oto.com'];
const GALERI_MAKS_FOTO   = 40;
const GALERI_MAKS_WARNA  = 20;
const GALERI_MAKS_BYTE   = 5 * 1024 * 1024;

// ---------- Fungsi bantu ----------

// Menormalkan alamat halaman sumber agar /warna, /gambar, awalan /en, dan garis miring akhir
// tidak membedakan mobil yang sama. Hasil: "/mobil-baru/merek/model" atau null.
function galeriKunciSumber($url) {
    $p = parse_url(trim((string)$url));
    if (!$p || empty($p['host']) || !in_array(strtolower($p['host']), GALERI_HOST_SUMBER, true)) {
        return null;
    }
    $path = strtolower(rtrim($p['path'] ?? '', '/'));
    $path = preg_replace('#^/en(?=/)#', '', $path);
    $path = preg_replace('#/(warna|gambar|foto)$#', '', $path);
    return preg_match('#^/mobil-baru/[a-z0-9._-]+/[a-z0-9._-]+$#', $path) ? $path : null;
}

// Memeriksa satu alamat foto. Mengembalikan alamat bersih atau null bila ditolak.
function galeriFotoValid($url) {
    if (!is_string($url)) return null;
    $url = trim($url);
    if ($url === '' || strlen($url) > 400 || preg_match('/[\s"\'<>\\\\]/', $url)) return null;
    $p = parse_url($url);
    if (!$p || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass']) || isset($p['port'])) return null;
    if (!in_array(strtolower($p['host'] ?? ''), GALERI_HOST_FOTO, true)) return null;
    $path = strtolower($p['path'] ?? '');
    if (!preg_match('#\.(jpg|jpeg|png|webp)$#', $path) || strpos($path, '1x1') !== false) return null;
    return $url;
}

// Kunci nama warna: huruf kecil dan hanya huruf/angka, supaya "Brahimny White" = "brahimny  white".
function galeriKunciWarna($nama) {
    return preg_replace('/[^a-z0-9]/', '', strtolower((string)$nama));
}

function galeriTanya($tanya) {
    echo $tanya;
    return trim((string)fgets(STDIN));
}

// ---------- Baca argumen dan berkas ----------

$argumen = array_slice($argv, 1);
$tulis   = in_array('--tulis', $argumen, true);
$timpa   = in_array('--timpa', $argumen, true);
$berkas  = '';
foreach ($argumen as $a) {
    if ($a !== '' && $a[0] !== '-') { $berkas = $a; break; }
}
if ($berkas === '') {
    fwrite(STDERR, "Cara pakai: php impor_galeri.php BERKAS.json [--tulis] [--timpa]\n");
    exit(1);
}
if (!is_file($berkas) || !is_readable($berkas)) {
    fwrite(STDERR, "Berkas tidak ditemukan atau tidak bisa dibaca: $berkas\n");
    exit(1);
}
if (filesize($berkas) > GALERI_MAKS_BYTE) {
    fwrite(STDERR, "Berkas terlalu besar (maksimal 5 MB).\n");
    exit(1);
}
$isi = file_get_contents($berkas);
$isi = preg_replace('/^\xEF\xBB\xBF/', '', (string)$isi); // buang BOM bila ada
$data = json_decode($isi, true);
if (!is_array($data)) {
    fwrite(STDERR, "Isi berkas bukan JSON yang sah: " . json_last_error_msg() . "\n");
    exit(1);
}
if (isset($data['entri']) && is_array($data['entri'])) {
    $data = $data['entri'];
}
if (isset($data['source_url'])) { // satu objek saja
    $data = [$data];
}

// ---------- Gabungkan entri per mobil ----------

$gabung = [];      // kunci sumber => ['eksterior'=>[], 'interior'=>[], 'warna'=>[kunci=>['nama'=>,'url'=>]]]
$ditolak = 0;      // jumlah alamat foto yang ditolak pemeriksaan
$tanpaSumber = 0;
foreach ($data as $entri) {
    if (!is_array($entri)) continue;
    $kunci = galeriKunciSumber($entri['source_url'] ?? '');
    if ($kunci === null) { $tanpaSumber++; continue; }
    $g =& $gabung[$kunci];
    $g = $g ?? ['eksterior' => [], 'interior' => [], 'warna' => []];
    foreach (['eksterior', 'interior'] as $jenis) {
        foreach ((array)($entri[$jenis] ?? []) as $u) {
            $ok = galeriFotoValid($u);
            if ($ok === null) { $ditolak++; continue; }
            if (!in_array($ok, $g[$jenis], true)) $g[$jenis][] = $ok;
        }
    }
    foreach ((array)($entri['warna'] ?? []) as $w) {
        $nama = is_array($w) ? trim((string)($w['nama'] ?? '')) : '';
        $ok   = is_array($w) ? galeriFotoValid($w['url'] ?? null) : null;
        if ($nama === '' || $ok === null) { $ditolak++; continue; }
        $kw = galeriKunciWarna($nama);
        if ($kw !== '' && !isset($g['warna'][$kw])) $g['warna'][$kw] = ['nama' => $nama, 'url' => $ok];
    }
    unset($g);
}

// ---------- Cocokkan dengan database ----------

$mobil = fetchAll("SELECT id, brand, model, warna, galeri_json, source_url FROM kendaraan_ev WHERE status = 'aktif' ORDER BY brand, model");
$rencana = [];   // id => galeri_json baru
$lama    = [];   // id => galeri_json lama (untuk cadangan)
$dipakai = [];
$jmlOk = $jmlLewat = $jmlKosong = 0;

echo ($tulis ? "MODE TULIS" : "MODE UJI (tidak mengubah apa pun)") . ' - berkas: ' . $berkas . "\n\n";
foreach ($mobil as $m) {
    $nama = $m['brand'] . ' ' . $m['model'];
    $kunci = galeriKunciSumber($m['source_url'] ?? '');
    if ($kunci === null || !isset($gabung[$kunci])) { $jmlKosong++; continue; }
    $dipakai[$kunci] = true;
    $g = $gabung[$kunci];

    $adaLama = trim((string)($m['galeri_json'] ?? '')) !== '' && trim((string)$m['galeri_json']) !== 'null';
    if ($adaLama && !$timpa) {
        echo "[LEWAT]  $nama -> sudah punya galeri (pakai --timpa untuk menggantinya)\n";
        $jmlLewat++;
        continue;
    }

    // Warna: hanya nama yang ada di daftar warna mobil ini yang disimpan, memakai ejaan database
    // supaya tombol warna di halaman detail cocok.
    $warnaDb = array_filter(array_map('trim', explode(',', (string)($m['warna'] ?? ''))));
    $petaDb = [];
    foreach ($warnaDb as $w) $petaDb[galeriKunciWarna($w)] = $w;
    $warnaOk = [];
    $warnaTakCocok = [];
    foreach ($g['warna'] as $kw => $w) {
        if (isset($petaDb[$kw])) {
            if (count($warnaOk) < GALERI_MAKS_WARNA) $warnaOk[] = ['nama' => $petaDb[$kw], 'url' => $w['url']];
        } else {
            $warnaTakCocok[] = $w['nama'];
        }
    }
    $ek  = array_slice($g['eksterior'], 0, GALERI_MAKS_FOTO);
    $int = array_slice($g['interior'], 0, GALERI_MAKS_FOTO);
    if (!$ek && !$int && !$warnaOk) {
        echo "[LEWAT]  $nama -> tidak ada foto yang lolos pemeriksaan\n";
        $jmlLewat++;
        continue;
    }
    $baru = [];
    if ($ek)      $baru['eksterior'] = $ek;
    if ($int)     $baru['interior']  = $int;
    if ($warnaOk) $baru['warna']     = $warnaOk;

    $rencana[(int)$m['id']] = json_encode($baru, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $lama[(int)$m['id']]    = $m['galeri_json'];
    $jmlOk++;
    echo "[SIAP]   $nama -> eksterior " . count($ek) . ', interior ' . count($int)
       . ', foto warna ' . count($warnaOk) . ' dari ' . count($warnaDb) . " warna\n";
    if ($warnaTakCocok) {
        echo "           nama warna di berkas yang TIDAK ada di daftar warna database (tidak disimpan): "
           . implode('; ', $warnaTakCocok) . "\n";
    }
    $tanpaFoto = array_diff(array_values($petaDb), array_column($warnaOk, 'nama'));
    if ($warnaDb && $tanpaFoto) {
        echo "           warna tanpa foto: " . implode(', ', $tanpaFoto) . "\n";
    }
}

$tidakCocok = array_diff(array_keys($gabung), array_keys($dipakai));
echo "\nRingkasan: siap ditulis $jmlOk mobil, dilewati $jmlLewat, mobil tanpa entri di berkas $jmlKosong.\n";
if ($ditolak)     echo "Alamat foto yang ditolak pemeriksaan (bukan https imgcdn.oto.com, bukan gambar, atau placeholder): $ditolak\n";
if ($tanpaSumber) echo "Entri tanpa source_url oto.com yang sah: $tanpaSumber\n";
if ($tidakCocok)  echo "Alamat sumber di berkas yang tidak cocok dengan mobil mana pun: " . implode(', ', $tidakCocok) . "\n";

if (!$tulis) {
    echo "\nIni hanya uji. Tidak ada yang diubah. Tambahkan --tulis bila laporan sudah benar.\n";
    exit(0);
}
if (!$rencana) {
    echo "\nTidak ada yang perlu ditulis.\n";
    exit(0);
}

// ---------- Tulis ----------

if (strtoupper(galeriTanya("\nKetik YA untuk menulis galeri $jmlOk mobil ke database: ")) !== 'YA') {
    echo "Dibatalkan. Tidak ada yang diubah.\n";
    exit(0);
}
// Nama cadangan tidak pernah menimpa berkas yang sudah ada.
$dasar = dirname($berkas) . DIRECTORY_SEPARATOR . 'galeri_cadangan_' . date('Ymd_His');
$cadangan = $dasar . '.json';
for ($n = 2; file_exists($cadangan); $n++) {
    $cadangan = $dasar . '_' . $n . '.json';
}
if (file_put_contents($cadangan, json_encode($lama, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
    fwrite(STDERR, "Gagal menyimpan berkas cadangan. Tidak ada yang diubah.\n");
    exit(1);
}
$conn = db();
$conn->begin_transaction();
try {
    $stmt = $conn->prepare("UPDATE kendaraan_ev SET galeri_json = ? WHERE id = ? AND status = 'aktif'");
    foreach ($rencana as $id => $json) {
        $stmt->bind_param('si', $json, $id);
        if (!$stmt->execute()) throw new RuntimeException('Gagal memperbarui id ' . $id);
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Gagal, semua perubahan dibatalkan: " . $e->getMessage() . "\n");
    exit(1);
}
echo "Selesai. Galeri $jmlOk mobil ditulis. Isi lama disimpan di: $cadangan\n";
