<?php
// ============================================================
// FILE: pages/validasi.php  (khusus Admin)
// FUNGSI: Membandingkan nilai hasil perhitungan Excel (pembanding independen)
//         dengan nilai hasil website, butir per butir:
//         bobot AHP tiap responden, geometric mean bobot, normalisasi bobot
//         kelompok, dan seluruh tahapan TOPSIS pakar.
// Excel TIDAK dipakai sebagai masukan perhitungan; website menghitung sendiri
// dari jawaban mentah responden (includes/pakar.php).
// ============================================================
require_once __DIR__ . '/../includes/pakar.php';
requireAdmin();

$pageTitle = 'Validasi Perhitungan';
$p      = pakarHitung();
$butir  = pakarButir($p);

// --- Unduh templat Excel kosong (struktur sheet sama dengan Excel penelitian) ---
if (paramTeks($_GET, 'unduh') === 'templat_excel') {
    $berkasTemplat = __DIR__ . '/../docs/templat_validasi_excel.xlsx';
    if (!is_file($berkasTemplat)) { http_response_code(404); exit('Templat tidak ditemukan.'); }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="templat_validasi_excel.xlsx"');
    header('Content-Length: ' . filesize($berkasTemplat));
    readfile($berkasTemplat);
    exit;
}

// --- Unduh templat: hanya kode dan keterangan butir, TANPA nilai website ---
if (paramTeks($_GET, 'unduh') === 'templat') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="templat_validasi_excel.csv"');
    echo "\xEF\xBB\xBF";
    // Pemisah titik koma + petunjuk "sep=;" agar Excel (bahasa Indonesia maupun Inggris) langsung memisahkan kolom.
    echo "sep=;\r\n";
    $f = fopen('php://output', 'w');
    fputcsv($f, ['Kode', 'Bagian', 'Keterangan', 'Nilai Excel'], ';');
    foreach ($butir as $kode => [$ket]) {
        [$bagian, $kd] = explode('|', $kode, 2);
        // Nama responden tidak dimasukkan ke templat (data pribadi); responden dikenali dari nomor R1, R2, ...
        if ($bagian === 'AHP responden') $ket = preg_replace('/ \([^)]*\)/u', '', $ket);
        fputcsv($f, [$kd, $bagian, $ket, ''], ';');
    }
    fclose($f);
    exit;
}

$hasil = null; $galat = []; $tidakDikenal = []; $catatanExcel = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $berkas = $_FILES['berkas'] ?? null;
    if (!$berkas || !is_string($berkas['name'] ?? null) || $berkas['error'] === UPLOAD_ERR_NO_FILE) {
        $galat[] = 'Pilih berkas Excel penelitian (.xlsx) atau CSV terlebih dahulu.';
    } elseif ($berkas['error'] !== UPLOAD_ERR_OK) {
        $galat[] = 'Berkas gagal diunggah (kode ' . (int)$berkas['error'] . ').';
    } elseif ($berkas['size'] > 5 * 1024 * 1024) {
        $galat[] = 'Ukuran berkas melebihi 5 MB.';
    } elseif (!in_array(strtolower(pathinfo($berkas['name'], PATHINFO_EXTENSION)), ['csv', 'xlsx'], true)) {
        $galat[] = 'Format harus .xlsx (Excel penelitian) atau .csv (templat).';
    } else {
        $ext = strtolower(pathinfo($berkas['name'], PATHINFO_EXTENSION));
        $bc = ['nilai' => [], 'galat' => []];
        if ($ext === 'xlsx') {
            try {
                $sheets = xlsxBaca($berkas['tmp_name']);
                $bc = pakarDariExcel($sheets);
                unset($sheets);
            } catch (RuntimeException $e) {
                $bc['galat'][] = $e->getMessage();
            }
        } else {
            if ($berkas['size'] > 2 * 1024 * 1024) {
                $bc['galat'][] = 'Ukuran berkas CSV melebihi 2 MB.';
            } else {
                $isi = file_get_contents($berkas['tmp_name']);
                if (!mb_check_encoding($isi, 'UTF-8')) $isi = mb_convert_encoding($isi, 'UTF-8', 'Windows-1252');
                $bc = pakarBacaCsv($isi);
            }
        }
        $galat = array_merge($galat, $bc['galat']);
        $catatanExcel = $bc['catatan'] ?? [];
        if (!$bc['nilai']) {
            if (!$bc['galat']) $galat[] = $ext === 'xlsx'
                ? 'Tidak ada nilai yang terbaca dari Excel. Pastikan nama sheet dan judul kolom sesuai, dan berkas pernah dibuka lalu disimpan di Excel agar hasil rumus tersimpan.'
                : 'Tidak ada nilai Excel yang terbaca. Pastikan kolom "Nilai Excel" terisi.';
        }
        if ($bc['nilai']) {
            $kodeAda = array_map(fn($k) => explode('|', $k, 2)[1], array_keys($butir));
            $tidakDikenal = array_values(array_diff(array_keys($bc['nilai']), $kodeAda));
            $hasil = pakarBandingkan($butir, $bc['nilai']);
        }
    }
}

// Ringkasan
$ring = []; $tot = ['sesuai' => 0, 'tidak' => 0, 'belum' => 0];
if ($hasil) {
    foreach ($hasil as $b) {
        $ring[$b['kel']] ??= ['sesuai' => 0, 'tidak' => 0, 'belum' => 0, 'baris' => []];
        $ring[$b['kel']][$b['status']]++;
        $ring[$b['kel']]['baris'][] = $b;
        $tot[$b['status']]++;
    }
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';

function fmtVal($v, $d = 10) { return $v === null ? '–' : number_format((float)$v, $d, ',', ''); }
?>

<div class="info-box fade-up">
  <strong>Validasi Perhitungan (Excel vs Website).</strong>
  Website menghitung sendiri seluruh tahap dari jawaban mentah responden. Berkas Excel yang diunggah <strong>hanya dipakai sebagai pembanding</strong>
  dan tidak mengubah hasil website. Butir dinyatakan <em>Sesuai</em> bila selisih absolut ≤ <?= number_format(PAKAR_TOLERANSI, 6, ',', '') ?>.
  TOPSIS dibandingkan pada seluruh alternatif aktif tanpa filter pengguna (ranking umum).
</div>

<?php if (!$p['K']): ?>
<div class="alert alert-warning">Belum ada responden yang konsisten, sehingga belum ada nilai website untuk dibandingkan.
  Tambahkan responden di menu <a href="<?= APP_URL ?>/pages/responden.php">Kelola Responden Pakar</a>.</div>
<?php else: ?>

<div class="card fade-up mb-4">
  <div class="card-header"><h3>Langkah Validasi</h3><span class="badge badge-blue"><?= count($butir) ?> butir</span></div>
  <div class="card-body">
    <div style="display:grid;gap:10px;margin-bottom:16px">
      <div><span class="badge badge-blue">1</span> <strong>Siapkan Excel.</strong>
        Pakai <strong>Excel penelitian Anda apa adanya</strong> (.xlsx), atau unduh
        <a href="?unduh=templat_excel"><strong>Templat Excel</strong></a> lalu salin angka hasil hitungan manual ke sel kuning.</div>
      <div><span class="badge badge-blue">2</span> <strong>Unggah</strong> berkasnya di bawah, lalu klik <em>Bandingkan</em>.</div>
      <div><span class="badge badge-blue">3</span> <strong>Baca hasil.</strong> Hijau = sesuai (selisih ≤ <?= number_format(PAKAR_TOLERANSI, 6, ',', '') ?>), merah = tidak sesuai, abu-abu = belum diisi.</div>
    </div>
    <details style="margin-bottom:14px;font-size:.88rem">
      <summary style="cursor:pointer"><strong>Sheet dan kolom yang dibaca</strong></summary>
      <div class="table-wrap" style="margin-top:8px"><table>
        <thead><tr><th>Sheet</th><th>Kolom yang dicari (menurut judul)</th></tr></thead>
        <tbody>
          <tr><td>Rekap Perhitungan AHP</td><td>No, Bobot C1–C5, λmaks, CI, CR</td></tr>
          <tr><td>Agregasi AHP</td><td>Kriteria (C1–C5), Geometric mean…, Bobot akhir…</td></tr>
          <tr><td>TOPSIS Data</td><td>No, C1–C5</td></tr>
          <tr><td>TOPSIS Normalisasi</td><td>No, r(C1)–r(C5)</td></tr>
          <tr><td>TOPSIS Terbobot</td><td>No, v(C1)–v(C5)</td></tr>
          <tr><td>Solusi Ideal</td><td>Kriteria, A+, A−</td></tr>
          <tr><td>Hasil TOPSIS</td><td>No, D+, D−, Nilai preferensi, Peringkat</td></tr>
          <tr><td>Pembagi Normalisasi (opsional)</td><td>Kriteria, Pembagi</td></tr>
        </tbody></table></div>
      <ul style="margin:8px 0 0 18px;line-height:1.7">
        <li>Excel hanya <strong>pembanding</strong>; tidak mengubah hasil website, berkas tidak disimpan di server, dan nama responden tidak dibaca.</li>
        <li>R1, R2, … mengikuti kolom <em>No</em> di Rekap (sama dengan urutan input responden). A1–A43 mengikuti nomor alternatif (sama dengan urutan data mobil).</li>
        <li>Simpan berkas dari Excel agar hasil rumus tersimpan. Sel kosong ditampilkan sebagai <em>Belum diisi</em>.</li>
      </ul>
    </details>
    <details style="margin-bottom:14px;font-size:.88rem">
      <summary style="cursor:pointer">Cara lama: templat CSV berkode butir (opsional)</summary>
      <p style="margin:8px 0">Isi hanya kolom <em>Nilai Excel</em> pada CSV; kolom Kode, Bagian, dan Keterangan jangan diubah (presisi penuh; atur format Number minimal 8 desimal sebelum menyimpan). Pemisah , atau ; dan desimal , atau . dikenali.</p>
      <a class="btn btn-outline" href="?unduh=templat">Unduh Templat CSV</a>
    </details>
    <form method="POST" enctype="multipart/form-data" style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <?= csrf_field() ?>
      <a class="btn btn-outline" href="?unduh=templat_excel">Unduh Templat Excel</a>
      <input class="form-control" type="file" name="berkas" accept=".xlsx,.csv" style="max-width:360px">
      <button class="btn btn-primary" type="submit">Bandingkan</button>
    </form>
    <?php foreach ($galat as $g): ?><div class="alert alert-danger" style="margin-top:12px"><?= clean($g) ?></div><?php endforeach; ?>
    <?php foreach ($catatanExcel as $c): ?><div class="text-muted" style="font-size:.82rem;margin-top:6px"><?= clean($c) ?></div><?php endforeach; ?>
  </div>
</div>

<?php if ($hasil): ?>
<?php
  $lengkap = $tot['belum'] === 0 && $tot['tidak'] === 0;
  $kelas = $lengkap ? 'alert-success' : ($tot['tidak'] > 0 ? 'alert-danger' : 'alert-warning');
?>
<div class="alert <?= $kelas ?> fade-up">
  <strong>
  <?php if ($lengkap): ?>Seluruh <?= $tot['sesuai'] ?> butir SESUAI (selisih ≤ <?= number_format(PAKAR_TOLERANSI, 6, ',', '') ?>).
  <?php elseif ($tot['tidak'] > 0): ?><?= $tot['tidak'] ?> butir TIDAK SESUAI. Telusuri sumber selisih sebelum menyimpulkan validasi berhasil.
  <?php else: ?>Belum lengkap: <?= $tot['belum'] ?> butir belum diisi di Excel. Validasi belum dapat dinyatakan selesai.
  <?php endif; ?></strong>
  <div style="font-size:.85rem;margin-top:4px">Sesuai <?= $tot['sesuai'] ?> · Tidak sesuai <?= $tot['tidak'] ?> · Belum diisi <?= $tot['belum'] ?> · Total <?= count($hasil) ?> butir.</div>
</div>
<?php if ($tidakDikenal): ?>
<div class="alert alert-warning">Kode berikut ada di berkas tetapi tidak dikenal (diabaikan): <?= clean(implode(', ', array_slice($tidakDikenal, 0, 15))) ?><?= count($tidakDikenal) > 15 ? ' …' : '' ?></div>
<?php endif; ?>

<?php foreach ($ring as $kel => $g): ?>
<details class="card fade-up mb-4" <?= $g['tidak'] > 0 ? 'open' : '' ?>>
  <summary class="card-header" style="cursor:pointer">
    <h3><?= clean($kel) ?></h3>
    <span>
      <span class="badge badge-green"><?= $g['sesuai'] ?> sesuai</span>
      <?php if ($g['tidak']): ?><span class="badge badge-red"><?= $g['tidak'] ?> tidak sesuai</span><?php endif; ?>
      <?php if ($g['belum']): ?><span class="badge badge-gray"><?= $g['belum'] ?> belum diisi</span><?php endif; ?>
    </span>
  </summary>
  <div class="card-body">
    <div class="table-wrap"><table>
      <thead><tr><th>Kode</th><th>Butir</th><th>Nilai Excel</th><th>Nilai Website</th><th>Selisih absolut</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($g['baris'] as $b): ?>
        <tr>
          <td><code><?= clean($b['kode']) ?></code></td>
          <td><?= clean($b['ket']) ?></td>
          <td><?= fmtVal($b['excel']) ?></td>
          <td><?= fmtVal($b['web']) ?></td>
          <td><?= $b['selisih'] === null ? '–' : sprintf('%.3E', $b['selisih']) ?></td>
          <td><?php if ($b['status'] === 'sesuai'): ?><span class="badge badge-green">Sesuai</span>
              <?php elseif ($b['status'] === 'tidak'): ?><span class="badge badge-red">Tidak sesuai</span>
              <?php else: ?><span class="badge badge-gray">Belum diisi</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</details>
<?php endforeach; ?>
<?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
