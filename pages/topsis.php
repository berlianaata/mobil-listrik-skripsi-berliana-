<?php
// ============================================================
// FILE: pages/topsis.php
// FUNGSI: Proses perhitungan TOPSIS lengkap dengan detail setiap langkah
// ============================================================
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../classes/TOPSIS.php';
requireLogin();

$pageTitle = 'Perhitungan TOPSIS';
$userId    = $_SESSION['user_id'];
$kriteria  = getKriteria();
$n         = count($kriteria);

// --- Ambil bobot AHP user (hanya bila konsisten, CR <= 0,1) ---
$bobotDB = wajibBobotKonsisten($userId, 'Perhitungan TOPSIS');

// Susun array bobot sesuai urutan kriteria
$bobotArr = [];
$tipeArr  = [];
$namaKrit = [];
$kolom    = [];
foreach ($kriteria as $k) {
    foreach ($bobotDB as $b) {
        if ($b['kode'] === $k['kode']) {
            $bobotArr[] = (float)$b['bobot'];
            $tipeArr[]  = $k['tipe'];
            $namaKrit[] = $k['kode'];
            $kolom[]    = $k['kolom_db'] ?? 'range_km';
            break;
        }
    }
}

// --- Ambil data kendaraan sesuai preferensi ---
$pref   = getPreferensiUser($userId);
$filter = [
    'tipe'       => $pref['filter_tipe']    ?? null,
    'bodi'       => $pref['filter_bodi'] ?? null,
    'kursi_min'  => $pref['filter_kursi_min'] ?? null,
    'anggaran_max' => $pref['filter_anggaran_max'] ?? null,
];
$limit      = $pref['jumlah_alt'] ?? 50;
$kendaraan  = getKendaraanFiltered($filter, $limit);

if (count($kendaraan) < 2) {
    tampilkanAlternatifKurang(count($kendaraan), 'Perhitungan TOPSIS');   // penjelasan + tombol Ubah Preferensi, tanpa perhitungan
}

// --- Susun matriks keputusan ---
$dataMatrix = [];
$namaAlt    = [];
$idAlt      = [];

foreach ($kendaraan as $ev) {
    $baris = [];
    foreach ($kolom as $col) {
        $baris[] = (float)($ev[$col] ?? 0);
    }
    $dataMatrix[] = $baris;
    $namaAlt[]    = $ev['brand'] . ' ' . $ev['model'];
    $idAlt[]      = $ev['id'];
}

// --- Mode halaman: intro (belum menghitung) | hitung (POST) | hasil (setelah dihitung) ---
$mode = 'intro';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $mode = 'hitung';
} elseif (paramTeks($_GET, 'selesai') === '1' && !empty($_SESSION['topsis_selesai'])) {
    $mode = 'hasil';
}

/**
 * Pemeriksaan hasil TOPSIS sebelum ditampilkan/disimpan (tidak mengubah perhitungan):
 * peringkat harus memuat seluruh alternatif, nama terisi, dan skor CC bilangan nyata 0–1.
 */
function hasilTopsisValid($hasil, int $jumlahAlt): bool {
    if (!is_array($hasil) || empty($hasil['ranking']) || !is_array($hasil['ranking'])) return false;
    if (count($hasil['ranking']) !== $jumlahAlt || empty($hasil['terbaik'])) return false;
    $semua = [];
    foreach ($hasil['ranking'] as $r) {
        if (!isset($r['nama'], $r['CC']) || trim((string)$r['nama']) === '') return false;
        $cc = (float)$r['CC'];
        if (!is_finite($cc) || $cc < -1e-9 || $cc > 1 + 1e-9) return false;
        $semua[] = $cc;
    }
    // Semua skor sama berarti alternatif tidak bisa dibedakan (tidak ada peringkat yang berarti)
    return (max($semua) - min($semua)) > 1e-12;
}

$gagalTopsis = function (string $alasan) {
    unset($_SESSION['topsis_selesai']);
    setFlash('danger', 'Perhitungan TOPSIS gagal, dan tidak ada yang disimpan ke Riwayat. ' . $alasan
        . ' Silakan coba lagi; bila tetap gagal, periksa Set Preferensi dan Penilaian AHP Anda atau hubungi admin.');
    header('Location: ' . APP_URL . '/pages/topsis.php');
    exit;
};

if ($mode !== 'intro') {
    try {
        // --- Jalankan TOPSIS (rumus tidak diubah) ---
        $topsis = new TOPSIS($dataMatrix, $bobotArr, $tipeArr, $namaAlt, $namaKrit);
        $hasil  = $topsis->hitung();
        $steps  = $topsis->getDetailSteps();
        $hasilSah = hasilTopsisValid($hasil, count($kendaraan));
    } catch (Throwable $e) {
        error_log('[SPK-EV TOPSIS] ' . get_class($e) . ': ' . $e->getMessage() . ' di ' . $e->getFile() . ':' . $e->getLine());
        $hasilSah = false;
    }
    if (!$hasilSah) $gagalTopsis('Hasil perhitungan tidak valid.');
}

if ($mode === 'hitung') {
    // --- Riwayat dicatat HANYA setelah perhitungan selesai dan hasilnya valid ---
    try {
        $tersimpan = saveHistory($userId, [
            'nama_sesi'  => 'Perhitungan ' . date('d/m/Y H:i'),
            'filter_json'=> json_encode($filter),
            'bobot_json' => json_encode(array_combine($namaKrit, $bobotArr)),
            'ahp_json'   => json_encode($bobotDB),
            'topsis_json'=> json_encode(array_slice($hasil, 0, 5)), // ringkas
            'ranking_json'=> json_encode(array_slice($hasil['ranking'], 0, 10)),
            'cr'         => $bobotDB[0]['cr'] ?? 0,
            'konsisten'  => $bobotDB[0]['konsisten'] ?? 0,
            'jumlah_alt' => count($kendaraan),
        ]);
    } catch (Throwable $e) {
        error_log('[SPK-EV RIWAYAT] ' . get_class($e) . ': ' . $e->getMessage() . ' di ' . $e->getFile() . ':' . $e->getLine());
        $gagalTopsis('Riwayat tidak dapat disimpan.');
    }
    $_SESSION['topsis_selesai'] = time();
    $_SESSION['last_hasil'] = $hasil;
    setFlash('success', 'Perhitungan TOPSIS selesai. ' . ($tersimpan
        ? 'Hasil sudah tersimpan di Riwayat.'
        : 'Hasilnya sama dengan perhitungan terakhir Anda, sehingga Riwayat tidak digandakan.')
        . ' Klik "Lihat Hasil Rekomendasi" untuk melihat peringkat mobil.');
    header('Location: ' . APP_URL . '/pages/topsis.php?selesai=1');
    exit;
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>

<?php $halamanStatus = 'topsis'; $statusTombol = false; include __DIR__ . '/../includes/status_alur.php'; ?>

<!-- STEP NAV -->
<div class="step-nav fade-up mb-4">
  <div class="step-item done"><div class="step-num"><?= icon('check') ?></div><div class="step-label">Preferensi</div></div>
  <div class="step-item done"><div class="step-num"><?= icon('check') ?></div><div class="step-label">AHP</div></div>
  <?php if ($mode === 'hasil'): ?>
  <div class="step-item done"><div class="step-num"><?= icon('check') ?></div><div class="step-label">Hitung TOPSIS</div></div>
  <div class="step-item active"><div class="step-num">4</div><div class="step-label">Hasil</div></div>
  <?php else: ?>
  <div class="step-item active"><div class="step-num">3</div><div class="step-label">Hitung TOPSIS</div></div>
  <div class="step-item"><div class="step-num">4</div><div class="step-label">Hasil</div></div>
  <?php endif; ?>
</div>

<?php if ($mode === 'intro'):
  $ringkasFilter = [];
  $ringkasFilter[] = 'Penggunaan: ' . (($filter['tipe'] ?? '') === 'pribadi' ? 'Pribadi' : (($filter['tipe'] ?? '') === 'kantor' ? 'Kantor/Niaga' : 'Semua'));
  $ringkasFilter[] = 'Jenis bodi: ' . (($filter['bodi'] ?? '') !== '' && $filter['bodi'] !== null ? $filter['bodi'] : 'Semua');
  $ringkasFilter[] = 'Kursi minimum: ' . (!empty($filter['kursi_min']) ? '≥ ' . (int)$filter['kursi_min'] : 'Tanpa batas');
  $ringkasFilter[] = 'Anggaran maksimum: ' . (!empty($filter['anggaran_max']) ? 'Rp ' . angkaId($filter['anggaran_max']) . ' juta' : 'Tanpa batas');
?>
<!-- TAHAP 3: PERSIAPAN TOPSIS -->
<div class="info-box fade-up">
  <strong>Tahap 3 dari 4 — Perhitungan TOPSIS.</strong>
  TOPSIS meranking mobil listrik berdasarkan seberapa dekat setiap mobil dengan kondisi terbaik, memakai bobot kriteria dari penilaian AHP Anda.
  Periksa ringkasan di bawah, lalu tekan <strong>Mulai Perhitungan TOPSIS</strong>. Setelah selesai, Anda akan diberi tombol
  <strong>Lihat Hasil Rekomendasi</strong>, dan hasilnya tercatat di Riwayat.
</div>

<div class="grid-2 fade-up" style="gap:22px;align-items:start">
  <div class="card">
    <div class="card-header"><h3>Bobot kriteria yang dipakai</h3>
      <span class="badge badge-green">AHP konsisten · CR = <?= formatAngka((float)($bobotDB[0]['cr'] ?? 0), 4) ?></span></div>
    <div class="card-body">
      <div class="table-wrap"><table>
        <thead><tr><th>Kriteria</th><th>Jenis</th><th>Bobot</th></tr></thead>
        <tbody>
        <?php foreach ($kriteria as $k): $ix = array_search($k['kode'], $namaKrit); if ($ix === false) continue; ?>
          <tr><td><strong><?= clean($k['kode']) ?></strong> <?= clean($k['nama']) ?></td>
              <td><?= $k['tipe'] === 'benefit' ? '↑ Benefit' : '↓ Cost' ?></td>
              <td><strong><?= formatPersen($bobotArr[$ix]) ?></strong></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="text-muted" style="font-size:.78rem;margin-top:8px">Ingin mengubah bobot? Kembali ke Penilaian AHP.</p>
    </div>
  </div>
  <div class="card">
    <div class="card-header"><h3>Mobil yang akan dihitung</h3>
      <span class="badge badge-blue"><?= count($kendaraan) ?> alternatif</span></div>
    <div class="card-body" style="font-size:.9rem;line-height:1.8">
      <?php foreach ($ringkasFilter as $rf): ?><div><?= clean($rf) ?></div><?php endforeach; ?>
      <p class="text-muted" style="font-size:.78rem;margin-top:8px">Ingin mengubah pilihan mobil? Kembali ke Set Preferensi.</p>
    </div>
  </div>
</div>

<form method="POST" action="" id="formTopsis" class="card fade-up mt-3" style="margin-top:22px">
  <?= csrf_field() ?>
  <div class="card-body" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
    <button type="submit" class="btn btn-primary btn-lg" id="btnTopsis">Mulai Perhitungan TOPSIS</button>
    <a href="<?= APP_URL ?>/pages/ahp.php" class="btn btn-outline">Kembali ke Penilaian AHP</a>
    <a href="<?= APP_URL ?>/pages/preferensi.php" class="btn btn-outline">Ubah Preferensi</a>
    <span id="infoTopsis" class="text-muted" style="font-size:.85rem" role="status" aria-live="polite"></span>
  </div>
</form>
<script>
document.getElementById('formTopsis').addEventListener('submit', function () {
  var b = document.getElementById('btnTopsis');
  b.disabled = true; b.textContent = 'Sedang menghitung…';
  document.getElementById('infoTopsis').textContent = 'Mohon tunggu, jangan tutup halaman ini.';
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; exit; endif; ?>

<?php if ($mode === 'hasil'): ?>
<!-- PERHITUNGAN SELESAI -->
<div class="card fade-up mb-4" style="border-left:4px solid var(--success,#1a7f4b)">
  <div class="card-body" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
    <div style="flex:1;min-width:220px"><strong>Perhitungan TOPSIS selesai.</strong>
      <div class="text-muted" style="font-size:.85rem">Tahap berikutnya: lihat peringkat mobil listrik untuk Anda.</div></div>
    <a href="<?= APP_URL ?>/pages/hasil.php" class="btn btn-primary btn-lg">Lihat Hasil Rekomendasi</a>
    <a href="<?= APP_URL ?>/pages/history.php" class="btn btn-outline">Lihat Riwayat</a>
  </div>
</div>
<?php endif; ?>

<!-- INFO SINGKAT -->
<div class="stats-grid fade-up mb-4" style="grid-template-columns:repeat(auto-fit,minmax(170px,1fr))">
  <div class="stat-card green">
    <div class="stat-icon green"><?= icon('car') ?></div>
    <div class="stat-info"><div class="value"><?= count($kendaraan) ?></div><div class="label">Alternatif EV</div></div>
  </div>
  <div class="stat-card blue">
    <div class="stat-icon blue"><?= icon('scale') ?></div>
    <div class="stat-info"><div class="value"><?= $n ?></div><div class="label">Kriteria</div></div>
  </div>
  <div class="stat-card orange">
    <div class="stat-icon orange"><?= icon('trophy') ?></div>
    <div class="stat-info">
      <div class="value" style="font-size:0.9rem"><?= clean(pecahNamaKendaraan($hasil['terbaik']['nama'])[0]) ?></div>
      <div class="label">Rekomendasi Terbaik</div>
    </div>
  </div>
  <div class="stat-card teal">
    <div class="stat-icon teal"><?= icon('chart') ?></div>
    <div class="stat-info">
      <div class="value"><?= formatAngka($hasil['terbaik']['CC'], 4) ?></div>
      <div class="label">Skor CC Tertinggi</div>
    </div>
  </div>
</div>

<!-- TAB NAVIGASI DETAIL TOPSIS -->
<div class="card fade-up mb-4">
  <div class="card-header">
    <h3>Detail Perhitungan TOPSIS (7 Langkah)</h3>
   <a href="<?= APP_URL ?>/pages/hasil.php" class="btn btn-outline btn-sm">Lihat Hasil Rekomendasi</a>
  </div>
  <div class="card-body">

    <div class="tab-nav mb-3">
      <button class="tab-btn active" onclick="showTab('t1',this)">Langkah 1–2</button>
      <button class="tab-btn" onclick="showTab('t3',this)">Langkah 3–4</button>
      <button class="tab-btn" onclick="showTab('t5',this)">Langkah 5–7</button>
      <button class="tab-btn" onclick="showTab('t-summary',this)">Ringkasan</button>
    </div>

    <!-- ======= LANGKAH 1 & 2 ======= -->
    <div id="t1" class="tab-pane active">

      <!-- Langkah 1: Matriks Awal -->
      <div class="calc-step mb-3">
        <div class="calc-step-head">
          <div class="calc-step-num">1</div>
          <div class="calc-step-title">Matriks Keputusan Awal (X)</div>
        </div>
        <div class="calc-step-body">
          <p class="calc-note">Tabel ini berisi nilai setiap kendaraan pada lima kriteria. <strong>Benefit (↑)</strong>: semakin besar nilainya, semakin baik. <strong>Cost (↓)</strong>: semakin kecil nilainya, semakin baik.</p>
          <div class="formula-box">X = [x_ij] ; i = 1,...,<?= count($kendaraan) ?> (alternatif) ; j = 1,...,<?= $n ?> (kriteria)</div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>#</th>
                  <th>Alternatif (EV)</th>
                  <?php foreach ($kriteria as $k): ?>
                    <th title="<?= clean($k['nama']) ?>"><?= clean($k['kode']) ?><br>
                      <span style="font-size:0.62rem;font-weight:400">(<?= $k['tipe'] === 'benefit' ? '↑' : '↓' ?>)</span>
                    </th>
                  <?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($hasil['matriks_awal'] as $i => $baris): ?>
                <tr>
                  <td><?= $i+1 ?></td>
                  <td style="font-size:0.82rem;font-weight:600;white-space:nowrap;max-width:200px;overflow:hidden;text-overflow:ellipsis"><?= clean($namaAlt[$i]) ?></td>
                  <?php foreach ($baris as $v): ?>
                    <td><?= formatAngka($v, 2) ?></td>
                  <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Langkah 2: Matriks Normalisasi -->
      <div class="calc-step">
        <div class="calc-step-head">
          <div class="calc-step-num">2</div>
          <div class="calc-step-title">Matriks Normalisasi (R)</div>
        </div>
        <div class="calc-step-body">
          <p class="calc-note">Normalisasi dilakukan untuk menyetarakan nilai kriteria yang memiliki satuan berbeda. Metodenya <em>Vector Normalization</em>, yaitu normalisasi dengan panjang vektor setiap kolom.</p>
          <div class="formula-box">r_ij = x_ij / √(Σᵢ x_ij²)</div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>#</th>
                  <th>Alternatif</th>
                  <?php foreach ($kriteria as $k): ?><th><?= clean($k['kode']) ?></th><?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($hasil['matriks_normal'] as $i => $baris): ?>
                <tr>
                  <td><?= $i+1 ?></td>
                  <td style="font-size:0.8rem;white-space:nowrap;max-width:180px;overflow:hidden;text-overflow:ellipsis"><?= clean($namaAlt[$i]) ?></td>
                  <?php foreach ($baris as $v): ?>
                    <td><?= formatAngka($v, 5) ?></td>
                  <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div><!-- /#t1 -->

    <!-- ======= LANGKAH 3 & 4 ======= -->
    <div id="t3" class="tab-pane">

      <!-- Langkah 3: Matriks Terbobot -->
      <div class="calc-step mb-3">
        <div class="calc-step-head">
          <div class="calc-step-num">3</div>
          <div class="calc-step-title">Matriks Normalisasi Terbobot (V)</div>
        </div>
        <div class="calc-step-body">
          <p class="calc-note">Nilai hasil normalisasi dikalikan dengan bobot kriteria dari AHP.</p>
          <div class="formula-box">v_ij = w_j × r_ij

Bobot dari AHP:
<?php foreach ($kriteria as $idx => $k): echo $k['kode'].' = '.formatAngka($bobotArr[$idx],4).'  '; endforeach; ?></div>

          <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
            <?php foreach ($kriteria as $idx => $k): ?>
            <div style="background:#F0FDF4;border:1px solid #BBF7D0;border-radius:8px;padding:7px 12px;font-size:0.78rem">
              <strong><?= clean($k['kode']) ?></strong>: w = <?= formatAngka($bobotArr[$idx],4) ?>
            </div>
            <?php endforeach; ?>
          </div>

          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>#</th>
                  <th>Alternatif</th>
                  <?php foreach ($kriteria as $k): ?><th><?= clean($k['kode']) ?></th><?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($hasil['matriks_bobot'] as $i => $baris): ?>
                <tr>
                  <td><?= $i+1 ?></td>
                  <td style="font-size:0.8rem;white-space:nowrap;max-width:180px;overflow:hidden;text-overflow:ellipsis"><?= clean($namaAlt[$i]) ?></td>
                  <?php foreach ($baris as $v): ?>
                    <td><?= formatAngka($v, 5) ?></td>
                  <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Langkah 4: Solusi Ideal -->
      <div class="calc-step">
        <div class="calc-step-head">
          <div class="calc-step-num">4</div>
          <div class="calc-step-title">Solusi Ideal Positif (A⁺) dan Negatif (A⁻)</div>
        </div>
        <div class="calc-step-body">
          <div class="formula-box">Kriteria Benefit (↑): A⁺_j = max(v_ij) , A⁻_j = min(v_ij)
Kriteria Cost   (↓): A⁺_j = min(v_ij) , A⁻_j = max(v_ij)

</div>
          <p class="calc-note"><strong>A⁺</strong>: kondisi ideal terbaik pada setiap kriteria. <strong>A⁻</strong>: kondisi ideal terburuk pada setiap kriteria. Pada kriteria Benefit nilai terbesar yang terbaik; pada kriteria Cost nilai terkecil yang terbaik.</p>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Solusi Ideal</th>
                  <?php foreach ($kriteria as $k): ?>
                    <th><?= clean($k['kode']) ?><br>
                      <span style="font-size:0.65rem">(<?= $k['tipe'] ?>)</span>
                    </th>
                  <?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td><strong style="color:var(--success)">A⁺ (Positif)</strong></td>
                  <?php foreach ($hasil['A_plus'] as $v): ?>
                    <td style="background:#ECFDF5;font-weight:600;color:var(--success)"><?= formatAngka($v, 5) ?></td>
                  <?php endforeach; ?>
                </tr>
                <tr>
                  <td><strong style="color:var(--danger)">A⁻ (Negatif)</strong></td>
                  <?php foreach ($hasil['A_minus'] as $v): ?>
                    <td style="background:#FEF2F2;font-weight:600;color:var(--danger)"><?= formatAngka($v, 5) ?></td>
                  <?php endforeach; ?>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div><!-- /#t3 -->

    <!-- ======= LANGKAH 5–7 ======= -->
    <div id="t5" class="tab-pane">

      <!-- Langkah 5 & 6: D+, D-, CC -->
      <div class="calc-step mb-3">
        <div class="calc-step-head">
          <div class="calc-step-num">5–6</div>
          <div class="calc-step-title">Jarak ke Solusi Ideal &amp; Nilai Preferensi (CC)</div>
        </div>
        <div class="calc-step-body">
          <p class="calc-note"><strong>A. Jarak ke Solusi Ideal</strong><br>
          <strong>D⁺</strong>: jarak kendaraan ke kondisi terbaik — semakin kecil, semakin baik.<br>
          <strong>D⁻</strong>: jarak kendaraan ke kondisi terburuk — semakin besar, semakin baik.</p>
          <div class="formula-box">D⁺_i = √Σⱼ(v_ij − A⁺_j)²
D⁻_i = √Σⱼ(v_ij − A⁻_j)²</div>
          <p class="calc-note"><strong>B. Nilai Preferensi (CC)</strong><br>
          CC menunjukkan kedekatan kendaraan terhadap kondisi terbaik. Nilainya 0 sampai 1; semakin besar, semakin baik rekomendasinya.</p>
          <div class="formula-box">CCᵢ = D⁻ᵢ / (D⁺ᵢ + D⁻ᵢ)</div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>#</th>
                  <th>Alternatif (EV)</th>
                  <th>D⁺ <?= tip('D+') ?></th>
                  <th>D⁻ <?= tip('D-') ?></th>
                  <th>CCᵢ <?= tip('CC') ?></th>
                  <th>Nilai CC (%)</th>
                </tr>
              </thead>
              <tbody>
                <?php for ($i = 0; $i < count($namaAlt); $i++): ?>
                <tr>
                  <td><?= $i+1 ?></td>
                  <td style="font-size:0.82rem;white-space:nowrap;max-width:200px;overflow:hidden;text-overflow:ellipsis">
                    <strong><?= clean($namaAlt[$i]) ?></strong>
                  </td>
                  <td><?= formatAngka($hasil['D_plus'][$i], 6) ?></td>
                  <td><?= formatAngka($hasil['D_minus'][$i], 6) ?></td>
                  <td>
                    <strong style="color:var(--primary)"><?= formatAngka($hasil['CC'][$i], 6) ?></strong>
                  </td>
                  <td>
                    <div class="cc-bar" style="width:100px">
                      <div class="cc-bar-fill" style="width:<?= round($hasil['CC'][$i]*100, 1) ?>%"></div>
                    </div>
                    <span style="font-size:0.72rem;color:var(--text-muted)"><?= round($hasil['CC'][$i]*100, 2) ?>%</span>
                  </td>
                </tr>
                <?php endfor; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Langkah 7: Ranking -->
      <div class="calc-step">
        <div class="calc-step-head">
          <div class="calc-step-num">7</div>
          <div class="calc-step-title">Perangkingan Alternatif</div>
        </div>
        <div class="calc-step-body">
          <p class="calc-note">Kendaraan diurutkan berdasarkan nilai CC dari yang terbesar ke yang terkecil. Kendaraan dengan CC tertinggi menjadi rekomendasi terbaik.</p>
          <div class="formula-box">Urutan: CC terbesar → CC terkecil</div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Rank</th>
                  <th>Brand</th>
                  <th>Model</th>
                  <?php foreach ($kriteria as $k): ?><th><?= clean($k['kode']) ?></th><?php endforeach; ?>
                  <th>D⁺ <?= tip('D+') ?></th>
                  <th>D⁻ <?= tip('D-') ?></th>
                  <th>CC <?= tip('CC') ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($hasil['ranking'] as $r): ?>
                <tr <?= $r['rank'] <= 3 ? 'style="background:'.($r['rank']==1?'#FFFBEB':($r['rank']==2?'#F8FAFC':'#FFF8F0')).'"' : '' ?>>
                  <td>
                    <strong><?= (int)$r['rank'] ?></strong>
                  </td>
                  <?php
                    $parts = pecahNamaKendaraan($r['nama']);
                    $brand = $parts[0] ?? $r['nama'];
                    $model = $parts[1] ?? '';
                  ?>
                  <td style="font-weight:700;color:var(--primary)"><?= clean($brand) ?></td>
                  <td style="font-size:0.82rem"><?= clean($model) ?></td>
                  <?php foreach ($r['data_krit'] as $val): ?>
                    <td><?= formatAngka($val, 1) ?></td>
                  <?php endforeach; ?>
                  <td><?= formatAngka($r['D_plus'], 5) ?></td>
                  <td><?= formatAngka($r['D_minus'], 5) ?></td>
                  <td><strong style="color:var(--primary)"><?= formatAngka($r['CC'], 4) ?></strong></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div><!-- /#t5 -->

    <!-- ======= RINGKASAN ======= -->
    <div id="t-summary" class="tab-pane">
      <div class="info-box mb-3">
        <strong>Ringkasan Perhitungan TOPSIS</strong><br>
        Alternatif: <?= count($kendaraan) ?> EV |
        Kriteria: <?= $n ?> |
        Metode Normalisasi: Vector Normalization (panjang vektor) |
        Solusi Ideal: Berdasarkan tipe kriteria (benefit/cost)
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Rank</th>
              <th>Kendaraan EV</th>
              <th>D⁺</th>
              <th>D⁻</th>
              <th>CC (Skor)</th>
              <th>Persentase</th>
              <th>Visualisasi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($hasil['ranking'] as $r): ?>
            <tr>
              <td><strong><?= $r['rank'] ?></strong></td>
              <td style="font-weight:600"><?= clean($r['nama']) ?></td>
              <td><?= formatAngka($r['D_plus'], 5) ?></td>
              <td><?= formatAngka($r['D_minus'], 5) ?></td>
              <td><strong style="color:var(--primary)"><?= formatAngka($r['CC'], 4) ?></strong></td>
              <td><?= round($r['CC']*100, 2) ?>%</td>
              <td>
                <div class="cc-bar" style="width:120px">
                  <div class="cc-bar-fill" style="width:<?= round($r['CC']*100,1) ?>%"></div>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div style="margin-top:24px;text-align:right">
        <a href="<?= APP_URL ?>/pages/dashboard.php" class="btn btn-outline">Kembali ke Dashboard</a>
        <a href="<?= APP_URL ?>/pages/history.php" class="btn btn-outline">Lihat Riwayat</a>
        <a href="<?= APP_URL ?>/pages/hasil.php" class="btn btn-outline">
          Lihat Hasil Rekomendasi
        </a>
      </div>
    </div>
  </div><!-- /.card-body -->
</div><!-- /.card -->

<script>
function showTab(id, btn) {
  document.querySelectorAll('.tab-pane').forEach(t => t.classList.remove('active'));
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById(id)?.classList.add('active');
  btn.classList.add('active');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>