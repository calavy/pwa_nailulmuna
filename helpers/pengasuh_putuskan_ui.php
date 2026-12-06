<?php

declare(strict_types=1);

/**
 * Label tampilan saja untuk tab Putuskan pengasuh — tidak mengubah aturan izin.
 */

/**
 * @param array<string, mixed> $iz
 * @param array<string, mixed> $alpaCek
 */
function pengasuh_putuskan_status_alpa(PDO $pdo, array $iz, array $alpaCek): string
{
    $jenis = strtoupper(trim((string) ($iz['jenis_izin'] ?? '')));
    $kategori = strtolower(trim((string) ($iz['syari_kategori'] ?? '')));
    $khusus = (int) ($iz['izin_khusus'] ?? 0) === 1;

    if (!function_exists('izin_alur_keluarga_meninggal')) {
        require_once __DIR__ . '/izin_alur.php';
    }
    $darurat = izin_alur_keluarga_meninggal($pdo, $kategori);
    $sakit = $jenis === 'SAKIT' || $kategori === 'berobat_santri';

    $melewati = (int) ($iz['melewati_syarat_alpa'] ?? 0) === 1;
    $lolos = !$melewati && (empty($alpaCek['subject']) || !empty($alpaCek['allowed']));

    if ($darurat) {
        return 'dilewati darurat';
    }
    if ($sakit) {
        return 'dilewati sakit';
    }
    if ($khusus && !$lolos) {
        return 'dilewati darurat';
    }
    if ($lolos) {
        return 'terpenuhi';
    }

    return 'terpenuhi';
}

/**
 * @param array<string, mixed> $iz
 */
function pengasuh_putuskan_jenis_label(PDO $pdo, array $iz): string
{
    $jenis = jenis_izin_label((string) ($iz['jenis_izin'] ?? ''));
    $syari = '';
    if (function_exists('perizinan_syari_kategori_label')) {
        $kode = trim((string) ($iz['syari_kategori'] ?? ''));
        if ($kode !== '') {
            $syari = perizinan_syari_kategori_label($pdo, $kode);
        }
    }
    if ($syari !== '' && strcasecmp($syari, $jenis) !== 0) {
        return $jenis . ' · ' . $syari;
    }

    return $jenis;
}

/**
 * @param array<string, mixed> $iz
 */
function pengasuh_putuskan_alasan_satu_kalimat(array $iz): string
{
    $alasan = trim((string) ($iz['alasan'] ?? ''));
    if ($alasan === '') {
        $alasan = trim((string) ($iz['petugas_catatan'] ?? ''));
    }
    if ($alasan === '') {
        return 'Tidak ada alasan tertulis.';
    }
    $alasan = preg_replace('/\s+/u', ' ', $alasan) ?? $alasan;
    if (function_exists('mb_strlen') && mb_strlen($alasan) > 120) {
        return rtrim(mb_substr($alasan, 0, 117)) . '…';
    }
    if (strlen($alasan) > 120) {
        return rtrim(substr($alasan, 0, 117)) . '…';
    }

    return $alasan;
}

/**
 * @param array<string, mixed> $iz
 */
function pengasuh_putuskan_hari_diajukan(array $iz): int
{
    $hari = (int) ($iz['hari_diajukan'] ?? 0);
    if ($hari > 0) {
        return $hari;
    }
    if (function_exists('izin_alur_hitung_hari')) {
        return max(1, izin_alur_hitung_hari(
            (string) ($iz['tanggal_mulai'] ?? ''),
            (string) ($iz['tanggal_selesai'] ?? '')
        ));
    }

    return 1;
}
