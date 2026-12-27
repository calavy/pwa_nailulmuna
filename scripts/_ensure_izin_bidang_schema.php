<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

require dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers/app.php';
require_once dirname(__DIR__) . '/helpers/izin_bidang.php';

izin_bidang_ensure($pdo);

$cols = [
    'keluarga_inti_nama',
    'keluarga_inti_hubungan',
    'keluarga_inti_ulang_1bln',
    'izin_tahap_masuk_at',
    'izin_diajukan_bidang_at',
    'perpanjangan_ke',
    'perpanjangan_pending_tgl',
];
foreach ($cols as $c) {
    echo $c . '=' . (column_exists($pdo, 'perizinan', $c) ? '1' : '0') . PHP_EOL;
}
