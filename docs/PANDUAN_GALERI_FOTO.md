# Panduan mengisi foto galeri dan foto per warna (43 mobil)

Halaman detail mobil sudah bisa menampilkan galeri eksterior, interior, dan foto tiap pilihan warna
(klik nama warna, fotonya berganti). Yang belum ada hanyalah **datanya**: kolom
`kendaraan_ev.galeri_json` masih kosong untuk 43 mobil. Panduan ini mengisinya dari foto di oto.com
yang Anda kumpulkan sendiri lewat peramban Anda.

Catatan penting:
- Foto tetap milik oto.com dan hanya ditautkan (hotlink) dari `imgcdn.oto.com`. Sebutkan sumbernya di skripsi.
- Aplikasi tidak mengarang alamat foto. Hanya alamat yang Anda kumpulkan dan lolos pemeriksaan
  (https, host `imgcdn.oto.com`, berkas gambar, bukan gambar kosong) yang disimpan.
- Mobil atau warna yang fotonya tidak ada tetap tampil seperti sekarang (nama warna sebagai informasi).
- Skrip impor hanya mengubah kolom `galeri_json`. Rumus AHP/TOPSIS, data 43 alternatif, kriteria,
  dan struktur tabel tidak berubah.
- Potongan kode pengumpul **belum pernah diuji pada halaman oto.com yang asli** (hanya pada halaman tiruan),
  karena struktur halaman aslinya tidak bisa dibaca dari luar. Itu sebabnya mulai dengan satu mobil.

## A. Kumpulkan foto satu mobil (uji dulu dengan VinFast VF 5)

1. Buka peramban di komputer Anda (Chrome atau Edge) dan buka halaman warna mobil, misalnya
   `https://www.oto.com/mobil-baru/vinfast/vf-5/warna`. **Gulir sampai semua warna tampil.**
2. Tekan **F12** lalu pilih tab **Console**.
3. Buka berkas `docs\pengumpul_galeri_oto.js` dengan Notepad, salin **seluruh** isinya, tempel ke
   Console, lalu Enter. Chrome atau Edge mungkin meminta Anda mengetik `allow pasting` dulu.
4. Console menampilkan tabel nama warna dan alamat foto, lalu pesan "Tersimpan untuk ...".
   **Periksa tabelnya**: nama warna harus cocok dengan warnanya (Crimson Red, Brahimny White, dst.),
   dan alamatnya berawalan `https://imgcdn.oto.com/`.
5. Buka halaman galeri mobil yang sama (`.../vf-5/gambar`), gulir sampai semua foto tampil, lalu
   tempel dan jalankan skrip yang sama lagi di Console.

Skrip menyimpan hasilnya di penyimpanan peramban (khusus situs oto.com) dan menggabungkannya per mobil.
Tidak ada yang dikirim ke mana pun. Menjalankannya dua kali pada halaman yang sama tidak membuat duplikat.

Jika tabel kosong atau namanya salah, **jangan lanjut ke mobil lain**. Kirim ke saya tangkapan layar tabel
Console tersebut (isinya hanya alamat foto, tidak ada data rahasia) supaya skrip pengumpul bisa saya sesuaikan
dengan susunan halaman yang asli.

## B. Simpan hasilnya ke berkas

Setelah selesai mengumpulkan (satu mobil atau banyak), di Console ketik:

```
copy(localStorage.getItem('spkev_galeri'))
```

Buka Notepad, tempel (Ctrl+V), lalu simpan sebagai `C:\data\galeri_oto.json` (pilih "Save as type: All files"
dan pastikan namanya tidak berakhiran `.txt`). Folder `C:\data` boleh dibuat bebas, asalkan di luar folder proyek.

## C. Uji dulu, baru tulis

1. **Uji** (tidak mengubah apa pun, hanya laporan):
   ```
   C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\impor_galeri.php C:\data\galeri_oto.json
   ```
   Baca laporannya. Tiap mobil tampil sebagai `[SIAP]` (dengan jumlah foto dan warna), `[LEWAT]` (dengan alasannya),
   dan daftar nama warna yang tidak cocok dengan daftar warna di database.
2. Jika laporannya benar, **tulis** ke database (Anda diminta mengetik YA):
   ```
   C:\xampp\php\php.exe C:\xampp\htdocs\spk_ev\config\impor_galeri.php C:\data\galeri_oto.json --tulis
   ```
   Isi lama kolom disimpan dulu ke berkas `galeri_cadangan_....json` di folder yang sama dengan berkas JSON Anda.
   Penulisan memakai transaksi: kalau satu mobil gagal, semuanya dibatalkan.
3. Buka halaman detail mobilnya dan Ctrl+F5. Klik nama warna: fotonya harus berganti.

Pilihan tambahan: `--timpa` mengganti galeri yang sudah terisi. Tanpa itu, mobil yang sudah punya galeri dilewati.

Skrip impor meminta MySQL menyala dan memakai akun aplikasi `spkev_app` dari `config.local.php`
(hak UPDATE sudah ada). Tidak perlu akun root.

## D. Ulangi untuk mobil lain

Setelah satu mobil terbukti benar, ulangi langkah A untuk mobil lain. Anda bisa mengumpulkan beberapa
mobil dulu (penyimpanan menggabungkan semuanya), lalu menjalankan B dan C sekaligus.
Alamat halaman tiap mobil ada di kolom `source_url` (di `config/init.sql`), misalnya
`https://www.oto.com/mobil-baru/mg/4-ev`.

Untuk mengosongkan penyimpanan peramban dan mulai dari awal:

```
localStorage.removeItem('spkev_galeri')
```

## E. Format berkas JSON (bila ingin menulis tangan)

```json
[
  {
    "source_url": "https://www.oto.com/mobil-baru/vinfast/vf-5",
    "eksterior": ["https://imgcdn.oto.com/.../foto-1.jpg"],
    "interior":  ["https://imgcdn.oto.com/.../foto-2.jpg"],
    "warna": [
      { "nama": "Crimson Red", "url": "https://imgcdn.oto.com/.../merah.jpg" }
    ]
  }
]
```

Alamat halaman bisa berakhiran `/warna` atau `/gambar`, atau berawalan `/en`; semuanya dikenali sebagai mobil yang sama.
Nama warna dicocokkan tanpa membedakan huruf besar-kecil dan spasi dengan daftar warna di database,
lalu disimpan memakai ejaan database supaya tombol warna di halaman detail cocok.
