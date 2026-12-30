<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/app_vendor.php';
require_once __DIR__ . '/../helpers/presensi_scan_perangkat.php';

require_roles(['admin', 'pengurus']);

presensi_scan_perangkat_ensure_schema($pdo);

$userId = (int) ($_SESSION['user']['id'] ?? 0);
$undangBaru = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = trim((string) ($_POST['action'] ?? ''));
    if ($aksi === 'simpan_saklar') {
        $hidup = isset($_POST['presensi_scan_perangkat_wajib'])
            && (string) $_POST['presensi_scan_perangkat_wajib'] === '1';
        presensi_scan_perangkat_set_wajib($pdo, $hidup);
        set_flash('success', $hidup
            ? 'Saklar hidup: scan absensi hanya dari HP terdaftar.'
            : 'Saklar mati: scan absensi diterima tanpa token perangkat.');
    } elseif ($aksi === 'buat_undang') {
        $satuan = strtolower(trim((string) ($_POST['berlaku_satuan'] ?? 'jam')));
        if (!in_array($satuan, ['jam', 'hari', 'bulan'], true)) {
            $satuan = 'jam';
        }
        // Kompatibel form lama: berlaku_jam → angka + satuan jam
        $jumlah = (int) ($_POST['berlaku_jumlah'] ?? $_POST['berlaku_jam'] ?? ($satuan === 'bulan' ? 1 : 24));
        $hasil = presensi_scan_undang_buat(
            $pdo,
            (string) ($_POST['label'] ?? ''),
            $userId,
            $jumlah,
            $satuan
        );
        if ($hasil['ok']) {
            $undangBaru = $hasil;
            set_flash('success', (string) $hasil['pesan']);
        } else {
            set_flash('error', (string) $hasil['pesan']);
        }
    } elseif ($aksi === 'batal_undang') {
        $hasil = presensi_scan_undang_batal($pdo, (int) ($_POST['undang_id'] ?? 0));
        set_flash($hasil['ok'] ? 'success' : 'error', (string) $hasil['pesan']);
    } elseif ($aksi === 'cabut_perangkat') {
        $hasil = presensi_scan_perangkat_cabut($pdo, (int) ($_POST['perangkat_id'] ?? 0), $userId);
        set_flash($hasil['ok'] ? 'success' : 'error', (string) $hasil['pesan']);
    }
    if ($undangBaru === null) {
        header('Location: ' . app_href('/presensi/perangkat.php'));
        exit;
    }
}

$saklarHidup = presensi_scan_perangkat_wajib($pdo);
$perangkatAktif = presensi_scan_perangkat_daftar($pdo, 'aktif');
$undangAktif = presensi_scan_undang_daftar_aktif($pdo);

$pageTitle = 'Perangkat scan';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid py-3" style="max-width:960px">
    <h1 class="h4 mb-1">Perangkat scan</h1>
    <p class="text-muted small mb-3">
        Daftarkan HP petugas sekali lewat tautan/QR. Multi Scan dan scan presensi tetap tanpa password;
        saat saklar hidup, hanya HP terdaftar yang boleh mencatat absensi.
    </p>

    <?php
    $matriksPerangkatAktif = $perangkatAktif;
    $matriksPadaHalamanPerangkat = true;
    $matriksTampilkanLinkPerangkat = false;
    require __DIR__ . '/_matriks_perangkat_pembuka.inc.php';
    ?>

    <form method="post" class="border rounded p-3 mb-4 bg-light">
        <input type="hidden" name="action" value="simpan_saklar">
        <input type="hidden" name="presensi_scan_perangkat_wajib" value="0">
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" name="presensi_scan_perangkat_wajib"
                   id="presensi-scan-perangkat-wajib" value="1" <?= $saklarHidup ? 'checked' : '' ?>>
            <label class="form-check-label" for="presensi-scan-perangkat-wajib">
                Wajib perangkat terdaftar sebelum scan absensi
            </label>
        </div>
        <p class="text-warning small mb-2">
            Default mati. Hidupkan setelah minimal satu HP petugas sudah didaftarkan,
            supaya Multi Scan tidak menolak semua scan.
        </p>
        <button type="submit" class="btn btn-sm btn-primary">Simpan saklar</button>
    </form>

    <div class="border rounded p-3 mb-4">
        <h2 class="h6">Buat undangan HP</h2>
        <form method="post" class="row g-2 align-items-end">
            <input type="hidden" name="action" value="buat_undang">
            <div class="col-md-6">
                <label class="form-label small mb-0" for="label-perangkat">Label (mis. HP Pak Ahmad)</label>
                <input type="text" class="form-control form-control-sm" id="label-perangkat" name="label" required maxlength="160">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-0" for="berlaku-jumlah">Berlaku</label>
                <input type="number" class="form-control form-control-sm" id="berlaku-jumlah" name="berlaku_jumlah" value="1" min="1" max="24">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-0" for="berlaku-satuan">Satuan</label>
                <select class="form-select form-select-sm" id="berlaku-satuan" name="berlaku_satuan">
                    <option value="jam">Jam</option>
                    <option value="hari">Hari</option>
                    <option value="bulan" selected>Bulan</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-sm btn-success w-100">Buat tautan</button>
            </div>
        </form>
        <p class="small text-muted mt-2 mb-0">Token undangan bisa dihitung per jam, hari, atau bulan (mis. 1–24 bulan).</p>
        <script>
        (function () {
            var jumlah = document.getElementById('berlaku-jumlah');
            var satuan = document.getElementById('berlaku-satuan');
            if (!jumlah || !satuan) return;
            function syncMax() {
                var s = satuan.value;
                if (s === 'bulan') {
                    jumlah.max = '24';
                    if (parseInt(jumlah.value, 10) > 24) jumlah.value = '1';
                    if (!jumlah.value) jumlah.value = '1';
                } else if (s === 'hari') {
                    jumlah.max = '365';
                    if (parseInt(jumlah.value, 10) > 365) jumlah.value = '7';
                    if (!jumlah.value) jumlah.value = '7';
                } else {
                    jumlah.max = '720';
                    if (parseInt(jumlah.value, 10) > 720) jumlah.value = '24';
                    if (!jumlah.value) jumlah.value = '24';
                }
            }
            satuan.addEventListener('change', syncMax);
            syncMax();
        })();
        </script>

        <?php if (is_array($undangBaru) && !empty($undangBaru['url'])): ?>
            <div class="alert alert-success mt-3 mb-0">
                <p class="mb-2 fw-semibold">Buka tautan ini di HP yang akan scan:</p>
                <p class="small mb-2 text-break"><a href="<?= htmlspecialchars((string) $undangBaru['url']) ?>"><?= htmlspecialchars((string) $undangBaru['url']) ?></a></p>
                <p class="small mb-2">Kode: <code><?= htmlspecialchars((string) ($undangBaru['kode'] ?? '')) ?></code>
                    · kedaluwarsa <?= htmlspecialchars((string) ($undangBaru['expires_at'] ?? '')) ?></p>
                <div id="qr-undang-baru" class="d-inline-block bg-white p-2 border"></div>
            </div>
            <script src="<?= htmlspecialchars(app_vendor_qrcodejs_js_href()) ?>"></script>
            <script>
            (function () {
                var el = document.getElementById('qr-undang-baru');
                if (!el || typeof QRCode === 'undefined') return;
                new QRCode(el, {
                    text: <?= json_encode((string) $undangBaru['url'], JSON_UNESCAPED_SLASHES) ?>,
                    width: 160,
                    height: 160,
                    correctLevel: QRCode.CorrectLevel.M
                });
            })();
            </script>
        <?php endif; ?>
    </div>

    <h2 class="h6">Undangan aktif</h2>
    <?php if ($undangAktif === []): ?>
        <p class="text-muted small">Tidak ada undangan aktif.</p>
    <?php else: ?>
        <div class="table-responsive mb-4">
            <table class="table table-sm align-middle">
                <thead>
                <tr><th>Label</th><th>Kode</th><th>Kedaluwarsa</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($undangAktif as $u): ?>
                    <tr>
                        <td><?= htmlspecialchars((string) ($u['label'] ?? '')) ?></td>
                        <td><code><?= htmlspecialchars((string) ($u['kode'] ?? '')) ?></code></td>
                        <td class="small"><?= htmlspecialchars((string) ($u['expires_at'] ?? '')) ?></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-primary js-unduh-qr-whitelist"
                                    data-jenis="undang"
                                    data-id="<?= (int) ($u['id'] ?? 0) ?>"
                                    data-url="<?= htmlspecialchars(app_href('/api/presensi/qr_whitelist.php')) ?>">Download QR</button>
                            <form method="post" class="d-inline" onsubmit="return confirm('Batalkan undangan ini?');">
                                <input type="hidden" name="action" value="batal_undang">
                                <input type="hidden" name="undang_id" value="<?= (int) ($u['id'] ?? 0) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Batalkan</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <h2 class="h6">Perangkat aktif</h2>
    <?php if ($perangkatAktif === []): ?>
        <p class="text-muted small">Belum ada HP terdaftar.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                <tr><th>Label</th><th>Terakhir pakai</th><th>Daftar</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($perangkatAktif as $p): ?>
                    <tr>
                        <td>
                            <?= htmlspecialchars((string) ($p['label'] ?? '')) ?>
                            <div class="small text-muted text-truncate" style="max-width:280px"><?= htmlspecialchars((string) ($p['user_agent'] ?? '')) ?></div>
                        </td>
                        <td class="small"><?= htmlspecialchars((string) ($p['terakhir_pakai_at'] ?? '—')) ?></td>
                        <td class="small"><?= htmlspecialchars((string) ($p['created_at'] ?? '')) ?></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-primary js-unduh-qr-whitelist"
                                    data-jenis="perangkat"
                                    data-id="<?= (int) ($p['id'] ?? 0) ?>"
                                    data-url="<?= htmlspecialchars(app_href('/api/presensi/qr_whitelist.php')) ?>">Download QR</button>
                            <form method="post" class="d-inline" onsubmit="return confirm('Cabut perangkat ini? Scan dari HP itu akan ditolak.');">
                                <input type="hidden" name="action" value="cabut_perangkat">
                                <input type="hidden" name="perangkat_id" value="<?= (int) ($p['id'] ?? 0) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Cabut</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<script src="<?= htmlspecialchars(app_vendor_qrcodejs_js_href()) ?>"></script>
<script src="<?= htmlspecialchars(app_asset_href('/assets/js/presensi-perangkat-qr.js')) ?>"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
