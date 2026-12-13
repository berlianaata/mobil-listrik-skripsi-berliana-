<?php
// ============================================================
// FILE: includes/xlsx.php
// FUNGSI: Pembaca berkas Excel (.xlsx) sederhana TANPA pustaka luar, khusus membaca
//         nilai sel (angka dan teks) dari sheet. Dipakai halaman Validasi agar berkas
//         Excel penelitian dapat diunggah apa adanya.
// KEAMANAN: hanya membaca; tidak menjalankan makro; menolak DOCTYPE/ENTITY (XXE);
//           membatasi ukuran terurai, jumlah entri, baris, dan kolom (zip bomb).
// CATATAN : nilai rumus dibaca dari hasil hitung yang tersimpan Excel (cache).
//           Berkas yang dibuat program lain dan belum pernah dibuka/disimpan di Excel
//           dapat belum memuat hasil hitung (sel terbaca kosong).
// ============================================================

const XLSX_MAKS_ENTRI    = 500;
const XLSX_MAKS_TERURAI  = 20 * 1024 * 1024;   // per entri XML
const XLSX_MAKS_BARIS    = 5000;
const XLSX_MAKS_KOLOM    = 100;

/** Indeks kolom (0 = A) dari referensi sel seperti "AB12"; null bila tidak valid. */
function xlsxKolomDariRef(string $ref): ?int {
    if (!preg_match('/^([A-Z]{1,3})(\d+)$/', $ref, $m)) return null;
    $n = 0;
    foreach (str_split($m[1]) as $h) $n = $n * 26 + (ord($h) - 64);
    return $n - 1;
}

/** Nilai atribut tanpa namespace (aman setelah children(ns)). */
function xlsxAttr(SimpleXMLElement $el, string $nama): string {
    $a = $el->attributes();
    return isset($a[$nama]) ? (string)$a[$nama] : '';
}

/** Baca satu entri teks dari arsip dengan pemeriksaan ukuran. */
function xlsxBacaEntri(ZipArchive $zip, string $nama): ?string {
    $st = $zip->statName($nama);
    if ($st === false) return null;
    if ($st['size'] > XLSX_MAKS_TERURAI) throw new RuntimeException('Isi berkas Excel terlalu besar.');
    $isi = $zip->getFromName($nama);
    if ($isi === false) return null;
    if (preg_match('/<!DOCTYPE|<!ENTITY/i', substr($isi, 0, 4096)) || stripos($isi, '<!ENTITY') !== false) {
        throw new RuntimeException('Berkas Excel memuat deklarasi XML yang tidak diizinkan.');
    }
    return $isi;
}

function xlsxXml(string $isi): SimpleXMLElement {
    $prev = libxml_use_internal_errors(true);
    $x = simplexml_load_string($isi, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$x) throw new RuntimeException('Berkas Excel rusak atau bukan format .xlsx yang valid.');
    return $x;
}

/**
 * Baca seluruh sheet. Mengembalikan [nama sheet => [nomor baris => [indeks kolom => nilai]]].
 * Nilai angka bertipe float; teks bertipe string. Sel kosong tidak disertakan.
 * @throws RuntimeException dengan pesan yang aman ditampilkan ke pengguna.
 */
function xlsxBaca(string $path): array {
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Ekstensi PHP "zip" belum aktif, sehingga berkas .xlsx tidak dapat dibaca. Aktifkan extension=zip di php.ini (XAMPP: C:\\xampp\\php\\php.ini), lalu restart Apache.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Berkas bukan Excel (.xlsx) yang valid.');
    try {
        if ($zip->numFiles > XLSX_MAKS_ENTRI) throw new RuntimeException('Berkas Excel memuat terlalu banyak komponen.');
        $wbXml = xlsxBacaEntri($zip, 'xl/workbook.xml');
        $relXml = xlsxBacaEntri($zip, 'xl/_rels/workbook.xml.rels');
        if ($wbXml === null || $relXml === null) throw new RuntimeException('Berkas bukan Excel (.xlsx) yang valid (workbook tidak ditemukan).');

        // relasi: rId => target
        $rel = [];
        $r = xlsxXml($relXml);
        foreach ($r->children('http://schemas.openxmlformats.org/package/2006/relationships') as $e) {
            $rel[xlsxAttr($e, 'Id')] = xlsxAttr($e, 'Target');
        }
        // daftar sheet
        $sheets = [];
        $wb = xlsxXml($wbXml);
        $main = $wb->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach ($main->sheets->sheet ?? [] as $s) {
            $rid = (string)$s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $t = $rel[$rid] ?? null;
            if ($t === null) continue;
            $t = ltrim($t, '/');
            if (strpos($t, 'xl/') !== 0) $t = 'xl/' . $t;
            $sheets[xlsxAttr($s, 'name')] = $t;
        }
        // shared strings
        $ss = [];
        $ssXml = xlsxBacaEntri($zip, 'xl/sharedStrings.xml');
        if ($ssXml !== null) {
            $x = xlsxXml($ssXml)->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            foreach ($x->si as $si) {
                $t = '';
                if (isset($si->t)) $t .= (string)$si->t;
                foreach ($si->r as $run) $t .= (string)$run->t;
                $ss[] = $t;
            }
        }
        // isi sheet
        $hasil = [];
        foreach ($sheets as $nama => $berkas) {
            $isi = xlsxBacaEntri($zip, $berkas);
            if ($isi === null) continue;
            $x = xlsxXml($isi)->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $baris = [];
            $nRow = 0;
            foreach ($x->sheetData->row ?? [] as $row) {
                if (++$nRow > XLSX_MAKS_BARIS) break;
                $no = (int)xlsxAttr($row, 'r');
                if ($no <= 0) continue;
                foreach ($row->c as $c) {
                    $col = xlsxKolomDariRef(xlsxAttr($c, 'r'));
                    if ($col === null || $col >= XLSX_MAKS_KOLOM) continue;
                    $tipe = xlsxAttr($c, 't');
                    $v = null;
                    if ($tipe === 'inlineStr') {
                        $v = (string)($c->is->t ?? '');
                        foreach ($c->is->r ?? [] as $run) $v .= (string)$run->t;
                    } elseif (isset($c->v)) {
                        $mentah = (string)$c->v;
                        if ($tipe === 's')            $v = $ss[(int)$mentah] ?? null;
                        elseif ($tipe === 'str')      $v = $mentah;
                        elseif ($tipe === 'b' || $tipe === 'e') $v = null;
                        elseif (is_numeric($mentah))  $v = (float)$mentah;
                    }
                    if ($v === null || $v === '') continue;
                    $baris[$no][$col] = $v;
                }
            }
            $hasil[$nama] = $baris;
        }
        return $hasil;
    } finally {
        $zip->close();
    }
}
