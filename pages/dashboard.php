<?php
// ============================================================
// FILE: pages/dashboard.php
// FUNGSI: Dashboard utama pengguna setelah login
// ============================================================
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/pakar.php';
requireLogin();

$pageTitle = 'Dashboard';
$user      = currentUser();
$stats     = getStatistikDB();

// Ambil history terakhir user ini
$history = getHistoryUser($_SESSION['user_id'], 3);

// Cek apakah user sudah punya bobot AHP
$stBobot  = statusBobotPengguna($_SESSION['user_id']);
$bobotTidakKonsisten = $stBobot['ada'] && !$stBobot['konsisten'];
$bobotAda = $stBobot['ada'] && $stBobot['konsisten'];   // hanya bobot konsisten yang siap dipakai TOPSIS pribadi
$pakarAda = bobotPakar() !== null;

// Informasi sistem khusus Admin
$adm = null;
if (isAdmin()) {
    $pk = pakarHitung(false);
    $adm = [
        'ev_aktif'   => (int)(fetchOne("SELECT COUNT(*) c FROM kendaraan_ev WHERE status='aktif'")['c'] ?? 0),
        'ev_nonaktif'=> (int)(fetchOne("SELECT COUNT(*) c FROM kendaraan_ev WHERE status<>'aktif'")['c'] ?? 0),
        'pengguna'   => (int)(fetchOne("SELECT COUNT(*) c FROM users WHERE role='user'")['c'] ?? 0),
        'hitung'     => (int)(fetchOne("SELECT COUNT(*) c FROM history_perhitungan")['c'] ?? 0),
        'resp'       => count($pk['responden']),
        'resp_ok'    => (int)$pk['K'],
        'versi'      => null,
    ];
    try { $v = fetchOne("SELECT MAX(versi) v, MAX(dibuat_pada) t FROM hasil_ahp_pakar"); if (!empty($v['v'])) $adm['versi'] = $v; } catch (Throwable $e) {}
}

// Cek preferensi
$pref = getPreferensiUser($_SESSION['user_id']);

// Mobil sorotan (untuk gambar di dashboard)
$dasarSql = "SELECT * FROM kendaraan_ev WHERE status='aktif' AND foto_url IS NOT NULL AND foto_url <> ''";
$sorot = [];
foreach ([
    ['Jangkauan terjauh',   'range_km DESC'],
    ['Harga termurah',      'harga_rp_juta ASC'],
    ['Pengisian tercepat',  'waktu_isi_menit ASC, range_km DESC'],
] as [$jdl, $urut]) {
    $r = fetchOne($dasarSql . " ORDER BY $urut LIMIT 1");
    if ($r) { $r['_judul'] = $jdl; $sorot[] = $r; }
}
$kolase = fetchAll($dasarSql . " AND tipe_penggunaan='pribadi' ORDER BY RAND() LIMIT 4");

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>

<?php if ($bobotTidakKonsisten): ?>
<div class="alert alert-danger">
  Penilaian Anda tidak konsisten (CR = <?= formatAngka($stBobot['cr'], 4) ?> &gt; 0,1), silakan masukkan ulang.
  Rekomendasi pribadi baru dapat dihitung setelah penilaian konsisten; rekomendasi pakar tetap dapat dilihat.
</div>
<?php endif; ?>

<!-- WELCOME BANNER -->
<div class="card hero-card dash-hero mb-4">
  <div class="dash-hero-text">
    <div class="dash-hero-hi">Selamat datang kembali</div>
    <h2><?= clean($user['nama']) ?></h2>
    <p>
      Temukan mobil listrik terbaik yang dijual di Indonesia dengan metode
      <strong>AHP &amp; TOPSIS</strong>.
      <?= $bobotAda ? 'Bobot AHP Anda sudah tersimpan.' : ($bobotTidakKonsisten ? 'Penilaian AHP Anda belum konsisten.' : 'Mulai dengan mengatur bobot AHP.') ?>
    </p>
    <div class="dash-hero-btn">
      <?php if (!$bobotAda): ?>
        <a href="<?= APP_URL ?>/pages/ahp.php" class="btn btn-primary btn-sm"><?= $bobotTidakKonsisten ? 'Perbaiki Penilaian AHP' : 'Mulai Penilaian AHP' ?></a>
        <?php if ($pakarAda): ?><a href="<?= APP_URL ?>/pages/hasil.php?sumber=pakar" class="btn btn-outline btn-sm">Lihat Rekomendasi Pakar</a><?php endif; ?>
        <a href="<?= APP_URL ?>/pages/preferensi.php" class="btn btn-outline btn-sm">Set Preferensi</a>
      <?php else: ?>
        <a href="<?= APP_URL ?>/pages/topsis.php" class="btn btn-primary btn-sm">Hitung TOPSIS</a>
        <a href="<?= APP_URL ?>/pages/hasil.php" class="btn btn-outline btn-sm">Lihat Hasil</a>
      <?php endif; ?>
      <a href="<?= APP_URL ?>/pages/katalog.php" class="btn btn-outline btn-sm">Jelajahi Katalog</a>
    </div>
  </div>
  <?php if ($kolase): ?>
  <div class="dash-collage">
    <?php foreach ($kolase as $k): ?>
      <a href="<?= APP_URL ?>/pages/detail.php?id=<?= (int)$k['id'] ?>" title="<?= clean($k['brand'].' '.$k['model']) ?>">
        <img src="<?= clean($k['foto_url']) ?>" alt="<?= clean($k['brand'].' '.$k['model']) ?>" data-foto loading="lazy" referrerpolicy="no-referrer">
        <span><?= clean($k['brand'].' '.$k['model']) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<?php if ($adm): ?>
<!-- DASHBOARD ADMIN: informasi sistem -->
<div class="card fade-up mb-4">
  <div class="card-header"><h3>Informasi Sistem (Admin)</h3><span class="badge badge-blue">Administrator</span></div>
  <div class="card-body">
    <div class="stats-grid" style="margin-bottom:16px">
      <div class="stat-card blue"><div class="stat-info"><div class="value"><?= $adm['ev_aktif'] ?></div><div class="label">Kendaraan aktif</div><div class="sub"><?= $adm['ev_nonaktif'] ?> nonaktif</div></div></div>
      <div class="stat-card green"><div class="stat-info"><div class="value"><?= $adm['pengguna'] ?></div><div class="label">Pengguna terdaftar</div><div class="sub"><?= $adm['hitung'] ?> perhitungan tersimpan</div></div></div>
      <div class="stat-card orange"><div class="stat-info"><div class="value"><?= $adm['resp_ok'] ?>/<?= $adm['resp'] ?></div><div class="label">Responden konsisten</div><div class="sub">CR ≤ 0,1 ikut agregasi</div></div></div>
      <div class="stat-card teal"><div class="stat-info"><div class="value"><?= $adm['versi'] ? 'v' . (int)$adm['versi']['v'] : '–' ?></div><div class="label">Versi hasil pakar</div><div class="sub"><?= $adm['versi'] ? clean($adm['versi']['t']) : 'Belum disimpan' ?></div></div></div>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/pages/admin_kendaraan.php">Kelola Kendaraan</a>
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/pages/admin_user.php">Kelola Pengguna</a>
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/pages/responden.php">Kelola Responden Pakar</a>
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/pages/pakar.php">Hasil TOPSIS Pakar</a>
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/pages/validasi.php">Validasi Perhitungan</a>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- STATISTIK DATABASE -->
<div class="stats-grid fade-up fade-up-d1">
  <div class="stat-card green">
    <div class="stat-icon green"><?= icon('car') ?></div>
    <div class="stat-info">
      <div class="value"><?= number_format($stats['total_ev']) ?></div>
      <div class="label">Total Data EV</div>
      <div class="sub">Di database sistem</div>
    </div>
  </div>
  <div class="stat-card blue">
    <div class="stat-icon blue"><?= icon('building') ?></div>
    <div class="stat-info">
      <div class="value"><?= $stats['total_brand'] ?></div>
      <div class="label">Brand/Merek EV</div>
      <div class="sub">Dijual di Indonesia</div>
    </div>
  </div>
  <div class="stat-card orange">
    <div class="stat-icon orange"><?= icon('gauge') ?></div>
    <div class="stat-info">
      <div class="value"><?= number_format($stats['max_range']) ?></div>
      <div class="label">Range Terpanjang (km)</div>
      <div class="sub">Model dengan jangkauan terbaik</div>
    </div>
  </div>
  <div class="stat-card teal">
    <div class="stat-icon teal"><?= icon('calc') ?></div>
    <div class="stat-info">
      <div class="value"><?= $stats['total_history'] ?></div>
      <div class="label">Total Perhitungan</div>
      <div class="sub">Seluruh pengguna sistem</div>
    </div>
  </div>
</div>

<!-- MOBIL SOROTAN -->
<?php if ($sorot): ?>
<div class="dash-sec-head fade-up fade-up-d2">
  <h3>Sorotan Katalog</h3>
 <a href="<?= APP_URL ?>/pages/katalog.php">Lihat semua mobil</a>
</div>
<div class="ev-grid mb-4 fade-up fade-up-d2">
  <?php foreach ($sorot as $ev): $namaEv = $ev['brand'].' '.$ev['model']; ?>
  <a class="ev-card" href="<?= APP_URL ?>/pages/detail.php?id=<?= (int)$ev['id'] ?>">
    <div class="ev-photo">
      <img src="<?= clean($ev['foto_url']) ?>" alt="<?= clean($namaEv) ?>" data-foto loading="lazy" referrerpolicy="no-referrer">
      <span class="ev-tag"><?= clean($ev['_judul']) ?></span>
    </div>
    <div class="ev-body">
      <div class="ev-brand"><?= clean($ev['brand']) ?></div>
      <div class="ev-name"><?= clean($ev['model']) ?></div>
      <div class="ev-meta"><?= clean($ev['tipe_bodi'] ?? '') ?><?= !empty($ev['tipe_bodi']) ? ' · ' : '' ?><?= (int)$ev['seats'] ?> kursi</div>
      <div class="ev-price"><?= formatRupiahJuta($ev['harga_rp_juta']) ?></div>
      <div class="ev-spec">
        <span><strong><?= angkaId($ev['range_km']) ?></strong> km</span>
        <span><strong><?= angkaId($ev['battery_capacity_kwh']) ?></strong> kWh</span>
        <span>DC <strong><?= angkaId($ev['waktu_isi_menit']) ?></strong> mnt</span>
      </div>
    </div>
  </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- PANDUAN LANGKAH -->
<div class="card fade-up fade-up-d2 mb-4">
  <div class="card-header">
    <h3>Panduan Penggunaan Sistem SPK</h3>
  </div>
  <div class="card-body">
    <div class="step-nav">
      <div class="step-item <?= empty($pref) ? 'active' : 'done' ?>">
        <div class="step-num"><?= empty($pref) ? '1' : icon('check') ?></div>
        <div class="step-label">Set Preferensi<br><span style="font-size:0.68rem;font-weight:400">Filter kendaraan</span></div>
      </div>
      <div class="step-item <?= $bobotTidakKonsisten ? 'active' : (!$bobotAda ? ($pref ? 'active' : '') : 'done') ?>">
        <div class="step-num"><?= ($bobotAda && !$bobotTidakKonsisten) ? icon('check') : '2' ?></div>
        <div class="step-label">Penilaian AHP<br><span style="font-size:0.68rem;font-weight:400"><?= $bobotTidakKonsisten ? 'Perlu diperbaiki (CR &gt; 0,1)' : 'Bobot kriteria' ?></span></div>
      </div>
      <div class="step-item <?= ($bobotAda && !$bobotTidakKonsisten) ? 'active' : '' ?>">
        <div class="step-num">3</div>
        <div class="step-label">Hitung TOPSIS<br><span style="font-size:0.68rem;font-weight:400">Proses ranking</span></div>
      </div>
      <div class="step-item">
        <div class="step-num">4</div>
        <div class="step-label">Lihat Hasil<br><span style="font-size:0.68rem;font-weight:400">Rekomendasi EV</span></div>
      </div>
    </div>

    <div class="grid-2" style="gap:14px">
      <a href="<?= APP_URL ?>/pages/preferensi.php"
         class="btn btn-outline" style="justify-content:flex-start">
        <span>1. Set Preferensi Kendaraan</span>
      </a>
      <a href="<?= APP_URL ?>/pages/ahp.php"
         class="btn btn-outline" style="justify-content:flex-start">
        <span>2. Penilaian AHP</span>
      </a>
      <a href="<?= APP_URL ?>/pages/topsis.php"
         class="btn <?= ($bobotAda && !$bobotTidakKonsisten) ? 'btn-primary' : 'btn-outline' ?>"
         style="justify-content:flex-start">
        <span>3. Perhitungan TOPSIS</span>
      </a>
      <a href="<?= APP_URL ?>/pages/hasil.php<?= $bobotTidakKonsisten ? '?sumber=pakar' : '' ?>"
         class="btn btn-outline" style="justify-content:flex-start">
        <span>4. Hasil &amp; Rekomendasi</span>
      </a>
    </div>
  </div>
</div>

<!-- RIWAYAT TERAKHIR -->
<div class="card fade-up fade-up-d3">
  <div class="card-header">
    <h3>Riwayat Perhitungan Terakhir</h3>
    <a href="<?= APP_URL ?>/pages/history.php" class="btn btn-outline btn-sm">Lihat Semua</a>
  </div>
  <div class="card-body">
    <?php if ($bobotTidakKonsisten && !empty($history)): ?>
      <div class="alert alert-warning">Riwayat di bawah berasal dari penilaian sebelumnya. Penilaian AHP terbaru Anda tidak konsisten sehingga belum menghasilkan rekomendasi baru.</div>
    <?php endif; ?>
    <?php if (empty($history)): ?>
      <div style="text-align:center;padding:32px;color:var(--text-muted)">
        <div style="font-size:3rem;margin-bottom:10px"></div>
        <p>Belum ada riwayat perhitungan.<br>
        Riwayat tercatat setelah <strong>Perhitungan TOPSIS</strong> dijalankan. Mengisi AHP saja belum dicatat, dan TOPSIS baru terbuka bila AHP konsisten (CR ≤ 0,1).<br>
       <a href="<?= APP_URL ?>/pages/ahp.php" style="color:var(--primary);font-weight:600"><?= $bobotTidakKonsisten ? 'Perbaiki penilaian AHP Anda' : 'Mulai perhitungan pertama Anda' ?></a></p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Nama Sesi</th>
              <th>Nilai CR</th>
              <th>Konsistensi</th>
              <th>Alt.</th>
              <th>Tanggal</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($history as $i => $h): ?>
            <tr>
              <td><?= $i+1 ?></td>
              <td><strong><?= clean($h['nama_sesi'] ?? 'Tanpa Nama') ?></strong></td>
              <td><?= formatAngka($h['cr_value'], 4) ?></td>
              <td><?= badgeKonsisten($h['cr_value']) ?></td>
              <td><?= $h['jumlah_alt'] ?></td>
              <td><?= tglIndonesia($h['created_at']) ?></td>
              <td>
                <a href="<?= APP_URL ?>/pages/history.php?id=<?= $h['id'] ?>"
                   class="btn btn-outline btn-sm">Detail</a>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
