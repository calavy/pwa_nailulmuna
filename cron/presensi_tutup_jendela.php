<?php

declare(strict_types=1);

/**
 * Tutup sesi yang melewati batas, lalu tulis ALPA hanya untuk sesi yang sudah ditutup.
 * Saat saklar presensi_jendela_wajib mati, skrip tidak mengubah presensi.
 *
 * CLI:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\pwa_nailulmuna\cron\presensi_tutup_jendela.php
 * HTTP (jika presensi_jendela_cron_key diisi):
 *   cron/presensi_tutup_jendela.php?key=ISI_KEY
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/sesi_presensi.php';

date_default_timezone_set('Asia/Jakarta');

$configuredKey = trim((string) app_setting($pdo, 'presensi_jendela_cron_key', ''));
$providedKey = trim((string) ($_GET['key'] ?? $_SERVER['HTTP_X_CRON_KEY'] ?? ''));
$isCli = PHP_SAPI === 'cli';

if (!$isCli && $configuredKey !== '' && !hash_equals($configuredKey, $providedKey)) {
    http_response_code(403);
    echo "Forbidden\n";
    exit;
}

if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

$saat = date('Y-m-d H:i:s');
if (!sesi_presensi_jendela_wajib($pdo)) {
    echo 'OK presensi_jendela ' . $saat . " saklar_mati\n";
    exit;
}

$ditutup = sesi_presensi_tutup_yang_lewat_batas($pdo);
$sesi = sesi_presensi_tulis_alpa_sesi_ditutup($pdo, 1);
echo 'OK presensi_jendela ' . $saat . ' ditutup=' . $ditutup . ' sesi=' . $sesi . "\n";
