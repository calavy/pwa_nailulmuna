<?php

declare(strict_types=1);

/**
 * Baca data QR whitelist terbaru: undangan aktif atau perangkat aktif.
 * GET: jenis=undang|perangkat, id=
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../helpers/app.php';
require_once __DIR__ . '/../../helpers/presensi_scan_perangkat.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (empty($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'pesan' => 'Sesi habis, login ulang.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$role = strtolower((string) ($_SESSION['user']['role'] ?? ''));
if (!in_array($role, ['admin', 'pengurus'], true) && !(function_exists('is_super_admin') && is_super_admin())) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'pesan' => 'Tidak berwenang.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'pesan' => 'Method not allowed.'], JSON_UNESCAPED_UNICODE);
    exit;
}

presensi_scan_perangkat_ensure_schema($pdo);

$jenis = strtolower(trim((string) ($_GET['jenis'] ?? '')));
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0 || !in_array($jenis, ['undang', 'perangkat'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'pesan' => 'Permintaan QR tidak valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($jenis === 'undang') {
    $st = $pdo->prepare("
        SELECT id, kode, label, status
        FROM presensi_scan_undang
        WHERE id = :id
        LIMIT 1
    ");
    $st->execute(['id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row) || (string) ($row['status'] ?? '') !== 'aktif') {
        http_response_code(404);
        echo json_encode(['ok' => false, 'pesan' => 'Undangan aktif tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $kode = strtoupper(trim((string) ($row['kode'] ?? '')));
    $label = trim((string) ($row['label'] ?? ''));
    if ($label === '') {
        $label = $kode !== '' ? $kode : ('Undangan ' . $id);
    }
    if (!function_exists('app_url')) {
        require_once __DIR__ . '/../../helpers/app_path.php';
    }
    $payload = app_url('presensi/daftar_perangkat.php?kode=' . rawurlencode($kode));
    echo json_encode([
        'ok' => true,
        'jenis' => 'undang',
        'id' => $id,
        'label' => $label,
        'payload' => $payload,
        'nama_file' => $label !== '' ? $label : $kode,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$st = $pdo->prepare("
    SELECT id, label, status
    FROM presensi_scan_perangkat
    WHERE id = :id
    LIMIT 1
");
$st->execute(['id' => $id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!is_array($row) || (string) ($row['status'] ?? '') !== 'aktif') {
    http_response_code(404);
    echo json_encode(['ok' => false, 'pesan' => 'Perangkat aktif tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
    exit;
}
$label = trim((string) ($row['label'] ?? ''));
if ($label === '') {
    $label = 'Perangkat ' . $id;
}
echo json_encode([
    'ok' => true,
    'jenis' => 'perangkat',
    'id' => $id,
    'label' => $label,
    'payload' => 'SIPNA-PERANGKAT:' . $id,
    'nama_file' => $label,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
