# SPK-EV: Sistem Pendukung Keputusan Pemilihan Mobil Listrik

Sistem Pendukung Keputusan berbasis web untuk rekomendasi pemilihan mobil listrik berbaterai (BEV)
di Indonesia, menggunakan metode AHP (pembobotan kriteria) dan TOPSIS (perangkingan alternatif).
Dibangun dengan PHP dan MySQL.

Judul skripsi: Sistem Pendukung Keputusan Berbasis Web untuk Rekomendasi Pemilihan Mobil Listrik
Menggunakan Metode AHP dan TOPSIS.

## Struktur folder

```
spk_ev/
|-- .htaccess               Perlindungan folder (Apache)
|-- index.php               Halaman awal
|-- auth/                   register.php, login.php, logout.php (POST)
|-- pages/                  Halaman pengguna dan admin
|-- classes/                AHP.php, TOPSIS.php (perhitungan)
|-- includes/               functions.php, pakar.php, header, navbar, footer, icons
|-- config/                 database.php, init.sql, atur_admin.php, config.local.example.php
|-- assets/                 css, js, fonts
`-- docs/                   Panduan XAMPP, VirtualHost, ngrok, dan laporan audit
```

## Fitur

Pengguna: Dashboard, Katalog EV, Set Preferensi, Penilaian AHP pribadi, Perhitungan TOPSIS,
Hasil dan Rekomendasi (rekomendasi pakar dan rekomendasi Anda), Riwayat Perhitungan, Profil, Tentang Metode.

Administrator: Dashboard, Kelola Kendaraan, Kelola Pengguna, Kelola Responden Pakar,
Perhitungan AHP Pakar, Agregasi Bobot Pakar, Hasil TOPSIS Pakar, Validasi Perhitungan.

## Metode

- AHP: 5 kriteria, 10 perbandingan berpasangan (skala Saaty 1-9), bobot dari rata-rata baris matriks
  ternormalisasi, uji konsistensi dengan lambda maks, CI, dan CR (RI = 1,12; konsisten bila CR <= 0,1).
- Bobot pakar: hanya responden dengan CR <= 0,1 yang digabung, memakai rata-rata geometrik bobot
  masing-masing responden lalu dinormalisasi (Teknomo).
- TOPSIS: normalisasi vektor, matriks terbobot, solusi ideal positif dan negatif, jarak, dan nilai preferensi.
- Hasil dan riwayat pribadi tidak ditampilkan bila CR pengguna lebih dari 0,1.

| Kode | Kriteria                 | Tipe    | Satuan  |
|------|--------------------------|---------|---------|
| C1   | Harga (OTR)              | Cost    | Rp juta |
| C2   | Jangkauan                | Benefit | km      |
| C3   | Kapasitas baterai        | Benefit | kWh     |
| C4   | Daya motor               | Benefit | kW      |
| C5   | Waktu pengisian cepat DC | Cost    | menit   |

Kebutuhan (Pribadi atau Kantor/Niaga), jenis bodi, jumlah kursi minimum, dan anggaran maksimum
berfungsi sebagai filter alternatif, bukan kriteria.

## Data

Sumber: Kaggle `arsan5623/indonesia-electric-vehicle-ev-dataset-2026` (dari Oto.com, harga OTR per April 2026).
Dari 60 model, 43 model dipakai (40 Pribadi, 3 Kantor/Niaga). Dikeluarkan: 12 model dengan harga belum
diumumkan dan 5 model tanpa data pengisian cepat DC. Nilai per model adalah rata-rata nilai minimum
dan maksimum (kursi memakai nilai maksimum); daya motor dikonversi dari hp ke kW (1 hp = 0,7457 kW).

## Instalasi di XAMPP (Windows)

Prasyarat: XAMPP dengan PHP 8.x dan MariaDB/MySQL.

1. Salin folder proyek ke `C:\xampp\htdocs\spk_ev`.
2. Jalankan Apache dan MySQL dari XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin`, buat database `spk_ev_db` (collation utf8mb4_general_ci),
   lalu impor `config/init.sql`.
4. Atur sandi administrator lewat terminal XAMPP (Shell):
   `C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\atur_admin.php`
5. Bila MySQL memakai sandi, salin `config/config.local.example.php` menjadi `config/config.local.php`
   dan isi data koneksi. Berkas ini tidak ikut Git.
6. Buka `http://localhost/spk_ev/`. Alamat aplikasi dideteksi otomatis.

Akun administrator: email `admin@spkev.com`, sandi yang Anda atur pada langkah 4.
Pengguna umum mendaftar lewat halaman Daftar.

Panduan lengkap penerapan, VirtualHost, dan ngrok ada di folder `docs/`.

## Keamanan

- Sandi disimpan dengan bcrypt; token CSRF pada semua formulir; query memakai prepared statement.
- Peran dan keberadaan akun diperiksa ke database pada setiap permintaan.
- Login dibatasi: 5 kali gagal per email atau 25 per alamat IP dalam 15 menit menunda login.
- Error PHP dicatat di log, tidak ditampilkan; header keamanan dikirim pada setiap halaman.
- Folder `config`, `includes`, `classes`, dan `docs` serta berkas `.git`, `.sql`, `.md` ditolak oleh `.htaccess`.

## Referensi

1. Saaty, T. L. (1980). The Analytic Hierarchy Process. McGraw-Hill.
2. Hwang, C. L., & Yoon, K. (1981). Multiple Attribute Decision Making. Springer-Verlag.
3. Saaty, T. L. (1990). How to make a decision: The Analytic Hierarchy Process. European Journal of Operational Research, 48(1), 9-26.
4. Teknomo, K. Analytic Hierarchy Process (AHP) Tutorial.
5. arsan5623. (2026). Indonesia Electric Vehicle (EV) Dataset 2026 (sumber: Oto.com). Kaggle.
