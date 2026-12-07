<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/app_vendor.php';
require_once __DIR__ . '/../helpers/presensi_scan_perangkat.php';

app_scan_page_no_cache_headers();
presensi_scan_perangkat_ensure_schema($pdo);

$kode = strtoupper(trim((string) ($_GET['kode'] ?? $_POST['kode'] ?? '')));
$hasil = null;
$tokenUntukHp = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = trim((string) ($_POST['action'] ?? ''));
    if ($aksi === 'redeem') {
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $hasil = presensi_scan_undang_redeem($pdo, (string) ($_POST['kode'] ?? ''), $ua);
        if (!empty($hasil['ok']) && !empty($hasil['token'])) {
            $tokenUntukHp = (string) $hasil['token'];
        }
    }
}

$pageTitle = 'Daftar perangkat scan';
$hideChrome = true;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(app_vendor_bootstrap_css_href()) ?>">
    <style>
        body { background: #f4f6f8; min-height: 100vh; }
        .daftar-card { max-width: 420px; margin: 2rem auto; }
    </style>
</head>
<body>
<div class="container daftar-card">
    <div class="card shadow-sm border-0">
        <div class="card-body p-4">
            <h1 class="h5 mb-1">Daftar perangkat scan</h1>
            <p class="text-muted small mb-3">Halaman ini mendaftarkan HP ini untuk Multi Scan / scan absensi. Tidak perlu password.</p>

            <?php if ($tokenUntukHp !== ''): ?>
                <div class="alert alert-success">
                    <p class="mb-1 fw-semibold"><?= htmlspecialchars((string) ($hasil['pesan'] ?? 'Berhasil.')) ?></p>
                    <p class="small mb-0">Label: <?= htmlspecialchars((string) ($hasil['label'] ?? '')) ?></p>
                </div>
                <p class="small text-muted">Token disimpan di HP ini. Buka Multi Scan untuk mulai absensi.</p>
                <a class="btn btn-success w-100" href="<?= htmlspecialchars(app_href('/login.php?scan=1')) ?>">Buka Multi Scan</a>
                <script src="<?= htmlspecialchars(app_asset_href('/assets/js/presensi-scan-device.js')) ?>"></script>
                <script>
                (function () {
                    if (window.PresensiScanDevice) {
                        PresensiScanDevice.setToken(<?= json_encode($tokenUntukHp) ?>);
                    }
                })();
                </script>
            <?php elseif ($hasil !== null && empty($hasil['ok'])): ?>
                <div class="alert alert-warning"><?= htmlspecialchars((string) ($hasil['pesan'] ?? 'Gagal.')) ?></div>
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(app_href('/presensi/daftar_perangkat.php' . ($kode !== '' ? '?kode=' . rawurlencode($kode) : ''))) ?>">Coba lagi</a>
            <?php else: ?>
                <form method="post">
                    <input type="hidden" name="action" value="redeem">
                    <label class="form-label" for="kode">Kode undangan</label>
                    <input type="text" class="form-control form-control-lg mb-3" id="kode" name="kode"
                           value="<?= htmlspecialchars($kode) ?>" required autocomplete="off"
                           style="letter-spacing:.08em; text-transform:uppercase">
                    <button type="submit" class="btn btn-primary w-100 btn-lg">Daftarkan HP ini</button>
                </form>
                <?php if ($kode === ''): ?>
                    <p class="small text-muted mt-3 mb-0">Minta admin membuka menu <strong>Perangkat scan</strong> dan kirim tautan/QR undangan.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
