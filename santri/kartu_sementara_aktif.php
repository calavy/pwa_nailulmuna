<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/santri_kartu_sementara.php';

require_roles(['admin', 'pengurus']);
require_santri_kartu_qr();

santri_kartu_sementara_ensure_schema($pdo);

$userId = (int) ($_SESSION['user']['id'] ?? 0);
$listUrl = app_href('/santri/kartu_sementara_aktif.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    $qsKeep = [
        'status' => (string) ($_POST['keep_status'] ?? $_GET['status'] ?? 'aktif'),
        'jk' => (string) ($_POST['keep_jk'] ?? $_GET['jk'] ?? ''),
        'q' => (string) ($_POST['keep_q'] ?? $_GET['q'] ?? ''),
    ];
    $back = $listUrl . '?' . http_build_query(array_filter($qsKeep, static fn($v) => $v !== '' && $v !== null));

    if ($action === 'issue') {
        $santriId = (int) ($_POST['santri_id'] ?? 0);
        $res = santri_kartu_sementara_issue(
            $pdo,
            $santriId,
            $userId,
            trim((string) ($_POST['catatan'] ?? '')),
            trim((string) ($_POST['berlaku_hingga'] ?? '')) ?: null
        );
        set_flash($res['ok'] ? 'success' : 'error', $res['message']);
        if ($res['ok'] && !empty($res['kode_qr'])) {
            header('Location: ' . app_href('/santri/kartu_sementara.php?id=' . $santriId . '&kode=' . urlencode((string) $res['kode_qr'])));
            exit;
        }
        header('Location: ' . $back);
        exit;
    }

    if ($action === 'update') {
        $res = santri_kartu_sementara_update(
            $pdo,
            (int) ($_POST['tmp_id'] ?? 0),
            trim((string) ($_POST['catatan'] ?? '')),
            trim((string) ($_POST['berlaku_hingga'] ?? '')) ?: null
        );
        set_flash($res['ok'] ? 'success' : 'error', $res['message']);
        header('Location: ' . $back);
        exit;
    }

    if ($action === 'revoke_one') {
        $res = santri_kartu_sementara_revoke_one($pdo, (int) ($_POST['tmp_id'] ?? 0), $userId);
        set_flash($res['ok'] ? 'success' : 'error', $res['message']);
        header('Location: ' . $back);
        exit;
    }

    set_flash('error', 'Aksi tidak dikenali.');
    header('Location: ' . $back);
    exit;
}

$status = strtolower(trim((string) ($_GET['status'] ?? 'aktif')));
if (!in_array($status, ['aktif', 'nonaktif', 'semua'], true)) {
    $status = 'aktif';
}
$jk = strtoupper(trim((string) ($_GET['jk'] ?? '')));
if (!in_array($jk, ['', 'L', 'P'], true)) {
    $jk = '';
}
$q = trim((string) ($_GET['q'] ?? ''));

$summary = santri_kartu_sementara_monitor_summary($pdo);
$rows = santri_kartu_sementara_monitor_list($pdo, [
    'status' => $status,
    'jk' => $jk,
    'q' => $q,
    'limit' => 150,
]);

$santriOptions = [];
try {
    $stOpt = $pdo->query("
        SELECT id, nama_santri, nis, jenis_kelamin
        FROM santri
        WHERE COALESCE(is_aktif, 1) = 1
        ORDER BY nama_santri ASC
        LIMIT 800
    ");
    $santriOptions = $stOpt ? ($stOpt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {
    $santriOptions = [];
}

$jkLabel = static function (string $raw): string {
    $v = strtoupper(trim($raw));
    if (in_array($v, ['P', 'PEREMPUAN', 'PUTRI', 'WANITA'], true)) {
        return 'Putri';
    }
    if (in_array($v, ['L', 'LAKI-LAKI', 'LAKI', 'PUTRA'], true)) {
        return 'Putra';
    }

    return '-';
};

$pageTitle = 'Kartu Sementara Aktif';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h4 mb-1">Kartu Sementara Aktif</h1>
        <p class="text-muted small mb-0">
            Monitoring QR sementara pengganti kartu utama — hanya untuk pemegang akses <code>santri_kartu_qr</code>.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= htmlspecialchars(app_href('/santri/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Data Santri</a>
        <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#modalBuatKartuSementara">
            <i class="fa-solid fa-plus me-1"></i> Buat Kartu Sementara Baru
        </button>
    </div>
</div>

<div class="row g-2 mb-3">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body py-2">
                <div class="small text-muted">Total aktif</div>
                <div class="fs-4 fw-semibold"><?= (int) $summary['total'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-body py-2">
                <div class="small text-muted">Putra / Putri</div>
                <div class="fs-5 fw-semibold"><?= (int) $summary['putra'] ?> / <?= (int) $summary['putri'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-warning">
            <div class="card-body py-2">
                <div class="small text-muted">Mendekati habis (≤3 hari)</div>
                <div class="fs-4 fw-semibold text-warning"><?= (int) $summary['mendekati'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-danger">
            <div class="card-body py-2">
                <div class="small text-muted">Melewati masa berlaku</div>
                <div class="fs-4 fw-semibold text-danger"><?= (int) $summary['kadaluarsa'] ?></div>
            </div>
        </div>
    </div>
</div>

<form method="get" class="card shadow-sm mb-3">
    <div class="card-body py-2">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-0">Status</label>
                <select class="form-select form-select-sm" name="status">
                    <option value="aktif"<?= $status === 'aktif' ? ' selected' : '' ?>>Aktif</option>
                    <option value="nonaktif"<?= $status === 'nonaktif' ? ' selected' : '' ?>>Nonaktif / Dikembalikan</option>
                    <option value="semua"<?= $status === 'semua' ? ' selected' : '' ?>>Semua</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-0">Jenis kelamin</label>
                <select class="form-select form-select-sm" name="jk">
                    <option value="">Semua</option>
                    <option value="L"<?= $jk === 'L' ? ' selected' : '' ?>>Putra</option>
                    <option value="P"<?= $jk === 'P' ? ' selected' : '' ?>>Putri</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-0">Cari nama / NIS / kode QR</label>
                <input class="form-control form-control-sm" type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Contoh: STT-… atau nama santri">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100">Terapkan</button>
            </div>
        </div>
    </div>
</form>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Santri</th>
                    <th>Asrama / Kelas</th>
                    <th>Kode QR</th>
                    <th>Mulai &amp; masa berlaku</th>
                    <th>Alasan / catatan</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Tidak ada kartu sementara pada filter ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r):
                        $tmpId = (int) ($r['tmp_id'] ?? 0);
                        $sid = (int) ($r['santri_id'] ?? 0);
                        $kode = (string) ($r['kode_qr'] ?? '');
                        $aktif = (int) ($r['is_aktif'] ?? 0) === 1;
                        $berlaku = (string) ($r['berlaku_hingga'] ?? '');
                        $expired = $aktif && santri_kartu_sementara_is_expired($berlaku);
                        $near = $aktif && santri_kartu_sementara_is_near_expiry($berlaku);
                        $kamar = trim((string) ($r['nama_kamar'] ?? ''));
                        $ranjang = trim((string) ($r['no_ranjang'] ?? ''));
                        $asrama = $kamar !== '' ? ($kamar . ($ranjang !== '' ? ' · ' . $ranjang : '')) : '-';
                        $cetakHref = app_href('/santri/kartu_sementara.php?id=' . $sid . ($aktif && $kode !== '' ? '&kode=' . urlencode($kode) : ''));
                        $berlakuDate = $berlaku !== '' ? substr($berlaku, 0, 10) : '';
                        ?>
                        <tr class="<?= $expired ? 'table-danger' : ($near ? 'table-warning' : '') ?>">
                            <td>
                                <div class="fw-semibold"><?= htmlspecialchars((string) ($r['nama_santri'] ?? '')) ?></div>
                                <div class="small text-muted">
                                    NIS <?= htmlspecialchars((string) ($r['nis'] ?? '-')) ?>
                                    · <?= htmlspecialchars($jkLabel((string) ($r['jenis_kelamin'] ?? ''))) ?>
                                </div>
                            </td>
                            <td class="small">
                                <div><?= htmlspecialchars($asrama) ?></div>
                                <div class="text-muted"><?= htmlspecialchars((string) ($r['tingkatan'] ?? '-') ?: '-') ?></div>
                            </td>
                            <td>
                                <code class="small"><?= htmlspecialchars($kode) ?></code>
                                <div class="mt-1">
                                    <?php if ($aktif): ?>
                                        <span class="badge text-bg-success">Aktif</span>
                                        <span class="badge text-bg-light border">QR siap scan</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary">Nonaktif</span>
                                    <?php endif; ?>
                                    <?php if ($expired): ?>
                                        <span class="badge text-bg-danger">Lewat masa</span>
                                    <?php elseif ($near): ?>
                                        <span class="badge text-bg-warning text-dark">Hampir habis</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="small">
                                <div>Mulai: <?= htmlspecialchars((string) ($r['created_at'] ?? '-')) ?></div>
                                <div>
                                    Berlaku s/d:
                                    <?= $berlaku !== '' ? htmlspecialchars($berlaku) : '<span class="text-muted">Tidak dibatasi</span>' ?>
                                </div>
                                <?php if (!$aktif && trim((string) ($r['revoked_at'] ?? '')) !== ''): ?>
                                    <div class="text-muted">Ditarik: <?= htmlspecialchars((string) $r['revoked_at']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= htmlspecialchars((string) (($r['catatan'] ?? '') !== '' ? $r['catatan'] : '—')) ?></td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <a class="btn btn-outline-primary btn-sm" href="<?= htmlspecialchars($cetakHref) ?>" title="Lihat / cetak">
                                        <i class="fa-solid fa-print"></i>
                                    </a>
                                    <?php if ($aktif): ?>
                                        <button type="button"
                                            class="btn btn-outline-secondary btn-sm"
                                            title="Ubah / perpanjang"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditKartuSementara"
                                            data-tmp-id="<?= $tmpId ?>"
                                            data-catatan="<?= htmlspecialchars((string) ($r['catatan'] ?? ''), ENT_QUOTES) ?>"
                                            data-berlaku="<?= htmlspecialchars($berlakuDate, ENT_QUOTES) ?>">
                                            <i class="fa-solid fa-pen"></i>
                                        </button>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Nonaktifkan / tarik kartu sementara ini?');">
                                            <input type="hidden" name="action" value="revoke_one">
                                            <input type="hidden" name="tmp_id" value="<?= $tmpId ?>">
                                            <input type="hidden" name="keep_status" value="<?= htmlspecialchars($status) ?>">
                                            <input type="hidden" name="keep_jk" value="<?= htmlspecialchars($jk) ?>">
                                            <input type="hidden" name="keep_q" value="<?= htmlspecialchars($q) ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Nonaktifkan / tarik kartu">
                                                <i class="fa-solid fa-ban"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="modalBuatKartuSementara" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <input type="hidden" name="action" value="issue">
            <input type="hidden" name="keep_status" value="<?= htmlspecialchars($status) ?>">
            <input type="hidden" name="keep_jk" value="<?= htmlspecialchars($jk) ?>">
            <input type="hidden" name="keep_q" value="<?= htmlspecialchars($q) ?>">
            <div class="modal-header">
                <h5 class="modal-title">Buat Kartu Sementara Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label">Santri</label>
                    <select class="form-select" name="santri_id" required>
                        <option value="">— pilih santri —</option>
                        <?php foreach ($santriOptions as $opt): ?>
                            <option value="<?= (int) $opt['id'] ?>">
                                <?= htmlspecialchars((string) ($opt['nama_santri'] ?? '')) ?>
                                (<?= htmlspecialchars((string) ($opt['nis'] ?? '-')) ?> · <?= htmlspecialchars($jkLabel((string) ($opt['jenis_kelamin'] ?? ''))) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Kartu sementara aktif sebelumnya untuk santri yang sama otomatis dinonaktifkan.</div>
                </div>
                <div class="mb-2">
                    <label class="form-label">Alasan / catatan</label>
                    <input class="form-control" name="catatan" maxlength="200" placeholder="Mis. kartu utama hilang / santri baru">
                </div>
                <div class="mb-0">
                    <label class="form-label">Masa berlaku hingga (opsional)</label>
                    <input class="form-control" type="date" name="berlaku_hingga">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning">Terbitkan &amp; buka kartu</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalEditKartuSementara" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="tmp_id" id="editTmpId" value="">
            <input type="hidden" name="keep_status" value="<?= htmlspecialchars($status) ?>">
            <input type="hidden" name="keep_jk" value="<?= htmlspecialchars($jk) ?>">
            <input type="hidden" name="keep_q" value="<?= htmlspecialchars($q) ?>">
            <div class="modal-header">
                <h5 class="modal-title">Ubah / Perpanjang Masa Berlaku</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label">Alasan / catatan</label>
                    <input class="form-control" name="catatan" id="editCatatan" maxlength="200">
                </div>
                <div class="mb-0">
                    <label class="form-label">Masa berlaku hingga</label>
                    <input class="form-control" type="date" name="berlaku_hingga" id="editBerlaku">
                    <div class="form-text">Kosongkan jika tidak dibatasi tanggal.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('modalEditKartuSementara');
    if (!modal) return;
    modal.addEventListener('show.bs.modal', function (ev) {
        var btn = ev.relatedTarget;
        if (!btn) return;
        var idEl = document.getElementById('editTmpId');
        var catEl = document.getElementById('editCatatan');
        var berEl = document.getElementById('editBerlaku');
        if (idEl) idEl.value = btn.getAttribute('data-tmp-id') || '';
        if (catEl) catEl.value = btn.getAttribute('data-catatan') || '';
        if (berEl) berEl.value = btn.getAttribute('data-berlaku') || '';
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
