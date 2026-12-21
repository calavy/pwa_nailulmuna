<?php

declare(strict_types=1);

/**
 * Redeem undangan perangkat scan dari Multi Scan (tanpa login staf).
 * POST JSON/form: kode | qr_text
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/app.php';
require_once __DIR__ . '/../../helpers/presensi_scan_perangkat.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'pesan' => 'Method not allowed.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = $_POST;
$contentType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? '')));
if (str_contains($contentType, 'application/json')) {
    $raw = file_get_contents('php://input');
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $input = $decoded;
        }
    }
}

$teks = trim((string) ($input['qr_text'] ?? $input['kode'] ?? $input['kode_qr'] ?? ''));
$kode = presensi_scan_undang_parse_kode_dari_teks($teks);
if ($kode === '') {
    $kode = strtoupper(trim((string) ($input['kode'] ?? '')));
}
if ($kode === '' || !preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $kode)) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'pesan' => 'Kode undangan perangkat tidak dikenali.',
        'invite' => true,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
$hasil = presensi_scan_undang_redeem($pdo, $kode, $ua);

echo json_encode([
    'ok' => !empty($hasil['ok']),
    'pesan' => (string) ($hasil['pesan'] ?? ''),
    'token' => (string) ($hasil['token'] ?? ''),
    'label' => (string) ($hasil['label'] ?? ''),
    'perangkat_id' => (int) ($hasil['perangkat_id'] ?? 0),
    'invite' => true,
    'message' => !empty($hasil['ok'])
        ? 'Perangkat HP berhasil didaftarkan sebagai whitelist!'
        : (string) ($hasil['pesan'] ?? 'Gagal mendaftarkan perangkat.'),
], JSON_UNESCAPED_UNICODE);
