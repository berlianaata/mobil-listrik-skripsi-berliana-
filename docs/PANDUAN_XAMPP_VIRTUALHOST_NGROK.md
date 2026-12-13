# Panduan Penerapan di XAMPP Windows, VirtualHost, dan ngrok

Panduan ini untuk menerapkan perbaikan pada komputer Windows dengan XAMPP, lalu membuka website
kepada responden Beta Testing lewat ngrok dengan aman. Ikuti urutannya.

Catatan: konfigurasi VirtualHost dan `.htaccess` sudah diuji pada Apache 2.4 sungguhan di lingkungan
Linux (bukan XAMPP Windows). Perilaku direktifnya sama, tetapi uji pada XAMPP dan ngrok milik Anda
tetap wajib dilakukan (lihat Bagian 8).

## 1. Cadangkan data dahulu

1. Buka XAMPP Control Panel, tekan tombol Shell.
2. Jalankan (ganti tanggal bila perlu):
   `mysqldump -u root spk_ev_db > C:\xampp\htdocs\cadangan_spk_ev_db_2026-12-08.sql`
   Bila root memakai sandi, tambahkan `-p`.
3. Pindahkan berkas cadangan itu ke luar folder `htdocs` (misalnya ke Dokumen).
4. Salin juga seluruh folder `C:\xampp\htdocs\spk_ev` sebagai cadangan.

## 2. Ambil perubahan dari GitHub

1. Di folder `C:\xampp\htdocs\spk_ev`, buka terminal dan jalankan `git status`.
2. Bila `config/database.php` tercatat berubah (karena Anda mengubah `localhost` menjadi `127.0.0.1`),
   batalkan perubahan lokal itu: `git checkout -- config/database.php`. Versi baru sudah memakai
   `127.0.0.1` dan mendeteksi alamat aplikasi otomatis, jadi suntingan lokal tidak diperlukan lagi.
3. Setelah pull request digabung: `git pull origin main`.

## 3. Migrasi database

Tidak ada perubahan struktur tabel lama dan tidak ada data yang dihapus.
Satu-satunya tambahan adalah tabel `percobaan_login` (pencatat login gagal). Aplikasi hanya membuatnya
otomatis bila pengguna database berhak CREATE (misalnya root). Pengguna aplikasi `spkev_app` (Bagian 5)
sengaja tidak berhak CREATE, sehingga untuk database yang sudah ada tabel ini HARUS ditambahkan sekali
lewat phpMyAdmin (login sebagai root): pilih database `spk_ev_db`, tab SQL, tempel isi berkas
`config/tambah_tabel_percobaan_login.sql`, lalu Go. Berkas itu hanya menambah satu tabel. Jangan mengimpor
ulang seluruh `init.sql` ke database yang sudah berisi data. Tanpa tabel ini, login baru gagal dengan
halaman galat berkode rujukan. `config/periksa_kesiapan.php` memeriksa keberadaan seluruh tabel.

## 4. Atur sandi administrator

Sandi bawaan lama (`admin123`) tertulis di repositori publik, jadi harus diganti.

1. Di XAMPP Shell: `C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\atur_admin.php`
2. Isi email admin (tekan Enter untuk `admin@spkev.com`), lalu sandi baru (8 sampai 72 karakter),
   dan ulangi sandinya.
3. Jika Anda lupa melakukan ini, aplikasi tetap melindungi: admin yang login dengan `admin123`
   dipaksa ke halaman Profil dan tidak bisa membuka menu lain sebelum mengganti sandi.
4. Gunakan sandi yang tidak dipakai di tempat lain.

## 5. Amankan MySQL (wajib sebelum ngrok)

Pilihan terbaik: buat pengguna khusus aplikasi dan beri sandi pada root.

1. Buka `http://localhost/phpmyadmin`, tab SQL, jalankan (ganti `SANDI_KUAT_APLIKASI`):

   ```sql
   CREATE USER 'spkev_app'@'localhost'  IDENTIFIED BY 'SANDI_KUAT_APLIKASI';
   CREATE USER 'spkev_app'@'127.0.0.1' IDENTIFIED BY 'SANDI_KUAT_APLIKASI';
   GRANT SELECT, INSERT, UPDATE, DELETE ON spk_ev_db.* TO 'spkev_app'@'localhost';
   GRANT SELECT, INSERT, UPDATE, DELETE ON spk_ev_db.* TO 'spkev_app'@'127.0.0.1';
   FLUSH PRIVILEGES;
   ```
2. Salin `config\config.local.example.php` menjadi `config\config.local.php`, isi `DB_USER` dan `DB_PASS`
   sesuai langkah 1. Berkas ini tidak ikut Git.
3. Beri sandi pada root: di phpMyAdmin tab SQL,
   `ALTER USER 'root'@'localhost' IDENTIFIED BY 'SANDI_ROOT_KUAT';` lalu
   `ALTER USER 'root'@'127.0.0.1' IDENTIFIED BY 'SANDI_ROOT_KUAT';` (abaikan galat bila akun kedua tidak ada).
4. Agar phpMyAdmin tetap bisa dibuka, edit `C:\xampp\phpMyAdmin\config.inc.php`: ubah
   `$cfg['Servers'][$i]['auth_type'] = 'config';` menjadi `'cookie'`, dan kosongkan
   `$cfg['Servers'][$i]['password']`. Kini phpMyAdmin meminta login.
5. Muat ulang `http://localhost/spk_ev/` dan pastikan masih berjalan. Bila muncul halaman
   "Layanan sedang tidak tersedia", periksa lagi nama pengguna dan sandi di `config.local.php`.

Jangan membagikan sandi root atau sandi aplikasi kepada responden.

## 6. VirtualHost khusus SPK-EV (port 8080)

Tujuan: ngrok hanya mengarah ke folder `spk_ev`, bukan ke seluruh Apache. Pada uji di sandbox,
phpMyAdmin tiruan terbuka lewat port yang melayani semua alias (HTTP 200) tetapi ditolak
pada VirtualHost khusus (HTTP 403), karena permintaan dari ngrok tampak berasal dari komputer Anda sendiri.

1. Buka `C:\xampp\apache\conf\extra\httpd-vhosts.conf` dengan Notepad (Run as administrator).
2. Salin seluruh isi `docs\apache\spk-ev-vhost.conf` ke bagian paling bawah. Sesuaikan path
   `C:/xampp/htdocs/spk_ev` bila folder Anda berbeda (gunakan garis miring biasa `/`).
3. Buka `C:\xampp\apache\conf\httpd.conf`, pastikan baris
   `Include conf/extra/httpd-vhosts.conf` tidak diawali tanda `#`.
4. Pastikan baris `LoadModule rewrite_module` dan `LoadModule headers_module` pada `httpd.conf`
   tidak diawali `#` (bawaan XAMPP sudah aktif).
5. Di XAMPP Control Panel, Stop lalu Start Apache. Bila gagal start, tekan tombol Logs untuk
   melihat pesan galat; penyebab umum: port 8080 sudah dipakai program lain, atau salah ketik path.
6. Uji: buka `http://localhost:8080/auth/login.php` (harus tampil halaman masuk) dan
   `http://localhost:8080/phpmyadmin/` (harus "Forbidden").
7. Uji perlindungan berkas pada port 8080: `http://localhost:8080/.git/config`,
   `http://localhost:8080/config/init.sql`, dan `http://localhost:8080/README.md` harus tidak terbuka
   (Forbidden atau Not Found). Bila terbuka, `AllowOverride All` belum berlaku; periksa blok Directory
   pada langkah 2.

Pengaturan PHP (opsional tetapi dianjurkan): buka `C:\xampp\php\php.ini`, set `display_errors=Off`
dan `expose_php=Off`, lalu restart Apache. Aplikasi sudah menyembunyikan galat sendiri, ini hanya lapisan tambahan.

Log galat: `C:\xampp\apache\logs\spk_ev-error.log`. Bila responden melaporkan kode rujukan
(misalnya "7327E4"), cari kode itu di berkas log untuk melihat penyebabnya.

## 7. Menjalankan ngrok dengan aman

1. Daftar atau masuk di https://dashboard.ngrok.com, salin Authtoken dari menu Your Authtoken.
   Pasang sekali: `ngrok config add-authtoken TOKEN_ANDA`.
2. Pastikan Apache dan MySQL berjalan, lalu jalankan: `ngrok http 8080`
   (bukan `ngrok http 80`). Port 8080 adalah VirtualHost khusus pada Bagian 6.
3. ngrok menampilkan alamat `https://....ngrok-free.app` pada baris Forwarding. Itulah tautan responden.
   Aplikasi mendeteksi alamat itu otomatis, tetapi hanya menerima host yang diizinkan (localhost, alamat IP,
   dan domain ngrok). Host lain yang dikirim lewat header (misalnya `X-Forwarded-Host` palsu) diabaikan.
   Untuk paling ketat, isi `define('ALLOWED_HOSTS', 'domain-ngrok-anda');` di `config/config.local.php`.
4. Halaman peringatan ngrok: pada akun gratis, kunjungan pertama menampilkan halaman peringatan ngrok.
   Beri tahu responden agar menekan tombol "Visit Site", dan itu normal. Alamat dapat berubah setiap
   ngrok dijalankan ulang kecuali Anda memakai domain tetap dari dashboard ngrok.
5. Selama sesi uji, jangan menutup jendela ngrok dan jangan mematikan komputer atau Apache.
6. Setelah sesi selesai, tekan Ctrl+C pada jendela ngrok. Tautan langsung tidak berlaku.
7. Jangan pernah membagikan: akun admin, sandi database, tautan phpMyAdmin, atau folder proyek.
   Tautan ngrok bukan pengganti login: siapa pun yang tahu alamatnya dapat membuka halaman login,
   karena itu semua pengamanan di atas tetap diperlukan.
8. Pantau lalu lintas di `http://127.0.0.1:4040` (dashboard lokal ngrok).

## 8. Uji yang HARUS Anda lakukan sendiri (tidak bisa saya lakukan dari sini)

0. Di komputer XAMPP, sebelum ngrok dijalankan, jalankan pemeriksaan kesiapan (hanya membaca, tidak
   menampilkan sandi). Semua baris harus LULUS:
   `C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\periksa_kesiapan.php http://127.0.0.1:8080`
   Skrip memeriksa: config.local.php ada, akun database bukan root dan bersandi, alternatif aktif 43,
   sandi admin sudah diatur dan bukan admin123, serta jalur sensitif (phpMyAdmin, .git, config, README)
   tertutup di VirtualHost 8080. Hasil LULUS hanya berarti benar pada komputer itu; langkah 1 sampai 6
   tetap harus dilakukan dari perangkat lain.
1. Dari ponsel dengan data seluler (Wi-Fi dimatikan, jaringan berbeda dari komputer XAMPP), buka tautan ngrok:
   halaman masuk tampil lengkap dengan gaya, alamat memakai https, dan tidak terarah ke localhost.
2. Dari ponsel itu buka `<tautan-ngrok>/phpmyadmin/`, `<tautan-ngrok>/.git/config`,
   `<tautan-ngrok>/config/init.sql`: ketiganya tidak boleh tampil isi.
3. Daftarkan satu akun uji, selesaikan alur sampai Hasil, lalu Keluar.
4. Coba 6 kali login salah: harus muncul pesan menunggu beberapa menit.
5. Buka di Chrome, Firefox, dan Edge.
6. Validasi Perhitungan dengan Excel penelitian asli (Bagian 9).

## 9. Validasi dengan Excel penelitian (T-12)

Hal ini membutuhkan berkas Excel penelitian final dan data 3 responden asli, yang belum ada pada sesi ini.
Langkah: input 3 responden asli di Kelola Responden Pakar, Simpan Versi Baru di Hasil TOPSIS Pakar,
lalu unggah Excel perhitungan manual (.xlsx) di Validasi Perhitungan. Bila ada butir "Tidak sesuai", kirimkan kodenya.

## 10. Checklist akhir sebelum diberikan ke responden

- [ ] Cadangan database dan folder proyek sudah disimpan di luar htdocs.
- [ ] `git pull` berhasil; halaman masuk tampil normal di `http://localhost:8080/`.
- [ ] `periksa_kesiapan.php` (Bagian 8 langkah 0) semua LULUS.
- [ ] Sandi admin sudah diganti lewat `atur_admin.php` atau halaman Profil (bukan `admin123`).
- [ ] Pengguna database khusus aplikasi dipakai dan root memakai sandi.
- [ ] VirtualHost 8080 aktif; `/phpmyadmin/` di port 8080 Forbidden.
- [ ] `.git/config`, `config/init.sql`, `README.md` tidak bisa dibuka lewat port 8080.
- [ ] ngrok dijalankan dengan `ngrok http 8080`.
- [ ] Uji ponsel (data seluler) sesuai Bagian 8 lulus.
- [ ] Bobot pakar sudah tersimpan (Hasil TOPSIS Pakar, Simpan Versi Baru) dan hasil pakar tampil.
- [ ] Tidak ada responden uji lama atau data percobaan di database penelitian (pakai cadangan, lalu bersihkan akun percobaan lewat Kelola Pengguna).
- [ ] Petunjuk responden dan tautan Google Form sudah siap, termasuk catatan tombol "Visit Site".
- [ ] Anda tidak memberikan akun admin kepada responden.
- [ ] Setelah sesi: matikan ngrok, ganti sandi admin bila sempat terbagi, simpan cadangan data hasil uji.

## 11. Teks petunjuk untuk responden (siap disalin ke Google Form)

1. Buka tautan website: (tempel tautan ngrok). Bila muncul halaman peringatan ngrok, tekan "Visit Site".
2. Pilih Daftar, isi nama, email, dan sandi (minimal 6 karakter). Lalu Masuk.
3. Buka Set Preferensi, pilih kebutuhan Anda, lalu Simpan dan Lanjut.
4. Pada Penilaian AHP, isi 10 perbandingan antar kriteria. Pastikan keterangan "Konsisten" muncul.
   Bila muncul "tidak konsisten", perbaiki nilai lalu simpan lagi.
5. Lanjutkan ke Perhitungan TOPSIS, lalu buka Hasil dan Rekomendasi. Lihat juga perbandingan dengan rekomendasi pakar.
6. Setelah selesai, tekan Keluar, lalu isi Google Form penilaian.
