<?php
// ============================================================
// FILE: pages/preferensi.php
// FUNGSI: Set preferensi/filter kendaraan sebelum analisis AHP-TOPSIS
// ============================================================
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$pageTitle = 'Set Preferensi Kendaraan';
$opts      = getFilterOptions();
$pref      = getPreferensiUser($_SESSION['user_id']);

// Hitung jumlah mobil secara langsung saat filter diubah (hanya membaca; tidak menyimpan apa pun)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && paramTeks($_GET, 'hitung') === '1') {
    $angQ = str_replace(',', '.', paramTeks($_GET, 'anggaran_max', '', 30));
    $fQ = [
        'tipe'         => in_array(paramTeks($_GET, 'tipe'), ['pribadi','kantor'], true) ? paramTeks($_GET, 'tipe') : null,
        'bodi'         => in_array(paramTeks($_GET, 'bodi'), $opts['bodi'], true) ? paramTeks($_GET, 'bodi') : null,
        'kursi_min'    => max(0, paramInt($_GET, 'kursi_min')) ?: null,
        'anggaran_max' => (preg_match('/^\d+(\.\d+)?$/', $angQ) && (float)$angQ > 0 && (float)$angQ <= 1000000) ? (float)$angQ : null,
    ];
    $anggaranTidakValid = ($angQ !== '' && $fQ['anggaran_max'] === null);
    $nQ = jumlahAlternatif($fQ, min(50, max(5, paramInt($_GET, 'jumlah_alt', 50))));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['n' => $nQ, 'valid' => !$anggaranTidakValid, 'pesan' => pesanJumlahAlternatif($nQ)]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $tipe = paramTeks($_POST, 'tipe');
    $bodi = paramTeks($_POST, 'bodi');

    // Anggaran: kosong = tanpa batas; selain itu harus angka 1–1.000.000 (juta rupiah). Tidak dibetulkan diam-diam.
    $angMentah = paramTeks($_POST, 'anggaran_max', '', 30);
    $angaran = null; $errAng = '';
    if ($angMentah !== '') {
        $norm = str_replace(',', '.', $angMentah);
        if (!preg_match('/^\d+(\.\d+)?$/', $norm)) {
            $errAng = 'Anggaran harus berupa angka (contoh: 500). Kosongkan bila tanpa batas.';
        } elseif ((float)$norm <= 0) {
            $errAng = 'Anggaran harus lebih besar dari 0. Kosongkan bila tanpa batas.';
        } elseif ((float)$norm > 1000000) {
            $errAng = 'Anggaran terlalu besar (maksimal 1.000.000 juta rupiah).';
        } else {
            $angaran = (float)$norm;
        }
    }

    if ($errAng !== '') {
        setFlash('warning', 'Preferensi belum disimpan. Periksa kolom Anggaran Maksimum.');
        $pref['filter_anggaran_max'] = $angMentah;   // tampilkan kembali isian pengguna
    } else {
        $data = [
            'tipe'       => in_array($tipe, ['pribadi','kantor'], true) ? $tipe : null,
            'bodi'         => in_array($bodi, $opts['bodi'], true) ? $bodi : null,
            'kursi_min'    => max(0, paramInt($_POST, 'kursi_min')) ?: null,
            'anggaran_max' => $angaran,
            'jumlah_alt' => min(50, max(5, paramInt($_POST, 'jumlah_alt', 50))),
        ];

        savePreferensiUser($_SESSION['user_id'], $data);
        $nAlt = jumlahAlternatif(['tipe' => $data['tipe'], 'bodi' => $data['bodi'], 'kursi_min' => $data['kursi_min'], 'anggaran_max' => $data['anggaran_max']], $data['jumlah_alt']);
        if ($nAlt >= 2) {
            setFlash('success', "Preferensi disimpan. $nAlt mobil listrik tersedia sesuai preferensi Anda. Lanjutkan ke penilaian AHP.");
            header('Location: ' . APP_URL . '/pages/ahp.php');
            exit;
        }
        // 0 atau 1 mobil: preferensi tetap tersimpan, pengguna tetap di sini untuk mengubahnya (tidak dialihkan ke AHP)
        setFlash('warning', 'Preferensi disimpan. ' . pesanJumlahAlternatif($nAlt));
        header('Location: ' . APP_URL . '/pages/preferensi.php');
        exit;
    }
}
$errAng = $errAng ?? '';

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>

<!-- Step Navigator -->
<div class="step-nav fade-up mb-4">
  <div class="step-item done"><div class="step-num"><?= icon('check') ?></div><div class="step-label">Login</div></div>
  <div class="step-item active"><div class="step-num">1</div><div class="step-label">Set Preferensi</div></div>
  <div class="step-item"><div class="step-num">2</div><div class="step-label">Penilaian AHP</div></div>
  <div class="step-item"><div class="step-num">3</div><div class="step-label">Hitung TOPSIS</div></div>
  <div class="step-item"><div class="step-num">4</div><div class="step-label">Hasil</div></div>
</div>

<div class="grid-2 fade-up" style="gap:22px;align-items:start">

  <!-- FORM PREFERENSI -->
  <div class="card">
    <div class="card-header">
      <h3>Pilih Kebutuhan Anda</h3>
    </div>
    <div class="card-body">
      <div class="info-box">
        <strong>Tentang Filter:</strong> Atur preferensi ini untuk memilih subset kendaraan
        yang akan dianalisis. Kosongkan filter untuk menggunakan semua kendaraan di database.
        Kendaraan yang dipilih akan menjadi alternatif dalam perhitungan TOPSIS. Setelah menekan <strong>Simpan &amp; Lanjut ke AHP</strong>, Anda dibawa ke halaman Penilaian AHP.
      </div>

      <form method="POST" action="">
        <?= csrf_field() ?>
        <!-- Kebutuhan Pengguna -->
        <div class="form-group">
          <label for="tipe">Kebutuhan Pengguna</label>
          <select class="form-control" name="tipe" id="tipe">
            <option value="">— Semua (Pribadi &amp; Kantor/Niaga) —</option>
            <?php foreach ($opts['tipe'] as $t): ?>
              <option value="<?= clean($t['value']) ?>"
                <?= ($pref['filter_tipe'] ?? '') === $t['value'] ? 'selected' : '' ?>>
                <?= clean($t['label']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <small class="text-muted text-xs mt-1">
            Pribadi: mobil penumpang untuk keperluan pribadi. Kantor/Niaga: kendaraan niaga atau operasional.
            Pilihan ini hanya menyaring alternatif, bukan kriteria penilaian.
          </small>
        </div>

        <!-- Filter Jenis Mobil -->
        <div class="form-group">
          <label for="bodi">Jenis Mobil</label>
          <select class="form-control" name="bodi" id="bodi">
            <option value="">— Semua jenis —</option>
            <?php foreach ($opts['bodi'] as $b): ?>
              <option value="<?= clean($b) ?>" <?= ($pref['filter_bodi'] ?? '') === $b ? 'selected' : '' ?>><?= clean($b) ?></option>
            <?php endforeach; ?>
          </select>
          <small class="text-muted text-xs mt-1">Jenis bodi menurut Oto.com. Filter alternatif, bukan kriteria penilaian.</small>
        </div>

        <!-- Filter Jumlah Kursi -->
        <div class="form-group">
          <label for="kursi_min">Jumlah Kursi Minimum</label>
          <select class="form-control" name="kursi_min" id="kursi_min">
            <option value="">— Tanpa batas —</option>
            <?php foreach ([2,4,5,6,7,8,9] as $k): ?>
              <option value="<?= $k ?>" <?= (int)($pref['filter_kursi_min'] ?? 0) === $k ? 'selected' : '' ?>>≥ <?= $k ?> kursi</option>
            <?php endforeach; ?>
          </select>
          <small class="text-muted text-xs mt-1">Filter alternatif, bukan kriteria penilaian.</small>
        </div>

        <!-- Filter Anggaran -->
        <div class="form-group">
          <label for="anggaran_max">Anggaran Maksimum (Rp juta)</label>
          <input class="form-control<?= $errAng ? ' is-invalid' : '' ?>" type="text" inputmode="decimal" autocomplete="off" name="anggaran_max" id="anggaran_max" aria-describedby="e_anggaran"
                 placeholder="Kosongkan bila tanpa batas" value="<?= clean($pref['filter_anggaran_max'] ?? '') ?>">
          <div class="field-error" id="e_anggaran" role="alert" <?= $errAng ? '' : 'hidden' ?>><?= clean($errAng) ?></div>
          <div class="quick-ang">
            <?php foreach ([300,500,750,1000,1500] as $q): ?>
              <button type="button" onclick="document.getElementById('anggaran_max').value=<?= $q ?>">≤ <?= $q ?></button>
            <?php endforeach; ?>
            <button type="button" onclick="document.getElementById('anggaran_max').value=''">Tanpa batas</button>
          </div>
          <small class="text-muted text-xs mt-1">Hanya mobil dengan harga ≤ anggaran yang dianalisis.</small>
        </div>

        <!-- Jumlah Alternatif -->
        <div class="form-group">
          <label for="jumlah_alt">Jumlah Alternatif Maksimal</label>
          <select class="form-control" name="jumlah_alt" id="jumlah_alt">
            <?php foreach ([10,15,20,25,30,40,50] as $j): ?>
              <option value="<?= $j ?>"
                <?= (int)($pref['jumlah_alt'] ?? 50) === $j ? 'selected' : '' ?>>
                <?= $j === 50 ? 'Semua kendaraan yang lolos filter (maks. 50)' : $j . ' kendaraan termurah' ?>
              </option>
            <?php endforeach; ?>
          </select>
          <small class="text-muted text-xs mt-1">
            Pilih "Semua kendaraan yang lolos filter" agar seluruh kendaraan yang lolos filter dianalisis. Nilai yang lebih kecil hanya menganalisis kendaraan termurah, sehingga peringkat dapat berbeda.
          </small>
        </div>

        <div id="infoJumlah" class="info-box" role="status" aria-live="polite" style="margin-bottom:14px">
          <?php $nSekarang = jumlahAlternatif(filterDariPref($pref), $pref['jumlah_alt'] ?? 50); $psn = pesanJumlahAlternatif($nSekarang); ?>
          <?= $psn ? clean($psn) : '<strong>' . $nSekarang . '</strong> mobil listrik tersedia sesuai preferensi Anda.' ?>
        </div>
        <div class="form-aksi">
          <button type="submit" class="btn btn-primary">
            Simpan &amp; Lanjut ke AHP
          </button>
          <a href="<?= APP_URL ?>/pages/katalog.php"
             class="btn btn-outline">Lihat Katalog</a>
        </div>
      </form>
    </div>
  </div>

  <!-- PREVIEW DATA -->
  <div>
    <div class="card mb-3">
      <div class="card-header"><h3>Informasi Kriteria Analisis</h3></div>
      <div class="card-body">
        <p class="text-sm text-muted mb-3">
          Berikut adalah <strong><?= count(getKriteria()) ?> kriteria</strong> yang digunakan dalam analisis AHP-TOPSIS:
        </p>
        <?php $kriteria = getKriteria(); ?>
        <?php foreach ($kriteria as $k): ?>
        <div style="padding:12px 0;border-bottom:1px solid var(--border)">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px">
            <div>
              <span style="background:var(--primary-light);color:var(--primary);font-size:0.72rem;font-weight:700;padding:2px 8px;border-radius:20px">
                <?= clean($k['kode']) ?>
              </span>
              <strong style="margin-left:8px;font-size:0.88rem"><?= clean($k['nama']) ?></strong>
            </div>
            <?= badgeTipe($k['tipe']) ?>
          </div>
          <p style="font-size:0.78rem;color:var(--text-muted);margin-top:5px;line-height:1.5">
            <?= clean($k['satuan'] !== null ? 'Satuan pengukuran: ' . $k['satuan'] : '') ?>
          </p>
          <div style="font-size:0.75rem;color:var(--primary);margin-top:3px">
            Satuan: <?= clean($k['satuan'] ?? '-') ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Preview jumlah kendaraan -->
    <?php
      $prevFilter = ['tipe' => $pref['filter_tipe'] ?? null, 'bodi' => $pref['filter_bodi'] ?? null, 'kursi_min' => $pref['filter_kursi_min'] ?? null, 'anggaran_max' => $pref['filter_anggaran_max'] ?? null];
      $prevData = getKendaraanFiltered($prevFilter, $pref['jumlah_alt'] ?? 50);
    ?>
    <div class="card">
      <div class="card-header">
        <h3>Preview (Preferensi Tersimpan)</h3>
        <span class="badge badge-green"><?= count($prevData) ?> EV</span>
      </div>
      <div class="card-body" style="padding:0">
        <?php if (empty($prevData)): ?>
          <div style="padding:20px;text-align:center;color:var(--text-muted);font-size:0.86rem">
            Simpan preferensi untuk melihat preview.
          </div>
        <?php else: ?>
          <div class="table-wrap" style="max-height:320px;overflow-y:auto">
            <table>
              <thead><tr><th>#</th><th>Brand</th><th>Model</th><th>Harga</th></tr></thead>
              <tbody>
                <?php foreach (array_slice($prevData,0,10) as $i=>$ev): ?>
                <tr>
                  <td><?= $i+1 ?></td>
                  <td><strong><?= clean($ev['brand']) ?></strong></td>
                  <td><?= clean($ev['model']) ?></td>
                  <td><span class="badge badge-green"><?= formatRupiahJuta($ev['harga_rp_juta']) ?></span></td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($prevData)>10): ?>
                <tr><td colspan="4" style="text-align:center;color:var(--text-muted);font-style:italic">
                  ...dan <?= count($prevData)-10 ?> kendaraan lainnya
                </td></tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

</div><!-- /.grid-2 -->

<script>
(function () {
  var f = document.getElementById('tipe') ? document.getElementById('tipe').form : null, box = document.getElementById('infoJumlah'), t;
  if (!f || !box || !window.fetch) return;
  function hitung() {
    var q = new URLSearchParams({hitung: '1'});
    ['tipe','bodi','kursi_min','anggaran_max','jumlah_alt'].forEach(function (k) { q.set(k, f.elements[k].value); });
    fetch('?' + q.toString(), {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.valid) { box.textContent = 'Anggaran belum berupa angka yang valid, jadi jumlah mobil belum dapat dihitung.'; return; }
      box.textContent = d.pesan ? d.pesan : d.n + ' mobil listrik tersedia sesuai preferensi Anda.';
    }).catch(function () {});
  }
  f.addEventListener('change', hitung);
  f.elements['anggaran_max'].addEventListener('input', function () { clearTimeout(t); t = setTimeout(hitung, 400); });
})();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>