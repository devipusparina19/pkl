<?php

namespace App\Exports;

/**
 * Pendukung bersama untuk ekspor Excel dan PDF laporan riwayat pelatihan.
 *  - Palet warna pie satu sumber (Excel, PDF, dan halaman laporan memakai konstanta yang sama)
 *  - Warna jenis kelamin sama dengan dashboard admin & publik:
 *    laki-laki biru, perempuan merah
 *  - Penyesuaian payload: hapus kolom "Keikutsertaan" pada tabel
 *    "Rincian Sumber Dana" dan ubah judul pie.
 *  - Blok identitas laporan (infoItems): satu sumber untuk Excel dan PDF,
 *    memuat SELURUH filter halaman laporan (data pelatihan dan data peserta).
 * Data, perhitungan, dan fungsi lain tidak diubah.
 */
class ReportExportSupport
{
    /** Warna jenis kelamin (sama dengan dashboard admin & publik). */
    public const GENDER_MALE = '2457D6';   // biru
    public const GENDER_FEMALE = 'E04255'; // merah

    /**
     * Warna irisan pie (urutan = urutan baris tabel), kontras tinggi:
     * biru, merah, hijau, oranye, ungu, cyan, abu gelap, pink.
     * Dua warna pertama sama dengan warna jenis kelamin.
     */
    public const PALETTE = [
        '2457D6', // biru  (sama dengan laki-laki)
        'E04255', // merah (sama dengan perempuan)
        '16A34A', // hijau
        'F59E0B', // oranye
        '7C3AED', // ungu
        '06B6D4', // cyan
        '374151', // abu gelap
        'EC4899', // pink
    ];

    public const PIE_TITLE_OLD = 'Keikutsertaan Berdasarkan Sumber Dana';
    public const PIE_TITLE_NEW = 'Pelatihan Berdasarkan Sumber Dana';

    public const TABLE_KEY = 'Rincian Sumber Dana';
    public const COLUMN_REMOVED = 'Keikutsertaan';

    /**
     * Warna satu irisan pie (tanpa tanda #).
     * Label jenis kelamin selalu memakai warna tetapnya; selain itu
     * memakai palet berdasarkan urutan irisan.
     */
    public static function colorFor(string $label, int $index): string
    {
        $text = mb_strtolower(trim($label));

        if ($text !== '') {
            if (str_contains($text, 'laki')) {
                return self::GENDER_MALE;
            }

            if (str_contains($text, 'perempuan') || str_contains($text, 'wanita')) {
                return self::GENDER_FEMALE;
            }
        }

        return self::PALETTE[$index % count(self::PALETTE)];
    }

    /**
     * Daftar baris identitas laporan [label, nilai] untuk Excel dan PDF.
     * Urutan sama dengan halaman laporan:
     *   Tahun, Kategori,
     *   DATA PELATIHAN : provinsi, kab/kota, bentuk, instansi pelatihan,
     *   DATA PESERTA   : provinsi asal, kab/kota asal, instansi peserta,
     *   Keikutsertaan, Pencarian.
     */
    public static function infoItems(array $meta, string $exportedAt, string $system): array
    {
        // Filter kosong => teks "semua"; nilai "-" => data belum diisi.
        $pick = function ($value, string $all): string {
            $value = trim((string) ($value ?? ''));

            if ($value === '') {
                return $all;
            }

            return $value === '-' ? 'Belum diisi' : $value;
        };

        $items = [['Sumber Data', $system]];

        if (!empty($meta['type_label'])) {
            $items[] = ['Jenis Ekspor', $meta['type_label']];
        }

        $items[] = ['Tahun Pelatihan', (string) ($meta['year'] ?? '-')];
        $items[] = ['Tanggal dan Waktu Ekspor', $exportedAt];
        $items[] = ['Kategori Pelatihan', $pick($meta['category'] ?? '', 'Semua kategori')];

        // Data pelatihan
        $items[] = ['Provinsi Pelatihan', $pick($meta['training_province'] ?? '', 'Semua provinsi pelatihan')];
        $items[] = ['Kab/Kota Pelatihan', $pick($meta['training_district'] ?? '', 'Semua kabupaten/kota pelatihan')];
        $items[] = ['Bentuk Pelatihan', $pick($meta['training_form'] ?? '', 'Semua bentuk pelatihan')];
        $items[] = ['Instansi Pelatihan', $pick($meta['training_institution'] ?? '', 'Semua instansi pelatihan')];

        // Data peserta
        $items[] = ['Provinsi Asal Peserta', $pick($meta['province'] ?? '', 'Semua provinsi asal')];
        $items[] = ['Kab/Kota Asal Peserta', $pick($meta['district'] ?? '', 'Semua kabupaten/kota asal')];
        $items[] = ['Instansi Peserta', $pick($meta['institution'] ?? '', 'Semua instansi peserta')];

        $items[] = ['Keikutsertaan', (string) ($meta['minimum_label'] ?? 'Semua keikutsertaan')];

        if (trim((string) ($meta['search'] ?? '')) !== '') {
            $items[] = ['Kata Kunci Pencarian', (string) $meta['search']];
        }

        return $items;
    }

    public static function normalize(array $report): array
    {
        foreach (['tables', 'details'] as $key) {
            foreach (($report[$key] ?? []) as $i => $table) {
                if (is_array($table)) {
                    $report[$key][$i] = self::normalizeTable($table);
                }
            }
        }

        return $report;
    }

    private static function normalizeTable(array $t): array
    {
        // Judul pie
        if (!empty($t['pie']['title'])) {
            $t['pie']['title'] = str_ireplace(self::PIE_TITLE_OLD, self::PIE_TITLE_NEW, (string) $t['pie']['title']);
        }

        // Hapus kolom "Keikutsertaan" hanya pada tabel "Rincian Sumber Dana"
        if (
            empty($t['title'])
            || stripos((string) $t['title'], self::TABLE_KEY) === false
            || empty($t['columns'])
        ) {
            return $t;
        }

        $remove = [];
        foreach ($t['columns'] as $i => $col) {
            if (strcasecmp(trim((string) ($col['label'] ?? '')), self::COLUMN_REMOVED) === 0) {
                $remove[] = $i;
            }
        }

        if (!$remove) {
            return $t;
        }

        // Peta indeks lama -> indeks baru
        $map = [];
        $new = 0;
        foreach (array_keys($t['columns']) as $i) {
            if (!in_array($i, $remove, true)) {
                $map[$i] = $new++;
            }
        }

        $drop = array_flip($remove);

        $t['columns'] = array_values(array_diff_key($t['columns'], $drop));

        foreach (($t['rows'] ?? []) as $r => $row) {
            if (isset($row['cells']) && is_array($row['cells'])) {
                $t['rows'][$r]['cells'] = array_values(array_diff_key($row['cells'], $drop));
            }
        }

        if (!empty($t['total']['cells']) && is_array($t['total']['cells'])) {
            $t['total']['cells'] = array_values(array_diff_key($t['total']['cells'], $drop));
        }

        // Sesuaikan indeks kolom yang dipakai diagram pie
        if (!empty($t['pie'])) {
            $label = $t['pie']['label'] ?? null;
            $value = $t['pie']['value'] ?? null;

            $t['pie']['label'] = $map[$label] ?? 0;

            if (isset($map[$value])) {
                $t['pie']['value'] = $map[$value];
            } else {
                // Cadangan: kolom nilai pie ikut terhapus -> pakai kolom angka pertama yang tersisa
                $fallback = null;
                foreach ($t['columns'] as $i => $col) {
                    if ($i !== $t['pie']['label'] && str_contains((string) ($col['format'] ?? ''), '#,##0')) {
                        $fallback = $i;
                        break;
                    }
                }
                $t['pie']['value'] = $fallback ?? 1;
            }
        }

        return $t;
    }
}