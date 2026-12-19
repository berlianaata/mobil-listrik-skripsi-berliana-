# Laporan Perbaikan Audit SPK-EV

Catatan: dokumen ini merupakan catatan historis per 10 Desember 2026. Kondisi terbaru aplikasi dijelaskan pada `README.md`.

Dasar: laporan audit kesiapan ngrok (temuan T-01 sampai T-18). Pengujian dilakukan di sandbox Linux
dengan Apache 2.4 + mod_php 8.3 + MariaDB, database baru dari `config/init.sql`. Pengujian pada XAMPP
Windows dan ngrok asli BELUM dilakukan.

## 1. Rekapitulasi temuan T-01 sampai T-18

| ID | Sebelum | Perbaikan | Setelah (bukti) |
|---|---|---|---|
| T-01 | Admin `admin123` tertulis di README dan init.sql (repo publik) | Seed admin tanpa sandi sah; skrip `config/atur_admin.php`; admin yang masih memakai `admin123` dipaksa ganti sandi; README dibersihkan | ADM-F1..F6 lulus. Database lama Anda tetap perlu diatur sandinya (Panduan Bagian 4) |
| T-02 | phpMyAdmin/dashboard berisiko terbuka via `ngrok http 80` | `docs/apache/spk-ev-vhost.conf` (port 8080, tolak alias XAMPP) | Sandbox: port tanpa vhost 200, vhost 403 (FIL-02/03). Belum diuji di XAMPP asli |
| T-03 | `APP_URL` localhost | Deteksi otomatis dari Host/X-Forwarded-* (hanya dipercaya dari 127.0.0.1) | Redirect dan CSS berbasis https alamat ngrok simulasi; cookie Secure (SES-01) |
| T-04 | `.git`, init.sql, README terunduh | `.htaccess` akar dan folder `config`, `includes`, `classes`, `docs` | 21 jalur sensitif 403/404 di Apache (FIL-01) |
| T-05 | `display_errors` tidak diatur | `ini_set`, `php_flag`, penangan galat umum berkode rujukan | Tanpa path/SQL di halaman (ERR-01/02); log mencatat kode |
| T-06 | Tanpa batas percobaan login | 5 gagal per email, 25 per IP dalam 15 menit; tabel `percobaan_login` | SEC-01..05, MIG-01 lulus |
| T-07 | Nama panjang memicu 500 | Batas 100 karakter (daftar, profil, responden); sandi 6 sampai 72 | REG-08, PRO-03, RSP-04 lulus |
| T-08 | `?q[]=a` memicu 500 | Pembantu `paramTeks`/`paramInt` di semua halaman | INP-GET lulus |
| T-09 | Riwayat ganda tiap muat ulang | `saveHistory` melewati simpan bila identik dengan riwayat terakhir | RIW-01: 1 menjadi 1 |
| T-10 | Peran/akun hanya dari sesi | `sesiPengguna()` memuat dari database tiap request | USR-03, USR-05 lulus |
| T-11 | Tanpa header keamanan | X-Frame-Options, nosniff, CSP, Referrer-Policy, Permissions-Policy, HSTS (HTTPS) | HDR-01/02 |
| T-12 | Belum diuji dengan Excel asli | TIDAK DAPAT DIKERJAKAN: berkas Excel penelitian final dan data 3 responden asli belum tersedia | Menunggu Anda (Panduan Bagian 9) |
| T-13 | 215 nilai belum dicocokkan | Dicocokkan dengan `Data_Indonesia_Bersih.xlsx` | 43 nama cocok; 258 nilai (harga, jangkauan, baterai, daya, waktu DC, kursi) 0 selisih. Catatan: harga/jangkauan/baterai diterima bila sama dengan rata-rata atau min atau maks; daya dalam toleransi 1 kW dari konversi hp |
| T-14 | Tanpa petunjuk halaman ngrok | Panduan Bagian 7 dan teks petunjuk responden Bagian 11 | Dokumen |
| T-15 | README salah folder | README ditulis ulang sesuai kode | Selesai |
| T-16 | id ganda; jumlah alternatif menyesatkan | id dihapus; opsi 50 berlabel "Semua kendaraan yang lolos filter"; keterangan diperjelas; anggaran dibatasi | Aturan filter tidak diubah |
| T-17 | Logout via GET | POST + token CSRF; GET hanya mengalihkan | LOG-07/08, CSRF-02 |
| T-18 | Judul bertabrakan dengan tombol di HP | CSS topbar | Tangkapan layar HP; 72 halaman x 4 ukuran tanpa overflow |

Tambahan: status CSRF gagal diganti 419 menjadi 403 karena Apache mengubah kode tak baku menjadi 500.

## 2. Audit kualitas kode dan tampilan

- Emoji: tidak ada di antarmuka aplikasi (ikon sudah SVG). Emoji hanya ada di README lama (judul bagian); README ditulis ulang tanpa emoji.
- Simbol dekoratif: panah teks pada tautan dan tombol (misalnya "Lanjut ke TOPSIS ->", "<- Prev") dihapus dan diganti kata. Panah pada rumus dan penjelasan alur (misalnya "Normalisasi -> Pembobotan") dan penanda benefit/cost dipertahankan karena bermakna teknis.
- Komentar: garis pemisah karakter kotak (U+2500, U+2550) di 16 berkas diganti karakter ASCII; komentar catatan perubahan "PERBAIKAN" dihapus.
- Kode mati: `safeFloat`, `safeInt`, `lastInsertId`, `getKriteriaByKode` tidak dipanggil di mana pun, dihapus.
- Prepared statement dipakai pada semua query berparameter; output memakai `clean()`; pengujian XSS 7 halaman lulus.
- Tidak dilakukan: refactor besar, perubahan rumus, perubahan struktur tabel lama.
- Tidak diklaim: kode "bebas AI". Pekerjaan ini hanya soal keterbacaan dan konsistensi.

## 3. Berkas yang diubah

Baru: `.htaccess`, `.gitignore`, `classes|config|includes|docs/.htaccess`, `config/atur_admin.php`,
`config/config.local.example.php`, `docs/apache/spk-ev-vhost.conf`, tiga berkas dokumen di `docs/`.
Diubah: `config/database.php` (konfigurasi, deteksi alamat, galat, header), `config/init.sql` (seed admin,
tabel `percobaan_login`), `includes/functions.php` (sesi, hak akses, pembatasan login, pembantu parameter, riwayat),
`includes/navbar.php` dan `assets/css/style.css` (Keluar via POST, topbar), `auth/login.php`, `auth/register.php`,
`auth/logout.php`, `pages/profil.php`, `pages/katalog.php`, `pages/history.php`, `pages/detail.php`,
`pages/hasil.php`, `pages/pakar.php`, `pages/validasi.php`, `pages/admin_kendaraan.php`, `pages/responden.php`,
`pages/ahp.php`, `pages/preferensi.php`, `pages/topsis.php`, `pages/dashboard.php`, `README.md`.
Kelas `AHP.php` dan `TOPSIS.php` dan `includes/pakar.php` tidak diubah logikanya.

## 4. Hasil pengujian ulang (Apache + mod_php, database baru)

Total 186 skenario: 185 lulus, 1 tercatat gagal (AGR-01) karena kata kunci pengujian salah ("dikecualikan"
padahal halaman memakai "tidak ikut"); pemeriksaan isi yang sama (AGR-01b) lulus dan angkanya cocok.

| Area | Hasil |
|---|---|
| Registrasi, login, logout, hak akses tamu/user/admin, eskalasi POST | Lulus |
| AHP pribadi vs hitungan mandiri (numpy) | Selisih bobot maks 3.7e-9; CR cocok |
| Blokir CR>0,1 (topsis, hasil, CSV) | Lulus, riwayat tidak bertambah |
| TOPSIS pribadi vs numpy | Urutan 10 teratas sama; selisih CC maks 5.0e-7 |
| Agregasi pakar (CR<=0,1, rata-rata geometrik) | 0,4278; 0,2451; 0,1602; 0,1053; 0,0617, jumlah 1 |
| TOPSIS pakar vs numpy | 43 baris urutan sama; selisih CC 5.3e-8 |
| Validasi CSV | 871 sesuai, 3 tidak (artefak CSV uji sintetis, sama dengan sebelum perbaikan) |
| SQL injection, XSS, CSRF, IDOR | Tidak ada celah ditemukan |
| Input tidak sah (nama panjang, array, nilai AHP/kendaraan ekstrem) | Ditolak rapi |
| Tautan internal | 70 URL, 0 rusak |
| Responsif | 72 halaman pada 390, 768, 1366, 1920 px: 0 overflow, 0 galat JS, 0 halaman kosong |
| Kinerja | Halaman 4 sampai 9 ms (target < 10 detik) |
| Log PHP | 0 peringatan; 1 galat sengaja tercatat dengan kode rujukan |

Hasil perhitungan tidak berubah akibat perbaikan: peringkat 1 pribadi ZEEKR 7X (CC 0,8631) sama seperti sebelumnya.

## 5. Belum dapat diverifikasi

- Berjalan di XAMPP Windows milik Anda (httpd.conf, port, php.ini) dan ngrok asli, termasuk akses dari jaringan lain.
- Bahwa `/phpmyadmin` XAMPP asli benar-benar terbuka lewat port 80 (mekanismenya terbukti pada tiruan, bukan XAMPP).
- Firefox dan Edge (hanya Chromium).
- Foto kendaraan (sandbox memblokir akses keluar).
- T-12: validasi dengan Excel penelitian asli.
- Beban banyak pengguna serentak pada komputer Anda.
- Pencegahan header `X-Forwarded-*` palsu dari internet: hanya dipercaya bila permintaan dari 127.0.0.1; tidak dapat diuji dari luar loopback.

## 6. Keputusan

Tidak ada temuan kritis atau tinggi yang masih terbuka di kode. Masih ada pekerjaan di sisi Anda:
mengatur sandi admin, menerapkan VirtualHost, menjalankan `ngrok http 8080`, dan lulus uji ponsel
pada Panduan Bagian 8. Sebelum itu selesai, website belum boleh dinyatakan siap untuk responden.


## Pembaruan: pemeriksaan lanjutan (10 Desember 2026)

Semua pengujian di bawah dijalankan di lingkungan pengembangan (Linux, Apache, MariaDB, basis data uji). Pengujian di XAMPP Windows dan ngrok belum dilakukan.

1. Registrasi, profil, responden: email dipangkas pada spasi tepi (sengaja, sehingga "  a@b.id " tersimpan sebagai "a@b.id"); spasi di dalam email ditolak; email lebih dari 100 karakter ditolak dengan pesan khusus; nama dan jabatan tidak boleh memuat karakter kontrol; nilai array ditolak sebagai pesan validasi.
2. Hak akses admin: peran dan keberadaan akun dibaca dari basis data pada setiap permintaan. Diuji untuk tujuh halaman admin dan satu aksi POST: peran dicabut, dipulihkan, dan akun dihapus saat sesi lama masih aktif.
3. Halaman hasil dan TOPSIS: merek dua kata ("Mercedes Benz") tidak lagi terpecah salah (fungsi pecahNamaKendaraan); kolom peringkat 1 sampai 3 yang kosong pada tabel kini menampilkan angka; variabel tak terpakai dihapus. Rumus tidak diubah.
4. Penanganan galat: koneksi basis data gagal menghasilkan HTTP 503 pesan umum; pengecualian tak terduga menghasilkan HTTP 500 dengan kode rujukan yang tercatat di log server.
5. Tiga data CSV tidak cocok (R4.lambda, R4.CI, R4.CR) berasal dari berkas uji sintetis yang membulatkan 1/9 menjadi enam desimal, bukan dari rumus aplikasi. Toleransi tidak diubah. Validasi dengan Excel penelitian asli belum dilakukan.

## Pembaruan: pemeriksaan akhir (10 Desember 2026, sore)

1. Ditambahkan `config/periksa_kesiapan.php` (hanya terminal) untuk memeriksa kredensial database, sandi admin, jumlah alternatif, dan jalur sensitif sebelum ngrok dijalankan.
2. Ditambahkan uji terisolasi pencabutan peran admin (satu login, cookie sama) dan simulasi header ngrok. Keduanya dijalankan di lingkungan pengembangan dan bukan pengganti uji XAMPP dan ngrok sungguhan.
3. Respons HTTP 200 pada FIL-02 berasal dari halaman tiruan buatan lingkungan uji, bukan phpMyAdmin asli. phpMyAdmin XAMPP asli belum diuji.
4. Tiga selisih CSV (R4.lambda, R4.CI, R4.CR) berasal dari pembulatan 1/9 menjadi enam desimal pada berkas uji sintetis. Dengan masukan sepuluh desimal yang sama dengan yang tersimpan, ketiganya cocok (874 dari 874). Validasi dengan Excel penelitian asli belum dilakukan.

## Pembaruan: validasi host yang diteruskan proxy (10 Desember 2026)

Sebelumnya, permintaan dari proxy lokal (127.0.0.1) dengan `X-Forwarded-Host: palsu.evil` menghasilkan URL CSS dan redirect `https://palsu.evil/...`. Kini `config/database.php` hanya menerima host yang lolos daftar yang diizinkan (localhost, alamat IP, domain ngrok bawaan, atau daftar `ALLOWED_HOSTS`/`SPKEV_ALLOWED_HOSTS`). Host yang tidak lolos diabaikan dan aplikasi memakai nama server Apache (`localhost:8080` pada VirtualHost yang disediakan, dengan `UseCanonicalName On`). `SPKEV_APP_URL` tetap menetapkan alamat secara penuh. Keterbatasan: pada pengaturan bawaan, subdomain ngrok mana pun diterima; untuk paling ketat isi persis domain ngrok di `ALLOWED_HOSTS`.
