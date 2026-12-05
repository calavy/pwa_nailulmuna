<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/pengaturan_acl.php';

require_roles(['admin', 'pengurus']);
migrate_legacy_permissions_to_pengaturan($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && trim((string) ($_POST['action'] ?? '')) === 'simpan_jendela_wajib') {
    require_once __DIR__ . '/../helpers/sesi_presensi.php';
    $roleSaklar = strtolower((string) ($_SESSION['user']['role'] ?? ''));
    $superSaklar = function_exists('is_super_admin') && is_super_admin();
    if (!sesi_presensi_boleh_mengatur_saklar($roleSaklar, $superSaklar)) {
        set_flash('error', 'Saklar jendela presensi hanya dapat diubah admin.');
        header('Location: ' . app_href('/settings/pesantren.php'));
        exit;
    }
    sesi_presensi_simpan_saklar(
        $pdo,
        isset($_POST['presensi_jendela_wajib']) && (string) $_POST['presensi_jendela_wajib'] === '1',
        (int) ($_SESSION['user']['id'] ?? 0),
        trim((string) ($_SESSION['user']['nama'] ?? ''))
    );
    set_flash('success', 'Saklar jendela presensi disimpan.');
    header('Location: ' . app_href('/settings/pesantren.php'));
    exit;
}

require_once __DIR__ . '/includes/pondok_settings_logic.php';
require_once __DIR__ . '/../helpers/rekap_keaktifan.php';
$keaktifanScanSuggest = rekap_keaktifan_suggest_tanggal_mulai_scan($pdo);

$pageTitle = 'Profil Pondok';
$bodyClass = 'settings-module-page';
$settingsNavActive = '/settings/pesantren.php';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="<?= htmlspecialchars(settings_pengaturan_hub_url()) ?>">Pengaturan</a></p>
    <h1 class="h4 mb-1">Profil Pondok</h1>
    <p class="text-muted mb-0 small">Identitas pesantren, logo, mode tampilan, dan parameter presensi/izin. Kop &amp; template surat di <a href="<?= htmlspecialchars(app_href('/settings/surat_cetak.php')) ?>">Kop &amp; Template Surat</a>. Pengaturan WhatsApp ada di <a href="<?= htmlspecialchars(app_href('/settings/wa_otomatis.php')) ?>">Pusat WA Otomatis</a>.</p>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Logo</div>
            <div class="app-mini-stat-value <?= $logoConfigured ? 'text-success' : 'text-warning' ?>"><?= $logoConfigured ? 'Siap' : 'Belum' ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Stempel surat</div>
            <div class="app-mini-stat-value <?= $stampelSuratConfigured ? 'text-success' : 'text-muted' ?>"><?= $stampelSuratConfigured ? 'Custom' : 'Default' ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Stempel kuitansi</div>
            <div class="app-mini-stat-value <?= $stampelKuitansiConfigured ? 'text-success' : 'text-muted' ?>"><?= $stampelKuitansiConfigured ? 'Custom' : 'Default' ?></div>
        </div>
    </div>
    <div class="col-12 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Nama tampil aplikasi</div>
            <div class="app-mini-stat-value" style="font-size:1rem;"><?= htmlspecialchars($values['nama_ponpes'] !== '' ? $values['nama_ponpes'] : $appNama) ?></div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/pondok_identity_view.php'; ?>

<?php
$roleSaklarTampil = strtolower((string) ($_SESSION['user']['role'] ?? ''));
$superSaklarTampil = function_exists('is_super_admin') && is_super_admin();
if (!function_exists('sesi_presensi_boleh_mengatur_saklar')) {
    require_once __DIR__ . '/../helpers/sesi_presensi.php';
}
if (sesi_presensi_boleh_mengatur_saklar($roleSaklarTampil, $superSaklarTampil)) {
    require __DIR__ . '/partials/jendela_wajib_saklar.php';
}
?>

<?php
require_once __DIR__ . '/includes/settings_nav.php';
require_once __DIR__ . '/../includes/footer.php';
