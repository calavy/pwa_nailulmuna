<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/izin_bidang.php';

require_roles(['admin', 'pengurus', 'petugas_absensi', 'pengasuh', 'kiai']);

header('Content-Type: application/json; charset=utf-8');

$santriId = (int) ($_GET['santri_id'] ?? 0);
$hubungan = (string) ($_GET['hubungan'] ?? '');
$ulang = izin_bidang_cek_flag_ulang($pdo, $santriId, $hubungan);

echo json_encode(['ok' => true, 'ulang' => $ulang], JSON_UNESCAPED_UNICODE);
