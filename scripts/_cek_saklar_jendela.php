<?php

declare(strict_types=1);

/**
 * Exit 0 jika presensi_jendela_wajib=1 pada DB yang dikoneksi config.
 * Dipakai setup-cron-presensi-jendela.bat.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(2);
}

require dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers/app.php';

$db = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$val = trim((string) app_setting($pdo, 'presensi_jendela_wajib', '0'));
echo "db={$db} presensi_jendela_wajib={$val}\n";
exit($val === '1' ? 0 : 1);
