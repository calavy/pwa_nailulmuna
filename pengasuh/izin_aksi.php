<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/perizinan_approval.php';
require_once __DIR__ . '/../helpers/izin_alur.php';
require_once __DIR__ . '/../helpers/pembimbing_perubahan_jadwal.php';

require_roles(['admin', 'pengurus', 'kiai']);

$back = app_href('/pengasuh/perizinan.php');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ' . $back, true, 303);
    exit;
}

$userId = (int) ($_SESSION['user']['id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');
$bypassAlpa = perizinan_request_bypass_alpa_pengasuh($pdo, $_POST);
$isRombongan = $action === 'setujui_rombongan_pengasuh' || $action === 'tolak_rombongan_pengasuh';
if ($isRombongan) {
    require_once __DIR__ . '/../helpers/perizinan_rombongan.php';
}

$res = ['ok' => false, 'message' => 'Aksi tidak dikenal.'];
if ($action === 'setujui_pengasuh') {
    $izinId = (int) ($_POST['izin_id'] ?? 0);
    $fallback = perizinan_fetch_izin_dengan_santri($pdo, $izinId) ?? [];
    $hariPotong = (int) ($_POST['hari'] ?? 0);
    $ubahJadwal = (string) ($_POST['ubah_jadwal'] ?? '') === '1';
    if (!$ubahJadwal && $hariPotong >= 1 && $hariPotong <= 3) {
        $jadwal = izin_alur_jadwal_potong_hari($fallback, $hariPotong);
    } else {
        $jadwal = perizinan_jadwal_from_post($_POST, $fallback);
        $hariPotong = izin_alur_hitung_hari((string) $jadwal['tanggal_mulai'], (string) $jadwal['tanggal_selesai']);
    }
    $res = perizinan_pengasuh_setujui($pdo, $izinId, $userId, false, $jadwal);
    if (!empty($res['ok'])) {
        izin_alur_catat_hari_disetujui($pdo, $izinId, $hariPotong);
    }
} elseif ($action === 'tolak_pengasuh') {
    $res = perizinan_tolak_izin_satu($pdo, (int) ($_POST['izin_id'] ?? 0), $userId, 'pengasuh');
} elseif ($action === 'setujui_rombongan_pengasuh') {
    $rombonganId = (int) ($_POST['rombongan_id'] ?? 0);
    $meta = perizinan_rombongan_meta($pdo, $rombonganId) ?? [];
    $postJadwal = perizinan_jadwal_from_post($_POST, $meta);
    $res = perizinan_pengasuh_setujui_rombongan($pdo, $rombonganId, $userId, $bypassAlpa, $postJadwal);
} elseif ($action === 'tolak_rombongan_pengasuh') {
    $res = perizinan_rombongan_tolak($pdo, (int) ($_POST['rombongan_id'] ?? 0), $userId, 'pengasuh');
} elseif ($action === 'setujui_munawib_pengasuh') {
    $res = pb_munawib_pengajuan_setujui($pdo, (int) ($_POST['pengajuan_id'] ?? 0), $userId);
} elseif ($action === 'tolak_munawib_pengasuh') {
    $res = pb_munawib_pengajuan_tolak($pdo, (int) ($_POST['pengajuan_id'] ?? 0), $userId, trim((string) ($_POST['catatan'] ?? '')));
}

$ok = !empty($res['ok']);
$message = (string) ($res['message'] ?? 'Aksi gagal.');
$wantJson = strtolower(trim((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''))) === 'xmlhttprequest'
    || (str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
        && !str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'text/html'));

if ($wantJson) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

set_flash($ok ? 'success' : 'error', $message);
perizinan_redirect_lalu_notif($back);
