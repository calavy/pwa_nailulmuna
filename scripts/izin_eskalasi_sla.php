<?php

declare(strict_types=1);

/**
 * Eskalasi SLA izin bidang:
 * - 6 jam tanpa aksi Koordinator → A'wan bidang
 * - 12 jam sejak masuk bidang → Kabid Asrama
 *
 * Jadwalkan via Task Scheduler / cron, contoh tiap 15 menit:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\pwa_nailulmuna\scripts\izin_eskalasi_sla.php
 *
 * Opsional: ?db=latihan via env PONDOK_APP_MODE (ikuti config database.php).
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

require dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers/app.php';
require_once dirname(__DIR__) . '/helpers/izin_bidang.php';

$db = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$mode = function_exists('pondok_app_mode') ? pondok_app_mode() : '-';

izin_bidang_ensure($pdo);
$hasil = izin_bidang_eskalasi_sla($pdo);

echo '[' . date('Y-m-d H:i:s') . "] db={$db} mode={$mode}"
    . ' eskalasi_kabid=' . (int) $hasil['kabid']
    . ' eskalasi_ketua=' . (int) ($hasil['ketua'] ?? 0)
    . ' eskalasi_pengasuh=' . (int) ($hasil['pengasuh'] ?? 0)
    . PHP_EOL;

exit(0);
