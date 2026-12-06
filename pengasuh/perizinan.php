<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/perizinan_approval.php';
require_once __DIR__ . '/../helpers/izin_alur.php';
require_once __DIR__ . '/../helpers/perizinan_rombongan.php';
require_once __DIR__ . '/../helpers/pembimbing_perubahan_jadwal.php';

require_roles(['admin', 'pengurus', 'kiai']);

perizinan_rombongan_ensure_schema($pdo);

$isPengasuhOnly = user_is_pengasuh_kiai() && !is_super_admin() && strtolower((string) ($_SESSION['user']['role'] ?? '')) === 'kiai';
$izinAksiHref = app_href('/pengasuh/izin_aksi.php');
$pendingRows = perizinan_pengasuh_pending_list($pdo, 100);
foreach ($pendingRows as &$pendingRow) {
    if (!isset($pendingRow['approval_status'])) {
        $pendingRow['approval_status'] = 'PENDING';
    }
}
unset($pendingRow);
$izinAlpaMap = perizinan_alpa_map_for_rows($pdo, $pendingRows);
$munawibPending = pb_munawib_pengajuan_pending_list($pdo, 50);

$rombonganById = [];
$individuRows = [];
foreach ($pendingRows as $row) {
    $rid = (int) ($row['rombongan_id'] ?? 0);
    if ($rid <= 0) {
        $individuRows[] = $row;
        continue;
    }
    if (!isset($rombonganById[$rid])) {
        $meta = perizinan_rombongan_meta($pdo, $rid) ?: [];
        $rombonganById[$rid] = [
            'id' => $rid,
            'jenis_izin' => (string) ($meta['jenis_izin'] ?? $row['jenis_izin'] ?? ''),
            'syari_kategori' => (string) ($meta['syari_kategori'] ?? $row['syari_kategori'] ?? ''),
            'tanggal_mulai' => (string) ($meta['tanggal_mulai'] ?? $row['tanggal_mulai'] ?? ''),
            'tanggal_selesai' => (string) ($meta['tanggal_selesai'] ?? $row['tanggal_selesai'] ?? ''),
            'jam_mulai' => (string) ($meta['jam_mulai'] ?? $row['jam_mulai'] ?? ''),
            'jam_selesai' => (string) ($meta['jam_selesai'] ?? $row['jam_selesai'] ?? ''),
            'durasi_jam' => (string) ($meta['durasi_jam'] ?? $row['durasi_jam'] ?? ''),
            'alasan' => (string) ($meta['alasan'] ?? ''),
            'tujuan' => (string) ($meta['tujuan'] ?? ''),
            'jumlah' => 0,
            'izin_ids' => [],
        ];
    }
    $rombonganById[$rid]['jumlah']++;
    $rombonganById[$rid]['izin_ids'][] = (int) ($row['id'] ?? 0);
}
$rombonganPending = array_values($rombonganById);
$rombonganAnggotaTk = perizinan_rombongan_anggota_grouped_many($pdo, array_keys($rombonganById));

$pageTitle = $isPengasuhOnly ? 'Putuskan' : 'Persetujuan Izin — Pengasuh';
$pageScripts = [
    app_asset_href('/assets/js/izin-alpa-modal.js'),
    app_asset_href('/assets/js/pengasuh-izin-setujui.js'),
];
if ($isPengasuhOnly) {
    $pageScripts[] = app_asset_href('/assets/js/pengasuh-putuskan.js');
    $bodyClass = 'page-pengasuh-portal';
}
require_once __DIR__ . '/../includes/header.php';

if ($isPengasuhOnly) {
    require __DIR__ . '/partials/perizinan_putuskan.php';
} else {
    require __DIR__ . '/partials/perizinan_lama.php';
}

require __DIR__ . '/../includes/partials/pengasuh_izin_setujui_modal.php';
require_once __DIR__ . '/../includes/footer.php';
