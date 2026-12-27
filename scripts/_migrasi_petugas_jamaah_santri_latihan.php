<?php

declare(strict_types=1);

/**
 * Migrasi kolom petugas1_santri_id / petugas2_santri_id — HANYA pwa_latihan.
 */

putenv('APP_MODE=latihan');
putenv('DB_NAME=pwa_latihan');
$_ENV['APP_MODE'] = 'latihan';
$_ENV['DB_NAME'] = 'pwa_latihan';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers/app.php';
require_once dirname(__DIR__) . '/helpers/sesi_presensi.php';

$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($dbName !== 'pwa_latihan') {
    fwrite(STDERR, "ABORT: database aktif = {$dbName}, wajib pwa_latihan\n");
    exit(1);
}

ensure_jadwal_petugas_jamaah_santri_columns($pdo);

foreach (['pembuka_santri_id', 'petugas1_santri_id', 'petugas2_santri_id'] as $col) {
    $ada = column_exists($pdo, 'jadwal_kegiatan', $col);
    echo ($ada ? '[OK]  ' : '[FAIL] ') . "jadwal_kegiatan.{$col}\n";
    if (!$ada) {
        exit(1);
    }
}

echo "Database: {$dbName}\nMigrasi petugas Jamaah selesai.\n";
exit(0);
