/*
 * Pengumpul foto galeri oto.com (dijalankan di konsol peramban Anda sendiri).
 * Cara pakai: lihat docs/PANDUAN_GALERI_FOTO.md
 *
 * Skrip hanya MEMBACA halaman yang sedang Anda buka. Ia mengambil alamat foto dari imgcdn.oto.com
 * yang sudah tampil di halaman, lalu menambahkannya ke penyimpanan lokal peramban (localStorage
 * milik oto.com) di kunci "spkev_galeri". Tidak ada data yang dikirim ke mana pun.
 * Jalankan di halaman /warna dan /gambar tiap mobil.
 */
(function () {
  var KUNCI = 'spkev_galeri';
  var HOST_FOTO = 'imgcdn.oto.com';

  var host = location.hostname.replace(/^www\./, '');
  var path = location.pathname.replace(/^\/en(?=\/)/, '').replace(/\/+$/, '');
  var m = path.match(/^(\/mobil-baru\/[^\/]+\/[^\/]+)\/(warna|gambar)$/);
  if (host !== 'oto.com' || !m) {
    console.warn('Buka halaman /warna atau /gambar sebuah mobil di oto.com, lalu jalankan skrip ini lagi.');
    return;
  }
  var sumber = 'https://www.oto.com' + m[1];
  var jenisHalaman = m[2];

  function fotoValid(u) {
    try {
      var x = new URL(u, location.href);
      if (x.protocol !== 'https:' || x.hostname !== HOST_FOTO) return null;
      if (!/\.(jpe?g|png|webp)$/i.test(x.pathname) || /1x1/i.test(x.pathname)) return null;
      return x.href;
    } catch (e) { return null; }
  }
  function dariSrcset(s) {
    return String(s || '').split(',').map(function (p) { return p.trim().split(/\s+/)[0]; });
  }
  // Semua alamat foto yang mungkin untuk satu elemen gambar (yang asli, bukan placeholder).
  function kandidat(img) {
    var daftar = [img.currentSrc, img.getAttribute('data-src'), img.getAttribute('data-original'),
                  img.getAttribute('data-lazy-src'), img.getAttribute('src')]
      .concat(dariSrcset(img.getAttribute('srcset')), dariSrcset(img.getAttribute('data-srcset')));
    var pic = img.closest('picture');
    if (pic) {
      Array.prototype.forEach.call(pic.querySelectorAll('source'), function (s) {
        daftar = daftar.concat(dariSrcset(s.getAttribute('srcset')), dariSrcset(s.getAttribute('data-srcset')));
      });
    }
    for (var i = 0; i < daftar.length; i++) {
      var ok = daftar[i] && fotoValid(daftar[i]);
      if (ok) return ok;
    }
    return null;
  }
  function bersih(t) { return String(t || '').replace(/\s+/g, ' ').trim(); }
  // Nama warna: dari alt/title gambar, atau teks terdekat di sekitarnya.
  function labelDari(img) {
    var l = bersih(img.getAttribute('alt')) || bersih(img.getAttribute('title'));
    if (!l || l.length > 60) {
      var w = img.closest('li, figure, a, [class*="color"], [class*="warna"], div');
      l = w ? bersih(w.innerText).split(/\n|\|/)[0] : '';
    }
    return bersih(l).slice(0, 60);
  }

  var hasil = { source_url: sumber, eksterior: [], interior: [], warna: [] };
  var lihat = [];
  Array.prototype.forEach.call(document.images, function (img) {
    var u = kandidat(img);
    if (!u) return;
    if (jenisHalaman === 'warna') {
      var nama = labelDari(img);
      if (nama && !hasil.warna.some(function (w) { return w.url === u; })) {
        hasil.warna.push({ nama: nama, url: u });
        lihat.push({ jenis: 'warna', nama: nama, url: u });
      }
    } else if (/\/exterior\//i.test(u)) {
      if (hasil.eksterior.indexOf(u) < 0) { hasil.eksterior.push(u); lihat.push({ jenis: 'eksterior', nama: '', url: u }); }
    } else if (/\/interior\//i.test(u)) {
      if (hasil.interior.indexOf(u) < 0) { hasil.interior.push(u); lihat.push({ jenis: 'interior', nama: '', url: u }); }
    }
  });

  // Tambahkan ke penyimpanan (digabung per mobil, tanpa duplikat).
  var semua = [];
  try { semua = JSON.parse(localStorage.getItem(KUNCI) || '[]'); } catch (e) { semua = []; }
  var entri = semua.filter(function (e) { return e.source_url === sumber; })[0];
  if (!entri) { entri = { source_url: sumber, eksterior: [], interior: [], warna: [] }; semua.push(entri); }
  hasil.eksterior.forEach(function (u) { if (entri.eksterior.indexOf(u) < 0) entri.eksterior.push(u); });
  hasil.interior.forEach(function (u) { if (entri.interior.indexOf(u) < 0) entri.interior.push(u); });
  hasil.warna.forEach(function (w) {
    if (!entri.warna.some(function (x) { return x.url === w.url; })) entri.warna.push(w);
  });
  try { localStorage.setItem(KUNCI, JSON.stringify(semua)); }
  catch (e) { console.error('Gagal menyimpan ke localStorage:', e); return; }

  console.table(lihat);
  console.log('Tersimpan untuk ' + sumber + ': eksterior ' + entri.eksterior.length + ', interior ' + entri.interior.length +
              ', warna ' + entri.warna.length + '. Total mobil terkumpul: ' + semua.length + '.');
  if (jenisHalaman === 'warna' && !hasil.warna.length) {
    console.warn('Tidak ada foto warna yang terbaca. Gulir halaman sampai semua warna tampil, lalu jalankan lagi.');
  }
  if (jenisHalaman === 'gambar' && !hasil.eksterior.length && !hasil.interior.length) {
    console.warn('Tidak ada foto yang terbaca. Gulir halaman sampai semua foto tampil, lalu jalankan lagi.');
  }
})();
