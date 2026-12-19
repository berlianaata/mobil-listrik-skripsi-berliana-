# SPK-EV: Sistem Pendukung Keputusan Pemilihan Mobil Listrik

Sistem Pendukung Keputusan (SPK) berbasis web untuk merekomendasikan mobil listrik berbaterai (BEV) yang
dipasarkan di Indonesia. Bobot kriteria ditentukan dengan metode Analytic Hierarchy Process (AHP), sedangkan
perangkingan alternatif mobil listrik dilakukan dengan metode Technique for Order of Preference by Similarity
to Ideal Solution (TOPSIS).

Judul penelitian: *Sistem Pendukung Keputusan Berbasis Web untuk Rekomendasi Pemilihan Mobil Listrik
Menggunakan Metode AHP dan TOPSIS.*

## Tujuan

1. Membantu calon pengguna memilih mobil listrik berdasarkan lima kriteria dan preferensi pribadinya.
2. Menyediakan rekomendasi pembanding yang bobotnya berasal dari penilaian kelompok responden ahli (pakar).
3. Menampilkan seluruh tahapan perhitungan AHP dan TOPSIS agar dapat ditelusuri dan divalidasi.

## Teknologi

| Komponen | Keterangan |
|---|---|
| Bahasa | PHP (prosedural dengan dua kelas perhitungan: `AHP` dan `TOPSIS`), HTML, CSS, JavaScript tanpa pustaka tambahan |
| Basis data | MariaDB atau MySQL, diakses dengan ekstensi `mysqli` dan prepared statement |
| Peladen web | Apache (melalui XAMPP) |
| Dependensi | Tidak ada manajer paket (tanpa Composer atau npm). Huruf IBM Plex Sans disertakan di `assets/fonts/` |

## Persyaratan sistem

- PHP 8.0 atau lebih baru. Kode memakai ekspresi `match` (PHP 8.0). Pengujian dilakukan pada PHP 8.3.
- Ekstensi PHP: `mysqli`, `mbstring`, dan `zip`. Ekstensi `zip` hanya diperlukan oleh halaman Validasi
  Perhitungan untuk membaca berkas `.xlsx`. Semuanya tersedia secara bawaan pada XAMPP; bila `zip` belum aktif,
  aktifkan `extension=zip` pada `php.ini`.
- MariaDB atau MySQL dengan mesin InnoDB dan karakter `utf8mb4`.
- Apache dengan `AllowOverride All` aktif agar berkas `.htaccess` berlaku (pengaturan bawaan XAMPP untuk `htdocs`; lihat juga `docs/apache/spk-ev-vhost.conf`).
- Peramban modern. Tampilan diuji menggunakan Chromium pada lebar layar desktop dan 390 px; Firefox dan Edge
  belum diuji.
- Koneksi internet diperlukan untuk menampilkan foto kendaraan, karena foto dimuat langsung dari
  `imgcdn.oto.com` (kolom `foto_url` dan `galeri_json`). Perhitungan tidak bergantung pada foto.

## Fitur

### Pengguna

| Halaman | Fungsi |
|---|---|
| Daftar dan Masuk | Registrasi akun (kata sandi 6 sampai 72 karakter) dan login. Login dibatasi: 5 kali gagal per email atau 25 kali per alamat IP dalam 15 menit menunda login berikutnya |
| Dashboard | Ringkasan status tahapan, langkah berikutnya, dan cuplikan katalog |
| Katalog EV | Daftar 43 alternatif dengan filter dan pengurutan; halaman detail memuat spesifikasi, varian, warna, dan galeri foto |
| Set Preferensi | Filter alternatif: kebutuhan (perorangan atau kantor/niaga), jenis bodi, jumlah kursi minimum, dan anggaran maksimum. Jumlah mobil yang sesuai ditampilkan saat filter diubah. TOPSIS memerlukan minimal 2 mobil |
| Penilaian AHP | Pengisian 10 perbandingan berpasangan antarkriteria, satu pasangan per tampilan (dengan ringkasan jawaban sebelum perhitungan); tabel lengkap tetap dapat dibuka. Menampilkan bobot, lambda maksimum, CI, dan CR. Bila CR lebih dari 0,1, ditampilkan saran pasangan yang perlu ditinjau |
| Perhitungan TOPSIS | Tujuh langkah perhitungan beserta seluruh tabelnya. Hanya dapat dijalankan bila bobot AHP pengguna konsisten (CR kurang dari atau sama dengan 0,1) |
| Hasil dan Rekomendasi | Peringkat versi pengguna dan versi pakar beserta perbandingannya; ekspor CSV. Bila bobot AHP pengguna belum ada atau tidak konsisten, yang ditampilkan adalah rekomendasi versi pakar |
| Riwayat Perhitungan | Perhitungan yang berhasil disimpan otomatis (filter, bobot, CR, dan 10 peringkat teratas); dapat dibuka kembali dan diekspor ke CSV. Perhitungan yang identik dengan perhitungan terakhir tidak disimpan ulang |
| Profil | Ubah nama dan kata sandi |
| Tentang Metode | Penjelasan metode AHP dan TOPSIS |

Istilah CR, CC, D⁺, dan D⁻ pada halaman Hasil dan Perhitungan TOPSIS dilengkapi penjelasan singkat (ikon "i").
Waktu pada riwayat dan data responden ditampilkan dalam WIB (zona waktu Asia/Jakarta).

Alur yang disarankan: Set Preferensi, Penilaian AHP, Perhitungan TOPSIS, Hasil dan Rekomendasi, Riwayat.

### Administrator

| Halaman | Fungsi |
|---|---|
| Kelola Kendaraan | Tambah, ubah, aktifkan/nonaktifkan, dan hapus data kendaraan |
| Kelola Pengguna | Mengubah peran (pengguna atau admin) dan menghapus akun beserta riwayatnya |
| Kelola Responden Pakar | Memasukkan 10 nilai perbandingan berpasangan tiap responden ahli; CR dihitung otomatis |
| AHP Pakar | Matriks, normalisasi, bobot, lambda maksimum, CI, dan CR setiap responden |
| Agregasi Bobot Pakar | Penggabungan bobot responden yang konsisten |
| Hasil TOPSIS Pakar | Perangkingan seluruh alternatif aktif dengan bobot gabungan pakar (tanpa filter); hasil dapat disimpan sebagai versi bernomor beserta riwayatnya |
| Validasi Perhitungan | Mengunggah berkas Excel (`.xlsx`) hasil perhitungan manual penelitian untuk dibandingkan butir per butir dengan hasil website; templat tersedia di `docs/templat_validasi_excel.xlsx`. Berkas tidak disimpan di server |

Halaman administrator hanya dapat dibuka oleh akun dengan peran `admin`; peran diperiksa ke basis data pada setiap
permintaan.

## Metode

### Kriteria dan data

| Kode | Kriteria | Tipe | Satuan | Kolom pada `kendaraan_ev` |
|---|---|---|---|---|
| C1 | Harga | Cost | Rp juta | `harga_rp_juta` |
| C2 | Jangkauan (Range) | Benefit | km | `range_km` |
| C3 | Kapasitas Baterai | Benefit | kWh | `battery_capacity_kwh` |
| C4 | Daya Motor | Benefit | kW | `daya_kw` |
| C5 | Waktu Pengisian Cepat DC | Cost | menit | `waktu_isi_menit` |

Kebutuhan, jenis bodi, jumlah kursi minimum, dan anggaran maksimum berfungsi sebagai filter alternatif, bukan
kriteria.

Sumber data: dataset Kaggle `arsan5623/indonesia-electric-vehicle-ev-dataset-2026` (bersumber dari Oto.com, harga
on the road per April 2026). Dari 60 model, 43 model digunakan (40 perorangan dan 3 kantor/niaga). Sebanyak
12 model dikeluarkan karena harga belum diumumkan dan 5 model karena tidak memiliki data pengisian cepat DC.
Nilai tiap model adalah rata-rata nilai minimum dan maksimum (jumlah kursi memakai nilai maksimum). Daya motor
dikonversi dari hp ke kW dengan faktor 0,7457. Jenis bodi dan foto diambil dari halaman Oto.com masing-masing model.

### AHP (`classes/AHP.php`)

1. Matriks perbandingan berpasangan 5 x 5 disusun dari 10 nilai (skala Saaty 1 sampai 9 beserta kebalikannya);
   elemen di bawah diagonal berupa kebalikan nilai di atas diagonal.
2. Setiap kolom dijumlahkan, lalu setiap elemen dibagi jumlah kolomnya (normalisasi matriks).
3. Bobot prioritas adalah rata-rata setiap baris matriks ternormalisasi.
4. Lambda maksimum: λmaks = Σ (jumlah kolom ke-j × bobot ke-j).
5. CI = (λmaks − n) / (n − 1), dengan n = 5.
6. CR = CI / RI, dengan RI = 1,12 untuk n = 5. Penilaian dinyatakan konsisten bila CR ≤ 0,1.

### Agregasi bobot pakar (`includes/pakar.php`)

Bobot dihitung terlebih dahulu untuk setiap responden. Hanya responden dengan CR ≤ 0,1 yang digabungkan. Untuk
setiap kriteria diambil rata-rata geometrik bobot seluruh responden yang konsisten, kemudian hasilnya
dinormalisasi agar berjumlah 1 (Teknomo, 2006). Tidak dibentuk matriks gabungan dan tidak dihitung CR gabungan.

### TOPSIS (`classes/TOPSIS.php`)

1. Matriks keputusan dari alternatif yang lolos filter.
2. Normalisasi vektor: r_ij = x_ij / √(Σ x_ij²).
3. Matriks ternormalisasi berbobot: v_ij = w_j × r_ij, dengan w_j dari AHP.
4. Solusi ideal positif (A⁺) dan negatif (A⁻): untuk kriteria benefit A⁺ adalah nilai maksimum dan A⁻ nilai
   minimum; untuk kriteria cost sebaliknya.
5. Jarak Euclidean: D⁺ = √Σ (v_ij − A⁺_j)² dan D⁻ = √Σ (v_ij − A⁻_j)².
6. Nilai preferensi: CC = D⁻ / (D⁺ + D⁻).
7. Perangkingan alternatif berdasarkan CC dari yang terbesar ke yang terkecil.

## Struktur folder

```
spk_ev/
|-- index.php                      Halaman awal
|-- .htaccess                      Perlindungan berkas dan folder (Apache)
|-- auth/                          register.php, login.php, logout.php
|-- pages/                         Halaman pengguna dan administrator
|-- classes/                       AHP.php, TOPSIS.php
|-- includes/                      functions.php, pakar.php, xlsx.php, status_alur.php, header, navbar, footer, icons
|-- config/
|   |-- database.php               Koneksi basis data, deteksi alamat aplikasi, header keamanan
|   |-- config.local.example.php   Contoh konfigurasi lokal (disalin menjadi config.local.php)
|   |-- init.sql                   Pembuatan basis data, tabel, dan data awal
|   |-- tambah_tabel_percobaan_login.sql   Penambahan satu tabel untuk basis data lama
|   |-- atur_admin.php             Pengaturan kata sandi administrator (terminal)
|   |-- periksa_kesiapan.php       Pemeriksaan kesiapan sebelum tautan dibagikan (terminal)
|   `-- impor_galeri.php           Pengisian galeri foto dari berkas JSON (terminal, opsional)
|-- assets/                        css, js, dan fonts
`-- docs/                          Panduan penerapan, galeri foto, penjelasan kode, laporan audit,
                                   templat validasi Excel, dan contoh konfigurasi VirtualHost
```

Folder `classes`, `config`, `includes`, dan `docs` serta berkas `.sql` dan `.md` ditolak aksesnya oleh `.htaccess`.
Skrip pada `config/` hanya dapat dijalankan dari terminal.

## Struktur basis data

Nama basis data: `spk_ev_db`. Berkas `config/init.sql` membuat basis data tersebut (bila belum ada), seluruh tabel,
lima kriteria, 43 data kendaraan, dan satu akun administrator tanpa kata sandi yang dapat digunakan.

| Tabel | Fungsi |
|---|---|
| `users` | Akun pengguna dan administrator (`role`: `user` atau `admin`); kata sandi disimpan dalam bentuk hash |
| `kendaraan_ev` | 43 alternatif mobil listrik beserta nilai kriteria, jenis bodi, varian, warna, dan foto |
| `kriteria` | Lima kriteria beserta tipe (benefit atau cost) dan satuan |
| `matriks_ahp` | Nilai perbandingan berpasangan AHP setiap pengguna |
| `bobot_ahp` | Bobot, lambda maksimum, CI, CR, dan status konsistensi AHP setiap pengguna |
| `preferensi_user` | Filter alternatif yang dipilih setiap pengguna |
| `history_perhitungan` | Riwayat perhitungan pengguna (filter, bobot, CR, peringkat) |
| `responden_ahp` | Penilaian perbandingan berpasangan setiap responden ahli |
| `hasil_ahp_pakar` | Versi hasil bobot pakar yang disimpan administrator |
| `hasil_topsis_pakar` | Hasil TOPSIS pakar yang terkait dengan satu versi `hasil_ahp_pakar` |
| `percobaan_login` | Pencatatan login gagal untuk pembatasan percobaan |

Relasi kunci asing: `matriks_ahp`, `bobot_ahp`, `preferensi_user`, dan `history_perhitungan` merujuk ke
`users(id)`; `bobot_ahp` juga merujuk ke `kriteria(id)`; `hasil_topsis_pakar` merujuk ke `hasil_ahp_pakar(id)`.
Seluruhnya menggunakan `ON DELETE CASCADE`. Tabel `kendaraan_ev`, `kriteria`, `responden_ahp`, dan
`percobaan_login` tidak memiliki kunci asing. Tabel `hasil_ahp_pakar`, `hasil_topsis_pakar`, dan `percobaan_login`
juga dibuat otomatis oleh aplikasi bila belum ada.

## Panduan instalasi (XAMPP, Windows)

1. Unduh repository (tombol Code, Download ZIP) atau lakukan `git clone`, lalu tempatkan foldernya di
   `C:\xampp\htdocs\spk_ev`.
2. Jalankan Apache dan MySQL pada XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin`, pilih tab Import (tanpa memilih basis data terlebih dahulu), pilih berkas
   `config/init.sql`, lalu jalankan. Berkas ini membuat basis data `spk_ev_db`, sehingga basis data tidak perlu
   dibuat manual. Alternatif melalui terminal XAMPP Shell: `mysql -u root -p < config/init.sql`
   (tanpa `-p` bila akun `root` belum memakai kata sandi).
4. Atur kata sandi administrator melalui XAMPP Shell:
   `C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\atur_admin.php`
   Skrip meminta email administrator (bawaan `admin@spkev.com`) dan kata sandi baru sepanjang 8 sampai 72 karakter.
5. Sesuaikan koneksi basis data (lihat bagian Konfigurasi). Bila MySQL pada komputer Anda memakai pengguna
   `root` tanpa kata sandi, langkah ini dapat dilewati.
6. Buka `http://localhost/spk_ev/`. Alamat aplikasi dideteksi otomatis.
7. Pengguna umum membuat akun melalui halaman Daftar, lalu masuk. Administrator masuk dengan email dan kata sandi
   dari langkah 4.

Penerapan dengan VirtualHost, pengamanan MySQL, dan ngrok dijelaskan pada
`docs/PANDUAN_XAMPP_VIRTUALHOST_NGROK.md`.

## Konfigurasi

Setiap pengguna harus menyesuaikan koneksi dengan instalasi MariaDB/MySQL lokalnya. Nilai dibaca berurutan dari:

1. Environment variable: `SPKEV_DB_HOST`, `SPKEV_DB_USER`, `SPKEV_DB_PASS`, `SPKEV_DB_NAME`, `SPKEV_APP_URL`,
   dan `SPKEV_ALLOWED_HOSTS`.
2. Berkas `config/config.local.php` (tidak ikut Git; salin dari `config/config.local.example.php`).
3. Nilai bawaan pada `config/database.php`: host `127.0.0.1`, pengguna `root`, kata sandi kosong, basis data
   `spk_ev_db`. Koneksi memakai port bawaan MySQL (3306); port lain belum dapat diatur melalui konfigurasi.

Kata sandi basis data tidak boleh ditulis pada berkas yang ikut Git. Untuk penggunaan yang dapat diakses dari
jaringan, disarankan membuat pengguna MariaDB khusus aplikasi (bukan `root`) dan memberi kata sandi pada `root`
(contoh perintah ada pada panduan di folder `docs/`). Pengguna khusus tersebut perlu hak membuat tabel, atau tabel
`percobaan_login` ditambahkan secara manual dengan `config/tambah_tabel_percobaan_login.sql`.

Pada basis data yang sudah berisi data, jangan mengimpor ulang `init.sql`; gunakan berkas migrasi yang tersedia.

## Cara menggunakan aplikasi

1. Buka Katalog EV untuk melihat alternatif.
2. Pada Set Preferensi, pilih kebutuhan dan batasan, lalu simpan.
3. Pada Penilaian AHP, jawab 10 perbandingan antarkriteria dan jalankan Hitung AHP. Bila CR lebih dari 0,1,
   tinjau pasangan yang disarankan dan hitung ulang.
4. Pada Perhitungan TOPSIS, pilih Mulai Perhitungan TOPSIS.
5. Buka Hasil dan Rekomendasi untuk melihat peringkat; hasil yang tersimpan dapat dibuka kembali pada Riwayat.

## Pengujian dan validasi

- Repository ini tidak menyertakan berkas pengujian otomatis.
- Halaman Validasi Perhitungan (administrator) membandingkan hasil website dengan perhitungan manual pada Excel
  penelitian, butir per butir; selisih di bawah 0,000001 dianggap sesuai. Langkahnya dijelaskan pada
  `docs/PANDUAN_XAMPP_VIRTUALHOST_NGROK.md`.
- `docs/LAPORAN_PERBAIKAN_AUDIT.md` memuat hasil pemeriksaan pada 10 Desember 2026 (riwayat; kondisi terbaru
  mengikuti dokumen ini).
- `config/periksa_kesiapan.php` memeriksa konfigurasi sebelum tautan dibagikan kepada responden.

## Keamanan

- Kata sandi disimpan dengan bcrypt; token CSRF dipakai pada seluruh formulir; kueri memakai prepared statement.
- Peran dan keberadaan akun diperiksa ke basis data pada setiap permintaan.
- Galat PHP dicatat pada log dan tidak ditampilkan kepada pengunjung; header keamanan dikirim pada setiap halaman.
- Berkas `.git`, `.sql`, dan `.md` serta folder internal ditolak oleh `.htaccess`.
- Tidak ada kata sandi atau kredensial di dalam repository. Akun administrator bawaan tidak dapat digunakan sebelum
  kata sandinya diatur (langkah 4 instalasi). Versi `init.sql` terdahulu memuat hash kata sandi bawaan lama
  (`admin123`) pada riwayat Git; kata sandi administrator pada setiap instalasi harus diganti.
- Aplikasi tidak menggantikan pengamanan server. Jangan membuka phpMyAdmin atau folder proyek ke internet.

## Catatan penggunaan

- Hasil rekomendasi bersifat pendukung keputusan berdasarkan data dan kriteria penelitian, bukan jaminan pilihan
  terbaik bagi setiap pengguna.
- Nilai kriteria adalah rata-rata nilai minimum dan maksimum varian per model, sehingga dapat berbeda dari
  spesifikasi varian tertentu.
- Data kendaraan mengacu pada kondisi April 2026.

## Referensi

1. Saaty, T. L. (1980). *The Analytic Hierarchy Process*. McGraw-Hill.
2. Hwang, C. L., & Yoon, K. (1981). *Multiple Attribute Decision Making*. Springer-Verlag.
3. Saaty, T. L. (1990). How to make a decision: The Analytic Hierarchy Process. *European Journal of Operational Research*, 48(1), 9-26.
4. Teknomo, K. *Analytic Hierarchy Process (AHP) Tutorial*.
5. arsan5623. (2026). *Indonesia Electric Vehicle (EV) Dataset 2026* (sumber: Oto.com). Kaggle.
