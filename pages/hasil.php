<?php
// ============================================================
// FILE: pages/hasil.php
// FUNGSI: Tampilan hasil rekomendasi EV terbaik berdasarkan AHP-TOPSIS
// ============================================================
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../classes/TOPSIS.php';
requireLogin();

$pageTitle = 'Hasil & Rekomendasi';
$userId    = $_SESSION['user_id'];

// --- Ambil bobot: pakar (?sumber=pakar) atau milik pengguna ---
$pakar   = bobotPakar();
$bobotDB = [];
$sumber  = 'anda';
$stBobot = statusBobotPengguna($userId);
$mintaPakar = (paramTeks($_GET, 'sumber') === 'pakar');

if ($mintaPakar || !$stBobot['ada']) {
    // Rekomendasi pakar selalu dapat diakses; juga untuk pengguna yang belum menilai sendiri
    if ($pakar) {
        $sumber = 'pakar';
        foreach (getKriteria() as $idx => $k) {
            $bobotDB[] = ['kode' => $k['kode'], 'bobot' => $pakar['hasil']['bobot'][$idx],
                          'cr' => $pakar['cr_maks'], 'ci' => 0, 'lambda_max' => 0];
        }
    } else {
        tampilkanGerbangAHP($stBobot, 'Hasil Rekomendasi');
    }
} else {
    // Bobot milik pengguna: hanya boleh dipakai bila konsisten (CR <= 0,1)
    $bobotDB = wajibBobotKonsisten($userId, 'Hasil Rekomendasi');
}

$kriteria  = getKriteria();
$bobotArr  = []; $tipeArr = []; $namaKrit = []; $kolom = [];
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

// --- Ambil kendaraan ---
$pref   = getPreferensiUser($userId);
$filter = [
    'tipe'       => $pref['filter_tipe']    ?? null,
    'bodi'       => $pref['filter_bodi'] ?? null,
    'kursi_min'  => $pref['filter_kursi_min'] ?? null,
    'anggaran_max' => $pref['filter_anggaran_max'] ?? null,
];
$limit     = $pref['jumlah_alt'] ?? 50;
$kendaraan = getKendaraanFiltered($filter, $limit);

if (count($kendaraan) < 2) {
    setFlash('warning', 'Data kendaraan tidak cukup untuk analisis.');
    header('Location: ' . APP_URL . '/pages/preferensi.php');
    exit;
}

// --- Hitung ulang TOPSIS ---
$dataMatrix = []; $namaAlt = [];
foreach ($kendaraan as $ev) {
    $baris = [];
    foreach ($kolom as $col) $baris[] = (float)($ev[$col] ?? 0);
    $dataMatrix[] = $baris;
    $namaAlt[]    = $ev['brand'] . ' ' . $ev['model'];
}

$topsis = new TOPSIS($dataMatrix, $bobotArr, $tipeArr, $namaAlt, $namaKrit);
$hasil  = $topsis->hitung();
$ranking = $hasil['ranking'];

// Rekomendasi pembanding (versi pakar) bila pengguna memakai bobotnya sendiri
$rankPakar = null;
if ($sumber === 'anda' && $pakar) {
    $kodeKr = array_column(getKriteria(), 'kode');
    $bp = [];
    foreach ($namaKrit as $kd) $bp[] = $pakar['hasil']['bobot'][array_search($kd, $kodeKr)];
    $rankPakar = (new TOPSIS($dataMatrix, $bp, $tipeArr, $namaAlt, $namaKrit))->hitung()['ranking'];
}
$top3   = array_slice($ranking, 0, 3);
$top1   = $ranking[0];

if (paramTeks($_GET, 'export') === 'csv') {
    exportRankingCsv('hasil_topsis_' . date('Ymd_His') . '.csv', $ranking,
        array_combine($namaKrit, $bobotArr),
        ['Tanggal' => date('Y-m-d H:i:s'), 'Jumlah Alternatif' => count($kendaraan),
         'CR' => $bobotDB[0]['cr'] ?? 0]);
}

// Ambil detail EV dari DB untuk top ranking
$evMap = [];
foreach ($kendaraan as $ev) {
    $evMap[$ev['brand'] . ' ' . $ev['model']] = $ev;
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>

<!-- STEP NAV -->
<div class="step-nav fade-up mb-4">
  <div class="step-item done"><div class="step-num"><?= icon('check') ?></div><div class="step-label">Preferensi</div></div>
  <div class="step-item done"><div class="step-num"><?= icon('check') ?></div><div class="step-label">AHP</div></div>
  <div class="step-item done"><div class="step-num"><?= icon('check') ?></div><div class="step-label">TOPSIS</div></div>
  <div class="step-item active"><div class="step-num">4</div><div class="step-label">Hasil</div></div>
</div>

<!-- HERO REKOMENDASI TERBAIK -->
<?php
  $ev1   = $evMap[$top1['nama']] ?? null;
  $parts = pecahNamaKendaraan($top1['nama']);
?>
<div class="info-box fade-up">
  <strong>Cara membaca hasil:</strong> setiap mobil mendapat <strong>skor TOPSIS (CC) antara 0 dan 1</strong>.
  Makin mendekati 1, makin dekat mobil itu dengan kondisi terbaik menurut bobot kriteria
  <?= $sumber === 'pakar' ? 'para pakar' : 'yang Anda tentukan di Penilaian AHP' ?>
  (murah, jangkauan jauh, baterai besar, daya besar, dan pengisian cepat). Peringkat 1 adalah skor tertinggi.
</div>

<div class="card hero-card mb-4" style="background:var(--primary);padding:32px;border-radius:var(--radius)">
  <div style="display:flex;align-items:center;gap:24px;flex-wrap:wrap">
    <div style="flex:1">
      <div style="font-size:0.78rem;color:rgba(255,255,255,0.86);margin-bottom:4px;font-weight:700;letter-spacing:1px;text-transform:uppercase">
        <?= $sumber === 'pakar' ? 'Rekomendasi Pakar' : 'Rekomendasi Anda' ?> — Rank #1
      </div>
      <h2 style="font-size:1.9rem;font-weight:600;color:#fff;margin-bottom:6px;line-height:1.15">
        <?php if ($ev1): ?><a href="<?= APP_URL ?>/pages/detail.php?id=<?= (int)$ev1['id'] ?>" style="color:#fff;text-decoration:underline"><?= clean($top1['nama']) ?></a><?php else: ?><?= clean($top1['nama']) ?><?php endif; ?>
      </h2>
      <?php if ($ev1): ?>
      <div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:12px">
        <span style="color:rgba(255,255,255,0.86);font-size:0.85rem"><?= formatRupiahJuta($ev1['harga_rp_juta']) ?></span>
        <span style="color:rgba(255,255,255,0.86);font-size:0.85rem"><?= angkaId($ev1['battery_capacity_kwh']) ?> kWh</span>
        <span style="color:rgba(255,255,255,0.86);font-size:0.85rem"><?= angkaId($ev1['range_km']) ?> km</span>
        <span style="color:rgba(255,255,255,0.86);font-size:0.85rem">Isi cepat DC <?= angkaId($ev1['waktu_isi_menit']) ?> menit</span>
        <span style="color:rgba(255,255,255,0.86);font-size:0.85rem"><?= angkaId($ev1['daya_kw']) ?> kW</span>
        <span style="color:rgba(255,255,255,0.86);font-size:0.85rem"><?= (int)$ev1['seats'] ?> kursi</span>
        <?php if (!empty($ev1['tipe_bodi'])): ?><span style="color:rgba(255,255,255,0.86);font-size:0.85rem"><?= clean($ev1['tipe_bodi']) ?></span><?php endif; ?>
      </div>
      <?php endif; ?>
      <p style="color:rgba(255,255,255,0.86);font-size:0.85rem">
        Dipilih sebagai mobil listrik terbaik berdasarkan analisis AHP & TOPSIS
        dari <?= count($kendaraan) ?> alternatif kendaraan listrik.
      </p>
    </div>
    <?php if (!empty($ev1['foto_url'])): ?>
    <img data-foto src="<?= clean($ev1['foto_url']) ?>" alt="<?= clean($top1['nama']) ?>" referrerpolicy="no-referrer"
         style="width:240px;max-width:100%;border-radius:12px;flex-shrink:0">
    <?php endif; ?>
    <div style="text-align:right;flex-shrink:0">
      <div style="background:rgba(255,255,255,0.1);border:1px solid rgba(255,255,255,0.35);border-radius:var(--radius);padding:18px 24px">
        <div style="font-size:0.72rem;color:rgba(255,255,255,0.86);margin-bottom:4px">Skor TOPSIS (CC)</div>
        <div style="font-size:2.6rem;font-weight:600;color:#fff;line-height:1"><?= formatAngka($top1['CC'], 4) ?></div>
        <div style="font-size:0.78rem;color:rgba(255,255,255,0.86);margin-top:4px"><?= round($top1['CC']*100, 1) ?>% mendekati ideal</div>
        <div class="cc-bar" style="width:100%;margin-top:8px;height:6px">
          <div class="cc-bar-fill" style="width:<?= round($top1['CC']*100,1) ?>%"></div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php if ($rankPakar):
  $rp = []; foreach ($rankPakar as $r) $rp[$r['nama']] = $r;
  $sama = ($rankPakar[0]['nama'] === $ranking[0]['nama']);
?>
<!-- PERBANDINGAN PAKAR vs ANDA -->
<div class="card fade-up mb-4">
  <div class="card-header"><h3>Perbandingan: Rekomendasi Pakar dan Rekomendasi Anda</h3></div>
  <div class="card-body">
    <p style="font-size:.9rem;margin-bottom:14px">
      <?php if ($sama): ?>
        Kedua versi memilih mobil yang <strong>sama</strong> sebagai peringkat 1: <strong><?= clean($ranking[0]['nama']) ?></strong>.
      <?php else: ?>
        Versi pakar memilih <strong><?= clean($rankPakar[0]['nama']) ?></strong>, sedangkan bobot Anda memilih <strong><?= clean($ranking[0]['nama']) ?></strong>.
        Perbedaan ini wajar karena prioritas kriteria Anda berbeda dari pakar.
      <?php endif; ?>
    </p>
    <div class="table-wrap"><table>
      <thead><tr><th>Peringkat</th><th>Versi Anda</th><th>Nilai (CC)</th><th>Versi Pakar</th><th>Nilai (CC)</th></tr></thead>
      <tbody>
      <?php for ($i = 0; $i < min(5, count($ranking)); $i++): ?>
        <tr>
          <td><span class="rk-badge rk-<?= $i < 3 ? $i + 1 : 'n' ?>"><?= $i + 1 ?></span></td>
          <td><strong><?= clean($ranking[$i]['nama']) ?></strong></td>
          <td><?= formatAngka($ranking[$i]['CC'], 4) ?></td>
          <td><?= clean($rankPakar[$i]['nama']) ?></td>
          <td><?= formatAngka($rankPakar[$i]['CC'], 4) ?></td>
        </tr>
      <?php endfor; ?>
      </tbody>
    </table></div>
    <?php
      $kodeKr2 = array_column(getKriteria(), 'kode');
    ?>
    <div class="table-wrap" style="margin-top:14px"><table>
      <thead><tr><th>Bobot kriteria</th><?php foreach ($namaKrit as $kd): ?><th><?= clean($kd) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <tr><td>Anda</td><?php foreach ($bobotArr as $w): ?><td><?= formatPersen($w) ?></td><?php endforeach; ?></tr>
        <tr><td>Pakar</td><?php foreach ($namaKrit as $kd): ?><td><?= formatPersen($pakar['hasil']['bobot'][array_search($kd, $kodeKr2)]) ?></td><?php endforeach; ?></tr>
      </tbody>
    </table></div>
  </div>
</div>
<?php elseif ($sumber === 'pakar'): ?>
<div class="info-box fade-up">
  <?php if (!$stBobot['ada']): ?>
  Anda belum mengisi penilaian AHP sendiri, sehingga yang ditampilkan adalah <strong>rekomendasi versi pakar</strong>.
  Isi penilaian Anda di menu <a href="<?= APP_URL ?>/pages/ahp.php">Penilaian AHP</a> untuk melihat dua rekomendasi berdampingan.
  <?php elseif (!$stBobot['konsisten']): ?>
  Ini <strong>rekomendasi versi pakar</strong>. Penilaian AHP Anda tidak konsisten (CR = <?= formatAngka($stBobot['cr'], 4) ?>), jadi rekomendasi pribadi belum ditampilkan.
  <a href="<?= APP_URL ?>/pages/ahp.php">Masukkan ulang penilaian Anda</a>.
  <?php else: ?>
  Ini <strong>rekomendasi versi pakar</strong>. <a href="<?= APP_URL ?>/pages/hasil.php">Lihat rekomendasi Anda dan perbandingannya</a>.
  <?php endif; ?>
</div>
<?php endif; ?>

<!-- PODIUM TOP 3 -->
<div class="card fade-up mb-4">
  <div class="card-header">
    <h3>Peringkat 3 Besar</h3>
    <span class="badge badge-green"><?= count($ranking) ?> alternatif dianalisis</span>
  </div>
  <div class="card-body">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:18px">
      <?php foreach ($top3 as $r):
        $evX   = $evMap[$r['nama']] ?? null;
        $parts2= pecahNamaKendaraan($r['nama']);
        $medals = [1=>'medal-1',2=>'medal-2',3=>'medal-3'];
        $colors = [1=>'var(--accent)',2=>'var(--border-strong)',3=>'var(--border-strong)'];
      ?>
      <div class="card" style="border:1px solid <?= $colors[$r['rank']] ?>;border-radius:var(--radius)">
        <div style="padding:20px">
          <div style="display:flex;align-items:center;gap:12px;margin-bottom:16px">
            <div class="rank-medal <?= $medals[$r['rank']] ?>" style="width:40px;height:40px">
              <?= (int)$r['rank'] ?>
            </div>
            <div>
              <div style="font-size:0.7rem;font-weight:700;color:var(--text-muted);text-transform:uppercase">Peringkat <?= $r['rank'] ?></div>
              <div style="font-weight:700;font-size:0.95rem;color:var(--secondary)"><?php if ($evX): ?><a href="<?= APP_URL ?>/pages/detail.php?id=<?= (int)$evX['id'] ?>"><?= clean($r['nama']) ?></a><?php else: ?><?= clean($r['nama']) ?><?php endif; ?></div>
            </div>
          </div>

          <?php if ($evX): ?>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:16px">
            <div style="background:#F8FAFC;border-radius:8px;padding:10px;text-align:center">
              <div style="font-size:1.1rem;font-weight:800;color:var(--primary)"><?= formatRupiahJuta($evX['harga_rp_juta']) ?></div>
              <div style="font-size:0.68rem;color:var(--text-muted)">Harga OTR</div>
            </div>
            <div style="background:#F8FAFC;border-radius:8px;padding:10px;text-align:center">
              <div style="font-size:1.1rem;font-weight:800;color:var(--info)"><?= angkaId($evX['range_km']) ?></div>
              <div style="font-size:0.68rem;color:var(--text-muted)">km Jangkauan</div>
            </div>
            <div style="background:#F8FAFC;border-radius:8px;padding:10px;text-align:center">
              <div style="font-size:1.1rem;font-weight:800;color:var(--warning)"><?= angkaId($evX['waktu_isi_menit']) ?></div>
              <div style="font-size:0.68rem;color:var(--text-muted)">menit isi cepat DC</div>
            </div>
            <div style="background:#F8FAFC;border-radius:8px;padding:10px;text-align:center">
              <div style="font-size:1.1rem;font-weight:800;color:var(--success)"><?= angkaId($evX['daya_kw']) ?></div>
              <div style="font-size:0.68rem;color:var(--text-muted)">kW Daya motor</div>
            </div>
          </div>
          <?php endif; ?>

          <div style="background:var(--primary-light);border-radius:10px;padding:12px;text-align:center">
            <div style="font-size:0.7rem;color:var(--primary-dark);font-weight:700;margin-bottom:2px">Skor TOPSIS (CC)</div>
            <div style="font-size:1.6rem;font-weight:800;color:var(--primary)"><?= formatAngka($r['CC'],4) ?></div>
            <div class="cc-bar" style="margin:6px auto 0;width:80%">
              <div class="cc-bar-fill" style="width:<?= round($r['CC']*100,1) ?>%"></div>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- TABEL RANKING LENGKAP -->
<div class="card fade-up mb-4">
  <div class="card-header">
    <h3>Ranking Lengkap Semua Alternatif</h3>
    <a href="<?= APP_URL ?>/pages/topsis.php" class="btn btn-outline btn-sm">Lihat Langkah Perhitungan</a>
  </div>
  <div class="card-body" style="padding:0">
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Rank</th>
            <th>Brand</th>
            <th>Model</th>
            <?php foreach ($kriteria as $k): ?>
              <th title="<?= clean($k['nama']) ?>"><?= clean($k['kode']) ?><br>
                <span style="font-size:0.6rem;font-weight:400">(<?= $k['tipe']==='benefit'?'↑':'↓' ?>)</span>
              </th>
            <?php endforeach; ?>
            <th>D⁺</th>
            <th>D⁻</th>
            <th>CC</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($ranking as $r):
            $parts3 = pecahNamaKendaraan($r['nama']);
          ?>
          <tr <?= $r['rank'] == 1 ? 'style="background:#FFFBEB"' : ($r['rank'] <= 3 ? 'style="background:#F8FAFC"' : '') ?>>
            <td>
              <strong><?= (int)$r['rank'] ?></strong>
            </td>
            <td style="font-weight:700;color:var(--primary);white-space:nowrap"><?= clean($parts3[0]) ?></td>
            <td style="font-size:0.82rem;white-space:nowrap;max-width:200px;overflow:hidden;text-overflow:ellipsis"><?php $evR = $evMap[$r['nama']] ?? null; if ($evR): ?><a href="<?= APP_URL ?>/pages/detail.php?id=<?= (int)$evR['id'] ?>"><?= clean($parts3[1] ?? '') ?></a><?php else: ?><?= clean($parts3[1] ?? '') ?><?php endif; ?></td>
            <?php foreach ($r['data_krit'] as $kode => $val): ?>
              <td><?= formatAngka($val, 1) ?></td>
            <?php endforeach; ?>
            <td style="color:var(--danger)"><?= formatAngka($r['D_plus'], 4) ?></td>
            <td style="color:var(--success)"><?= formatAngka($r['D_minus'], 4) ?></td>
            <td>
              <strong style="color:var(--primary)"><?= formatAngka($r['CC'], 4) ?></strong>
              <div class="cc-bar" style="width:70px;margin-top:3px">
                <div class="cc-bar-fill" style="width:<?= round($r['CC']*100,1) ?>%"></div>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- BOBOT AHP YANG DIGUNAKAN -->
<div class="card fade-up mb-4">
  <div class="card-header">
    <h3>Bobot Kriteria AHP yang Digunakan</h3>
    <?= badgeKonsisten($bobotDB[0]['cr'] ?? 0) ?>
  </div>
  <div class="card-body">
    <div class="bobot-grid">
      <?php foreach ($kriteria as $idx => $k): ?>
      <div class="bobot-card">
        <div class="kode"><?= clean($k['kode']) ?></div>
        <div class="nama"><?= clean($k['nama']) ?></div>
        <div class="val mt-1"><?= formatAngka($bobotArr[$idx], 4) ?></div>
        <div class="pct">(<?= formatPersen($bobotArr[$idx]) ?>)</div>
        <?= badgeTipe($k['tipe']) ?>
        <div class="progress-bar mt-2">
          <div class="progress-fill" style="width:<?= round($bobotArr[$idx]*100,2) ?>%"></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="mt-3" style="font-size:0.82rem;color:var(--text-muted)">
      <?php if ($sumber === 'pakar'): ?>
      Bobot pakar = rata-rata geometrik bobot <?= (int)$pakar['K'] ?> responden ahli yang konsisten (Teknomo, 2006). CR responden terbesar = <?= formatAngka($pakar['cr_maks'], 4) ?>.
      <?php else: ?>
      CR = <?= formatAngka($bobotDB[0]['cr'] ?? 0, 4) ?> |
      CI = <?= formatAngka($bobotDB[0]['ci'] ?? 0, 4) ?> |
      λ_max = <?= formatAngka($bobotDB[0]['lambda_max'] ?? 0, 4) ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php $halamanStatus = 'hasil'; $statusTombol = false; include __DIR__ . '/../includes/status_alur.php'; ?>

<!-- AKSI -->
<div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:4px" class="fade-up">
  <a href="<?= APP_URL ?>/pages/topsis.php" class="btn btn-outline">Lihat Langkah Perhitungan</a>
  <a href="<?= APP_URL ?>/pages/ahp.php" class="btn btn-outline">Ubah Bobot AHP</a>
  <a href="<?= APP_URL ?>/pages/preferensi.php" class="btn btn-outline">Ubah Preferensi</a>
  <a href="<?= APP_URL ?>/pages/history.php" class="btn btn-primary btn-lg">Lihat Riwayat Perhitungan</a>
  <a href="<?= APP_URL ?>/pages/dashboard.php" class="btn btn-outline">Kembali ke Dashboard</a>
  <a href="?export=csv" class="btn btn-outline">Ekspor CSV</a>
  <button onclick="window.print()" class="btn btn-outline">Cetak Laporan</button>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>