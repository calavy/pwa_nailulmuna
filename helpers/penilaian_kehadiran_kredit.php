<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/penilaian_kehadiran.php';

/**
 * Rumus uji coba persentase kehadiran sistem kredit.
 * Tidak dipakai rekap resmi. Bobot dibaca dari app_settings.
 *
 * Persen = ((H×bobot_H) + (T×bobot_T) + (S×bobot_S) + (I×bobot_I) + (A×bobot_A)) / N.HARI × 100
 */

/** @return array{hadir:string,telat:string,sakit:string,izin:string,alpa:string} */
function penilaian_kehadiran_kredit_setting_keys(): array
{
    return [
        'hadir' => 'kehadiran_kredit_bobot_hadir',
        'telat' => 'kehadiran_kredit_bobot_telat',
        'sakit' => 'kehadiran_kredit_bobot_sakit',
        'izin' => 'kehadiran_kredit_bobot_izin',
        'alpa' => 'kehadiran_kredit_bobot_alpa',
    ];
}

function penilaian_kehadiran_kredit_bobot_clamp(float $n): float
{
    return max(0.0, min(1.0, round($n, 2)));
}

function penilaian_kehadiran_kredit_parse_bobot(mixed $raw): float
{
    $teks = str_replace(',', '.', trim((string) $raw));
    if ($teks === '' || !is_numeric($teks)) {
        return 0.0;
    }

    return penilaian_kehadiran_kredit_bobot_clamp((float) $teks);
}

/**
 * Nilai awal dari pondok_settings_defaults(), bukan angka rumus di fungsi hitung.
 *
 * @return array{hadir:float,telat:float,sakit:float,izin:float,alpa:float}
 */
function penilaian_kehadiran_kredit_bobot_defaults(): array
{
    $defaults = pondok_settings_defaults();
    $out = [];
    foreach (penilaian_kehadiran_kredit_setting_keys() as $bucket => $key) {
        $out[$bucket] = penilaian_kehadiran_kredit_parse_bobot($defaults[$key] ?? '0');
    }

    return $out;
}

/**
 * @return array{hadir:float,telat:float,sakit:float,izin:float,alpa:float}
 */
function penilaian_kehadiran_kredit_bobot(?PDO $pdo = null): array
{
    if (!($pdo instanceof PDO)) {
        $pdo = $GLOBALS['pdo'] ?? null;
    }
    $fallback = penilaian_kehadiran_kredit_bobot_defaults();
    if (!($pdo instanceof PDO)) {
        return $fallback;
    }

    $out = [];
    foreach (penilaian_kehadiran_kredit_setting_keys() as $bucket => $key) {
        $raw = app_setting($pdo, $key, (string) $fallback[$bucket]);
        $out[$bucket] = penilaian_kehadiran_kredit_parse_bobot($raw ?? $fallback[$bucket]);
    }

    return $out;
}

function penilaian_kehadiran_kredit_format_bobot(float $n): string
{
    $teks = number_format(penilaian_kehadiran_kredit_bobot_clamp($n), 2, '.', '');

    return rtrim(rtrim($teks, '0'), '.') ?: '0';
}

/** Teks rumus sesuai bobot tersimpan. */
function penilaian_kehadiran_kredit_rumus(?PDO $pdo = null): string
{
    $b = penilaian_kehadiran_kredit_bobot($pdo);

    return sprintf(
        'Persen = ((H×%s) + (T×%s) + (S×%s) + (I×%s) + (A×%s)) / N.HARI × 100',
        penilaian_kehadiran_kredit_format_bobot($b['hadir']),
        penilaian_kehadiran_kredit_format_bobot($b['telat']),
        penilaian_kehadiran_kredit_format_bobot($b['sakit']),
        penilaian_kehadiran_kredit_format_bobot($b['izin']),
        penilaian_kehadiran_kredit_format_bobot($b['alpa'])
    );
}

/**
 * @param array{hadir?:float,telat?:float,sakit?:float,izin?:float,alpa?:float}|null $bobot
 * @return array{hadir:int,telat:int,sakit:int,izin:int,alpa:int,n_hari:int,kredit:float,persen:float,jumlah_bucket:int,bucket_cocok:bool}
 */
function penilaian_kehadiran_kredit_hitung(
    int $hadir,
    int $telat,
    int $sakit,
    int $izin,
    int $alpa,
    int $nHari = 0,
    ?array $bobot = null
): array {
    $bobot = $bobot ?? penilaian_kehadiran_kredit_bobot();
    $wHadir = penilaian_kehadiran_kredit_bobot_clamp((float) ($bobot['hadir'] ?? 0));
    $wTelat = penilaian_kehadiran_kredit_bobot_clamp((float) ($bobot['telat'] ?? 0));
    $wSakit = penilaian_kehadiran_kredit_bobot_clamp((float) ($bobot['sakit'] ?? 0));
    $wIzin = penilaian_kehadiran_kredit_bobot_clamp((float) ($bobot['izin'] ?? 0));
    $wAlpa = penilaian_kehadiran_kredit_bobot_clamp((float) ($bobot['alpa'] ?? 0));

    $hadir = max(0, $hadir);
    $telat = max(0, $telat);
    $sakit = max(0, $sakit);
    $izin = max(0, $izin);
    $alpa = max(0, $alpa);
    $nHari = max(0, $nHari);
    $jumlahBucket = $hadir + $telat + $sakit + $izin + $alpa;
    $kredit = ($hadir * $wHadir) + ($telat * $wTelat) + ($sakit * $wSakit) + ($izin * $wIzin) + ($alpa * $wAlpa);
    $persen = $nHari > 0 ? round(($kredit / $nHari) * 100, 1) : 0.0;

    return [
        'hadir' => $hadir,
        'telat' => $telat,
        'sakit' => $sakit,
        'izin' => $izin,
        'alpa' => $alpa,
        'n_hari' => $nHari,
        'kredit' => round($kredit, 2),
        'persen' => $persen,
        'jumlah_bucket' => $jumlahBucket,
        'bucket_cocok' => $jumlahBucket === $nHari,
    ];
}

/**
 * @param array<string, mixed> $stats
 * @param array{hadir?:float,telat?:float,sakit?:float,izin?:float,alpa?:float}|null $bobot
 * @return array<string, mixed>
 */
function penilaian_kehadiran_kredit_apply_to_stats(array $stats, ?array $bobot = null): array
{
    $hit = penilaian_kehadiran_kredit_hitung(
        (int) ($stats['hadir'] ?? 0),
        (int) ($stats['telat'] ?? 0),
        (int) ($stats['sakit'] ?? 0),
        (int) ($stats['izin'] ?? 0),
        (int) ($stats['alpa'] ?? 0),
        (int) ($stats['total'] ?? $stats['n_hari'] ?? 0),
        $bobot
    );
    $stats['kredit'] = $hit['kredit'];
    $stats['persen_kredit'] = $hit['persen'];
    $stats['jumlah_bucket'] = $hit['jumlah_bucket'];
    $stats['bucket_cocok'] = $hit['bucket_cocok'];

    return $stats;
}

/**
 * Simpan bobot kredit. Hanya super admin.
 *
 * @param array<string, mixed> $input
 * @return array{hadir:float,telat:float,sakit:float,izin:float,alpa:float}
 */
function penilaian_kehadiran_kredit_simpan_bobot(PDO $pdo, array $input): array
{
    $bobot = [];
    foreach (penilaian_kehadiran_kredit_setting_keys() as $bucket => $key) {
        $nilai = penilaian_kehadiran_kredit_parse_bobot($input[$bucket] ?? $input[$key] ?? '0');
        $bobot[$bucket] = $nilai;
        save_setting($pdo, $key, number_format($nilai, 2, '.', ''));
    }
    if (function_exists('app_settings_cache_reset')) {
        app_settings_cache_reset($pdo);
    }

    return $bobot;
}

function penilaian_kehadiran_kredit_nis_target(): string
{
    return '887';
}

/**
 * @return array{id:int,nis:string,nama_santri:string,tingkatan:string}|null
 */
function penilaian_kehadiran_kredit_cari_santri_nis(PDO $pdo, string $nis): ?array
{
    $nis = trim($nis);
    if ($nis === '' || !table_exists($pdo, 'santri')) {
        return null;
    }
    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    if (ctype_digit($nis)) {
        $st = $pdo->prepare(
            'SELECT id, nis, ' . $nameCol . ' AS nama_santri, COALESCE(tingkatan, "") AS tingkatan
             FROM santri
             WHERE nis = :nis OR CAST(nis AS UNSIGNED) = :nis_angka
             ORDER BY id ASC
             LIMIT 1'
        );
        $st->execute([
            'nis' => $nis,
            'nis_angka' => (int) $nis,
        ]);
    } else {
        $st = $pdo->prepare(
            'SELECT id, nis, ' . $nameCol . ' AS nama_santri, COALESCE(tingkatan, "") AS tingkatan
             FROM santri
             WHERE nis = :nis
             ORDER BY id ASC
             LIMIT 1'
        );
        $st->execute(['nis' => $nis]);
    }
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row) || (int) ($row['id'] ?? 0) <= 0) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'nis' => (string) ($row['nis'] ?? ''),
        'nama_santri' => (string) ($row['nama_santri'] ?? ''),
        'tingkatan' => (string) ($row['tingkatan'] ?? ''),
    ];
}

/**
 * @return array{0:string,1:string}|null
 */
function penilaian_kehadiran_kredit_rentang_presensi(PDO $pdo, int $santriId = 0): ?array
{
    if (!table_exists($pdo, 'presensi')) {
        return null;
    }
    if ($santriId > 0) {
        $st = $pdo->prepare('SELECT MIN(tanggal_presensi), MAX(tanggal_presensi) FROM presensi WHERE santri_id = :id');
        $st->execute(['id' => $santriId]);
        $row = $st->fetch(PDO::FETCH_NUM);
    } else {
        $row = $pdo->query('SELECT MIN(tanggal_presensi), MAX(tanggal_presensi) FROM presensi')->fetch(PDO::FETCH_NUM);
    }
    $min = is_array($row) ? (string) ($row[0] ?? '') : '';
    $max = is_array($row) ? (string) ($row[1] ?? '') : '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $min) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $max)) {
        return null;
    }

    return [$min, $max];
}

/**
 * Tanggal batas data untuk tampilan rekap kredit.
 * Memakai akhir rentang hitungan jika valid; jika tidak, MAX tanggal presensi
 * dari penilaian_kehadiran_kredit_rentang_presensi(), sumber tanggal helper ini.
 */
function penilaian_kehadiran_kredit_tanggal_batas_data(PDO $pdo, ?string $endDate = null, int $santriId = 0): string
{
    if (is_string($endDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) === 1) {
        return $endDate;
    }
    $rentang = penilaian_kehadiran_kredit_rentang_presensi($pdo, $santriId);
    if ($rentang === null && $santriId > 0) {
        $rentang = penilaian_kehadiran_kredit_rentang_presensi($pdo, 0);
    }

    return is_array($rentang) ? (string) $rentang[1] : '';
}

/**
 * Santri lokal yang punya presensi, untuk fallback uji.
 *
 * @return list<array{id:int,nis:string,nama_santri:string,tingkatan:string,jumlah:int}>
 */
function penilaian_kehadiran_kredit_santri_lokal_berdata(PDO $pdo, int $batas = 12): array
{
    if (!table_exists($pdo, 'santri') || !table_exists($pdo, 'presensi')) {
        return [];
    }
    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $batas = max(1, min(80, $batas));
    $sql = '
        SELECT s.id, s.nis, s.' . $nameCol . ' AS nama_santri, COALESCE(s.tingkatan, "") AS tingkatan,
               COUNT(p.id) AS jumlah
        FROM santri s
        INNER JOIN presensi p ON p.santri_id = s.id
        GROUP BY s.id, s.nis, s.' . $nameCol . ', s.tingkatan
        ORDER BY jumlah DESC, s.' . $nameCol . ' ASC
        LIMIT ' . $batas;
    $out = [];
    foreach ($pdo->query($sql) as $row) {
        $out[] = [
            'id' => (int) ($row['id'] ?? 0),
            'nis' => (string) ($row['nis'] ?? ''),
            'nama_santri' => (string) ($row['nama_santri'] ?? ''),
            'tingkatan' => (string) ($row['tingkatan'] ?? ''),
            'jumlah' => (int) ($row['jumlah'] ?? 0),
        ];
    }

    return $out;
}

function penilaian_kehadiran_kredit_nama_kegiatan_cocok(string $nama, string $kunci): bool
{
    $namaNorm = strtolower(trim($nama));
    $namaNorm = str_replace(['\'', '’', '`'], '', $namaNorm);
    $kunci = strtolower(trim($kunci));
    if ($kunci === 'pesolatan') {
        return str_contains($namaNorm, 'pesolat');
    }
    if ($kunci === 'juz_amma') {
        return str_contains($namaNorm, 'juz') && str_contains($namaNorm, 'amma');
    }

    return false;
}

/**
 * @param array<string, mixed> $santriRow hasil build_per_santri
 * @param array{hadir?:float,telat?:float,sakit?:float,izin?:float,alpa?:float}|null $bobot
 * @return list<array<string, mixed>>
 */
function penilaian_kehadiran_kredit_rincian_kegiatan_santri(array $santriRow, ?array $bobot = null): array
{
    $out = [];
    $per = $santriRow['per_kegiatan'] ?? [];
    if (!is_array($per)) {
        return [];
    }
    foreach ($per as $namaKg => $kgStats) {
        if (!is_array($kgStats)) {
            continue;
        }
        $lama = (float) ($kgStats['persen_hadir'] ?? 0);
        $kgStats = penilaian_kehadiran_kredit_apply_to_stats($kgStats, $bobot);
        $kgStats['nama_kegiatan'] = (string) $namaKg;
        $kgStats['persen_lama'] = $lama;
        $out[] = $kgStats;
    }

    return $out;
}

/**
 * @param list<array<string, mixed>> $rincian
 * @return array{pesolatan:?array<string,mixed>,juz_amma:?array<string,mixed>,pesolatan_lulus:?bool,juz_amma_lulus:?bool}
 */
function penilaian_kehadiran_kredit_validasi_hafidz(array $rincian): array
{
    $pesolatan = null;
    $juzAmma = null;
    foreach ($rincian as $row) {
        $nama = (string) ($row['nama_kegiatan'] ?? '');
        if ($pesolatan === null && penilaian_kehadiran_kredit_nama_kegiatan_cocok($nama, 'pesolatan')) {
            $pesolatan = $row;
        }
        if ($juzAmma === null && penilaian_kehadiran_kredit_nama_kegiatan_cocok($nama, 'juz_amma')) {
            $juzAmma = $row;
        }
    }
    $pesolatanLulus = null;
    $juzLulus = null;
    if (is_array($pesolatan)) {
        $pesolatanLulus = abs(((float) ($pesolatan['persen_kredit'] ?? 0)) - 85.7) <= 0.1;
    }
    if (is_array($juzAmma)) {
        $juzLulus = abs(((float) ($juzAmma['persen_kredit'] ?? 0)) - 100.0) <= 0.1;
    }

    return [
        'pesolatan' => $pesolatan,
        'juz_amma' => $juzAmma,
        'pesolatan_lulus' => $pesolatanLulus,
        'juz_amma_lulus' => $juzLulus,
    ];
}

/**
 * Ambil baris eligible satu santri, tanpa menulis presensi.
 * Jika $startDate dan $endDate diisi, hitungan memakai periode itu.
 * Jika kosong, tetap memakai seluruh riwayat presensi.
 *
 * @return array{santri:array<string,mixed>,start:string,end:string,rincian:list<array<string,mixed>>,ringkas:array<string,mixed>}|null
 */
function penilaian_kehadiran_kredit_hitung_santri_riwayat(
    PDO $pdo,
    array $santri,
    ?array $bobot = null,
    ?string $startDate = null,
    ?string $endDate = null,
    ?string $kalenderHijriyahKey = null
): ?array {
    require_once __DIR__ . '/rekap_keaktifan.php';
    $santriId = (int) ($santri['id'] ?? $santri['santri_id'] ?? 0);
    if ($santriId <= 0) {
        return null;
    }
    $pakaiPeriode = is_string($startDate) && is_string($endDate)
        && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) === 1
        && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) === 1;
    if (!$pakaiPeriode) {
        $rentang = penilaian_kehadiran_kredit_rentang_presensi($pdo, $santriId);
        if ($rentang === null) {
            $rentang = penilaian_kehadiran_kredit_rentang_presensi($pdo, 0);
        }
        if ($rentang === null) {
            return null;
        }
        [$startDate, $endDate] = $rentang;
        $kalenderHijriyahKey = null;
    }
    $kalKey = is_string($kalenderHijriyahKey) && $kalenderHijriyahKey !== '' ? $kalenderHijriyahKey : null;
    $rows = rekap_keaktifan_fetch_eligible_rows($pdo, (string) $startDate, (string) $endDate, [$santriId], 0, false, $kalKey);
    $ranked = rekap_keaktifan_build_per_santri($rows);
    $ringkas = $ranked[0] ?? [
        'santri_id' => $santriId,
        'nis' => (string) ($santri['nis'] ?? ''),
        'nama_santri' => (string) ($santri['nama_santri'] ?? ''),
        'tingkatan' => (string) ($santri['tingkatan'] ?? ''),
        'hadir' => 0,
        'telat' => 0,
        'sakit' => 0,
        'izin' => 0,
        'alpa' => 0,
        'total' => 0,
        'per_kegiatan' => [],
        'persen_hadir' => 0.0,
    ];
    $ringkas = penilaian_kehadiran_kredit_apply_to_stats($ringkas, $bobot);

    return [
        'santri' => $santri,
        'start' => $startDate,
        'end' => $endDate,
        'rincian' => penilaian_kehadiran_kredit_rincian_kegiatan_santri($ringkas, $bobot),
        'ringkas' => $ringkas,
    ];
}

/**
 * Pilih santri lokal yang punya slot kegiatan terhitung.
 *
 * @param array{hadir?:float,telat?:float,sakit?:float,izin?:float,alpa?:float}|null $bobot
 * @return array{santri:array<string,mixed>,hasil:array<string,mixed>}|null
 */
function penilaian_kehadiran_kredit_pilih_fallback_lokal(
    PDO $pdo,
    ?array $bobot = null,
    ?string $startDate = null,
    ?string $endDate = null,
    ?string $kalenderHijriyahKey = null
): ?array {
    foreach (penilaian_kehadiran_kredit_santri_lokal_berdata($pdo, 40) as $kandidat) {
        $santri = [
            'id' => (int) $kandidat['id'],
            'nis' => (string) $kandidat['nis'],
            'nama_santri' => (string) $kandidat['nama_santri'],
            'tingkatan' => (string) $kandidat['tingkatan'],
        ];
        $hasil = penilaian_kehadiran_kredit_hitung_santri_riwayat($pdo, $santri, $bobot, $startDate, $endDate, $kalenderHijriyahKey);
        if ($hasil !== null && (int) ($hasil['ringkas']['total'] ?? 0) > 0) {
            return ['santri' => $santri, 'hasil' => $hasil];
        }
    }

    return null;
}
