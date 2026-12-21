<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/keuangan_typography.php';
require_once __DIR__ . '/../helpers/keuangan_sipna.php';
require_once __DIR__ . '/../helpers/keuangan_transaksi.php';

require_login();
require_roles(['admin', 'pengurus']);

keuangan_ensure_schema_deferred($pdo);
keuangan_sipna_ensure_schema($pdo);

$formatRupiah = static fn(int $n): string => keuangan_format_rupiah($n);
$userId = (int) ($_SESSION['user']['id'] ?? 0);
$sessionRole = strtolower(trim((string) ($_SESSION['user']['role'] ?? '')));
$isAdmin = $sessionRole === 'admin'
    || in_array('admin', (array) ($_SESSION['user']['roles'] ?? []), true);

$tabAllowed = ['pemasukan', 'pengeluaran', 'pinjaman', 'pindah', 'outstanding', 'mutasi'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'toggle_saklar' && $isAdmin) {
        $hidup = isset($_POST['keuangan_sipna_tahap1']) && (string) $_POST['keuangan_sipna_tahap1'] === '1';
        keuangan_sipna_set_tahap1($pdo, $hidup);
        $benarHidup = keuangan_sipna_tahap1_hidup($pdo);
        if ($hidup && !$benarHidup) {
            set_flash('error', 'Saklar SIPNa ditolak di luar ruang latihan. Hanya aktif di pwa_latihan.');
        } else {
            set_flash('success', $benarHidup ? 'SIPNa Tahap 1 diaktifkan.' : 'SIPNa Tahap 1 dimatikan.');
        }
        header('Location: ' . app_href('/keuangan/sipna.php'));
        exit;
    }

    if (!keuangan_sipna_tahap1_hidup($pdo)) {
        set_flash('error', 'SIPNa Tahap 1 masih mati. Aktifkan saklar dulu (hanya di ruang latihan).');
        header('Location: ' . app_href('/keuangan/sipna.php'));
        exit;
    }

    $result = match ($action) {
        'pemasukan' => keuangan_sipna_simpan_pemasukan($pdo, $_POST, $userId),
        'pengeluaran' => keuangan_sipna_simpan_pengeluaran($pdo, $_POST, $userId),
        'pinjaman' => keuangan_sipna_simpan_pinjaman($pdo, $_POST, $userId),
        'pengembalian' => keuangan_sipna_simpan_pengembalian($pdo, $_POST, $userId),
        'pindah_bucket' => keuangan_sipna_simpan_pindah_bucket($pdo, $_POST, $userId),
        default => ['ok' => false, 'message' => 'Aksi tidak dikenali.', 'mutasi_id' => 0],
    };
    set_flash($result['ok'] ? 'success' : 'error', $result['message']);

    $tabAfter = match ($action) {
        'pengeluaran' => 'pengeluaran',
        'pinjaman' => 'pinjaman',
        'pengembalian' => 'outstanding',
        'pindah_bucket' => 'pindah',
        'pemasukan' => 'pemasukan',
        default => 'pemasukan',
    };
    $qs = ['tab' => $tabAfter];
    $posKeep = trim((string) ($_POST['pos_fokus'] ?? ''));
    if ($posKeep !== '') {
        $qs['pos_id'] = $posKeep;
    }
    header('Location: ' . app_href('/keuangan/sipna.php?' . http_build_query($qs)));
    exit;
}

$saklarHidup = keuangan_sipna_tahap1_hidup($pdo);
$saldoPos = $saklarHidup ? keuangan_sipna_saldo_per_pos($pdo) : [];
$posOptions = $saklarHidup ? keuangan_sipna_pos_aktif($pdo) : [];
$mutasi = $saklarHidup ? keuangan_sipna_mutasi_terbaru($pdo, 20) : [];
$outstanding = $saklarHidup ? keuangan_sipna_pinjaman_outstanding($pdo) : [];
$today = date('Y-m-d');
$dbName = '';
try {
    $dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
} catch (Throwable $e) {
    $dbName = '';
}
$appMode = function_exists('pondok_app_mode') ? pondok_app_mode() : '-';

// Terima pos_id (utama) atau pos (alias lama). Nilai = kode pos SIPNa.
$posFokusRaw = trim((string) ($_GET['pos_id'] ?? $_GET['pos'] ?? ''));
$posFokus = '';
$saldoFokus = null;
if ($posFokusRaw !== '' && $saldoPos !== []) {
    foreach ($saldoPos as $sp) {
        $kodeSp = (string) ($sp['kode'] ?? '');
        if ($kodeSp !== '' && strcasecmp($kodeSp, $posFokusRaw) === 0) {
            $posFokus = $kodeSp;
            $saldoFokus = $sp;
            break;
        }
    }
}

$mutasiPos = [];
$pinjamanPos = [];
$utangPos = 0;
if ($saklarHidup && $posFokus !== '' && is_array($saldoFokus)) {
    $mutasiPos = keuangan_sipna_mutasi_untuk_pos($pdo, $posFokus, 50);
    $pinjamanPos = keuangan_sipna_pinjaman_untuk_pos($pdo, $posFokus);
    $utangPos = keuangan_sipna_utang_pos($pdo, $posFokus);
}

$tabAktif = strtolower(trim((string) ($_GET['tab'] ?? 'pemasukan')));
if (!in_array($tabAktif, $tabAllowed, true)) {
    $tabAktif = 'pemasukan';
}

$totalKas = 0;
$totalPiutang = 0;
$totalHak = 0;
foreach ($saldoPos as $sp) {
    $totalKas += (int) ($sp['kas_tersedia'] ?? ((int) ($sp['tunai'] ?? 0) + (int) ($sp['rekening'] ?? 0)));
    $totalPiutang += (int) ($sp['dipinjamkan'] ?? 0);
    $totalHak += (int) ($sp['total_hak'] ?? ($sp['total'] ?? 0));
}

$pageTitle = 'SIPNa Keuangan';
$bodyClass = keuangan_body_class('keuangan-sipna-page');
$pageScripts = [app_asset_href('/assets/js/keuangan-form-validasi.js')];
require_once __DIR__ . '/../includes/header.php';

$modeLabel = htmlspecialchars($appMode !== '' ? $appMode : '-');
$dbLabel = htmlspecialchars($dbName !== '' ? $dbName : '-');
$namaPosFokus = is_array($saldoFokus) ? (string) ($saldoFokus['nama'] ?? $posFokus) : '';
$fokusSatuPos = is_array($saldoFokus) && $posFokus !== '';
$ruangLatihan = strcasecmp($dbName, 'pwa_latihan') === 0
    || strcasecmp((string) $appMode, 'latihan') === 0
    || str_contains(strtolower((string) $appMode), 'latihan');
$keuUiHeader = [
    'kicker' => '<a href="/keuangan/index.php">Keuangan</a> · SIPNa',
    'title' => $fokusSatuPos
        ? ('Detail Saldo Pos: ' . $namaPosFokus)
        : 'SIPNa Tahap 1',
    'subtitle' => 'DB <code>' . $dbLabel . '</code> · mode <code>' . $modeLabel . '</code>'
        . ($fokusSatuPos
            ? ' · tampilan fokus 1 pos'
            : ' · klik nama pos untuk melihat detail saldo'),
];
require __DIR__ . '/partials/ui_page_header.php';
?>

<style>
.sipna-compact .sipna-kpi { padding: .65rem .85rem; border-radius: .5rem; border: 1px solid var(--bs-border-color); background: var(--bs-body-bg); height: 100%; }
.sipna-compact .sipna-kpi__label { font-size: .75rem; color: var(--bs-secondary-color); margin-bottom: .15rem; }
.sipna-compact .sipna-kpi__value { font-size: 1.05rem; font-weight: 700; font-variant-numeric: tabular-nums; }
.sipna-compact .sipna-pos-table { font-size: .85rem; }
.sipna-compact .sipna-pos-table th, .sipna-compact .sipna-pos-table td { padding: .35rem .5rem; vertical-align: middle; white-space: nowrap; }
.sipna-compact .sipna-pos-table .col-nama { white-space: normal; min-width: 7.5rem; }
.sipna-compact .sipna-pos-link { color: #0d6efd; text-decoration: underline; text-underline-offset: 2px; font-weight: 600; }
.sipna-compact .sipna-pos-link:hover { color: #0a58ca; }
.sipna-compact .sipna-tabs .nav-link { padding: .35rem .7rem; font-size: .85rem; }
.sipna-compact .sipna-tab-pane { max-height: min(42vh, 28rem); overflow: auto; }
.sipna-compact .form-label { margin-bottom: .2rem; font-size: .8rem; }
.sipna-compact .sipna-saklar { font-size: .85rem; }
.sipna-detail { border: 1px solid #bfdbfe; background: #f8fbff; border-radius: .75rem; }
.sipna-detail__head { padding: .85rem 1rem; border-bottom: 1px solid #dbeafe; background: #eff6ff; border-radius: .75rem .75rem 0 0; }
.sipna-detail__body { padding: .85rem 1rem 1rem; }
.sipna-detail .sipna-kpi { background: #fff; }
@media (max-width: 575.98px) {
  .sipna-compact .sipna-kpi__value { font-size: .95rem; }
  .sipna-compact .sipna-tabs { flex-wrap: nowrap; overflow-x: auto; }
}
</style>

<div class="sipna-compact">

<?php if ($isAdmin): ?>
<form method="post" class="sipna-saklar d-flex flex-wrap align-items-center gap-2 mb-2">
    <input type="hidden" name="action" value="toggle_saklar">
    <input type="hidden" name="keuangan_sipna_tahap1" value="0">
    <div class="form-check form-switch mb-0">
        <input class="form-check-input" type="checkbox" role="switch" id="saklarSipna"
            name="keuangan_sipna_tahap1" value="1" <?= $saklarHidup ? 'checked' : '' ?>
            onchange="this.form.submit()">
        <label class="form-check-label" for="saklarSipna">SIPNa aktif <span class="text-muted">(latihan)</span></label>
    </div>
</form>
<?php endif; ?>

<?php if (!$saklarHidup): ?>
<div class="alert alert-warning py-2 mb-0">
    SIPNa masih <strong>mati</strong>. Nyalakan saklar di atas (admin) di <code>pwa_latihan</code> saja.
</div>
<?php else: ?>

<?php if ($fokusSatuPos):
    $backHref = app_href('/keuangan/sipna.php');
    $tunaiF = (int) ($saldoFokus['tunai'] ?? 0);
    $rekF = (int) ($saldoFokus['rekening'] ?? 0);
    $kasF = (int) ($saldoFokus['kas_tersedia'] ?? ($tunaiF + $rekF));
    $piutangF = (int) ($saldoFokus['dipinjamkan'] ?? 0);
    $hakF = (int) ($saldoFokus['total_hak'] ?? ($kasF + $piutangF));
    $jumlahPinjamanAktif = count($pinjamanPos);
    ?>
<section class="sipna-detail mb-0" id="sipna-detail-pos" aria-label="Detail saldo satu pos">
    <div class="sipna-detail__head d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="small text-muted mb-0">Detail Saldo Pos</span>
                <?php if ($ruangLatihan): ?>
                    <span class="badge text-bg-warning text-dark">Ruang Latihan</span>
                <?php else: ?>
                    <span class="badge text-bg-danger">Produksi</span>
                <?php endif; ?>
                <span class="badge text-bg-light border font-monospace"><?= htmlspecialchars($dbName !== '' ? $dbName : '-') ?></span>
            </div>
            <h2 class="h4 mb-1">Detail Saldo Pos: <?= htmlspecialchars($namaPosFokus) ?></h2>
            <div class="small text-muted font-monospace"><?= htmlspecialchars($posFokus) ?></div>
        </div>
        <a class="btn btn-sm btn-primary" href="<?= htmlspecialchars($backHref) ?>">← Kembali ke Ringkasan Semua Pos</a>
    </div>
    <div class="sipna-detail__body">
        <div class="row g-2 mb-3">
            <div class="col-6 col-md-4 col-xl">
                <div class="sipna-kpi">
                    <div class="sipna-kpi__label">Tunai</div>
                    <div class="sipna-kpi__value"><?= htmlspecialchars($formatRupiah($tunaiF)) ?></div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="sipna-kpi">
                    <div class="sipna-kpi__label">Rekening</div>
                    <div class="sipna-kpi__value"><?= htmlspecialchars($formatRupiah($rekF)) ?></div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="sipna-kpi border-success">
                    <div class="sipna-kpi__label">Kas Tersedia</div>
                    <div class="sipna-kpi__value text-success"><?= htmlspecialchars($formatRupiah($kasF)) ?></div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="sipna-kpi">
                    <div class="sipna-kpi__label">Dipinjamkan / Pinjaman Aktif</div>
                    <div class="sipna-kpi__value"><?= htmlspecialchars($formatRupiah($piutangF)) ?></div>
                    <div class="small text-muted mt-1">Utang: <?= htmlspecialchars($formatRupiah($utangPos)) ?> · <?= $jumlahPinjamanAktif ?> pinjaman aktif</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="sipna-kpi border-primary">
                    <div class="sipna-kpi__label">Total Hak Pos</div>
                    <div class="sipna-kpi__value text-primary"><?= htmlspecialchars($formatRupiah($hakF)) ?></div>
                </div>
            </div>
        </div>

        <div class="mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h3 class="h6 mb-0">Pinjaman Aktif</h3>
                <span class="badge text-bg-light border"><?= $jumlahPinjamanAktif ?> pinjaman</span>
            </div>
            <?php if ($pinjamanPos === []): ?>
                <p class="small text-muted mb-0">Tidak ada pinjaman aktif untuk pos ini.</p>
            <?php else: ?>
                <div class="table-responsive border rounded bg-white">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Tanggal</th>
                                <th>Peran</th>
                                <th>Arah</th>
                                <th>No. bukti</th>
                                <th class="text-end">Pokok</th>
                                <th class="text-end">Sisa</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pinjamanPos as $o):
                                $peran = (string) ($o['peran'] ?? '');
                                $arahLabel = htmlspecialchars((string) ($o['pos_dari_nama'] ?? '')) . ' → ' . htmlspecialchars((string) ($o['pos_ke_nama'] ?? ''));
                                ?>
                                <tr>
                                    <td class="text-nowrap"><?= htmlspecialchars((string) ($o['tanggal'] ?? '')) ?></td>
                                    <td>
                                        <?php if ($peran === 'pemberi'): ?>
                                            <span class="badge text-bg-success">Pemberi</span>
                                        <?php else: ?>
                                            <span class="badge text-bg-warning text-dark">Penerima</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $arahLabel ?></td>
                                    <td><?= htmlspecialchars((string) ($o['no_bukti'] ?? '')) ?></td>
                                    <td class="text-end font-monospace"><?= htmlspecialchars($formatRupiah((int) ($o['nominal'] ?? 0))) ?></td>
                                    <td class="text-end font-monospace fw-semibold"><?= htmlspecialchars($formatRupiah((int) ($o['sisa'] ?? 0))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h3 class="h6 mb-0">Riwayat Mutasi / Transaksi</h3>
                <span class="badge text-bg-light border"><?= count($mutasiPos) ?> baris terakhir</span>
            </div>
            <div class="table-responsive border rounded bg-white">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Tanggal</th>
                            <th>Jenis</th>
                            <th>Bucket</th>
                            <th>No. bukti</th>
                            <th class="text-end">Nominal</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($mutasiPos === []): ?>
                            <tr><td colspan="6" class="text-muted text-center py-3">Belum ada mutasi untuk pos ini.</td></tr>
                        <?php else: ?>
                            <?php foreach ($mutasiPos as $m):
                                $arah = strtoupper((string) ($m['arah'] ?? ''));
                                $nom = (int) ($m['nominal'] ?? 0);
                                $nomClass = $arah === 'MASUK' ? 'text-success' : 'text-danger';
                                $nomPrefix = $arah === 'MASUK' ? '+' : '−';
                                ?>
                                <tr>
                                    <td class="text-nowrap"><?= htmlspecialchars((string) ($m['tanggal'] ?? '')) ?></td>
                                    <td><?= htmlspecialchars((string) ($m['jenis'] ?? '')) ?></td>
                                    <td>
                                        <?= htmlspecialchars((string) ($m['bucket_label'] ?? $m['bucket'] ?? '')) ?>
                                        <span class="text-muted small">(<?= htmlspecialchars((string) ($m['arah_label'] ?? $arah)) ?>)</span>
                                    </td>
                                    <td><?= htmlspecialchars((string) ($m['no_bukti'] ?? '')) ?></td>
                                    <td class="text-end font-monospace fw-semibold <?= $nomClass ?>">
                                        <?= $nomPrefix ?><?= htmlspecialchars($formatRupiah($nom)) ?>
                                    </td>
                                    <td><?= htmlspecialchars((string) ($m['keterangan'] ?? '')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<?php else: ?>

<div class="row g-2 mb-2">
    <div class="col-12 col-md-4">
        <div class="sipna-kpi border-success">
            <div class="sipna-kpi__label">Total kas tersedia</div>
            <div class="sipna-kpi__value text-success"><?= htmlspecialchars($formatRupiah($totalKas)) ?></div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="sipna-kpi">
            <div class="sipna-kpi__label">Total piutang antar-pos</div>
            <div class="sipna-kpi__value"><?= htmlspecialchars($formatRupiah($totalPiutang)) ?></div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="sipna-kpi">
            <div class="sipna-kpi__label">Total hak semua pos</div>
            <div class="sipna-kpi__value"><?= htmlspecialchars($formatRupiah($totalHak)) ?></div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-2" id="sipna-ringkasan-pos">
    <div class="card-header py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold">Ringkasan Semua Pos</span>
        <span class="small text-muted">Klik nama pos untuk membuka detail saldo</span>
    </div>
    <div class="table-responsive mb-0">
        <table class="table table-sm table-hover sipna-pos-table mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th class="col-nama">Nama pos</th>
                    <th class="text-end">Tunai</th>
                    <th class="text-end">Rekening</th>
                    <th class="text-end text-success">Kas tersedia</th>
                    <th class="text-end">Dipinjamkan</th>
                    <th class="text-end">Total hak</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($saldoPos as $sp):
                    $kode = (string) ($sp['kode'] ?? '');
                    $kas = (int) ($sp['kas_tersedia'] ?? 0);
                    $hak = (int) ($sp['total_hak'] ?? $sp['total'] ?? 0);
                    $hrefPos = app_href('/keuangan/sipna.php?' . http_build_query([
                        'pos_id' => $kode,
                    ]));
                    ?>
                    <tr>
                        <td class="col-nama">
                            <a class="sipna-pos-link" href="<?= htmlspecialchars($hrefPos) ?>" title="Lihat detail saldo pos ini">
                                <?= htmlspecialchars((string) $sp['nama']) ?>
                            </a>
                        </td>
                        <td class="text-end font-monospace"><?= htmlspecialchars($formatRupiah((int) $sp['tunai'])) ?></td>
                        <td class="text-end font-monospace"><?= htmlspecialchars($formatRupiah((int) $sp['rekening'])) ?></td>
                        <td class="text-end font-monospace fw-bold text-success"><?= htmlspecialchars($formatRupiah($kas)) ?></td>
                        <td class="text-end font-monospace"><?= htmlspecialchars($formatRupiah((int) $sp['dipinjamkan'])) ?></td>
                        <td class="text-end font-monospace fw-bold"><?= htmlspecialchars($formatRupiah($hak)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$posSelect = static function (string $name, array $posOptions, string $selected = '') : void {
    echo '<select class="form-select form-select-sm" name="' . htmlspecialchars($name) . '" required>';
    echo '<option value="">— pilih —</option>';
    foreach ($posOptions as $p) {
        $sel = $selected !== '' && $selected === (string) $p['kode'] ? ' selected' : '';
        echo '<option value="' . htmlspecialchars((string) $p['kode']) . '"' . $sel . '>' . htmlspecialchars((string) $p['nama']) . '</option>';
    }
    echo '</select>';
};
$hiddenFokus = '';
$posFokusKode = '';
?>

<div class="card shadow-sm" id="sipna-panel-tabs">
    <div class="card-header py-2 px-2">
        <ul class="nav nav-pills sipna-tabs flex-nowrap gap-1 mb-0" role="tablist">
            <?php
            $tabs = [
                'pemasukan' => 'Pemasukan',
                'pengeluaran' => 'Pengeluaran',
                'pinjaman' => 'Pinjaman',
                'pindah' => 'Pindah bucket',
                'outstanding' => 'Pinjaman aktif' . ($outstanding !== [] ? ' (' . count($outstanding) . ')' : ''),
                'mutasi' => 'Mutasi',
            ];
            foreach ($tabs as $tid => $tlabel):
                $active = $tabAktif === $tid;
                ?>
                <li class="nav-item" role="presentation">
                    <button type="button"
                        class="nav-link text-nowrap<?= $active ? ' active' : '' ?>"
                        id="sipna-tab-<?= htmlspecialchars($tid) ?>"
                        data-sipna-tab="<?= htmlspecialchars($tid) ?>"
                        role="tab"
                        aria-selected="<?= $active ? 'true' : 'false' ?>"><?= htmlspecialchars($tlabel) ?></button>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div class="card-body p-2 sipna-tab-pane">

        <div class="sipna-pane<?= $tabAktif === 'pemasukan' ? '' : ' d-none' ?>" data-sipna-pane="pemasukan">
            <form method="post" class="row g-2" data-keuangan-validasi data-keuangan-cek-akun="0" data-keuangan-nominal="nominal" data-sipna-wajib="1">
                <input type="hidden" name="action" value="pemasukan">
                <?= $hiddenFokus ?>
                <div class="col-sm-6 col-lg-3"><label class="form-label">Pos</label><?php $posSelect('pos_kode', $posOptions, $posFokusKode); ?></div>
                <div class="col-6 col-lg-2"><label class="form-label">Bucket</label>
                    <select class="form-select form-select-sm" name="bucket"><option value="TUNAI">Tunai</option><option value="REKENING">Rekening</option></select>
                </div>
                <div class="col-6 col-lg-2"><label class="form-label">Tanggal</label>
                    <input type="date" class="form-control form-control-sm" name="tanggal" value="<?= htmlspecialchars($today) ?>" max="<?= htmlspecialchars($today) ?>" min="2020-01-01" required>
                </div>
                <div class="col-sm-6 col-lg-2"><label class="form-label">Nominal</label><input class="form-control form-control-sm" name="nominal" inputmode="numeric" required></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label">No. bukti</label><input class="form-control form-control-sm" name="no_bukti" required></div>
                <div class="col-lg-9"><label class="form-label">Keterangan</label><input class="form-control form-control-sm" name="keterangan"></div>
                <div class="col-lg-3 d-flex align-items-end"><button type="submit" class="btn btn-success btn-sm w-100">Simpan pemasukan</button></div>
            </form>
        </div>

        <div class="sipna-pane<?= $tabAktif === 'pengeluaran' ? '' : ' d-none' ?>" data-sipna-pane="pengeluaran">
            <form method="post" class="row g-2" data-keuangan-validasi data-keuangan-cek-akun="0" data-keuangan-nominal="nominal" data-sipna-wajib="1">
                <input type="hidden" name="action" value="pengeluaran">
                <?= $hiddenFokus ?>
                <div class="col-sm-6 col-lg-3"><label class="form-label">Pos</label><?php $posSelect('pos_kode', $posOptions); ?></div>
                <div class="col-6 col-lg-2"><label class="form-label">Bucket</label>
                    <select class="form-select form-select-sm" name="bucket"><option value="TUNAI">Tunai</option><option value="REKENING">Rekening</option></select>
                </div>
                <div class="col-6 col-lg-2"><label class="form-label">Tanggal</label>
                    <input type="date" class="form-control form-control-sm" name="tanggal" value="<?= htmlspecialchars($today) ?>" max="<?= htmlspecialchars($today) ?>" min="2020-01-01" required>
                </div>
                <div class="col-sm-6 col-lg-2"><label class="form-label">Nominal</label><input class="form-control form-control-sm" name="nominal" inputmode="numeric" required></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label">No. bukti</label><input class="form-control form-control-sm" name="no_bukti" required></div>
                <div class="col-lg-9"><label class="form-label">Keterangan</label><input class="form-control form-control-sm" name="keterangan"></div>
                <div class="col-lg-3 d-flex align-items-end"><button type="submit" class="btn btn-danger btn-sm w-100">Simpan pengeluaran</button></div>
            </form>
        </div>

        <div class="sipna-pane<?= $tabAktif === 'pinjaman' ? '' : ' d-none' ?>" data-sipna-pane="pinjaman">
            <form method="post" class="row g-2" data-keuangan-validasi data-keuangan-cek-akun="0" data-keuangan-nominal="nominal" data-sipna-wajib="1" data-sipna-pinjaman="1">
                <input type="hidden" name="action" value="pinjaman">
                <?= $hiddenFokus ?>
                <div class="col-sm-6 col-lg-3"><label class="form-label">Pos pemberi</label><?php $posSelect('pos_dari', $posOptions); ?></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label">Pos penerima</label><?php $posSelect('pos_ke', $posOptions); ?></div>
                <div class="col-6 col-lg-2"><label class="form-label">Bucket sumber</label>
                    <select class="form-select form-select-sm" name="bucket_dari"><option value="TUNAI">Tunai</option><option value="REKENING">Rekening</option></select>
                </div>
                <div class="col-6 col-lg-2"><label class="form-label">Bucket tujuan</label>
                    <select class="form-select form-select-sm" name="bucket_ke"><option value="TUNAI">Tunai</option><option value="REKENING">Rekening</option></select>
                </div>
                <div class="col-6 col-lg-2"><label class="form-label">Tanggal</label>
                    <input type="date" class="form-control form-control-sm" name="tanggal" value="<?= htmlspecialchars($today) ?>" max="<?= htmlspecialchars($today) ?>" min="2020-01-01" required>
                </div>
                <div class="col-6 col-lg-2"><label class="form-label">Rencana kembali</label>
                    <input type="date" class="form-control form-control-sm" name="tanggal_rencana_kembali" min="2020-01-01">
                </div>
                <div class="col-sm-6 col-lg-2"><label class="form-label">Nominal</label><input class="form-control form-control-sm" name="nominal" inputmode="numeric" required></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label">No. bukti</label><input class="form-control form-control-sm" name="no_bukti" required></div>
                <div class="col-lg-7"><label class="form-label">Keterangan</label><input class="form-control form-control-sm" name="keterangan"></div>
                <div class="col-lg-3 d-flex align-items-end"><button type="submit" class="btn btn-primary btn-sm w-100">Simpan pinjaman</button></div>
            </form>
        </div>

        <div class="sipna-pane<?= $tabAktif === 'pindah' ? '' : ' d-none' ?>" data-sipna-pane="pindah" id="sipna-pindah-bucket">
            <form method="post" class="row g-2" data-keuangan-validasi data-keuangan-cek-akun="0" data-keuangan-nominal="nominal" data-sipna-wajib="1">
                <input type="hidden" name="action" value="pindah_bucket">
                <?= $hiddenFokus ?>
                <div class="col-sm-6 col-lg-3"><label class="form-label">Pos</label><?php $posSelect('pos_kode', $posOptions); ?></div>
                <div class="col-6 col-lg-3"><label class="form-label">Dari</label>
                    <select class="form-select form-select-sm" name="bucket_dari" required>
                        <option value="TUNAI">Tunai → Rekening</option>
                        <option value="REKENING">Rekening → Tunai</option>
                    </select>
                </div>
                <div class="col-6 col-lg-2"><label class="form-label">Ke</label>
                    <select class="form-select form-select-sm" name="bucket_ke" required>
                        <option value="REKENING">Rekening</option>
                        <option value="TUNAI">Tunai</option>
                    </select>
                </div>
                <div class="col-6 col-lg-2"><label class="form-label">Tanggal</label>
                    <input type="date" class="form-control form-control-sm" name="tanggal" value="<?= htmlspecialchars($today) ?>" max="<?= htmlspecialchars($today) ?>" min="2020-01-01" required>
                </div>
                <div class="col-6 col-lg-2"><label class="form-label">Nominal</label><input class="form-control form-control-sm" name="nominal" inputmode="numeric" required></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label">No. bukti</label><input class="form-control form-control-sm" name="no_bukti" required></div>
                <div class="col-sm-6 col-lg-6"><label class="form-label">Keterangan</label><input class="form-control form-control-sm" name="keterangan" placeholder="Opsional"></div>
                <div class="col-lg-3 d-flex align-items-end"><button type="submit" class="btn btn-outline-secondary btn-sm w-100">Simpan pindah</button></div>
            </form>
        </div>

        <div class="sipna-pane<?= $tabAktif === 'outstanding' ? '' : ' d-none' ?>" data-sipna-pane="outstanding" id="sipna-pinjaman-outstanding">
            <?php if ($outstanding === []): ?>
                <p class="text-muted small mb-0">Tidak ada pinjaman outstanding.</p>
            <?php else: ?>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-muted">Pinjaman belum lunas</span>
                    <span class="badge text-bg-warning"><?= count($outstanding) ?> aktif</span>
                </div>
                <div class="list-group list-group-flush border rounded">
                    <?php foreach ($outstanding as $o): ?>
                        <div class="list-group-item px-2 py-2">
                            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                <div class="small">
                                    <div class="fw-semibold">#<?= (int) $o['mutasi_id'] ?> · <?= htmlspecialchars((string) $o['tanggal']) ?></div>
                                    <div><?= htmlspecialchars((string) $o['pos_dari_nama']) ?> → <?= htmlspecialchars((string) $o['pos_ke_nama']) ?></div>
                                    <div class="text-muted"><?= htmlspecialchars((string) $o['no_bukti']) ?>
                                        · Pokok <?= htmlspecialchars($formatRupiah((int) $o['nominal'])) ?>
                                        · Kembali <?= htmlspecialchars($formatRupiah((int) $o['sudah_kembali'])) ?></div>
                                </div>
                                <div class="text-end">
                                    <div class="small text-muted">Sisa</div>
                                    <div class="fw-semibold font-monospace"><?= htmlspecialchars($formatRupiah((int) $o['sisa'])) ?></div>
                                </div>
                            </div>
                            <form method="post" class="row g-2" data-keuangan-validasi data-keuangan-cek-akun="0" data-keuangan-nominal="nominal" data-sipna-wajib="1">
                                <input type="hidden" name="action" value="pengembalian">
                                <input type="hidden" name="pinjaman_mutasi_id" value="<?= (int) $o['mutasi_id'] ?>">
                                <input type="hidden" name="tanggal" value="<?= htmlspecialchars($today) ?>">
                                <?= $hiddenFokus ?>
                                <div class="col-12 col-md-6">
                                    <label class="form-label">Kas penerima</label>
                                    <select class="form-select form-select-sm" name="bucket_dari">
                                        <option value="<?= htmlspecialchars((string) $o['bucket_ke']) ?>" selected><?= htmlspecialchars(keuangan_sipna_label_bucket((string) $o['bucket_ke'])) ?> penerima</option>
                                        <option value="TUNAI">Tunai penerima</option>
                                        <option value="REKENING">Rekening penerima</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label">Kas pemberi</label>
                                    <select class="form-select form-select-sm" name="bucket_ke">
                                        <option value="<?= htmlspecialchars((string) $o['bucket_dari']) ?>" selected><?= htmlspecialchars(keuangan_sipna_label_bucket((string) $o['bucket_dari'])) ?> pemberi</option>
                                        <option value="TUNAI">Tunai pemberi</option>
                                        <option value="REKENING">Rekening pemberi</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label">Nominal</label>
                                    <input class="form-control form-control-sm" name="nominal" inputmode="numeric" value="<?= (int) $o['sisa'] ?>" max="<?= (int) $o['sisa'] ?>" required>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label">No. bukti</label>
                                    <input class="form-control form-control-sm" name="no_bukti" required>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-sm btn-outline-primary w-100">Kembalikan / lunasi</button>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="sipna-pane<?= $tabAktif === 'mutasi' ? '' : ' d-none' ?>" data-sipna-pane="mutasi">
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Jenis</th>
                            <th>Bukti</th>
                            <th>Keterangan</th>
                            <th>Ringkas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($mutasi === []): ?>
                            <tr><td colspan="5" class="text-muted text-center py-3">Belum ada mutasi.</td></tr>
                        <?php else: ?>
                            <?php foreach ($mutasi as $m): ?>
                                <tr>
                                    <td class="text-nowrap"><?= htmlspecialchars((string) ($m['tanggal'] ?? '')) ?></td>
                                    <td><?= htmlspecialchars((string) ($m['jenis'] ?? '')) ?></td>
                                    <td><?= htmlspecialchars((string) ($m['no_bukti'] ?? '')) ?></td>
                                    <td><?= htmlspecialchars((string) ($m['keterangan'] ?? '')) ?></td>
                                    <td class="small"><?= htmlspecialchars((string) ($m['ringkas'] ?? '')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<script>
(function () {
    var root = document.getElementById('sipna-panel-tabs');
    if (!root) return;
    var buttons = root.querySelectorAll('[data-sipna-tab]');
    var panes = root.querySelectorAll('[data-sipna-pane]');
    function activate(tab) {
        buttons.forEach(function (btn) {
            var on = btn.getAttribute('data-sipna-tab') === tab;
            btn.classList.toggle('active', on);
            btn.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        panes.forEach(function (pane) {
            pane.classList.toggle('d-none', pane.getAttribute('data-sipna-pane') !== tab);
        });
        try {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}
    }
    buttons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activate(btn.getAttribute('data-sipna-tab') || 'pemasukan');
        });
    });

    var dari = root.querySelector('[data-sipna-pane="pindah"] select[name="bucket_dari"]');
    var ke = root.querySelector('[data-sipna-pane="pindah"] select[name="bucket_ke"]');
    if (dari && ke) {
        function syncKe() { ke.value = dari.value === 'TUNAI' ? 'REKENING' : 'TUNAI'; }
        dari.addEventListener('change', syncKe);
        syncKe();
    }

})();
</script>

<?php endif; /* fokusSatuPos vs ringkasan semua pos */ ?>

<?php endif; /* saklarHidup */ ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
