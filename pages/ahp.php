<?php
// ============================================================
// FILE: pages/ahp.php
// FUNGSI: Input matriks perbandingan berpasangan AHP dan perhitungan lengkap
// ============================================================
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../classes/AHP.php';
requireLogin();

$pageTitle = 'Penilaian AHP';
$userId    = $_SESSION['user_id'];
$kriteria  = getKriteria();
$n         = count($kriteria);
$hasil     = null;
$error     = '';

// --- Ambil matriks tersimpan ---
$matriksSimpan = [];
$dbMatrix      = getMatriksAHP($userId);
foreach ($dbMatrix as $row) {
    $matriksSimpan[$row['kriteria_i']][$row['kriteria_j']] = (float)$row['nilai'];
}

// --- Bobot pakar (opsional) ---
$pakar = bobotPakar();
if ($pakar && paramTeks($_GET, 'isi') === 'pakar' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    // Hanya mengisi formulir (belum disimpan) agar pengguna dapat menyesuaikan
    $matriksSimpan = [];
    foreach ($pakar['matriks'] as $i => $baris) {
        foreach ($baris as $j => $v) $matriksSimpan[$pakar['kode'][$i]][$pakar['kode'][$j]] = $v;
    }
}

// --- PROSES SUBMIT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $ahp = new AHP(array_column($kriteria, 'kode'));

    // Bangun matriks dari POST (nilai dipakai apa adanya; tidak dipaksa/dibulatkan secara diam-diam)
    $matInput = []; $errAhp = []; $nilaiOk = []; $belum = [];
    $isian = paramDaftar($_POST, 'm');
    for ($i = 0; $i < $n; $i++) {
        $baris = paramDaftar($isian, $i);
        for ($j = $i + 1; $j < $n; $j++) {
            $mentah = paramTeks($baris, $j, '', 50);
            $label  = $kriteria[$i]['kode'] . ' dibanding ' . $kriteria[$j]['kode'];
            if ($mentah === '') { $belum[] = $kriteria[$i]['kode'] . ' vs ' . $kriteria[$j]['kode']; continue; }
            $v = parseNilaiSkala($mentah);   // desimal (0,5) atau pecahan (1/3)
            if ($v === null || $v < 0.111 - 1e-12 || $v > 9) { $errAhp[] = "$label ($mentah) harus 1–9 atau pecahan 1/2–1/9 (mis. 3, 0,5, atau 1/3)"; continue; }
            $nilaiOk[$i][$j] = $v;
        }
    }
    if ($belum) array_unshift($errAhp, 'Masih ada perbandingan yang belum diisi (' . implode(', ', $belum) . ')');
    if ($errAhp) {
        setFlash('warning', 'Penilaian belum disimpan. ' . implode('. ', $errAhp) . '.');
        foreach ($nilaiOk as $i => $baris) foreach ($baris as $j => $v) {
            $matriksSimpan[$kriteria[$i]['kode']][$kriteria[$j]['kode']] = $v;
            $matriksSimpan[$kriteria[$j]['kode']][$kriteria[$i]['kode']] = 1 / $v;
        }
    } else {
    for ($i = 0; $i < $n; $i++) {
        for ($j = 0; $j < $n; $j++) {
            $ki = $kriteria[$i]['kode'];
            $kj = $kriteria[$j]['kode'];
            if ($i === $j) {
                $matInput[$i][$j] = 1.0;
            } elseif ($j > $i) {
                $val = $nilaiOk[$i][$j];
                $matInput[$i][$j] = $val;
                $matInput[$j][$i] = 1 / $val;            // perhitungan memakai kebalikan tanpa pembulatan

                // Simpan ke DB (kolom DECIMAL(10,6) hanya untuk penyimpanan)
                saveMatriksAHP($userId, $ki, $kj, $val);
                saveMatriksAHP($userId, $kj, $ki, round(1/$val, 6));
                $matriksSimpan[$ki][$kj] = $val;
                $matriksSimpan[$kj][$ki] = round(1/$val, 6);
            }
        }
    }

    $ahp->setMatriks($matInput);
    $hasil = $ahp->hitung();

    // Simpan bobot ke DB
    $bobotArr  = $hasil['bobot'];
    $lambdaMax = $hasil['lambda_max'];
    $ci        = $hasil['CI'];
    $cr        = $hasil['CR'];
    $konsisten = $hasil['konsisten'] ? 1 : 0;

    foreach ($kriteria as $idx => $k) {
        saveBobotAHP($userId, $k['id'], $bobotArr[$idx], $lambdaMax, $ci, $cr, $konsisten);
    }

    if ($hasil['konsisten']) {
        setFlash('success', 'Penilaian Anda sudah konsisten (CR = ' . round($cr, 4) . '). Anda dapat melanjutkan ke TOPSIS.');
    } else {
        setFlash('warning', 'Penilaian Anda belum konsisten (CR = ' . round($cr, 4) . '). Silakan perbaiki beberapa perbandingan yang ditandai.');
    }
    }
}

// --- Pilihan dropdown skala Saaty (nilai yang dikirim/disimpan tetap angka Saaty 1–9 atau 1/2–1/9) ---
$kataSkala = [9 => 'mutlak lebih penting', 8 => 'hampir mutlak lebih penting', 7 => 'sangat lebih penting',
              6 => 'jelas lebih penting',  5 => 'lebih penting',             4 => 'cukup lebih penting',
              3 => 'sedikit lebih penting', 2 => 'agak lebih penting'];
// Urutan dari "kriteria baris jauh lebih penting" (9) ... "sama" (1) ... "kriteria kolom jauh lebih penting" (1/9)
function pilihanSkala(string $kodeI, string $kodeJ, array $kata): array {
    $o = [];
    for ($k = 9; $k >= 2; $k--) $o[] = [(string)$k, (float)$k, $kodeI . ' ' . $kata[$k]];
    $o[] = ['1', 1.0, 'Sama penting'];
    for ($k = 2; $k <= 9; $k++) $o[] = ['1/' . $k, 1 / $k, $kodeJ . ' ' . $kata[$k]];
    return $o;
}

// --- Ambil bobot tersimpan ---
$bobotSimpan = getBobotAHP($userId);
$stBobot     = statusBobotPengguna($userId);
$tidakKonsisten = $stBobot['ada'] && !$stBobot['konsisten'];

// Saran revisi (petunjuk saja) bila penilaian tersimpan belum konsisten
$saran = []; $saranSel = [];
if ($tidakKonsisten) {
    $bobotKode = [];
    foreach ($bobotSimpan as $b) $bobotKode[$b['kode']] = (float)$b['bobot'];
    $saran = saranRevisiAHP($matriksSimpan, $bobotKode, array_column($kriteria, 'kode'));
    foreach ($saran as $sr) $saranSel[$sr['i'] . '_' . $sr['j']] = $sr;
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>

<!-- STEP NAV -->
<div class="step-nav fade-up mb-4">
  <div class="step-item done"><div class="step-num"><?= icon('check') ?></div><div class="step-label">Preferensi</div></div>
  <div class="step-item active"><div class="step-num">2</div><div class="step-label">Penilaian AHP</div></div>
  <div class="step-item"><div class="step-num">3</div><div class="step-label">Hitung TOPSIS</div></div>
  <div class="step-item"><div class="step-num">4</div><div class="step-label">Hasil</div></div>
</div>

<?php $halamanStatus = 'ahp'; $statusTombol = false; include __DIR__ . '/../includes/status_alur.php'; ?>

<!-- INFO BOX -->
<div class="info-box fade-up">
  <strong>Mana yang lebih penting bagi Anda?</strong> Ada 10 perbandingan, dijawab satu per satu (dua kriteria sekaligus).
  Contoh <strong><?= clean($kriteria[0]['kode']) ?> vs <?= clean($kriteria[1]['kode']) ?></strong> (<?= clean($kriteria[0]['nama']) ?> dengan <?= clean($kriteria[1]['nama']) ?>):
  pilih <em><?= clean($kriteria[0]['kode']) ?> lebih penting</em> bila <?= clean($kriteria[0]['nama']) ?> menurut Anda lebih utama, atau <em>Sama penting</em> bila setara.
</div>

<?php if ($tidakKonsisten): ?>
<!-- PENILAIAN BELUM KONSISTEN -->
<div class="card fade-up mb-4" id="saranRevisi" style="border-left:4px solid #c2410c">
  <div class="card-header"><h3>Penilaian terakhir Anda belum konsisten</h3>
    <span class="badge badge-red">CR = <?= formatAngka($stBobot['cr'], 4) ?> (batas 0,1)</span></div>
  <div class="card-body" style="font-size:.9rem;line-height:1.7">
    <p>Penilaian Anda belum konsisten: ada jawaban yang saling bertentangan. Perbaiki beberapa perbandingan yang ditandai, agar bisa lanjut ke TOPSIS.</p>
    <?php if ($saran): ?>
    <p style="margin-top:8px">Ubah kotak <span style="color:#c2410c;font-weight:700">oranye</span> di bawah, lalu klik <strong>Hitung Ulang AHP</strong>. Yang paling perlu ditinjau:</p>
    <?php foreach ($saran as $sr): $kk = $kriteria[$sr['i']]; $kl = $kriteria[$sr['j']];
          $now = jelaskanNilaiSkala((float)$sr['isian'], $kk['nama'], $kl['nama']);
          $sug = jelaskanNilaiSkala((float)$sr['saran'], $kk['nama'], $kl['nama']); ?>
    <div style="margin:10px 0;padding:10px 12px;background:#fff7ed;border-radius:8px">
      <strong><?= clean($sr['ki']) ?> × <?= clean($sr['kj']) ?> — <?= clean($kk['nama']) ?> dibandingkan <?= clean($kl['nama']) ?></strong>
      <ul style="margin:4px 0 0 18px">
        <li>Nilai saat ini: <?= clean($now['label']) ?></li>
        <li>Saran: <strong><?= clean($sug['label']) ?></strong></li>
        <li>Penjelasan: <?= clean($sug['arti']) ?></li>
      </ul>
    </div>
    <?php endforeach; ?>
    <p class="text-muted" style="font-size:.78rem;margin-top:6px">Saran ini hanya petunjuk dan tidak mengubah jawaban Anda. Pilih sendiri nilainya di kotak oranye, lalu klik Hitung Ulang AHP.</p>
    <?php endif; ?>
    <p style="margin-top:10px"><a href="<?= APP_URL ?>/pages/hasil.php?sumber=pakar" style="font-weight:600">Atau lihat rekomendasi pakar</a></p>
  </div>
</div>
<?php endif; ?>

<!-- BOBOT PAKAR -->
<div class="card fade-up mb-4">
  <div class="card-header"><h3>Rekomendasi Pakar</h3>
    <?php if ($pakar): ?><span class="badge badge-green"><?= (int)$pakar['K'] ?> responden ahli</span><?php endif; ?>
  </div>
  <div class="card-body">
  <?php if ($pakar): ?>
    <p style="font-size:.88rem;margin-bottom:12px">
      Jika kesulitan menilai, Anda dapat memakai bobot dari para pakar. Anda juga boleh mengisi penilaian sendiri di bawah;
      halaman <strong>Hasil</strong> akan menampilkan <strong>dua rekomendasi</strong>, yaitu versi pakar dan versi Anda.
    </p>
    <div class="table-wrap"><table>
      <thead><tr><?php foreach ($kriteria as $k): ?><th><?= clean($k['kode']) ?> <span class="text-muted" style="font-weight:400;font-size:.72rem"><?= clean($k['nama']) ?></span></th><?php endforeach; ?></tr></thead>
      <tbody><tr><?php foreach ($pakar['hasil']['bobot'] as $w): ?><td><strong style="color:var(--primary)"><?= formatPersen($w) ?></strong></td><?php endforeach; ?></tr></tbody>
    </table></div>
    <p class="text-muted" style="font-size:.78rem;margin-top:8px">Bobot pakar = rata-rata geometrik bobot responden yang konsisten (CR ≤ 0,1), menurut Teknomo (2006).</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
      <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/pages/hasil.php?sumber=pakar">Lihat Rekomendasi Pakar</a>
      <a class="btn btn-outline btn-sm" href="?isi=pakar#formAHP">Mulai dari Bobot Pakar, lalu Sesuaikan</a>
    </div>
  <?php else: ?>
    <p class="text-muted" style="font-size:.88rem">Bobot pakar belum tersedia. Silakan isi penilaian Anda sendiri pada formulir di bawah.</p>
  <?php endif; ?>
  </div>
</div>

<!-- SKALA SAATY -->
<div class="card fade-up mb-4">
  <div class="card-header"><h3>Referensi Skala Perbandingan Saaty</h3></div>
  <div class="card-body">
    <div class="saaty-ref">
      <div class="saaty-item"><div class="num">1</div><div class="desc">Sama Penting</div></div>
      <div class="saaty-item"><div class="num">2</div><div class="desc">Di antara 1&amp;3</div></div>
      <div class="saaty-item"><div class="num">3</div><div class="desc">Sedikit Lebih Penting</div></div>
      <div class="saaty-item"><div class="num">4</div><div class="desc">Di antara 3&amp;5</div></div>
      <div class="saaty-item"><div class="num">5</div><div class="desc">Lebih Penting</div></div>
      <div class="saaty-item"><div class="num">6</div><div class="desc">Di antara 5&amp;7</div></div>
      <div class="saaty-item"><div class="num">7</div><div class="desc">Sangat Lebih Penting</div></div>
      <div class="saaty-item"><div class="num">8</div><div class="desc">Di antara 7&amp;9</div></div>
      <div class="saaty-item"><div class="num">9</div><div class="desc">Mutlak Lebih Penting</div></div>
    </div>
    <p style="font-size:0.78rem;color:var(--text-muted);margin-top:10px">
      Angka di atas adalah nilai skala Saaty yang tercatat di balik pilihan Anda. Bila kriteria <em>kolom</em> yang lebih penting,
      nilainya pecahan kebalikannya (misalnya 1/3 berarti kriteria kolom sedikit lebih penting, sama kuatnya dengan 3 untuk arah sebaliknya).
    </p>
  </div>
</div>

<!-- FORM MATRIKS AHP -->
<div class="card fade-up mb-4">
  <div class="card-header">
    <h3>Matriks Perbandingan Berpasangan</h3>
    <span class="badge badge-blue">Ordo <?= $n ?>×<?= $n ?></span>
  </div>
  <div class="card-body">
    <form method="POST" action="" id="formAHP" data-uid="<?= (int)$userId ?>" data-baru="<?= $hasil ? 1 : 0 ?>">
      <?= csrf_field() ?>
      <div class="ahp-progress" role="status" aria-live="polite">
        <div id="ahpProgTeks" style="font-size:.88rem;font-weight:600;margin-bottom:6px">Terisi 0 dari 10 perbandingan</div>
        <div class="progress-bar"><div class="progress-fill" id="ahpProgBar" style="width:0%"></div></div>
      </div>
      <!-- Mode bertahap (aktif oleh JavaScript); tabel di bawah tetap menjadi sumber data yang dikirim -->
      <div id="wiz" class="wiz" hidden>
        <div id="wizStep">
          <div class="wiz-top"><span id="wizCount" class="wiz-count">Perbandingan 1 dari 10</span></div>
          <div class="progress-bar"><div class="progress-fill" id="wizBar" style="width:0%"></div></div>
          <p class="wiz-q">Mana yang lebih penting bagi Anda?</p>
          <div class="wiz-pair">
            <div class="wiz-crit"><span class="kri-kode" id="wizKa"></span><span class="kri-nama" id="wizNa"></span></div>
            <div class="wiz-vs">dibandingkan</div>
            <div class="wiz-crit"><span class="kri-kode" id="wizKb"></span><span class="kri-nama" id="wizNb"></span></div>
          </div>
          <label for="wizSel" class="wiz-label">Pilih tingkat kepentingan</label>
          <select id="wizSel" class="matrix-select wiz-select" aria-describedby="wizArti"></select>
          <div id="wizArti" class="wiz-arti" aria-live="polite"></div>
          <p class="text-muted wiz-hint">Pilih <em>Sama penting</em> bila setara. Makin besar angkanya, makin kuat perbedaannya.</p>
          <div class="wiz-nav">
            <button type="button" class="btn btn-outline" id="wizPrev">Sebelumnya</button>
            <button type="button" class="btn btn-primary" id="wizNext" disabled>Selanjutnya</button>
          </div>
        </div>
        <div id="wizSum" hidden>
          <p class="wiz-q">Ringkasan jawaban Anda</p>
          <p class="text-muted wiz-hint" style="margin-top:0">Periksa jawaban Anda. Klik <strong>Ubah</strong> untuk memperbaiki, lalu tekan tombol hitung.</p>
          <ol id="wizList" class="wiz-list"></ol>
          <div class="wiz-nav"><button type="button" class="btn btn-outline" id="wizBack">Sebelumnya</button></div>
        </div>
        <p class="wiz-switch"><a href="#" id="wizTabel">Tampilkan semua perbandingan dalam tabel</a></p>
      </div>
      <p class="wiz-switch" id="wizBalik" hidden><a href="#" id="wizKembali">Isi satu per satu</a></p>

      <div class="table-wrap" id="ahpTabel">
        <table class="matrix-table">
          <thead>
            <tr>
              <th class="kri-head kri-head-row">Kriteria</th>
              <?php foreach ($kriteria as $k): ?>
                <th class="kri-head">
                  <span class="kri-kode"><?= clean($k['kode']) ?></span>
                  <span class="kri-nama"><?= clean($k['nama']) ?></span>
                </th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($kriteria as $i => $ki): ?>
            <tr>
              <td class="kri-head kri-head-row">
                <span class="kri-kode"><?= clean($ki['kode']) ?></span>
                <span class="kri-nama"><?= clean($ki['nama']) ?></span>
              </td>
              <?php foreach ($kriteria as $j => $kj): ?>
                <?php
                  $savedVal = $matriksSimpan[$ki['kode']][$kj['kode']] ?? null;
                ?>
                <td>
                  <?php if ($i === $j): ?>
                    <div class="cell-diagonal">1</div>
                    <input type="hidden" name="m[<?=$i?>][<?=$j?>]" value="1">
                  <?php elseif ($j > $i): ?>
                    <?php
                      $kosongAwal = !($savedVal !== null && $savedVal > 0);   // belum pernah dinilai: kosong, bukan "1" diam-diam
                      $nilaiAwal = $kosongAwal ? 1.0 : (float)$savedVal;
                      $opsi = pilihanSkala($ki['kode'], $kj['kode'], $kataSkala);
                      $ada = false;
                      foreach ($opsi as $op) if (abs($op[1] - $nilaiAwal) < 1e-3) { $ada = true; break; }
                      if ($kosongAwal) $ada = true;
                    ?>
                    <div class="cell-cap"><?= clean($ki['kode']) ?> vs <?= clean($kj['kode']) ?></div>
                    <select class="matrix-input matrix-select<?= isset($saranSel[$i.'_'.$j]) ? ' saran' : '' ?>"
                            name="m[<?=$i?>][<?=$j?>]" id="m_<?=$i?>_<?=$j?>"
                            data-ki="<?= clean($ki['kode']) ?>" data-kj="<?= clean($kj['kode']) ?>"
                            data-ni="<?= clean($ki['nama']) ?>" data-nj="<?= clean($kj['nama']) ?>"
                            aria-describedby="n_<?=$i?>_<?=$j?>"
                            aria-label="Perbandingan <?= clean($ki['nama']) ?> dengan <?= clean($kj['nama']) ?>">
                      <option value=""<?= $kosongAwal ? ' selected' : '' ?> disabled>Pilih…</option>
                      <?php foreach ($opsi as $op): $sel = !$kosongAwal && $ada && abs($op[1] - $nilaiAwal) < 1e-3; ?>
                        <option value="<?= clean($op[0]) ?>"<?= $sel ? ' selected' : '' ?>><?= clean($op[2]) ?></option>
                      <?php endforeach; ?>
                      <?php if (!$ada): /* nilai tersimpan di luar skala bulat (mis. hasil rata-rata pakar) tetap dipertahankan */ ?>
                        <option value="<?= clean(rtrim(rtrim(sprintf('%.6f', $nilaiAwal), '0'), '.')) ?>" selected>Nilai khusus: <?= clean(tampilNilaiSkala($nilaiAwal)) ?></option>
                      <?php endif; ?>
                    </select>
                    <div class="cell-note" id="n_<?=$i?>_<?=$j?>"></div>
                  <?php else: ?>
                    <div class="cell-lower" id="r_<?=$i?>_<?=$j?>">
                      <?= ($savedVal !== null && $savedVal != 0)
                            ? clean(tampilNilaiSkala((float)$savedVal))
                            : '1/x' ?>
                    </div>
                    <input type="hidden" name="m[<?=$i?>][<?=$j?>]"
                           id="h_<?=$i?>_<?=$j?>"
                           value="<?= $savedVal ? formatAngka($savedVal,6) : '1' ?>">
                  <?php endif; ?>
                </td>
              <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div style="display:flex;gap:10px;margin-top:22px;flex-wrap:wrap" id="aksiAHP">
        <?php $siapLanjut = $hasil ? !empty($hasil['konsisten']) : ($stBobot['ada'] && $stBobot['konsisten']); ?>
        <button type="submit" class="btn <?= $siapLanjut ? 'btn-outline' : 'btn-primary btn-lg' ?>" id="btnHitungAHP">
          <?= $stBobot['ada'] ? 'Hitung Ulang AHP' : 'Hitung Bobot AHP' ?>
        </button>
        <button type="button" class="btn btn-outline" onclick="resetMatrix()">
          Reset Matriks
        </button>
        <button type="button" class="btn btn-outline" onclick="isiContoh()">
          Isi Contoh Nilai
        </button>
      </div>
      <p class="text-muted" style="font-size:.8rem;margin-top:10px">Tombol <strong>Lanjut ke TOPSIS</strong> muncul setelah penilaian konsisten.</p>
    </form>
  </div>
</div>

<!-- HASIL AHP (setelah submit) -->
<?php if ($hasil): ?>
<div class="card fade-up mb-4" id="hasilAHP">
  <div class="card-header">
    <h3>Hasil Perhitungan AHP</h3>
    <?= badgeKonsisten($hasil['CR']) ?>
  </div>
  <div class="card-body">

    <!-- Uji Konsistensi Box -->
    <div class="cr-box <?= $hasil['konsisten'] ? 'ok' : 'bad' ?>">
      <div class="cr-icon"><?= icon($hasil['konsisten'] ? 'check' : 'alert') ?></div>
      <div class="cr-text">
        <div class="cr-title"><?= $hasil['konsisten'] ? 'Penilaian Anda sudah konsisten. Anda dapat melanjutkan ke TOPSIS.' : 'Penilaian Anda belum konsisten. Silakan perbaiki beberapa perbandingan yang ditandai.' ?></div>
        <div class="cr-detail">
          λ_max = <strong><?= $hasil['lambda_max'] ?></strong> |
          CI = <strong><?= $hasil['CI'] ?></strong> |
          RI = <strong><?= $hasil['RI'] ?></strong> |
          CR = <strong><?= $hasil['CR'] ?></strong>
          
        </div>
      </div>
    </div>

    <!-- Tabulasi langkah -->
    <div class="tab-nav mb-3">
      <button class="tab-btn active" onclick="showTab('tab-bobot',this)">Bobot Prioritas</button>
      <button class="tab-btn" onclick="showTab('tab-normal',this)">Matriks Normalisasi</button>
      <button class="tab-btn" onclick="showTab('tab-steps',this)">Detail Langkah</button>
    </div>

    <!-- Tab: Bobot -->
    <div id="tab-bobot" class="tab-pane active">
      <div class="bobot-grid">
        <?php foreach ($kriteria as $idx => $k): ?>
        <div class="bobot-card">
          <div class="kode"><?= clean($k['kode']) ?></div>
          <div class="nama"><?= clean($k['nama']) ?></div>
          <div style="display:flex;align-items:flex-end;gap:8px;margin-top:6px">
            <div class="val"><?= formatAngka($hasil['bobot'][$idx], 4) ?></div>
            <div class="pct">(<?= formatPersen($hasil['bobot'][$idx]) ?>)</div>
            <?= badgeTipe($k['tipe']) ?>
          </div>
          <div class="progress-bar mt-2">
            <div class="progress-fill" style="width:<?= round($hasil['bobot'][$idx]*100, 2) ?>%"></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Tab: Matriks Normalisasi -->
    <div id="tab-normal" class="tab-pane">
      <p class="text-sm text-muted mb-3">r_ij = a_ij / Σ(kolom_j)</p>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Kriteria</th>
              <?php foreach ($kriteria as $k): ?><th><?= clean($k['kode']) ?></th><?php endforeach; ?>
              <th>Bobot (w_i)</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($hasil['matriks_normal'] as $i => $baris): ?>
            <tr>
              <td><strong><?= clean($kriteria[$i]['kode']) ?></strong></td>
              <?php foreach ($baris as $val): ?>
                <td><?= formatAngka($val, 4) ?></td>
              <?php endforeach; ?>
              <td><strong style="color:var(--primary)"><?= formatAngka($hasil['bobot'][$i], 4) ?></strong></td>
            </tr>
            <?php endforeach; ?>
            <!-- Jumlah kolom -->
            <tr style="background:#F8FAFC">
              <td><strong>Jumlah Kolom</strong></td>
              <?php foreach ($hasil['jumlah_kolom'] as $jk): ?>
                <td><strong><?= formatAngka($jk, 4) ?></strong></td>
              <?php endforeach; ?>
              <td><strong style="color:var(--success)"><?= formatAngka(array_sum($hasil['bobot']),4) ?></strong></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Tab: Detail Langkah -->
    <div id="tab-steps" class="tab-pane">
      <div class="calc-step">
        <div class="calc-step-head"><div class="calc-step-num">1</div><div class="calc-step-title">Matriks Perbandingan Berpasangan (A)</div></div>
        <div class="calc-step-body">
          <div class="formula-box">a_ij = tingkat kepentingan kriteria-i terhadap kriteria-j (Skala Saaty 1-9)
Diagonal: a_ii = 1 | Simetri: a_ji = 1/a_ij</div>
          <div class="table-wrap"><table>
            <thead><tr><th>Kriteria</th><?php foreach($kriteria as $k): ?><th><?=clean($k['kode'])?></th><?php endforeach; ?></tr></thead>
            <tbody>
              <?php foreach ($hasil['matriks'] as $i => $baris): ?>
              <tr><td><strong><?=clean($kriteria[$i]['kode'])?></strong></td>
              <?php foreach($baris as $j=>$v): ?>
                <td <?=$i===$j?'style="background:rgba(0,200,150,0.1);font-weight:800"':''?>><?=formatAngka($v,3)?></td>
              <?php endforeach; ?></tr>
              <?php endforeach; ?>
            </tbody>
          </table></div>
        </div>
      </div>
      <div class="calc-step">
        <div class="calc-step-head"><div class="calc-step-num">2</div><div class="calc-step-title">Hitung λ_max, CI, CR</div></div>
        <div class="calc-step-body">
          <div class="formula-box">λ_max = Σ (jumlah kolom_j × w_j)  (Teknomo, 2006)
CI    = (λ_max − n) / (n − 1)  =  (<?=$hasil['lambda_max']?> − <?=$n?>) / (<?=$n?> − 1)  =  <?=$hasil['CI']?>
RI    = <?=$hasil['RI']?>  (Tabel Random Index Saaty, n=<?=$n?>)
CR    = CI / RI  =  <?=$hasil['CI']?> / <?=$hasil['RI']?>  =  <?=$hasil['CR']?>

<?= $hasil['konsisten'] ? 'CR = '.$hasil['CR'].' ≤ 0.1  →  Matriks KONSISTEN' : 'CR = '.$hasil['CR'].' > 0.1  →  Matriks TIDAK KONSISTEN' ?></div>
        </div>
      </div>
    </div>

    <?php if ($hasil['konsisten']): ?>
    <div style="margin-top:20px;padding-top:20px;border-top:1px solid var(--border);text-align:right">
      <a href="<?= APP_URL ?>/pages/topsis.php" class="btn btn-primary btn-lg">
        Lanjut ke Perhitungan TOPSIS 
      </a>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<!-- BOBOT TERSIMPAN (jika sudah ada) -->
<?php if (!empty($bobotSimpan) && !$hasil): ?>
<div class="card fade-up">
  <div class="card-header">
    <h3>Bobot AHP Tersimpan</h3>
    <?= badgeKonsisten($bobotSimpan[0]['cr']) ?>
  </div>
  <div class="card-body">
    <div class="bobot-grid mb-4">
      <?php foreach ($bobotSimpan as $b): ?>
      <div class="bobot-card">
        <div class="kode"><?= clean($b['kode']) ?></div>
        <div class="nama"><?= clean($b['nama']) ?></div>
        <div style="display:flex;align-items:flex-end;gap:8px;margin-top:6px">
          <div class="val"><?= formatAngka($b['bobot'], 4) ?></div>
          <div class="pct">(<?= formatPersen($b['bobot']) ?>)</div>
          <?= badgeTipe($b['tipe']) ?>
        </div>
        <div class="progress-bar mt-2">
          <div class="progress-fill" style="width:<?= round($b['bobot']*100, 2) ?>%"></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php if ($stBobot['konsisten']): ?>
    <div style="text-align:right">
      <a href="<?= APP_URL ?>/pages/topsis.php" class="btn btn-primary">
        Lanjut ke TOPSIS
      </a>
    </div>
    <?php else: ?>
    <p class="text-muted" style="font-size:.85rem;margin-top:6px">
      Bobot ini <strong>belum bisa dipakai</strong> karena penilaian belum konsisten (CR &gt; 0,1). Perbaiki kotak yang ditandai oranye pada matriks di atas,
      lalu klik <strong>Hitung Ulang AHP</strong>.
    </p>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<script>
// --- Penilaian berpasangan: terima desimal (0,5) atau pecahan (1/3) ---
const KODE_KRITERIA = <?= json_encode(array_column($kriteria, 'kode'), JSON_UNESCAPED_UNICODE) ?>;

function bacaNilai(teks) {
  const t = String(teks).replace(/\s+/g, '').replace(/,/g, '.');
  let v;
  if (/^\d*\.?\d+$/.test(t)) v = parseFloat(t);
  else if (/^\d*\.?\d+\/\d*\.?\d+$/.test(t)) { const p = t.split('/'); v = parseFloat(p[0]) / parseFloat(p[1]); }
  else return null;
  return (isFinite(v) && v > 0) ? v : null;
}
// Tampilan: 3, 1/3, atau desimal 3 angka.
function tampilNilai(v) {
  const r = Math.round(v);
  if (Math.abs(v - r) < 1e-6 && r >= 1) return String(r);
  const k = Math.round(1 / v);
  if (Math.abs(1 / v - k) < 1e-4 && k >= 2) return '1/' + k;
  return v.toFixed(3);
}

function updateRecipr(i, j) {
  const inp  = document.getElementById('m_' + i + '_' + j);
  const note = document.getElementById('n_' + i + '_' + j);
  const v = bacaNilai(inp.value);
  const display = document.getElementById('r_' + j + '_' + i);
  const hidden  = document.getElementById('h_' + j + '_' + i);
  if (inp.value === '') {          // belum dipilih: netral, bukan galat
    inp.classList.remove('invalid');
    if (display) display.textContent = '1/x';
    if (note) { note.textContent = 'Belum dipilih'; note.className = 'cell-note'; }
    updateProgres();
    return;
  }
  if (v === null || v < 0.111 - 1e-9 || v > 9) {
    inp.classList.add('invalid');
    if (note) { note.textContent = 'Pilih salah satu pilihan'; note.className = 'cell-note bad'; }
    return;
  }
  inp.classList.remove('invalid');
  if (display) display.textContent = tampilNilai(1 / v);
  if (hidden)  hidden.value = (1 / v).toFixed(6);
  if (note) {
    if (Math.abs(v - 1) < 1e-6)  { note.textContent = 'Nilai 1'; }
    else if (v > 1)              { note.textContent = KODE_KRITERIA[i] + ' lebih penting · nilai ' + tampilNilai(v); }
    else                         { note.textContent = KODE_KRITERIA[j] + ' lebih penting · nilai ' + tampilNilai(v); }
    note.className = 'cell-note';
  }
  updateProgres();
}

function updateProgres() {
  const sel = document.querySelectorAll('.matrix-input');
  let terisi = 0;
  sel.forEach(x => { if (x.value !== '' && bacaNilai(x.value) !== null) terisi++; });
  const total = sel.length;
  const t = document.getElementById('ahpProgTeks'), b = document.getElementById('ahpProgBar');
  if (t) t.textContent = terisi >= total ? 'Semua ' + total + ' perbandingan sudah terisi. Tekan tombol hitung.' : 'Terisi ' + terisi + ' dari ' + total + ' perbandingan';
  if (b) b.style.width = (total ? Math.round(terisi / total * 100) : 0) + '%';
}

// Inisialisasi semua kotak saat halaman dimuat, dan saat diubah
document.querySelectorAll('.matrix-input').forEach(inp => {
  const [, i, j] = inp.id.split('_').map(Number);
  inp.addEventListener('input',  () => updateRecipr(i, j));
  inp.addEventListener('change', () => updateRecipr(i, j));
  updateRecipr(i, j);
});

// Reset matriks
function resetMatrix() {
  if (!confirm('Kosongkan semua pilihan?')) return;
  document.querySelectorAll('.matrix-input').forEach(inp => {
    inp.value = '';
    inp.dispatchEvent(new Event('change'));
  });
}

// Isi contoh nilai (konsisten, CR ≈ 0,02)
function isiContoh() {
  // Contoh matriks 5×5 yang konsisten
  const contoh = {
    '0_1': 2, '0_2': 3, '0_3': 4, '0_4': 5,
    '1_2': 2, '1_3': 3, '1_4': 4,
    '2_3': 2, '2_4': 3,
    '3_4': 2
  };
  Object.entries(contoh).forEach(([key, val]) => {
    const inp = document.getElementById('m_' + key);
    if (inp) {
      inp.value = val;
      inp.dispatchEvent(new Event('change'));
    }
  });
}

// Tab handling
function showTab(tabId, btn) {
  document.querySelectorAll('.tab-pane').forEach(t => t.classList.remove('active'));
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById(tabId)?.classList.add('active');
  btn.classList.add('active');
}

// Scroll ke hasil
<?php if ($hasil): ?>
document.getElementById('hasilAHP')?.scrollIntoView({behavior:'smooth', block:'start'});
<?php endif; ?>
</script>

<script>
// --- Pengisian bertahap: satu pasangan per tampilan. Data tetap dikirim lewat 10 kotak pilihan di tabel (urutan & nilai sama). ---
(function () {
  const form = document.getElementById('formAHP'), wiz = document.getElementById('wiz');
  if (!form || !wiz) return;
  const sels = Array.from(form.querySelectorAll('select.matrix-input'));   // urutan DOM = urutan pasangan C1-C2 ... C4-C5
  const N = sels.length;
  const KATA = {9:'mutlak lebih penting',8:'hampir mutlak lebih penting',7:'sangat lebih penting',6:'jelas lebih penting',5:'lebih penting',4:'cukup lebih penting',3:'sedikit lebih penting',2:'agak lebih penting'};
  const $ = id => document.getElementById(id);
  const tabel = $('ahpTabel'), aksi = $('aksiAHP'), btnHitung = $('btnHitungAHP'), balik = $('wizBalik');
  let idx = 0, modeTabel = false;
  const kunci = 'ahpDraft_' + (form.dataset.uid || '0');

  // --- draf jawaban sementara (sessionStorage): hanya membantu saat muat ulang di tab yang sama, bukan penyimpanan permanen ---
  function simpanDraf() { try { sessionStorage.setItem(kunci, JSON.stringify(sels.map(x => x.value))); } catch (e) {} }
  function muatDraf() {
    try {
      if (form.dataset.baru === '1') { sessionStorage.removeItem(kunci); return; }   // baru dihitung: jawaban sudah tersimpan di server
      const d = JSON.parse(sessionStorage.getItem(kunci) || 'null');
      if (Array.isArray(d) && d.length === N) d.forEach((v, k) => {
        if (v !== '' && Array.from(sels[k].options).some(o => o.value === v) && sels[k].value !== v) { sels[k].value = v; sels[k].dispatchEvent(new Event('change')); }
      });
    } catch (e) {}
  }

  function terisi(k) { return sels[k].value !== '' && bacaNilai(sels[k].value) !== null; }
  function semuaTerisi() { return sels.every((_, k) => terisi(k)); }
  function arti(k) {
    const s = sels[k], ni = s.dataset.ni, nj = s.dataset.nj, v = bacaNilai(s.value);
    if (v === null) return '';
    if (Math.abs(v - 1) < 1e-3) return ni + ' dan ' + nj + ' dianggap sama penting.';
    const besar = v > 1 ? v : 1 / v, kk = Math.round(besar);
    if (kk < 2 || kk > 9 || Math.abs(besar - kk) > 1e-3) return 'Nilai khusus; pilih salah satu pilihan yang tersedia.';
    return v > 1 ? ni + ' dianggap ' + KATA[kk] + ' dibandingkan ' + nj + '.' : nj + ' dianggap ' + KATA[kk] + ' dibandingkan ' + ni + '.';
  }
  function labelJawaban(k) { const s = sels[k]; return s.options[s.selectedIndex] ? s.options[s.selectedIndex].text : ''; }

  function tampilLangkah() {
    $('wizStep').hidden = false; $('wizSum').hidden = true;
    const s = sels[idx];
    $('wizCount').textContent = 'Perbandingan ' + (idx + 1) + ' dari ' + N;
    $('wizBar').style.width = Math.round((idx + 1) / N * 100) + '%';
    $('wizKa').textContent = s.dataset.ki; $('wizNa').textContent = s.dataset.ni;
    $('wizKb').textContent = s.dataset.kj; $('wizNb').textContent = s.dataset.nj;
    const w = $('wizSel'); w.innerHTML = s.innerHTML; w.value = s.value;    // pilihan & penjelasan sama persis dengan dropdown tabel
    $('wizArti').textContent = arti(idx);
    $('wizPrev').disabled = idx === 0;
    $('wizNext').textContent = idx === N - 1 ? 'Lihat Ringkasan' : 'Selanjutnya';
    $('wizNext').disabled = !terisi(idx);
    btnHitung.hidden = true;
  }
  function tampilRingkasan() {
    $('wizStep').hidden = true; $('wizSum').hidden = false;
    const ol = $('wizList'); ol.innerHTML = '';
    sels.forEach((s, k) => {
      const li = document.createElement('li'); if (s.classList.contains('saran')) li.className = 'saran';
      const t = document.createElement('div'); t.className = 'wiz-item';
      const a = document.createElement('div');
      a.innerHTML = '<strong></strong><br><span></span>';
      a.firstChild.textContent = s.dataset.ki + ' ' + s.dataset.ni + ' vs ' + s.dataset.kj + ' ' + s.dataset.nj + (s.classList.contains('saran') ? '  (perlu ditinjau)' : '');
      a.lastChild.textContent = terisi(k) ? arti(k) + ' [' + labelJawaban(k) + ']' : 'Belum dijawab';
      const b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-outline btn-sm'; b.textContent = 'Ubah';
      b.addEventListener('click', () => { idx = k; render(); });
      t.appendChild(a); t.appendChild(b); li.appendChild(t); ol.appendChild(li);
    });
    btnHitung.hidden = false;
  }
  function render() {
    if (modeTabel) return;
    if (idx >= N) { if (!semuaTerisi()) { idx = sels.findIndex((_, k) => !terisi(k)); tampilLangkah(); return; } tampilRingkasan(); } else tampilLangkah();
  }
  function setMode(tab) {
    modeTabel = tab; wiz.hidden = tab; balik.hidden = !tab; tabel.hidden = !tab;
    form.classList.toggle('wiz-on', !tab);
    btnHitung.hidden = !tab ? true : false;
    if (!tab) { idx = semuaTerisi() ? N : Math.max(0, sels.findIndex((_, k) => !terisi(k))); render(); }
  }

  $('wizSel').addEventListener('change', e => {
    const s = sels[idx]; s.value = e.target.value; s.dispatchEvent(new Event('change', {bubbles: true}));
    $('wizArti').textContent = arti(idx); $('wizNext').disabled = !terisi(idx);
  });
  $('wizPrev').addEventListener('click', () => { if (idx > 0) { idx--; render(); } });
  $('wizNext').addEventListener('click', () => { if (!terisi(idx)) return; idx++; render(); });
  $('wizBack').addEventListener('click', () => { idx = N - 1; render(); });
  $('wizTabel').addEventListener('click', e => { e.preventDefault(); setMode(true); });
  $('wizKembali').addEventListener('click', e => { e.preventDefault(); setMode(false); });
  sels.forEach(s => s.addEventListener('change', () => { simpanDraf(); if (!modeTabel && idx < N) { $('wizArti').textContent = arti(idx); $('wizNext').disabled = !terisi(idx); } }));
  // Isi Contoh / Kosongkan mengubah banyak kotak sekaligus: segarkan tampilan bertahap
  let massal = false;
  window.addEventListener('load', () => ['isiContoh', 'resetMatrix'].forEach(n => { const f = window[n]; if (typeof f === 'function') window[n] = function () { massal = true; try { return f.apply(this, arguments); } finally { massal = false; } }; }));
  const asli = window.updateProgres; window.updateProgres = function () { asli && asli(); if (!modeTabel) { if (idx >= N && !semuaTerisi()) idx = 0; else if (massal && semuaTerisi()) idx = N; render(); } };

  // Awal: jawaban dari server/draf; tampilkan langkah pertama yang belum dijawab, atau ringkasan bila lengkap
  muatDraf();
  tabel.hidden = true; wiz.hidden = false; form.classList.add('wiz-on');
  idx = semuaTerisi() ? N : Math.max(0, sels.findIndex((_, k) => !terisi(k)));
  render();
})();
</script>
<?php if ($tidakKonsisten && $_SERVER['REQUEST_METHOD'] === 'POST'): ?>

<script>document.getElementById('saranRevisi')?.scrollIntoView({behavior:'smooth',block:'center'});</script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
