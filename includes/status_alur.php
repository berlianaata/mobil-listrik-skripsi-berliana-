<?php
// Panel "Status Anda": menunjukkan tahap mana yang sudah selesai, alasannya, dan SATU langkah berikutnya.
// Variabel opsional: $halamanStatus (nama halaman), $statusTombol (true = tombol utama; false = tautan teks,
// dipakai di halaman yang sudah punya tombol utama sendiri agar tidak ada dua tombol utama).
$__uid = (int)($_SESSION['user_id'] ?? 0);
$__st  = statusAlur($__uid, $halamanStatus ?? '');
$__tombol = $statusTombol ?? false;
$__ikon = ['selesai' => '✓', 'belum' => '○', 'perlu' => '!'];
?>
<div class="card fade-up mb-4 status-alur" id="statusAlur">
  <div class="card-header"><h3>Status Anda</h3></div>
  <div class="card-body">
    <ul class="status-list">
      <?php foreach ($__st['langkah'] as $__l): ?>
        <li class="status-<?= $__l['status'] ?>"><span class="status-ico" aria-hidden="true"><?= $__ikon[$__l['status']] ?></span>
          <span><strong><?= clean($__l['judul']) ?>:</strong> <?= clean($__l['teks']) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <p class="status-next"><strong>Langkah berikutnya:</strong> <?= clean($__st['next']['alasan']) ?>
      <?php if ($__tombol): ?>
        <br><a class="btn btn-primary mt-2" id="btnLangkahBerikut" href="<?= APP_URL . $__st['next']['url'] ?>"><?= clean($__st['next']['label']) ?></a>
      <?php else: ?>
        <a class="status-link" href="<?= APP_URL . $__st['next']['url'] ?>"><?= clean($__st['next']['label']) ?> &rarr;</a>
      <?php endif; ?>
    </p>
  </div>
</div>
