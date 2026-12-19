# Penjelasan Bagian Penting Kode (untuk persiapan sidang)

## Alur satu permintaan
Setiap halaman memuat `includes/functions.php`, yang memuat `config/database.php` (konfigurasi, header
keamanan, penangan galat), memulai sesi, lalu halaman memanggil `requireLogin()` atau `requireAdmin()`.

## 1. Autentikasi dan hak akses (`includes/functions.php`, `auth/`)
- Daftar: `auth/register.php` memvalidasi nama, email, sandi; sandi disimpan `password_hash` (bcrypt).
- Masuk: `auth/login.php` memeriksa pembatasan (`sisaMenitTunda`), mencari email dengan prepared statement,
  `verifyPassword`, lalu `session_regenerate_id` agar sesi lama tidak bisa dipakai ulang.
- Hak akses: `sesiPengguna()` membaca pengguna dari tabel `users` setiap permintaan; `isAdmin()` memakai
  peran dari database, bukan dari sesi, sehingga perubahan peran langsung berlaku.
- CSRF: setiap formulir membawa token (`csrf_field`), diperiksa `csrf_verify`.
- Keluar: hanya POST dengan token (`auth/logout.php`).
- Pembatasan login: tabel `percobaan_login` mencatat gagal per email dan per IP.

## 2. AHP pribadi (`classes/AHP.php`, `pages/ahp.php`)
Pengguna mengisi 10 perbandingan (skala 0,111 sampai 9). Matriks resiprokal disusun, setiap kolom dijumlah
dan dinormalisasi, bobot = rata-rata baris. Lalu lambda maks = jumlah(jumlah kolom j x bobot j), CI = (lambda maks - 5) / 4,
CR = CI / 1,12. CR di atas 0,1 berarti tidak konsisten: bobot tersimpan tetapi ditandai tidak konsisten dan tidak dipakai.
Penjaga: `wajibBobotKonsisten()` memblokir TOPSIS, Hasil pribadi, dan CSV bila CR > 0,1.

## 3. TOPSIS (`classes/TOPSIS.php`, `pages/topsis.php`)
Kendaraan yang lolos filter (`getKendaraanFiltered`) menjadi alternatif. Langkah: matriks keputusan, normalisasi vektor
(nilai dibagi akar jumlah kuadrat kolom), matriks terbobot (dikali bobot AHP), solusi ideal positif dan negatif
(C1 harga dan C5 waktu isi adalah cost; C2, C3, C4 benefit), jarak D+ dan D-, nilai preferensi V = D- / (D+ + D-),
urutkan menurun. `saveHistory` menyimpan riwayat, dilewati bila identik dengan yang terakhir.

## 4. Pakar dan agregasi (`includes/pakar.php`, `pages/responden.php`, `ahp_pakar.php`, `agregasi.php`, `pakar.php`)
Admin memasukkan 10 nilai per responden ahli (`responden_ahp`). `pakarHitung` menghitung bobot masing-masing,
menandai CR. Hanya responden CR <= 0,1 yang digabung: untuk tiap kriteria diambil rata-rata geometrik bobot
responden, lalu dinormalisasi agar jumlahnya 1 (Teknomo). Bobot gabungan dipakai TOPSIS pakar; "Simpan Versi Baru"
menyimpan hasil ke `hasil_ahp_pakar` dan `hasil_topsis_pakar`.

## 5. Validasi (`pages/validasi.php`)
Admin mengunggah berkas Excel (.xlsx) penelitian. `xlsxBaca` (`includes/xlsx.php`, memerlukan ekstensi PHP zip) membaca
lembar kerja, lalu setiap butir (titik atau koma desimal) dibandingkan dengan hasil web; selisih di bawah 0,000001 dianggap sesuai. Berkas tidak disimpan di server.

## 6. Penyimpanan dan riwayat
`history_perhitungan` menyimpan filter, bobot, dan peringkat 10 teratas per perhitungan; pengguna hanya dapat
membuka riwayat miliknya (query selalu memakai `user_id`). Ekspor CSV memakai `exportRankingCsv`.

## 7. Keamanan yang perlu bisa dijelaskan
Prepared statement (cegah SQL injection), `clean()` pada keluaran (cegah XSS), token CSRF, bcrypt,
regenerasi sesi, cookie HttpOnly/SameSite/Secure, pembatasan login, `.htaccess` dan VirtualHost (cegah berkas dan
phpMyAdmin terbuka), galat umum berkode rujukan (cegah kebocoran path), header keamanan.

## Kemungkinan pertanyaan dosen
- Mengapa bobot tidak konsisten tidak dipakai? CR > 0,1 berarti penilaian saling bertentangan; Saaty mensyaratkan CR <= 0,1.
- Mengapa rata-rata geometrik untuk pakar? Menjaga sifat resiprokal penilaian kelompok (Teknomo).
- Mengapa C1 dan C5 cost? Semakin kecil harga dan waktu isi semakin baik.
- Mengapa filter bukan kriteria? Filter membatasi himpunan alternatif; kriteria menentukan peringkat.
