<?php

declare(strict_types=1);

/**
 * Validasi rumus persentase kehadiran sistem kredit.
 * Target utama: Hafidz NIS 887, seluruh riwayat, rincian per kegiatan.
 *
 *   C:\xampp\php\php.exe scripts\_uji_persen_kehadiran_kredit.php
 *   C:\xampp\php\php.exe scripts\_uji_persen_kehadiran_kredit.php --nis=887
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Jalankan dari terminal: php scripts/_uji_persen_kehadiran_kredit.php\n");
    exit(1);
}

require dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers/app.php';
require_once dirname(__DIR__) . '/helpers/rekap_keaktifan.php';
require_once dirname(__DIR__) . '/helpers/penilaian_kehadiran_kredit.php';

$currentDb = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$dbHosting = ['u700125577_pwanailulmuna'];
if (in_array(strtolower($currentDb), $dbHosting, true)) {
    fwrite(STDERR, "Ditolak. Database hosting {$currentDb} tidak dipakai untuk uji lokal.\n");
    exit(1);
}

ensure_pondok_settings_defaults($pdo);

$nisTarget = penilaian_kehadiran_kredit_nis_target();
foreach ($argv ?? [] as $arg) {
    if (is_string($arg) && str_starts_with($arg, '--nis=')) {
        $nisArg = trim(substr($arg, 6));
        if ($nisArg !== '') {
            $nisTarget = $nisArg;
        }
    }
}

$bobot = penilaian_kehadiran_kredit_bobot($pdo);
echo 'Database: ' . $currentDb . PHP_EOL;
echo 'Rumus: ' . penilaian_kehadiran_kredit_rumus($pdo) . PHP_EOL;
echo 'Bobot: H=' . penilaian_kehadiran_kredit_format_bobot($bobot['hadir'])
    . ' T=' . penilaian_kehadiran_kredit_format_bobot($bobot['telat'])
    . ' S=' . penilaian_kehadiran_kredit_format_bobot($bobot['sakit'])
    . ' I=' . penilaian_kehadiran_kredit_format_bobot($bobot['izin'])
    . ' A=' . penilaian_kehadiran_kredit_format_bobot($bobot['alpa'])
    . PHP_EOL;

$contoh = penilaian_kehadiran_kredit_hitung(10, 2, 1, 1, 2, 16, $bobot);
echo PHP_EOL . 'Contoh manual H=10 T=2 S=1 I=1 A=2 N.HARI=16' . PHP_EOL;
echo 'Kredit=' . number_format((float) $contoh['kredit'], 2, '.', '')
    . ' Persen=' . number_format((float) $contoh['persen'], 1, '.', '') . '%'
    . PHP_EOL;

$defaults = penilaian_kehadiran_kredit_bobot_defaults();
$pakaiDefault = $bobot === $defaults;
$harus = 79.7;
if ($pakaiDefault && abs((float) $contoh['persen'] - $harus) > 0.001) {
    fwrite(STDERR, "Gagal: contoh default harus {$harus}%, dapat {$contoh['persen']}%.\n");
    exit(1);
}
if ($pakaiDefault) {
    echo "Cek contoh default: OK ({$harus}%)." . PHP_EOL;
} else {
    echo "Bobot bukan default; contoh manual tetap dihitung dengan bobot tersimpan." . PHP_EOL;
}

/**
 * @param list<array<string, mixed>> $rincian
 */
function uji_kredit_cetak_rincian(array $rincian): void
{
    echo str_pad('Kegiatan', 32) . " H  T  S  I  A  N.HARI  KREDIT  %KREDIT" . PHP_EOL;
    foreach ($rincian as $kg) {
        $nama = (string) ($kg['nama_kegiatan'] ?? '');
        if (function_exists('mb_substr')) {
            $nama = mb_substr($nama, 0, 30);
        } else {
            $nama = substr($nama, 0, 30);
        }
        echo str_pad($nama, 32)
            . str_pad((string) (int) ($kg['hadir'] ?? 0), 3, ' ', STR_PAD_LEFT)
            . str_pad((string) (int) ($kg['telat'] ?? 0), 3, ' ', STR_PAD_LEFT)
            . str_pad((string) (int) ($kg['sakit'] ?? 0), 3, ' ', STR_PAD_LEFT)
            . str_pad((string) (int) ($kg['izin'] ?? 0), 3, ' ', STR_PAD_LEFT)
            . str_pad((string) (int) ($kg['alpa'] ?? 0), 3, ' ', STR_PAD_LEFT)
            . str_pad((string) (int) ($kg['total'] ?? 0), 8, ' ', STR_PAD_LEFT)
            . str_pad(number_format((float) ($kg['kredit'] ?? 0), 2, '.', ''), 8, ' ', STR_PAD_LEFT)
            . str_pad(number_format((float) ($kg['persen_kredit'] ?? 0), 1, '.', ''), 9, ' ', STR_PAD_LEFT)
            . PHP_EOL;
    }
    if ($rincian === []) {
        echo "(tidak ada slot kegiatan terhitung)\n";
    }
}

echo PHP_EOL . 'Target validasi NIS ' . $nisTarget . PHP_EOL;
$santri = penilaian_kehadiran_kredit_cari_santri_nis($pdo, $nisTarget);
$fallback = false;
if ($santri === null) {
    $fallback = true;
    echo 'Status: FALLBACK. NIS ' . $nisTarget . " tidak ada di database lokal.\n";
    $lokal = penilaian_kehadiran_kredit_santri_lokal_berdata($pdo);
    if ($lokal === []) {
        echo "Tidak ada santri lokal berdata presensi.\n";
        echo PHP_EOL . 'Selesai. Rekap resmi tidak diubah.' . PHP_EOL;
        exit(0);
    }
    echo "Santri lokal berdata:\n";
    foreach ($lokal as $row) {
        echo '  ' . $row['nis'] . ' | ' . $row['nama_santri'] . ' | presensi=' . $row['jumlah'] . PHP_EOL;
    }
    $pilih = penilaian_kehadiran_kredit_pilih_fallback_lokal($pdo, $bobot);
    if ($pilih === null) {
        echo "Tidak ada santri lokal dengan slot kegiatan terhitung.\n";
        echo PHP_EOL . 'Selesai. Rekap resmi tidak diubah.' . PHP_EOL;
        exit(0);
    }
    $santri = $pilih['santri'];
    echo 'Fallback dipakai: ' . $santri['nama_santri'] . ' (NIS ' . $santri['nis'] . ")\n";
}

$hasil = penilaian_kehadiran_kredit_hitung_santri_riwayat($pdo, $santri, $bobot);
if ($hasil === null) {
    fwrite(STDERR, "Gagal: tidak ada rentang presensi untuk santri target.\n");
    exit(1);
}

echo 'Santri: ' . $santri['nama_santri'] . ' | NIS ' . $santri['nis'] . PHP_EOL;
echo 'Riwayat: ' . $hasil['start'] . ' s.d. ' . $hasil['end'] . PHP_EOL;
$ringkas = $hasil['ringkas'];
echo 'Agregat: H=' . (int) ($ringkas['hadir'] ?? 0)
    . ' T=' . (int) ($ringkas['telat'] ?? 0)
    . ' S=' . (int) ($ringkas['sakit'] ?? 0)
    . ' I=' . (int) ($ringkas['izin'] ?? 0)
    . ' A=' . (int) ($ringkas['alpa'] ?? 0)
    . ' N.HARI=' . (int) ($ringkas['total'] ?? 0)
    . ' %KREDIT=' . number_format((float) ($ringkas['persen_kredit'] ?? 0), 1, '.', '')
    . PHP_EOL;
uji_kredit_cetak_rincian($hasil['rincian']);

if ($fallback) {
    echo PHP_EOL . "Ekspektasi Pesolatan 85,7% dan Juz 'Amma 100% dilewati karena memakai data fallback.\n";
    echo PHP_EOL . 'Selesai. Rekap resmi tidak diubah.' . PHP_EOL;
    exit(0);
}

$cek = penilaian_kehadiran_kredit_validasi_hafidz($hasil['rincian']);
$gagal = false;
if ($cek['pesolatan'] === null) {
    echo "Pesolatan: kegiatan tidak ditemukan.\n";
    $gagal = true;
} else {
    $pct = (float) $cek['pesolatan']['persen_kredit'];
    echo 'Pesolatan: ' . number_format($pct, 1, '.', '') . '% (ekspektasi sekitar 85.7%)';
    echo !empty($cek['pesolatan_lulus']) ? " LULUS\n" : " BELUM COCOK\n";
    if (empty($cek['pesolatan_lulus'])) {
        $gagal = true;
    }
}
if ($cek['juz_amma'] === null) {
    echo "Juz 'Amma: kegiatan tidak ditemukan.\n";
    $gagal = true;
} else {
    $pct = (float) $cek['juz_amma']['persen_kredit'];
    echo "Juz 'Amma: " . number_format($pct, 1, '.', '') . '% (ekspektasi 100%)';
    echo !empty($cek['juz_amma_lulus']) ? " LULUS\n" : " BELUM COCOK\n";
    if (empty($cek['juz_amma_lulus'])) {
        $gagal = true;
    }
}

echo PHP_EOL . 'Selesai. Rekap resmi tidak diubah.' . PHP_EOL;
exit($gagal ? 1 : 0);
