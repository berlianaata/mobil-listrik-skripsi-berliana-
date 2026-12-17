<?php
// ============================================================
// FILE: auth/register.php
// FUNGSI: Halaman pendaftaran akun pengguna baru
// ============================================================
require_once __DIR__ . '/../includes/functions.php';
requireGuest();

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $name  = paramTeks($_POST, 'name', '', 1000);
    $email = paramTeks($_POST, 'email', '', 1000);
    $pw1   = paramMentah($_POST, 'password');
    $pw2   = paramMentah($_POST, 'password2');

    // Semua kolom diperiksa sekaligus agar pengguna melihat seluruh kesalahan di dekat kolomnya
    $fe = [];
    if ($name === '' || $email === '' || $pw1 === '' || $pw2 === '') {
        $error = 'Semua field harus diisi.';
        if ($name  === '') $fe['name']      = 'Nama lengkap belum diisi.';
        if ($email === '') $fe['email']     = 'Alamat email belum diisi.';
        if ($pw1   === '') $fe['password']  = 'Kata sandi belum diisi.';
        if ($pw2   === '') $fe['password2'] = 'Ulangi kata sandi di kolom ini.';
    }
    if ($name !== '' && (mb_strlen($name) < 2 || mb_strlen($name) > 100 || adaKarakterKontrol($name))) {
        $fe['name'] = 'Nama harus 2 sampai 100 karakter dan tidak boleh memuat karakter kontrol.';
    }
    if ($email !== '') {
        if (mb_strlen($email) > 100)                      $fe['email'] = 'Email terlalu panjang (maksimal 100 karakter).';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $fe['email'] = 'Format email tidak valid. Contoh: nama@email.com';
    }
    if ($pw1 !== '' && (strlen($pw1) < 6 || strlen($pw1) > 72)) {
        $fe['password'] = 'Kata sandi harus 6 sampai 72 karakter.';
    }
    if ($pw1 !== '' && $pw2 !== '' && $pw1 !== $pw2) {
        $fe['password2'] = 'Konfirmasi kata sandi tidak cocok dengan kata sandi di atas.';
    }
    if (!$fe) {
        $exist = fetchOne("SELECT id FROM users WHERE email = ?", [$email], 's');
        if ($exist) {
            $fe['email'] = 'Email sudah terdaftar. Silakan login.';
        } else {
            $hashed = hashPassword($pw1);
            executeQuery(
                "INSERT INTO users (nama, email, password) VALUES (?, ?, ?)",
                [$name, $email, $hashed], 'sss'
            );
            $success = 'Akun berhasil dibuat! Silakan login.';
        }
    }
    if ($fe && $error === '') $error = 'Pendaftaran belum berhasil. Periksa kolom yang ditandai merah.';
}
$fe = $fe ?? [];
function galat(array $fe, string $k): string {
    return isset($fe[$k]) ? '<div class="field-error" id="e_' . $k . '" role="alert">' . clean($fe[$k]) . '</div>' : '<div class="field-error" id="e_' . $k . '" role="alert" hidden></div>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Daftar Akun | SPK-EV</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='5' fill='%23134E6B'/%3E%3Cpath d='M18 5L8 18h7l-2 9 11-14h-7z' fill='white'/%3E%3C/svg%3E">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>

<div class="auth-wrapper">
  <div class="auth-orb auth-orb-1"></div>
  <div class="auth-orb auth-orb-2"></div>

  <!-- KIRI: Ilustrasi & Info -->
  <div class="auth-left">
    <div class="auth-left-inner fade-up">
      <div class="auth-badge">Sistem Pendukung Keputusan EV</div>
      <h1>Temukan <span>EV Terbaik</span> untuk Anda, Secara Ilmiah</h1>
      <p>Daftar dan gunakan metode AHP & TOPSIS untuk membandingkan puluhan kendaraan listrik berdasarkan kriteria yang Anda tentukan sendiri.</p>
      <ul class="feature-list">
        <li><span class="fi"><?= icon('check') ?></span> Penilaian AHP dengan matriks perbandingan berpasangan</li>
        <li><span class="fi"><?= icon('check') ?></span> Perangkingan TOPSIS berbasis solusi ideal</li>
        <li><span class="fi"><?= icon('check') ?></span> Rekomendasi EV terbaik yang personal & objektif</li>
        <li><span class="fi"><?= icon('check') ?></span> Riwayat perhitungan tersimpan untuk referensi</li>
        <li><span class="fi"><?= icon('check') ?></span> Detail perhitungan step-by-step untuk skripsi</li>
      </ul>
    </div>
  </div>

  <!-- KANAN: Form Register -->
  <div class="auth-right">
    <div class="auth-form-box fade-up">
      <div class="auth-logo-row">
        <div class="auth-logo-icon"></div>
        <span class="logo-name">SPK-EV</span>
      </div>

      <h2>Buat Akun Baru</h2>
      <p class="subtitle">Sudah punya akun? <a href="<?= APP_URL ?>/auth/login.php">Masuk di sini</a></p>

      <?php if ($error): ?>
        <div class="alert alert-danger"><?= clean($error) ?></div>
      <?php endif; ?>
      <?php if ($success): ?>
        <div class="alert alert-success"><?= clean($success) ?>
          <a href="<?= APP_URL ?>/auth/login.php" style="margin-left:8px;font-weight:600;color:inherit">Masuk</a>
        </div>
      <?php endif; ?>

      <?php if (!$success): ?>
      <form method="POST" action="" novalidate>
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="name">Nama Lengkap</label>
          <input class="form-control<?= isset($fe['name']) ? ' is-invalid' : '' ?>" type="text" id="name" name="name" maxlength="100" aria-describedby="e_name"
                 placeholder="Contoh: Budi Santoso"
                 value="<?= clean($_POST['name'] ?? '') ?>" required autofocus>
          <?= galat($fe, 'name') ?>
        </div>
        <div class="form-group">
          <label for="email">Alamat Email</label>
          <input class="form-control<?= isset($fe['email']) ? ' is-invalid' : '' ?>" type="email" id="email" name="email" maxlength="100" aria-describedby="e_email"
                 placeholder="nama@email.com"
                 value="<?= clean($_POST['email'] ?? '') ?>" required>
          <?= galat($fe, 'email') ?>
        </div>
        <div class="form-group">
          <label for="password">Kata Sandi</label>
          <input class="form-control<?= isset($fe['password']) ? ' is-invalid' : '' ?>" type="password" id="password" name="password" maxlength="72" aria-describedby="e_password"
                 placeholder="Minimal 6 karakter" required>
          <?= galat($fe, 'password') ?>
        </div>
        <div class="form-group">
          <label for="password2">Konfirmasi Kata Sandi</label>
          <input class="form-control<?= isset($fe['password2']) ? ' is-invalid' : '' ?>" type="password" id="password2" name="password2" maxlength="72" aria-describedby="e_password2"
                 placeholder="Ulangi kata sandi" required>
          <?= galat($fe, 'password2') ?>
        </div>

        <div style="margin-top:22px">
          <button type="submit" class="btn btn-primary btn-lg btn-block">
            Daftar Sekarang
          </button>
        </div>
      </form>
      <script>
      (function(){
        var f=document.querySelector('form'); if(!f) return;
        var A={name:'Nama lengkap',email:'Alamat email',password:'Kata sandi',password2:'Konfirmasi kata sandi'};
        function pesan(k,v,all){
          if(v==='') return A[k]+' belum diisi.';
          if(k==='name'&&(v.trim().length<2||v.length>100)) return 'Nama harus 2 sampai 100 karakter.';
          if(k==='email'&&!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) return 'Format email tidak valid. Contoh: nama@email.com';
          if(k==='password'&&(v.length<6||v.length>72)) return 'Kata sandi harus 6 sampai 72 karakter.';
          if(k==='password2'&&v!==all.password) return 'Konfirmasi kata sandi tidak cocok dengan kata sandi di atas.';
          return '';
        }
        function cek(k,tampil){
          var el=f.elements[k], all={password:f.elements.password.value};
          var m=pesan(k,el.value,all), e=document.getElementById('e_'+k);
          if(tampil){ e.textContent=m; e.hidden=!m; el.classList.toggle('is-invalid',!!m); }
          return m;
        }
        Object.keys(A).forEach(function(k){ f.elements[k].addEventListener('blur',function(){ if(f.elements[k].value!=='') cek(k,true); }); });
        f.addEventListener('submit',function(ev){
          var pertama=null;
          Object.keys(A).forEach(function(k){ if(cek(k,true)&&!pertama) pertama=f.elements[k]; });
          if(pertama){ ev.preventDefault(); pertama.focus(); }
        });
      })();
      </script>
      <?php endif; ?>

      <div style="margin-top:24px;text-align:center;font-size:0.75rem;color:var(--text-muted)">
        Dengan mendaftar, Anda menyetujui penggunaan data untuk keperluan analisis SPK.<br>
        <strong style="color:var(--primary)">SPK Pemilihan Kendaraan Listrik | AHP &amp; TOPSIS</strong>
      </div>
    </div>
  </div>
</div>

</body>
</html>
