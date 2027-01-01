<?php

declare(strict_types=1);

require_once __DIR__ . '/datetime_display.php';

require_once __DIR__ . '/app.php';

function jadwal_tampilan_grup(PDO $pdo): string
{
    $g = strtolower(trim((string) app_setting($pdo, 'jadwal_tampilan_grup', 'kegiatan')));

    return in_array($g, ['kegiatan', 'tingkatan', 'pembimbing'], true) ? $g : 'kegiatan';
}

function jadwal_simpan_tampilan_grup(PDO $pdo, string $grup): void
{
    $grup = strtolower(trim($grup));
    if (!in_array($grup, ['kegiatan', 'tingkatan', 'pembimbing'], true)) {
        $grup = 'kegiatan';
    }
    save_setting($pdo, 'jadwal_tampilan_grup', $grup);
}

/** Kunci slot jam untuk pengelompokan (jam berbeda = baris grup terpisah). */
function jadwal_slot_jam_key(array $row): string
{
    return jadwal_jam_ringkas($row);
}

/**
 * @param list<array<string, mixed>> $jadwalList
 * @return array<string, array<int, list<array<string, mixed>>>>
 */
function jadwal_kelompokkan_per_tingkatan(array $jadwalList): array
{
    $flat = jadwal_kelompokkan_dengan_slot_jam($jadwalList, static function (array $row): string {
        return (string) ($row['tingkatan'] ?? '-');
    });
    $out = [];
    foreach ($flat as $tg => $byJam) {
        foreach ($byJam as $byHari) {
            foreach ($byHari as $hk => $items) {
                if (!isset($out[$tg][$hk])) {
                    $out[$tg][$hk] = [];
                }
                foreach ($items as $item) {
                    $out[$tg][$hk][] = $item;
                }
            }
        }
    }

    return $out;
}

/**
 * @param list<array<string, mixed>> $jadwalList
 * @return array<string, array<int, list<array<string, mixed>>>>
 */
function jadwal_kelompokkan_per_kegiatan(array $jadwalList): array
{
    return jadwal_kelompokkan_dengan_hari_jam($jadwalList, static function (array $row): string {
        $nama = trim((string) ($row['nama_kegiatan'] ?? ''));

        return $nama !== '' ? $nama : '—';
    });
}

/**
 * @param list<array<string, mixed>> $jadwalList
 * @return array<string, array<string, array<int, list<array<string, mixed>>>>>
 */
function jadwal_kelompokkan_per_pembimbing(array $jadwalList): array
{
    return jadwal_kelompokkan_dengan_hari_jam($jadwalList, static function (array $row): string {
        $nama = trim((string) ($row['nama_pembimbing'] ?? ''));
        if ($nama === '' || $nama === '-') {
            return 'Belum ada pembimbing';
        }

        return $nama;
    });
}

/**
 * Grup utama → hari → slot jam → baris jadwal.
 *
 * @param list<array<string, mixed>> $jadwalList
 * @param callable(array<string, mixed>): string $grupLabelFn
 * @return array<string, array<int, array<string, list<array<string, mixed>>>>>
 */
function jadwal_kelompokkan_dengan_hari_jam(array $jadwalList, callable $grupLabelFn): array
{
    $out = [];
    foreach ($jadwalList as $row) {
        $grup = $grupLabelFn($row);
        $hk = (int) ($row['hari_ke'] ?? 0);
        $jamKey = jadwal_slot_jam_key($row);
        if (!isset($out[$grup])) {
            $out[$grup] = [];
        }
        if (!isset($out[$grup][$hk])) {
            $out[$grup][$hk] = [];
        }
        if (!isset($out[$grup][$hk][$jamKey])) {
            $out[$grup][$hk][$jamKey] = [];
        }
        $out[$grup][$hk][$jamKey][] = $row;
    }

    return $out;
}

/**
 * Gabung baris: kegiatan + jam + pembimbing + tempat sama → satu baris (tingkatan & hari digabung).
 *
 * @param list<array<string, mixed>> $items
 * @return list<array<string, mixed>>
 */
function jadwal_gabung_baris_serupa(array $items): array
{
    $map = [];
    foreach ($items as $item) {
        $key = implode('|', [
            (int) ($item['kegiatan_id'] ?? 0),
            jadwal_norm_jam((string) ($item['jam_mulai'] ?? '')),
            jadwal_norm_jam((string) ($item['jam_selesai'] ?? '')),
            (int) ($item['pembimbing_id'] ?? 0),
            trim((string) ($item['tempat'] ?? '')),
        ]);
        if (!isset($map[$key])) {
            $map[$key] = $item;
            $map[$key]['_merge_ids'] = [(int) ($item['id'] ?? 0)];
            $tk = trim((string) ($item['tingkatan'] ?? ''));
            $map[$key]['_tingkatan_list'] = $tk !== '' ? [$tk] : [];
            $hk = (int) ($item['hari_ke'] ?? 0);
            $map[$key]['_hari_list'] = $hk > 0 ? [$hk] : [];
        } else {
            $id = (int) ($item['id'] ?? 0);
            if ($id > 0 && !in_array($id, $map[$key]['_merge_ids'], true)) {
                $map[$key]['_merge_ids'][] = $id;
            }
            $tk = trim((string) ($item['tingkatan'] ?? ''));
            if ($tk !== '' && !in_array($tk, $map[$key]['_tingkatan_list'], true)) {
                $map[$key]['_tingkatan_list'][] = $tk;
            }
            $hk = (int) ($item['hari_ke'] ?? 0);
            if ($hk > 0 && !in_array($hk, $map[$key]['_hari_list'], true)) {
                $map[$key]['_hari_list'][] = $hk;
            }
        }
    }
    $out = array_values($map);
    usort($out, static function (array $a, array $b): int {
        $c = strcmp((string) ($a['jam_mulai'] ?? ''), (string) ($b['jam_mulai'] ?? ''));
        if ($c !== 0) {
            return $c;
        }
        $ha = $a['_hari_list'] ?? [];
        $hb = $b['_hari_list'] ?? [];
        if (!is_array($ha) || $ha === []) {
            $ha = [99];
        }
        if (!is_array($hb) || $hb === []) {
            $hb = [99];
        }

        return min($ha) <=> min($hb);
    });

    return $out;
}

/** @param list<int> $hariList @param array<int,string> $hariLabels */
function jadwal_hari_list_label(array $hariList, array $hariLabels): string
{
    if (in_array(0, array_map('intval', $hariList), true)) {
        return $hariLabels[0] ?? 'Setiap hari';
    }
    $hariList = array_values(array_unique(array_filter(array_map('intval', $hariList), static fn (int $h): bool => $h > 0)));
    sort($hariList, SORT_NUMERIC);
    if ($hariList === []) {
        return '—';
    }
    $parts = [];
    foreach ($hariList as $hk) {
        $parts[] = $hariLabels[$hk] ?? ('Hari ' . $hk);
    }

    return implode(', ', $parts);
}

/** Singkatan 3 huruf untuk label hari (Sen, Sel, …). */
function jadwal_hari_singkat3(int $hariKe, array $hariLabels): string
{
    if ($hariKe === 0) {
        return 'Harian';
    }
    $full = $hariLabels[$hariKe] ?? ('H' . $hariKe);

    return mb_strtoupper(mb_substr($full, 0, 1)) . mb_substr($full, 1, 2);
}

/**
 * Normalisasi daftar hari ke 1–7 (0 = setiap hari).
 *
 * @param list<int> $hariList
 * @return list<int>
 */
function jadwal_hari_list_normalize(array $hariList): array
{
    $hasDaily = in_array(0, array_map('intval', $hariList), true);
    if ($hasDaily) {
        return [1, 2, 3, 4, 5, 6, 7];
    }
    $out = array_values(array_unique(array_filter(array_map('intval', $hariList), static fn (int $h): bool => $h >= 1 && $h <= 7)));
    sort($out, SORT_NUMERIC);

    return $out;
}

/**
 * Label hari ringkas: Harian · Sen–Kam · Sen, Rab +N.
 *
 * @param list<int> $hariList
 * @param array<int,string> $hariLabels
 */
function jadwal_hari_list_label_ringkas(array $hariList, array $hariLabels): string
{
    $days = jadwal_hari_list_normalize($hariList);
    if ($days === [] || count($days) === 7) {
        return 'Harian';
    }
    if (count($days) === 1) {
        return jadwal_hari_singkat3($days[0], $hariLabels);
    }

    $ranges = [];
    $start = $days[0];
    $prev = $days[0];
    for ($i = 1, $n = count($days); $i <= $n; $i++) {
        $cur = $days[$i] ?? null;
        if ($cur !== null && $cur === $prev + 1) {
            $prev = $cur;
            continue;
        }
        $ranges[] = $start === $prev
            ? jadwal_hari_singkat3($start, $hariLabels)
            : jadwal_hari_singkat3($start, $hariLabels) . '–' . jadwal_hari_singkat3($prev, $hariLabels);
        if ($cur !== null) {
            $start = $cur;
            $prev = $cur;
        }
    }

    if (count($ranges) <= 2) {
        return implode(', ', $ranges);
    }

    return $ranges[0] . ', ' . $ranges[1] . ' +' . (count($ranges) - 2);
}

/**
 * Badge HTML ringkas untuk kolom hari (daftar/tabel).
 *
 * @param list<int> $hariList
 * @param array<int,string> $hariLabels
 */
function jadwal_hari_list_badges_html(array $hariList, array $hariLabels): string
{
    $days = jadwal_hari_list_normalize($hariList);
    $fullLabel = jadwal_hari_list_label($hariList, $hariLabels);
    $ringkas = jadwal_hari_list_label_ringkas($hariList, $hariLabels);
    $title = htmlspecialchars($fullLabel !== '—' ? $fullLabel : $ringkas, ENT_QUOTES, 'UTF-8');

    if ($days === [] || count($days) === 7) {
        return '<span class="badge text-bg-light border jadwal-peta-hari jadwal-peta-hari--daily" title="' . $title . '">Harian</span>';
    }

    if (count($days) === 1) {
        $hk = $days[0];
        $slug = jadwal_hari_badge_slug($hk);

        return '<span class="jadwal-peta-hari jadwal-peta-hari--' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . '" title="' . $title . '">'
            . htmlspecialchars(jadwal_hari_singkat3($hk, $hariLabels)) . '</span>';
    }

    $ranges = [];
    $start = $days[0];
    $prev = $days[0];
    for ($i = 1, $n = count($days); $i <= $n; $i++) {
        $cur = $days[$i] ?? null;
        if ($cur !== null && $cur === $prev + 1) {
            $prev = $cur;
            continue;
        }
        $ranges[] = ['start' => $start, 'end' => $prev];
        if ($cur !== null) {
            $start = $cur;
            $prev = $cur;
        }
    }

    $html = '';
    $shown = 0;
    foreach ($ranges as $range) {
        if ($shown >= 2) {
            break;
        }
        $slug = jadwal_hari_badge_slug($range['start']);
        $lbl = $range['start'] === $range['end']
            ? jadwal_hari_singkat3($range['start'], $hariLabels)
            : jadwal_hari_singkat3($range['start'], $hariLabels) . '–' . jadwal_hari_singkat3($range['end'], $hariLabels);
        $html .= '<span class="jadwal-peta-hari jadwal-peta-hari--' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . ' me-1" title="' . $title . '">'
            . htmlspecialchars($lbl) . '</span>';
        $shown++;
    }
    $extra = count($ranges) - $shown;
    if ($extra > 0) {
        $html .= '<span class="badge text-bg-secondary">+' . $extra . '</span>';
    }

    return $html;
}

/**
 * @param array<string, array<int, array<string, list<array<string, mixed>>>>> $grouped
 */
function jadwal_urutkan_grup_hari_jam(array &$grouped): void
{
    foreach ($grouped as &$byHari) {
        ksort($byHari, SORT_NUMERIC);
        foreach ($byHari as &$byJam) {
            uksort($byJam, static fn (string $a, string $b): int => strcmp($a, $b));
            foreach ($byJam as &$items) {
                usort($items, static function (array $x, array $y): int {
                    return strcmp((string) ($x['tingkatan'] ?? ''), (string) ($y['tingkatan'] ?? ''));
                });
            }
            unset($items);
        }
        unset($byJam);
    }
    unset($byHari);
}

/**
 * Grup utama → slot jam → hari → baris jadwal (hari langsung masuk per blok).
 *
 * @param list<array<string, mixed>> $jadwalList
 * @param callable(array<string, mixed>): string $grupLabelFn
 * @return array<string, array<string, array<int, list<array<string, mixed>>>>>
 */
function jadwal_kelompokkan_dengan_slot_jam(array $jadwalList, callable $grupLabelFn): array
{
    $out = [];
    foreach ($jadwalList as $row) {
        $grup = $grupLabelFn($row);
        $jamKey = jadwal_slot_jam_key($row);
        $hk = (int) ($row['hari_ke'] ?? 0);
        if (!isset($out[$grup])) {
            $out[$grup] = [];
        }
        if (!isset($out[$grup][$jamKey])) {
            $out[$grup][$jamKey] = [];
        }
        if (!isset($out[$grup][$jamKey][$hk])) {
            $out[$grup][$jamKey][$hk] = [];
        }
        $out[$grup][$jamKey][$hk][] = $row;
    }

    return $out;
}

/**
 * @param array<string, array<string, array<int, list<array<string, mixed>>>>> $grouped
 */
function jadwal_urutkan_grup_slot_jam(array &$grouped): void
{
    foreach ($grouped as &$byJam) {
        uksort($byJam, static function (string $a, string $b): int {
            return strcmp($a, $b);
        });
        foreach ($byJam as &$byHari) {
            ksort($byHari, SORT_NUMERIC);
            foreach ($byHari as &$items) {
                usort($items, static function (array $x, array $y): int {
                    $c = strcmp((string) ($x['jam_mulai'] ?? ''), (string) ($y['jam_mulai'] ?? ''));
                    if ($c !== 0) {
                        return $c;
                    }

                    return strcmp((string) ($x['tingkatan'] ?? ''), (string) ($y['tingkatan'] ?? ''));
                });
            }
            unset($items);
        }
        unset($byHari);
    }
    unset($byJam);
}

/**
 * @param array<string, array<int, list<array<string, mixed>>>> $grouped
 */
function jadwal_urutkan_grup_hari(array &$grouped): void
{
    foreach ($grouped as &$byHari) {
        ksort($byHari, SORT_NUMERIC);
        foreach ($byHari as &$items) {
            usort($items, static function (array $a, array $b): int {
                $c = strcmp((string) ($a['jam_mulai'] ?? ''), (string) ($b['jam_mulai'] ?? ''));
                if ($c !== 0) {
                    return $c;
                }

                return strcmp((string) ($a['tingkatan'] ?? ''), (string) ($b['tingkatan'] ?? ''));
            });
        }
        unset($items);
    }
    unset($byHari);
}

/**
 * @param list<array<string, mixed>> $kegiatanAktif
 * @return array<string, list<array<string, mixed>>>
 */
function jadwal_kelompokkan_kegiatan_aktif(array $kegiatanAktif): array
{
    $out = [];
    foreach ($kegiatanAktif as $row) {
        $nama = trim((string) ($row['nama_kegiatan'] ?? ''));
        if ($nama === '') {
            $nama = '—';
        }
        $out[$nama][] = $row;
    }
    foreach ($out as &$rows) {
        usort($rows, static function (array $a, array $b): int {
            $c = strcmp((string) ($a['jam_mulai'] ?? ''), (string) ($b['jam_mulai'] ?? ''));
            if ($c !== 0) {
                return $c;
            }

            return strcmp((string) ($a['tingkatan'] ?? ''), (string) ($b['tingkatan'] ?? ''));
        });
    }
    unset($rows);

    return $out;
}

/**
 * Matriks jadwal per kegiatan × hari (tampilan ringkas sekali lihat).
 *
 * @param list<array<string,mixed>> $jadwalList
 * @param array<int,string> $hariLabels
 * @return array{order:list<string>,matrix:array<string,array<int,list<array<string,mixed>>>>,hari_cols:list<int>}
 */
function jadwal_matrix_per_kegiatan(array $jadwalList, array $hariLabels): array
{
    $matrix = [];
    $order = [];
    foreach ($jadwalList as $row) {
        $nama = trim((string) ($row['nama_kegiatan'] ?? ''));
        if ($nama === '') {
            $nama = '—';
        }
        $hk = (int) ($row['hari_ke'] ?? 0);
        if (!isset($matrix[$nama])) {
            $matrix[$nama] = [];
            $order[] = $nama;
        }
        if (!isset($matrix[$nama][$hk])) {
            $matrix[$nama][$hk] = [];
        }
        $matrix[$nama][$hk][] = $row;
    }

    foreach ($matrix as &$byHari) {
        foreach ($byHari as &$items) {
            usort($items, static function (array $a, array $b): int {
                $c = strcmp((string) ($a['jam_mulai'] ?? ''), (string) ($b['jam_mulai'] ?? ''));
                if ($c !== 0) {
                    return $c;
                }

                return strcmp((string) ($a['tingkatan'] ?? ''), (string) ($b['tingkatan'] ?? ''));
            });
        }
        unset($items);
    }
    unset($byHari);

    sort($order, SORT_NATURAL | SORT_FLAG_CASE);

    $hariCols = [];
    foreach (array_keys($hariLabels) as $k) {
        $hariCols[] = (int) $k;
    }
    usort($hariCols, static function (int $a, int $b): int {
        if ($a === 0) {
            return 1;
        }
        if ($b === 0) {
            return -1;
        }

        return $a <=> $b;
    });

    return ['order' => $order, 'matrix' => $matrix, 'hari_cols' => $hariCols];
}

/**
 * Baris jadwal untuk peta tabel: urut kegiatan → hari → jam → tingkatan.
 *
 * @param list<array<string,mixed>> $jadwalList
 * @return list<array<string,mixed>>
 */
function jadwal_peta_rows_sorted(array $jadwalList): array
{
    $rows = $jadwalList;
    usort($rows, static function (array $a, array $b): int {
        $c = strcasecmp((string) ($a['nama_kegiatan'] ?? ''), (string) ($b['nama_kegiatan'] ?? ''));
        if ($c !== 0) {
            return $c;
        }
        $ha = (int) ($a['hari_ke'] ?? 0);
        $hb = (int) ($b['hari_ke'] ?? 0);
        if ($ha !== $hb) {
            if ($ha === 0) {
                return -1;
            }
            if ($hb === 0) {
                return 1;
            }

            return $ha <=> $hb;
        }
        $c = strcmp((string) ($a['jam_mulai'] ?? ''), (string) ($b['jam_mulai'] ?? ''));
        if ($c !== 0) {
            return $c;
        }

        return strcmp((string) ($a['tingkatan'] ?? ''), (string) ($b['tingkatan'] ?? ''));
    });

    return $rows;
}

/**
 * Peta jadwal dengan baris digabung: kegiatan + hari + jam sama → satu baris (tingkatan digabung).
 *
 * @param list<array<string,mixed>> $jadwalList
 * @return list<array<string,mixed>>
 */
function jadwal_peta_rows_gabung(array $jadwalList): array
{
    $sorted = jadwal_peta_rows_sorted($jadwalList);
    $out = [];
    foreach ($sorted as $row) {
        $key = implode('|', [
            trim((string) ($row['nama_kegiatan'] ?? '')),
            jadwal_norm_jam((string) ($row['jam_mulai'] ?? '')),
            jadwal_norm_jam((string) ($row['jam_selesai'] ?? '')),
            (int) ($row['pembimbing_id'] ?? 0),
            trim((string) ($row['tempat'] ?? '')),
        ]);
        if (!isset($out[$key])) {
            $out[$key] = $row;
            $out[$key]['_merge_ids'] = [(int) ($row['id'] ?? 0)];
            $tk = trim((string) ($row['tingkatan'] ?? ''));
            $out[$key]['_tingkatan_list'] = $tk !== '' ? [$tk] : [];
            $hk = (int) ($row['hari_ke'] ?? 0);
            $out[$key]['_hari_list'] = $hk > 0 ? [$hk] : [];
            $out[$key]['tingkatan'] = $tk;
        } else {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0 && !in_array($id, $out[$key]['_merge_ids'], true)) {
                $out[$key]['_merge_ids'][] = $id;
            }
            $tk = trim((string) ($row['tingkatan'] ?? ''));
            if ($tk !== '' && !in_array($tk, $out[$key]['_tingkatan_list'], true)) {
                $out[$key]['_tingkatan_list'][] = $tk;
            }
            $hk = (int) ($row['hari_ke'] ?? 0);
            if ($hk > 0 && !in_array($hk, $out[$key]['_hari_list'], true)) {
                $out[$key]['_hari_list'][] = $hk;
            }
            $out[$key]['tingkatan'] = implode(', ', $out[$key]['_tingkatan_list']);
        }
    }

    return array_values($out);
}

/** Slug warna badge hari (0–7). */
function jadwal_hari_badge_slug(int $hariKe): string
{
    return match ($hariKe) {
        0 => 'semua',
        1 => 'sen',
        2 => 'sel',
        3 => 'rab',
        4 => 'kam',
        5 => 'jum',
        6 => 'sab',
        7 => 'min',
        default => 'lain',
    };
}

/** Format jam jadwal singkat: 07:00–08:30 (24 jam). */
function jadwal_jam_ringkas(array $row): string
{
    return app_format_jam_rentang(
        (string) ($row['jam_mulai'] ?? ''),
        (string) ($row['jam_selesai'] ?? '')
    );
}

function jadwal_norm_jam(string $jam): string
{
    $jam = trim($jam);
    if (preg_match('/^\d{1,2}:\d{2}/', $jam)) {
        return substr($jam, 0, 5) . ':00';
    }

    return '00:00:00';
}

/** Apakah dua rentang jam saling tumpang (bukan hanya tepat sama). */
function jadwal_waktu_bentrok(string $mulai1, string $selesai1, string $mulai2, string $selesai2): bool
{
    $a1 = jadwal_norm_jam($mulai1);
    $b1 = jadwal_norm_jam($selesai1);
    $a2 = jadwal_norm_jam($mulai2);
    $b2 = jadwal_norm_jam($selesai2);
    if ($b1 <= $a1 || $b2 <= $a2) {
        return false;
    }

    return $a1 < $b2 && $a2 < $b1;
}

function jadwal_hari_bentrok(int $hariA, int $hariB): bool
{
    return $hariA === 0 || $hariB === 0 || $hariA === $hariB;
}

function jadwal_tingkatan_bentrok(string $tingkatanA, string $tingkatanB): bool
{
    $a = trim($tingkatanA);
    $b = trim($tingkatanB);
    if ($a === '' || $b === '') {
        return false;
    }
    if (strcasecmp($a, 'Semua Tingkatan') === 0 || strcasecmp($b, 'Semua Tingkatan') === 0) {
        return true;
    }

    return strcasecmp($a, $b) === 0;
}

function jadwal_normalize_nama_kegiatan(string $nama): string
{
    $nama = trim($nama);
    if ($nama === '') {
        return '';
    }
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($nama, 'UTF-8');
    }

    return strtolower($nama);
}

/**
 * Master kegiatan lain (id berbeda) dengan nama sama — case-insensitive.
 *
 * @return list<array{id:int,nama_kegiatan:string}>
 */
function jadwal_kegiatan_same_nama_others(PDO $pdo, string $namaKegiatan, int $excludeKegiatanId = 0): array
{
    if (!table_exists($pdo, 'kegiatan')) {
        return [];
    }
    $norm = jadwal_normalize_nama_kegiatan($namaKegiatan);
    if ($norm === '') {
        return [];
    }
    $rows = $pdo->query('SELECT id, nama_kegiatan FROM kegiatan WHERE COALESCE(is_active, 1) = 1 ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0 || $id === $excludeKegiatanId) {
            continue;
        }
        if (jadwal_normalize_nama_kegiatan((string) ($row['nama_kegiatan'] ?? '')) !== $norm) {
            continue;
        }
        $out[] = ['id' => $id, 'nama_kegiatan' => (string) ($row['nama_kegiatan'] ?? '')];
    }

    return $out;
}

/**
 * Grup dobel: nama kegiatan sama + tingkatan sama, ≥2 master kegiatan.id.
 *
 * @return list<array<string, mixed>>
 */
function jadwal_find_duplicate_nama_tingkatan(PDO $pdo): array
{
    if (!table_exists($pdo, 'jadwal_kegiatan') || !table_exists($pdo, 'kegiatan')) {
        return [];
    }
    $st = $pdo->query('
        SELECT LOWER(TRIM(k.nama_kegiatan)) AS nama_norm,
               j.tingkatan,
               COUNT(DISTINCT j.kegiatan_id) AS jumlah_kegiatan,
               GROUP_CONCAT(DISTINCT k.id ORDER BY k.id) AS kegiatan_ids,
               MIN(k.nama_kegiatan) AS nama_tampil
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id
        WHERE COALESCE(k.is_active, 1) = 1
        GROUP BY nama_norm, j.tingkatan
        HAVING COUNT(DISTINCT j.kegiatan_id) > 1
        ORDER BY nama_norm, j.tingkatan
    ');

    return $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

/** @param array<string, mixed> $group */
function jadwal_duplicate_nama_tingkatan_message(array $group): string
{
    $nama = trim((string) ($group['nama_tampil'] ?? $group['nama_norm'] ?? 'Kegiatan'));
    $ting = trim((string) ($group['tingkatan'] ?? '-'));
    $ids = trim((string) ($group['kegiatan_ids'] ?? ''));

    return '"' . $nama . '" · tingkatan ' . $ting . ' · ID kegiatan: ' . ($ids !== '' ? $ids : '?');
}

function jadwal_kegiatan_has_jadwal_tingkatan(PDO $pdo, int $kegiatanId, string $tingkatan): bool
{
    if ($kegiatanId <= 0 || !table_exists($pdo, 'jadwal_kegiatan')) {
        return false;
    }
    $st = $pdo->prepare('SELECT tingkatan FROM jadwal_kegiatan WHERE kegiatan_id = :kid');
    $st->execute(['kid' => $kegiatanId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $t) {
        if (jadwal_tingkatan_bentrok($tingkatan, (string) $t)) {
            return true;
        }
    }

    return false;
}

/**
 * Slot baru memperparah duplikat nama+tingkatan (master beda ID, nama sama).
 *
 * @return array<string, mixed>|null
 */
function jadwal_would_duplicate_nama_tingkatan(PDO $pdo, int $kegiatanId, string $tingkatan): ?array
{
    if ($kegiatanId <= 0 || trim($tingkatan) === '') {
        return null;
    }
    $stN = $pdo->prepare('SELECT nama_kegiatan FROM kegiatan WHERE id = :id LIMIT 1');
    $stN->execute(['id' => $kegiatanId]);
    $nama = (string) ($stN->fetchColumn() ?: '');
    if ($nama === '') {
        return null;
    }
    if (jadwal_kegiatan_has_jadwal_tingkatan($pdo, $kegiatanId, $tingkatan)) {
        return null;
    }
    $others = jadwal_kegiatan_same_nama_others($pdo, $nama, $kegiatanId);
    foreach ($others as $other) {
        $oid = (int) ($other['id'] ?? 0);
        if ($oid <= 0) {
            continue;
        }
        if (jadwal_kegiatan_has_jadwal_tingkatan($pdo, $oid, $tingkatan)) {
            return [
                'kegiatan_id' => $kegiatanId,
                'other_kegiatan_id' => $oid,
                'nama_kegiatan' => $nama,
                'tingkatan' => $tingkatan,
            ];
        }
    }

    return null;
}

/** @param array<string, mixed> $conflict */
function jadwal_pesan_duplicate_nama_tingkatan(array $conflict): string
{
    $nama = (string) ($conflict['nama_kegiatan'] ?? 'Kegiatan');
    $ting = (string) ($conflict['tingkatan'] ?? '-');
    $otherId = (int) ($conflict['other_kegiatan_id'] ?? 0);
    $selfId = (int) ($conflict['kegiatan_id'] ?? 0);

    return 'Jadwal dobel: nama "' . $nama . '" sudah dipakai kegiatan #' . $otherId
        . ' untuk tingkatan ' . $ting . '. Gabung master, rename, atau hapus salah satu jadwal sebelum menambah slot untuk kegiatan #' . $selfId . '.';
}

/**
 * Cari jadwal yang bentrok (tingkatan + hari + jam tumpang).
 *
 * @param int|list<int> $excludeId satu ID atau daftar ID jadwal yang diabaikan (mis. slot sejenis sedang diedit)
 * @return array<string,mixed>|null baris jadwal bentrok
 */
function jadwal_cek_bentrok(PDO $pdo, string $tingkatan, int $hariKe, string $jamMulai, string $jamSelesai, int|array $excludeId = 0): ?array
{
    if (!table_exists($pdo, 'jadwal_kegiatan') || !table_exists($pdo, 'kegiatan')) {
        return null;
    }
    $excludeIds = is_array($excludeId)
        ? array_values(array_filter(array_map('intval', $excludeId), static fn (int $v): bool => $v > 0))
        : ($excludeId > 0 ? [(int) $excludeId] : []);
    $excludeMap = array_fill_keys($excludeIds, true);

    $st = $pdo->query('
        SELECT j.id, j.tingkatan, j.hari_ke, j.jam_mulai, j.jam_selesai, k.nama_kegiatan
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id
    ');
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $row) {
        if (isset($excludeMap[(int) ($row['id'] ?? 0)])) {
            continue;
        }
        if (!jadwal_tingkatan_bentrok($tingkatan, (string) ($row['tingkatan'] ?? ''))) {
            continue;
        }
        if (!jadwal_hari_bentrok($hariKe, (int) ($row['hari_ke'] ?? 0))) {
            continue;
        }
        if (jadwal_waktu_bentrok($jamMulai, $jamSelesai, (string) ($row['jam_mulai'] ?? ''), (string) ($row['jam_selesai'] ?? ''))) {
            return $row;
        }
    }

    return null;
}

/** @param array<int,string> $hariLabels */
/**
 * Slot jadwal sejenis (kegiatan + pembimbing + jam sama) untuk edit massal hari/tingkatan.
 *
 * @return list<array<string, mixed>>
 */
function jadwal_slot_sejenis(PDO $pdo, int $jadwalId): array
{
    if ($jadwalId <= 0 || !table_exists($pdo, 'jadwal_kegiatan')) {
        return [];
    }
    $st = $pdo->prepare('SELECT kegiatan_id, pembimbing_id, jam_mulai, jam_selesai FROM jadwal_kegiatan WHERE id = :id LIMIT 1');
    $st->execute(['id' => $jadwalId]);
    $base = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($base)) {
        return [];
    }
    $st2 = $pdo->prepare('
        SELECT id, tingkatan, hari_ke, jam_mulai, jam_selesai, pembimbing_id, kegiatan_id, tempat
        FROM jadwal_kegiatan
        WHERE kegiatan_id = :kg
          AND COALESCE(pembimbing_id, 0) = COALESCE(:pb, 0)
          AND jam_mulai = :jm
          AND jam_selesai = :js
        ORDER BY hari_ke ASC, tingkatan ASC, id ASC
    ');
    $st2->execute([
        'kg' => (int) ($base['kegiatan_id'] ?? 0),
        'pb' => $base['pembimbing_id'] ?? null,
        'jm' => (string) ($base['jam_mulai'] ?? ''),
        'js' => (string) ($base['jam_selesai'] ?? ''),
    ]);

    return $st2->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/** @param list<array<string, mixed>> $slots */
function jadwal_slot_sejenis_ids(array $slots): array
{
    $ids = [];
    foreach ($slots as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

function jadwal_pesan_bentrok(array $bentrok, array $hariLabels): string
{
    $hk = (int) ($bentrok['hari_ke'] ?? 0);
    $hari = $hariLabels[$hk] ?? ('Hari ' . $hk);
    $jam = jadwal_jam_ringkas($bentrok);

    return sprintf(
        'Bentrok dengan jadwal "%s" (%s, %s, %s). Santri tingkatan sama tidak boleh dua kegiatan bersamaan.',
        (string) ($bentrok['nama_kegiatan'] ?? '—'),
        (string) ($bentrok['tingkatan'] ?? '—'),
        $hari,
        $jam
    );
}

/** Urutan kolom tampilan mingguan (Senin–Minggu). */
function jadwal_minggu_kolom(): array
{
    return [1, 2, 3, 4, 5, 6, 7];
}

/**
 * @param list<array<string,mixed>> $jadwalList
 * @return array<int, list<array<string,mixed>>>
 */
function jadwal_kelompokkan_per_hari(array $jadwalList): array
{
    $out = [];
    foreach ($jadwalList as $row) {
        $hk = (int) ($row['hari_ke'] ?? 0);
        if (!isset($out[$hk])) {
            $out[$hk] = [];
        }
        $out[$hk][] = $row;
    }
    foreach ($out as &$items) {
        usort($items, static function (array $a, array $b): int {
            $c = strcmp((string) ($a['jam_mulai'] ?? ''), (string) ($b['jam_mulai'] ?? ''));
            if ($c !== 0) {
                return $c;
            }

            return strcasecmp((string) ($a['nama_kegiatan'] ?? ''), (string) ($b['nama_kegiatan'] ?? ''));
        });
    }
    unset($items);

    return $out;
}

function jadwal_kategori_label(string $kat): string
{
    if (!function_exists('kegiatan_kategori_label')) {
        require_once __DIR__ . '/kegiatan_kategori.php';
    }

    return kegiatan_kategori_label($kat);
}

function jadwal_kategori_dot_class(string $kat): string
{
    $k = strtoupper(trim($kat));
    if ($k === 'JAMAAH') {
        return 'jadwal-kat-dot--jamaah';
    }
    if ($k === 'EXTRA') {
        return 'jadwal-kat-dot--extra';
    }

    return 'jadwal-kat-dot--taalim';
}

/** @param array<int,string> $hariLabels */
function jadwal_hari_singkat(int $hariKe, array $hariLabels): string
{
    if ($hariKe === 0) {
        return 'Setiap hari';
    }

    return $hariLabels[$hariKe] ?? ('H' . $hariKe);
}

/** Kunci unik kombinasi tingkatan + hari untuk edit/simpan jadwal. */
function jadwal_slot_tingkatan_hari_key(string $tingkatan, int $hariKe): string
{
    return trim($tingkatan) . '|' . $hariKe;
}

/**
 * Kelompokkan jadwal per kolom hari; slot hari_ke=0 (setiap hari) muncul di Senin–Minggu.
 *
 * @param list<array<string,mixed>> $jadwalList
 * @return array<int, list<array<string,mixed>>>
 */
function jadwal_kelompokkan_per_hari_tampilan(array $jadwalList): array
{
    $out = [];
    for ($d = 1; $d <= 7; $d++) {
        $out[$d] = [];
    }
    foreach ($jadwalList as $row) {
        $hk = (int) ($row['hari_ke'] ?? 0);
        if ($hk === 0) {
            for ($d = 1; $d <= 7; $d++) {
                $copy = $row;
                $copy['_tampilan_hari'] = $d;
                $copy['_setiap_hari'] = true;
                $out[$d][] = $copy;
            }
        } elseif ($hk >= 1 && $hk <= 7) {
            $out[$hk][] = $row;
        }
    }
    foreach ($out as &$items) {
        usort($items, static function (array $a, array $b): int {
            $c = strcmp((string) ($a['jam_mulai'] ?? ''), (string) ($b['jam_mulai'] ?? ''));
            if ($c !== 0) {
                return $c;
            }

            return strcasecmp((string) ($a['nama_kegiatan'] ?? ''), (string) ($b['nama_kegiatan'] ?? ''));
        });
    }
    unset($items);

    return $out;
}

function jadwal_row_kategori_jamaah(array $row): bool
{
    return strtoupper(trim((string) ($row['kategori_kegiatan'] ?? 'TAALIM'))) === 'JAMAAH';
}

/**
 * @param list<array<string,mixed>> $items
 * @return array{taalim:list<array<string,mixed>>,jamaah:list<array<string,mixed>>}
 */
function jadwal_pisah_taalim_jamaah(array $items): array
{
    $taalim = [];
    $jamaah = [];
    foreach ($items as $row) {
        if (jadwal_row_kategori_jamaah($row)) {
            $jamaah[] = $row;
        } else {
            $taalim[] = $row;
        }
    }

    return ['taalim' => $taalim, 'jamaah' => $jamaah];
}

/**
 * @param list<array<string,mixed>> $items
 * @param array<string,int> $tingkatanSortIndex
 * @return array<string,list<array<string,mixed>>>
 */
function jadwal_kelompokkan_taalim_per_tingkatan_satu_hari(array $items, array $tingkatanSortIndex = []): array
{
    $out = [];
    foreach ($items as $row) {
        $tg = trim((string) ($row['tingkatan'] ?? ''));
        if ($tg === '') {
            $tg = '—';
        }
        if (!isset($out[$tg])) {
            $out[$tg] = [];
        }
        $out[$tg][] = $row;
    }
    uksort($out, static function (string $a, string $b) use ($tingkatanSortIndex): int {
        $ia = $tingkatanSortIndex[$a] ?? PHP_INT_MAX;
        $ib = $tingkatanSortIndex[$b] ?? PHP_INT_MAX;
        if ($ia !== $ib) {
            return $ia <=> $ib;
        }

        return strcmp($a, $b);
    });

    return $out;
}

/**
 * Nama dasar tingkatan untuk mendeteksi judul kembar di kartu mingguan.
 * Hanya untuk tampilan; tidak mengubah kunci grup.
 */
function jadwal_tingkatan_nama_dasar_tampilan(string $nama): string
{
    $nama = trim($nama);
    $stripped = preg_replace('/\(\s*putri\s*\)/iu', ' ', $nama);
    if (!is_string($stripped)) {
        $stripped = $nama;
    }
    $stripped = preg_replace('/\s+/u', ' ', $stripped);
    if (!is_string($stripped)) {
        $stripped = $nama;
    }
    $stripped = trim($stripped);
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($stripped, 'UTF-8');
    }

    return strtolower($stripped);
}

/**
 * Apakah nama tingkatan kelompok Putri. Memakai helper Jama'ah bila sudah dimuat.
 */
function jadwal_tingkatan_tampilan_is_putri(string $nama): bool
{
    if (function_exists('jadwal_tingkatan_is_putri')) {
        return jadwal_tingkatan_is_putri($nama);
    }

    return preg_match('/\(\s*putri\s*\)/iu', trim($nama)) === 1;
}

/**
 * Ringkas nilai unik dari slot grup untuk sub-label tampilan.
 *
 * @param list<array<string,mixed>> $items
 */
function jadwal_grup_nilai_unik_tampilan(array $items, string $field): string
{
    $vals = [];
    foreach ($items as $row) {
        if (!is_array($row)) {
            continue;
        }
        $v = trim((string) ($row[$field] ?? ''));
        if ($v === '' || $v === '-') {
            continue;
        }
        $vals[$v] = true;
    }
    $list = array_keys($vals);
    if ($list === []) {
        return '';
    }
    if (count($list) === 1) {
        return $list[0];
    }

    return $list[0] . ' +' . (count($list) - 1);
}

/**
 * Pembeda singkat dari data slot jika label Putra/Putri masih kembar.
 *
 * @param list<array<string,mixed>> $items
 * @param list<list<array<string,mixed>>> $otherGroups
 */
function jadwal_tingkatan_pembeda_slot(array $items, array $otherGroups): string
{
    foreach (['nama_kegiatan', 'nama_pembimbing', 'tempat'] as $field) {
        $mine = jadwal_grup_nilai_unik_tampilan($items, $field);
        if ($mine === '') {
            continue;
        }
        $beda = false;
        foreach ($otherGroups as $otherItems) {
            if (!is_array($otherItems)) {
                continue;
            }
            if (jadwal_grup_nilai_unik_tampilan($otherItems, $field) !== $mine) {
                $beda = true;
                break;
            }
        }
        if ($beda) {
            return $mine;
        }
    }

    return '';
}

/**
 * Label tampilan kartu mingguan Ta'lim. Tidak mengubah kunci grup atau data slot.
 *
 * @param array<string, list<array<string,mixed>>> $groupsHari
 * @return array{title:string,note:string}
 */
function jadwal_tingkatan_label_mingguan(string $nama, array $groupsHari): array
{
    $nama = trim($nama);
    if ($nama === '') {
        $nama = '—';
    }
    $title = $nama;
    $note = '';
    $base = jadwal_tingkatan_nama_dasar_tampilan($nama);
    $siblings = [];
    foreach ($groupsHari as $groupName => $groupItems) {
        $groupName = (string) $groupName;
        if (jadwal_tingkatan_nama_dasar_tampilan($groupName) === $base) {
            $siblings[$groupName] = is_array($groupItems) ? $groupItems : [];
        }
    }

    $skipKelompok = $nama === '—' || strcasecmp($nama, 'Semua Tingkatan') === 0;
    if (count($siblings) > 1 && !$skipKelompok) {
        $note = jadwal_tingkatan_tampilan_is_putri($nama) ? '(Putri)' : '(Putra)';
    }

    if (count($siblings) > 1) {
        $combo = [];
        foreach (array_keys($siblings) as $sibName) {
            $sibTitle = trim((string) $sibName);
            if ($sibTitle === '') {
                $sibTitle = '—';
            }
            $sibSkip = $sibTitle === '—' || strcasecmp($sibTitle, 'Semua Tingkatan') === 0;
            $sibNote = '';
            if (!$sibSkip) {
                $sibNote = jadwal_tingkatan_tampilan_is_putri($sibTitle) ? '(Putri)' : '(Putra)';
            }
            $comboKey = function_exists('mb_strtolower')
                ? mb_strtolower($sibTitle . ' ' . $sibNote, 'UTF-8')
                : strtolower($sibTitle . ' ' . $sibNote);
            $combo[$sibName] = $comboKey;
        }
        if (count(array_unique(array_values($combo))) < count($combo)) {
            $others = [];
            foreach ($siblings as $sibName => $sibItems) {
                if ((string) $sibName !== $nama) {
                    $others[] = $sibItems;
                }
            }
            $sub = jadwal_tingkatan_pembeda_slot($siblings[$nama] ?? [], $others);
            if ($sub !== '') {
                $note = $note !== '' ? ($note . ' · ' . $sub) : $sub;
            }
        }
    }

    return ['title' => $title, 'note' => $note];
}

/**
 * @param list<array<string,mixed>> $items
 * @return array<string,list<array<string,mixed>>>
 */
function jadwal_kelompokkan_jamaah_per_kegiatan_satu_hari(array $items): array
{
    $out = [];
    /** @var array<string,string> $labels */
    $labels = [];
    foreach ($items as $row) {
        $kid = (int) ($row['kegiatan_id'] ?? 0);
        $nama = trim((string) ($row['nama_kegiatan'] ?? ''));
        if ($nama === '') {
            $nama = '—';
        }
        $key = $kid > 0 ? ('k' . $kid) : ('n' . md5($nama));
        if (!isset($out[$key])) {
            $out[$key] = [];
            $labels[$key] = $nama;
        }
        $out[$key][] = $row;
    }
    uksort($out, static function (string $a, string $b) use ($labels): int {
        return strnatcasecmp($labels[$a] ?? '', $labels[$b] ?? '');
    });

    return $out;
}

/**
 * @param array<string,mixed> $slot
 * @return array<string,mixed>
 */
function jadwal_minggu_slot_munawib(array $slot, int $tampilanHk, PDO $pdo): array
{
    if (
        jadwal_row_kategori_jamaah($slot)
        && (int) ($slot['hari_ke'] ?? 0) === 0
        && $tampilanHk >= 1
        && $tampilanHk <= 7
    ) {
        if (!function_exists('jadwal_jamaah_munawib_nama_untuk_slot')) {
            require_once __DIR__ . '/jadwal_jamaah_pembimbing.php';
        }
        $namaMw = jadwal_jamaah_munawib_nama_untuk_slot($pdo, (string) ($slot['tingkatan'] ?? ''), $tampilanHk);
        if ($namaMw !== '') {
            $slot['nama_pembimbing'] = $namaMw;
            $slot['munawib_harian'] = true;
        }
    }

    return $slot;
}

/**
 * @param list<array<string,mixed>> $rawItems
 */
function jadwal_minggu_hitung_unit(array $rawItems): int
{
    $split = jadwal_pisah_taalim_jamaah($rawItems);
    $taalimUnits = count(jadwal_gabung_baris_serupa($split['taalim']));
    $jamaahUnits = count(jadwal_kelompokkan_jamaah_per_kegiatan_satu_hari($split['jamaah']));

    return $taalimUnits + $jamaahUnits;
}

/**
 * @param list<array<string,mixed>> $rawItems
 */
function jadwal_minggu_hitung_unit_view(array $rawItems, string $viewKat): int
{
    $viewKat = strtolower(trim($viewKat));
    $split = jadwal_pisah_taalim_jamaah($rawItems);
    if ($viewKat === 'jamaah') {
        return count(jadwal_kelompokkan_jamaah_per_kegiatan_satu_hari($split['jamaah']));
    }

    return count(jadwal_gabung_baris_serupa($split['taalim']));
}

/**
 * @param list<array<string,mixed>> $items
 */
/**
 * @return array{kegiatan:bool,tingkatan:bool,hari:bool,pembimbing:bool,waktu:bool}
 */
function jadwal_daftar_kolom_layout(string $viewKat, string $tampilanGrup): array
{
    $viewKat = strtolower(trim($viewKat));
    $tampilanGrup = strtolower(trim($tampilanGrup));
    if ($viewKat === 'jamaah') {
        return [
            'kegiatan' => false,
            'tingkatan' => true,
            'hari' => true,
            'pembimbing' => true,
            'waktu' => true,
        ];
    }
    if ($tampilanGrup === 'tingkatan') {
        return [
            'kegiatan' => true,
            'tingkatan' => false,
            'hari' => true,
            'pembimbing' => true,
            'waktu' => true,
        ];
    }
    if ($tampilanGrup === 'pembimbing') {
        return [
            'kegiatan' => true,
            'tingkatan' => true,
            'hari' => true,
            'pembimbing' => false,
            'waktu' => true,
        ];
    }

    return [
        'kegiatan' => false,
        'tingkatan' => true,
        'hari' => true,
        'pembimbing' => true,
        'waktu' => true,
    ];
}

/**
 * @param array{kegiatan:bool,tingkatan:bool,hari:bool,pembimbing:bool,waktu:bool} $layout
 */
function jadwal_daftar_kolom_total(array $layout): int
{
    $n = 1;
    foreach (['kegiatan', 'tingkatan', 'hari', 'pembimbing', 'waktu'] as $key) {
        if (!empty($layout[$key])) {
            $n++;
        }
    }

    return $n + 1;
}

function jadwal_urutkan_baris_tampilan(array &$items): void
{
    usort($items, static function (array $a, array $b): int {
        $ha = (int) ($a['hari_ke'] ?? 0);
        $hb = (int) ($b['hari_ke'] ?? 0);
        if ($ha !== $hb) {
            if ($ha === 0) {
                return -1;
            }
            if ($hb === 0) {
                return 1;
            }

            return $ha <=> $hb;
        }
        $c = strcmp((string) ($a['jam_mulai'] ?? ''), (string) ($b['jam_mulai'] ?? ''));
        if ($c !== 0) {
            return $c;
        }

        return strcasecmp((string) ($a['nama_kegiatan'] ?? ''), (string) ($b['nama_kegiatan'] ?? ''));
    });
}

/**
 * @param list<array<string,mixed>> $jadwalList
 * @param array<string,int> $tingkatanSortIndex
 * @return array<string,list<array<string,mixed>>>
 */
function jadwal_kelompokkan_taalim_per_tingkatan(array $jadwalList, array $tingkatanSortIndex = []): array
{
    $split = jadwal_pisah_taalim_jamaah($jadwalList);

    return jadwal_kelompokkan_taalim_per_tingkatan_satu_hari($split['taalim'], $tingkatanSortIndex);
}

/**
 * @param list<array<string,mixed>> $jadwalList
 * @return array<string,list<array<string,mixed>>>
 */
function jadwal_kelompokkan_jamaah_per_kegiatan(array $jadwalList): array
{
    $split = jadwal_pisah_taalim_jamaah($jadwalList);

    return jadwal_kelompokkan_jamaah_per_kegiatan_satu_hari($split['jamaah']);
}

/**
 * Ringkas daftar tingkatan untuk kartu jadwal.
 *
 * @param list<string> $tingkatanList
 * @return array{visible:list<string>,extra:int,title:string}
 */
function jadwal_tingkatan_tampilan_ringkas(array $tingkatanList, int $maxShow = 2): array
{
    $list = array_values(array_filter(array_map('trim', $tingkatanList), static fn (string $v): bool => $v !== ''));
    if ($list === []) {
        return ['visible' => [], 'extra' => 0, 'title' => ''];
    }
    $visible = array_slice($list, 0, $maxShow);
    $extra = max(0, count($list) - count($visible));

    return [
        'visible' => $visible,
        'extra' => $extra,
        'title' => implode(', ', $list),
    ];
}

/**
 * Simpan edit jadwal: perbarui baris ada, hapus yang tidak dipilih, tambah kombinasi baru.
 * Tidak hapus-masuk ulang seluruh grup — presensi pada ID slot tetap terjaga.
 *
 * @param list<int> $idsScope
 * @param list<string> $tingkatanDipilih
 * @param list<int> $hariDipilih
 * @return array{ok:bool,message:string,updated:int,created:int,deleted:int}
 */
function jadwal_simpan_perubahan_massal(
    PDO $pdo,
    int $anchorId,
    array $idsScope,
    int $kegiatanId,
    string $jamMulai,
    string $jamSelesai,
    ?int $pembimbingId,
    ?string $tempat,
    array $tingkatanDipilih,
    array $hariDipilih,
    int $auditUserId,
    bool $simpanPetugas = false,
    ?int $petugasUserId = null,
    bool $simpanPembukaSantri = false,
    ?int $pembukaSantriId = null
): array {
    if ($anchorId <= 0 || $kegiatanId <= 0) {
        return ['ok' => false, 'message' => 'Data jadwal tidak valid.', 'updated' => 0, 'created' => 0, 'deleted' => 0];
    }
    if ($tingkatanDipilih === [] || $hariDipilih === []) {
        return ['ok' => false, 'message' => 'Pilih minimal 1 tingkatan dan 1 hari.', 'updated' => 0, 'created' => 0, 'deleted' => 0];
    }
    if (jadwal_norm_jam($jamSelesai) <= jadwal_norm_jam($jamMulai)) {
        return ['ok' => false, 'message' => 'Jam selesai harus setelah jam mulai.', 'updated' => 0, 'created' => 0, 'deleted' => 0];
    }

    $idsScope = array_values(array_unique(array_filter(array_map('intval', $idsScope), static fn (int $v): bool => $v > 0)));
    if (!in_array($anchorId, $idsScope, true)) {
        $idsScope[] = $anchorId;
    }
    if ($idsScope === []) {
        $idsScope = [$anchorId];
    }

    $hariLabels = [0 => 'Setiap Hari', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
    $excludeBentrok = $idsScope;

    /** @var array<string, array{tingkatan:string,hari_ke:int}> $desired */
    $desired = [];
    foreach ($tingkatanDipilih as $tingkatan) {
        $tingkatan = trim((string) $tingkatan);
        if ($tingkatan === '') {
            continue;
        }
        foreach ($hariDipilih as $hariKe) {
            $hariKe = (int) $hariKe;
            if ($hariKe < 0 || $hariKe > 7) {
                continue;
            }
            $bentrok = jadwal_cek_bentrok($pdo, $tingkatan, $hariKe, $jamMulai, $jamSelesai, $excludeBentrok);
            if ($bentrok !== null) {
                return ['ok' => false, 'message' => jadwal_pesan_bentrok($bentrok, $hariLabels), 'updated' => 0, 'created' => 0, 'deleted' => 0];
            }
            $desired[jadwal_slot_tingkatan_hari_key($tingkatan, $hariKe)] = [
                'tingkatan' => $tingkatan,
                'hari_ke' => $hariKe,
            ];
        }
    }
    if ($desired === []) {
        return ['ok' => false, 'message' => 'Pilih minimal 1 tingkatan dan 1 hari.', 'updated' => 0, 'created' => 0, 'deleted' => 0];
    }

    $ph = implode(',', array_fill(0, count($idsScope), '?'));
    $stRows = $pdo->prepare('SELECT id, tingkatan, hari_ke FROM jadwal_kegiatan WHERE id IN (' . $ph . ')');
    $stRows->execute($idsScope);
    $existingByKey = [];
    $existingIds = [];
    foreach ($stRows->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $rid = (int) ($row['id'] ?? 0);
        if ($rid <= 0) {
            continue;
        }
        $existingIds[$rid] = $rid;
        $key = jadwal_slot_tingkatan_hari_key((string) ($row['tingkatan'] ?? ''), (int) ($row['hari_ke'] ?? 0));
        if (!isset($existingByKey[$key])) {
            $existingByKey[$key] = $rid;
        }
    }

    require_once __DIR__ . '/presensi_admin.php';

    $beforeAudit = jadwal_kegiatan_audit_fetch($pdo, $anchorId);

    $simpanPetugas = $simpanPetugas && column_exists($pdo, 'jadwal_kegiatan', 'petugas_user_id');
    if ($simpanPembukaSantri) {
        if (!function_exists('ensure_jadwal_pembuka_santri_column')) {
            require_once __DIR__ . '/sesi_presensi.php';
        }
        ensure_jadwal_pembuka_santri_column($pdo);
        $simpanPembukaSantri = column_exists($pdo, 'jadwal_kegiatan', 'pembuka_santri_id');
    }
    $sqlPetugasUpd = $simpanPetugas ? ', petugas_user_id = :petugas_user_id' : '';
    $sqlPetugasCol = $simpanPetugas ? ', petugas_user_id' : '';
    $sqlPetugasVal = $simpanPetugas ? ', :petugas_user_id' : '';
    $sqlPembukaUpd = $simpanPembukaSantri ? ', pembuka_santri_id = :pembuka_santri_id' : '';
    $sqlPembukaCol = $simpanPembukaSantri ? ', pembuka_santri_id' : '';
    $sqlPembukaVal = $simpanPembukaSantri ? ', :pembuka_santri_id' : '';
    $upd = $pdo->prepare('
        UPDATE jadwal_kegiatan
        SET kegiatan_id = :kegiatan_id, tingkatan = :tingkatan, hari_ke = :hari_ke,
            jam_mulai = :jam_mulai, jam_selesai = :jam_selesai,
            pembimbing_id = :pembimbing_id, tempat = :tempat' . $sqlPetugasUpd . $sqlPembukaUpd . '
        WHERE id = :id
    ');
    $ins = $pdo->prepare('
        INSERT INTO jadwal_kegiatan (kegiatan_id, tingkatan, hari_ke, jam_mulai, jam_selesai, pembimbing_id, tempat' . $sqlPetugasCol . $sqlPembukaCol . ')
        VALUES (:kegiatan_id, :tingkatan, :hari_ke, :jam_mulai, :jam_selesai, :pembimbing_id, :tempat' . $sqlPetugasVal . $sqlPembukaVal . ')
    ');

    $updated = 0;
    $created = 0;
    $usedIds = [];
    /** @var array<string, true> $dupGuardTingkatan */
    $dupGuardTingkatan = [];

    foreach ($desired as $key => $spec) {
        $payload = [
            'kegiatan_id' => $kegiatanId,
            'tingkatan' => $spec['tingkatan'],
            'hari_ke' => $spec['hari_ke'],
            'jam_mulai' => $jamMulai,
            'jam_selesai' => $jamSelesai,
            'pembimbing_id' => $pembimbingId,
            'tempat' => $tempat,
        ];
        if ($simpanPetugas) {
            $payload['petugas_user_id'] = $petugasUserId;
        }
        if ($simpanPembukaSantri) {
            $payload['pembuka_santri_id'] = $pembukaSantriId;
        }
        if (isset($existingByKey[$key])) {
            $upd->execute($payload + ['id' => $existingByKey[$key]]);
            $usedIds[(int) $existingByKey[$key]] = true;
            $updated++;
        } else {
            $tingKey = (string) $spec['tingkatan'];
            if (!isset($dupGuardTingkatan[$tingKey])) {
                $dupGuardTingkatan[$tingKey] = true;
                $dupNama = jadwal_would_duplicate_nama_tingkatan($pdo, $kegiatanId, $tingKey);
                if ($dupNama !== null) {
                    return [
                        'ok' => false,
                        'message' => jadwal_pesan_duplicate_nama_tingkatan($dupNama),
                        'updated' => 0,
                        'created' => 0,
                        'deleted' => 0,
                    ];
                }
            }
            $ins->execute($payload);
            $newId = (int) $pdo->lastInsertId();
            if ($newId > 0) {
                $usedIds[$newId] = true;
            }
            $created++;
        }
    }

    $deleted = 0;
    foreach ($existingIds as $rid) {
        if (isset($usedIds[$rid])) {
            continue;
        }
        presensi_hapus_untuk_jadwal($pdo, $rid);
        $pdo->prepare('DELETE FROM jadwal_kegiatan WHERE id = :id')->execute(['id' => $rid]);
        $deleted++;
    }

    $beforeAudit = jadwal_kegiatan_audit_fetch($pdo, $anchorId);
    $afterAudit = jadwal_kegiatan_audit_fetch($pdo, $anchorId);
    operasional_audit_log(
        $pdo,
        OPERASIONAL_AUDIT_MODUL_JADWAL,
        'UPDATE',
        $anchorId,
        $beforeAudit,
        [
            'jadwal_utama' => $afterAudit,
            'updated' => $updated,
            'created' => $created,
            'deleted' => $deleted,
            'kegiatan_id' => $kegiatanId,
        ],
        $auditUserId,
        'Perubahan jadwal #' . $anchorId . ' (update ' . $updated . ', baru ' . $created . ', hapus ' . $deleted . ')'
    );

    $msg = 'Jadwal diperbarui';
    if ($updated > 0) {
        $msg .= ': ' . $updated . ' slot diubah';
    }
    if ($created > 0) {
        $msg .= ($updated > 0 ? ', ' : ': ') . $created . ' slot baru';
    }
    if ($deleted > 0) {
        $msg .= ', ' . $deleted . ' slot dihapus (tidak lagi dipilih)';
    }
    $msg .= '.';

    return [
        'ok' => true,
        'message' => $msg,
        'updated' => $updated,
        'created' => $created,
        'deleted' => $deleted,
    ];
}
