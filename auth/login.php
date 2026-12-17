<?php
// ============================================================
// FILE: auth/login.php
// FUNGSI: Halaman login pengguna
// ============================================================
require_once __DIR__ . '/../includes/functions.php';
requireGuest();

$error = '';
$fe = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = paramTeks($_POST, 'email', '', 1000);
    $pw    = paramMentah($_POST, 'password');

    $menitTunda = $email !== '' ? sisaMenitTunda($email) : 0;

    if (!$email || !$pw) {
        $error = 'Email dan kata sandi harus diisi.';
        if (!$email) $fe['email']    = 'Alamat email belum diisi.';
        if (!$pw)    $fe['password'] = 'Kata sandi belum diisi.';
    } elseif (mb_strlen($email) > 100 || strlen($pw) > 200) {
        $error = 'Email atau kata sandi salah.';
    } elseif ($menitTunda > 0) {
        $error = "Terlalu banyak percobaan login yang gagal. Coba lagi dalam $menitTunda menit.";
    } else {
        $user = fetchOne("SELECT * FROM users WHERE email = ?", [$email], 's');
        if (!$user || !verifyPassword($pw, $user['password'])) {
            catatLoginGagal($email);
            $error = 'Email atau kata sandi salah.';
        } else {
            hapusCatatanLogin($email);
            session_regenerate_id(true);
            if (isLegacyHash($user['password'])) {
                executeQuery("UPDATE users SET password = ? WHERE id = ?",
                             [hashPassword($pw), $user['id']], 'si');
            }
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_name'] = $user['nama'];
            $_SESSION['user_role'] = $user['role'];
            // Sandi bawaan lama (dari berkas SQL versi sebelumnya) tidak boleh dipakai terus.
            if ($user['role'] === 'admin' && $pw === 'admin123') {
                $_SESSION['wajib_ganti_sandi'] = true;
            }
            header('Location: ' . APP_URL . '/pages/dashboard.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Masuk | SPK-EV</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='5' fill='%23134E6B'/%3E%3Cpath d='M18 5L8 18h7l-2 9 11-14h-7z' fill='white'/%3E%3C/svg%3E">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>

<div class="auth-wrapper">
  <div class="auth-orb auth-orb-1"></div>
  <div class="auth-orb auth-orb-2"></div>

  <!-- KIRI -->
  <div class="auth-left">
    <div class="auth-left-inner fade-up">
      <div class="auth-badge">Sistem Skripsi — AHP &amp; TOPSIS</div>
      <h1><span>Sistem Pendukung Keputusan</span> Kendaraan Listrik Terbaik</h1>
      <p>Manfaatkan kecerdasan matematika AHP & TOPSIS untuk memilih Electric Vehicle yang paling sesuai kebutuhan Anda dari puluhan pilihan tersedia.</p>
      <ul class="feature-list">
        <li><span class="fi"><?= icon('check') ?></span> Data 43 mobil listrik yang dipasarkan di Indonesia</li>
        <li><span class="fi"><?= icon('check') ?></span> Filter berdasarkan segmen, jenis penggerak, body type</li>
        <li><span class="fi"><?= icon('check') ?></span> Perhitungan AHP dengan uji konsistensi Saaty</li>
        <li><span class="fi"><?= icon('check') ?></span> Ranking TOPSIS dengan solusi ideal positif &amp; negatif</li>
        <li><span class="fi"><?= icon('check') ?></span> Simpan &amp; bandingkan hasil perhitungan</li>
      </ul>
    </div>
  </div>

  <!-- KANAN: Form Login -->
  <div class="auth-right">
    <div class="auth-form-box fade-up">
      <div class="auth-logo-row">
        <div class="auth-logo-icon"></div>
        <span class="logo-name">SPK-EV</span>
      </div>

      <h2>Selamat Datang</h2>
      <p class="subtitle">Belum punya akun? <a href="<?= APP_URL ?>/auth/register.php">Daftar gratis</a></p>

      <?php if ($error): ?>
        <div class="alert alert-danger"><?= clean($error) ?></div>
      <?php endif; ?>

      <form method="POST" action="" novalidate>
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="email">Alamat Email</label>
          <input class="form-control<?= isset($fe['email']) ? ' is-invalid' : '' ?>" type="email" id="email" name="email" maxlength="100" aria-describedby="e_email"
                 placeholder="nama@email.com"
                 value="<?= clean($_POST['email'] ?? '') ?>"
                 required autofocus>
          <div class="field-error" id="e_email" role="alert" <?= isset($fe['email']) ? '' : 'hidden' ?>><?= clean($fe['email'] ?? '') ?></div>
        </div>
        <div class="form-group">
          <label for="password">Kata Sandi</label>
          <input class="form-control<?= isset($fe['password']) ? ' is-invalid' : '' ?>" type="password" id="password" name="password" maxlength="200"
                 placeholder="Masukkan kata sandi" required aria-describedby="e_password">
          <div class="field-error" id="e_password" role="alert" <?= isset($fe['password']) ? '' : 'hidden' ?>><?= clean($fe['password'] ?? '') ?></div>
        </div>

        <div style="margin-top:22px">
          <button type="submit" class="btn btn-primary btn-lg btn-block">
            Masuk ke Sistem
          </button>
        </div>
      </form>
      <script>
      (function(){
        var f=document.querySelector('form');
        f.addEventListener('submit',function(ev){
          var bad=null;
          [['email','Alamat email belum diisi.'],['password','Kata sandi belum diisi.']].forEach(function(a){
            var el=f.elements[a[0]], e=document.getElementById('e_'+a[0]), kosong=el.value.trim()==='';
            e.textContent=kosong?a[1]:''; e.hidden=!kosong; el.classList.toggle('is-invalid',kosong);
            if(kosong&&!bad) bad=el;
          });
          if(bad){ ev.preventDefault(); bad.focus(); }
        });
      })();
      </script>

<div style="margin-top:20px;text-align:center;font-size:0.72rem;color:var(--text-muted)">
        Sistem Pendukung Keputusan Pemilihan EV<br>
        Metode AHP &amp; TOPSIS | Berbasis Web
      </div>
    </div>
  </div>
</div>

</body>
</html>
