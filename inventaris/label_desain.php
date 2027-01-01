<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/inventaris_barang.php';
require_once __DIR__ . '/../helpers/user_permissions.php';

migrate_inventaris_barang_permission($pdo);
require_roles(['admin', 'pengurus']);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Metode tidak didukung.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$mentah = file_get_contents('php://input');
$input = json_decode(is_string($mentah) ? $mentah : '', true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Data desain tidak valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$barangId = (int) ($input['barangId'] ?? 0);
$kodeMentah = array_key_exists('kode', $input) ? (string) $input['kode'] : null;
$kodeTersimpan = '';
if ($kodeMentah !== null) {
    $kodeHasil = inventaris_barang_stiker_kode_simpan($pdo, $barangId, $kodeMentah);
    if (!$kodeHasil['ok']) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'message' => $kodeHasil['message'],
            'desain' => null,
            'kode' => '',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $kodeTersimpan = $kodeHasil['kode'];
}

$hasil = inventaris_barang_stiker_desain_simpan($pdo, $input);
if (!$hasil['ok']) {
    http_response_code(400);
}
$pesan = $hasil['message'];
if ($hasil['ok'] && $kodeTersimpan !== '') {
    $pesan = 'Desain dan kode barang disimpan.';
}
echo json_encode([
    'ok' => $hasil['ok'],
    'message' => $pesan,
    'desain' => $hasil['desain'],
    'kode' => $kodeTersimpan,
], JSON_UNESCAPED_UNICODE);
