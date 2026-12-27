<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/surat_register.php';
require_once __DIR__ . '/../helpers/surat_nomor.php';

require_roles(['admin', 'pengurus', 'kiai']);

ensure_surat_nomor_schema($pdo);
ensure_surat_register_schema($pdo);
surat_register_backfill($pdo);

$canWrite = surat_register_user_can_write();
$jenisList = surat_register_jenis_list();
$statusList = surat_register_status_list();
$jenisCetakList = [
    'izin_keluar' => 'Izin keluar — SIZN.S',
    'izin_tugas' => 'Izin tugas — IZN.T',
    'izin_pulang' => 'Izin tugas (lama) — IZN.P',
    'izin_sakit' => 'Izin sakit — IZN.S',
    'sp1' => 'Surat peringatan 1 — S.SP1.',
    'sp2' => 'Surat peringatan 2 — S.SP2.',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canWrite) {
        set_flash('error', 'Akun Pengasuh hanya dapat memantau register surat.');
        header('Location: ' . app_href('/admin/surat_nomor.php'));
        exit;
    }
    $aksi = trim((string) ($_POST['aksi'] ?? ''));
    if ($aksi === 'status') {
        $id = (int) ($_POST['id'] ?? 0);
        $status = trim((string) ($_POST['status'] ?? ''));
        $hasil = surat_register_ubah_status($pdo, $id, $status);
        set_flash($hasil['ok'] ? 'success' : 'error', $hasil['ok'] ? 'Status surat diperbarui.' : (string) $hasil['error']);
    } elseif ($aksi === 'simpan') {
        $id = (int) ($_POST['id'] ?? 0);
        $hasil = surat_register_simpan_manual($pdo, $_POST, $id > 0 ? $id : null);
        set_flash($hasil['ok'] ? 'success' : 'error', $hasil['ok'] ? 'Register surat disimpan.' : (string) $hasil['error']);
        if (!$hasil['ok']) {
            $qs = $id > 0 ? ('?edit=' . $id) : '?baru=1';
            header('Location: ' . app_href('/admin/surat_nomor.php' . $qs));
            exit;
        }
    } elseif ($aksi === 'counter') {
        $jenis = trim((string) ($_POST['jenis_kode'] ?? ''));
        $tahunCounter = (int) ($_POST['tahun'] ?? date('Y'));
        $seq = (int) ($_POST['seq_terakhir'] ?? 0);
        if ($jenis !== '' && isset($jenisCetakList[$jenis]) && $tahunCounter >= 2000 && $tahunCounter <= 2100) {
            surat_nomor_set_seq($pdo, $jenis, $tahunCounter, $seq);
            set_flash('success', 'Counter cetak izin/SP diperbarui.');
        } else {
            set_flash('error', 'Data counter tidak valid.');
        }
    } else {
        set_flash('error', 'Aksi tidak dikenali.');
    }
    header('Location: ' . app_href('/admin/surat_nomor.php'));
    exit;
}

$tahun = max(2020, min(2100, (int) ($_GET['tahun'] ?? app_tahun_masehi_default($pdo))));
$filterJenis = trim((string) ($_GET['jenis'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));
$q = trim((string) ($_GET['q'] ?? ''));
$editId = (int) ($_GET['edit'] ?? 0);
$showForm = $canWrite && (isset($_GET['baru']) || $editId > 0);
$editRow = $editId > 0 ? surat_register_by_id($pdo, $editId) : null;
if ($editId > 0 && $editRow === null) {
    set_flash('error', 'Data register tidak ditemukan.');
    header('Location: ' . app_href('/admin/surat_nomor.php'));
    exit;
}

$rows = surat_register_daftar($pdo, [
    'tahun' => $tahun,
    'jenis' => $filterJenis,
    'status' => $filterStatus,
    'q' => $q,
]);
$counterRows = $canWrite ? surat_nomor_seq_semua($pdo) : [];

$pageTitle = 'Yayasan — Register nomor surat';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <p class="text-muted small mb-1">Yayasan · Persuratan</p>
        <h1 class="h3 mb-1">Register nomor surat</h1>
        <p class="text-muted mb-0 small">
            Metadata dan tautan Google Drive. Berkas tidak disimpan di SIPNa.
            Nomor lembaga: <code>001/PKP YASPINA/<?= htmlspecialchars(surat_nomor_bulan_romawi((int) date('n'))) ?>/<?= (int) date('Y') ?></code>.
            Surat izin/SP yang dicetak masuk otomatis; nomor cetak lama tersimpan sebagai referensi.
        </p>
    </div>
    <?php if ($canWrite && !$showForm): ?>
        <a class="btn btn-primary" href="<?= htmlspecialchars(app_href('/admin/surat_nomor.php?baru=1')) ?>">Tambah surat</a>
    <?php endif; ?>
</div>

<?php if ($showForm): ?>
    <?php
    $form = $editRow ?? [
        'id' => 0,
        'nomor_surat' => '',
        'jenis_surat' => 'notulen',
        'perihal' => '',
        'tujuan' => '',
        'tanggal_surat' => date('Y-m-d'),
        'status' => 'draf',
        'drive_url' => '',
        'catatan' => '',
        'nomor_sumber' => '',
    ];
    $isEdit = $editRow !== null;
    ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-light">
            <strong><?= $isEdit ? 'Ubah register surat' : 'Tambah register surat' ?></strong>
        </div>
        <div class="card-body">
            <form method="post" class="row g-3" id="form-register-surat">
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="id" value="<?= (int) ($form['id'] ?? 0) ?>">
                <div class="col-md-4">
                    <label class="form-label small">Nomor surat</label>
                    <?php if ($isEdit): ?>
                        <input type="text" class="form-control font-monospace" value="<?= htmlspecialchars((string) ($form['nomor_surat'] ?? '')) ?>" readonly>
                    <?php else: ?>
                        <input type="text" name="nomor_surat" id="nomor_surat" class="form-control font-monospace" value="" placeholder="Otomatis saat disimpan" readonly>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="nomor_manual" id="nomor_manual" value="1">
                            <label class="form-check-label small" for="nomor_manual">Nomor manual (surat lama/susulan)</label>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Jenis surat</label>
                    <select name="jenis_surat" class="form-select" required>
                        <?php foreach ($jenisList as $k => $lab): ?>
                            <option value="<?= htmlspecialchars($k) ?>" <?= ((string) ($form['jenis_surat'] ?? '') === $k) ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Tanggal surat</label>
                    <input type="date" name="tanggal_surat" class="form-control" value="<?= htmlspecialchars((string) ($form['tanggal_surat'] ?? date('Y-m-d'))) ?>" required>
                </div>
                <div class="col-md-8">
                    <label class="form-label small">Perihal</label>
                    <input type="text" name="perihal" class="form-control" maxlength="255" value="<?= htmlspecialchars((string) ($form['perihal'] ?? '')) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Tujuan / penerima</label>
                    <input type="text" name="tujuan" class="form-control" maxlength="255" value="<?= htmlspecialchars((string) ($form['tujuan'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Status</label>
                    <select name="status" class="form-select" required>
                        <?php foreach ($statusList as $k => $lab): ?>
                            <option value="<?= htmlspecialchars($k) ?>" <?= ((string) ($form['status'] ?? '') === $k) ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Alur: draf → paraf → teken → kirim → arsip</div>
                </div>
                <div class="col-md-8">
                    <label class="form-label small">Tautan berkas</label>
                    <input type="url" name="drive_url" class="form-control" maxlength="500" placeholder="https://docs.google.com/document/d/..." value="<?= htmlspecialchars((string) ($form['drive_url'] ?? '')) ?>">
                    <div class="form-text">Wajib URL <code>https://</code> yang valid. Kosongkan jika berkas belum siap. Berkas tetap di Google Drive.</div>
                </div>
                <div class="col-12">
                    <label class="form-label small">Catatan</label>
                    <textarea name="catatan" class="form-control" rows="2"><?= htmlspecialchars((string) ($form['catatan'] ?? '')) ?></textarea>
                </div>
                <?php if (!empty($form['nomor_sumber'])): ?>
                    <div class="col-12">
                        <p class="small text-muted mb-0">Nomor cetak SIPNa: <code><?= htmlspecialchars((string) $form['nomor_sumber']) ?></code></p>
                    </div>
                <?php endif; ?>
                <div class="col-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Simpan</button>
                    <a class="btn btn-outline-secondary" href="<?= htmlspecialchars(app_href('/admin/surat_nomor.php')) ?>">Batal</a>
                </div>
            </form>
        </div>
    </div>
    <?php if (!$isEdit): ?>
    <script>
    (function () {
        var chk = document.getElementById('nomor_manual');
        var inp = document.getElementById('nomor_surat');
        if (!chk || !inp) return;
        function sync() {
            inp.readOnly = !chk.checked;
            inp.placeholder = chk.checked ? '059/PKP YASPINA/XII/2026' : 'Otomatis saat disimpan';
            if (!chk.checked) inp.value = '';
        }
        chk.addEventListener('change', sync);
        sync();
    })();
    </script>
    <?php endif; ?>
<?php endif; ?>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small">Tahun</label>
                <input type="number" name="tahun" class="form-control form-control-sm" value="<?= (int) $tahun ?>" min="2020" max="2100">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Jenis</label>
                <select name="jenis" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach ($jenisList as $k => $lab): ?>
                        <option value="<?= htmlspecialchars($k) ?>" <?= $filterJenis === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach ($statusList as $k => $lab): ?>
                        <option value="<?= htmlspecialchars($k) ?>" <?= $filterStatus === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Cari nomor / perihal</label>
                <input type="search" name="q" class="form-control form-control-sm" value="<?= htmlspecialchars($q) ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-sm btn-outline-secondary w-100">Tampilkan</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>No. Surat</th>
                    <th>Tanggal</th>
                    <th>Jenis</th>
                    <th>Perihal</th>
                    <th>Status</th>
                    <th>Drive</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada surat pada filter ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <?php
                $driveUrl = trim((string) ($r['drive_url'] ?? ''));
                $st = (string) ($r['status'] ?? '');
                $jk = (string) ($r['jenis_surat'] ?? '');
                ?>
                <tr>
                    <td>
                        <div class="font-monospace small"><?= htmlspecialchars((string) ($r['nomor_surat'] ?? '')) ?></div>
                        <?php if (trim((string) ($r['nomor_sumber'] ?? '')) !== ''): ?>
                            <div class="small text-muted font-monospace"><?= htmlspecialchars((string) $r['nomor_sumber']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="small"><?= htmlspecialchars((string) ($r['tanggal_surat'] ?? '')) ?></td>
                    <td><span class="badge text-bg-light border"><?= htmlspecialchars($jenisList[$jk] ?? $jk) ?></span></td>
                    <td>
                        <div><?= htmlspecialchars((string) ($r['perihal'] ?? '')) ?></div>
                        <?php if (trim((string) ($r['tujuan'] ?? '')) !== ''): ?>
                            <div class="small text-muted"><?= htmlspecialchars((string) $r['tujuan']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge <?= htmlspecialchars(surat_register_status_badge_class($st)) ?>"><?= htmlspecialchars($statusList[$st] ?? $st) ?></span></td>
                    <td>
                        <?php if ($driveUrl !== ''): ?>
                            <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars($driveUrl) ?>" target="_blank" rel="noopener noreferrer">Buka di Drive</a>
                        <?php else: ?>
                            <span class="small text-muted">Belum ada tautan</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($canWrite): ?>
                            <div class="d-flex flex-wrap justify-content-end gap-1">
                                <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(app_href('/admin/surat_nomor.php?edit=' . (int) $r['id'])) ?>">Edit</a>
                                <form method="post" class="d-flex gap-1">
                                    <input type="hidden" name="aksi" value="status">
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <select name="status" class="form-select form-select-sm" style="width:7.5rem">
                                        <?php foreach ($statusList as $k => $lab): ?>
                                            <option value="<?= htmlspecialchars($k) ?>" <?= $st === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-outline-dark">Ubah</button>
                                </form>
                            </div>
                        <?php else: ?>
                            <span class="small text-muted">Pantau</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canWrite): ?>
<div class="card shadow-sm mt-4">
    <div class="card-header bg-light">
        <strong>Counter cetak izin/SP</strong>
        <span class="text-muted small">Nomor di kertas cetak tetap memakai pola lama, misalnya <code>0007/SIZN.S/VI/2026</code>.</span>
    </div>
    <div class="card-body">
        <form method="post" class="row g-2 align-items-end">
            <input type="hidden" name="aksi" value="counter">
            <div class="col-md-4">
                <label class="form-label small">Jenis surat cetak</label>
                <select name="jenis_kode" class="form-select" required>
                    <?php foreach ($jenisCetakList as $k => $lab): ?>
                        <option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($lab) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Tahun</label>
                <input type="number" name="tahun" class="form-control" value="<?= (int) date('Y') ?>" min="2000" max="2100" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Seq terakhir</label>
                <input type="number" name="seq_terakhir" class="form-control" value="0" min="0" required>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-outline-primary w-100">Simpan counter</button>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>Jenis</th>
                    <th>Tahun</th>
                    <th class="text-end">Seq terakhir</th>
                    <th>Contoh nomor cetak berikutnya</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$counterRows): ?>
                <tr><td colspan="4" class="text-muted text-center py-3">Belum ada counter cetak.</td></tr>
            <?php endif; ?>
            <?php foreach ($counterRows as $r): ?>
                <?php
                $jk = (string) ($r['jenis_kode'] ?? '');
                $th = (int) ($r['tahun'] ?? 0);
                $sq = (int) ($r['seq_terakhir'] ?? 0);
                $next = $sq + 1;
                $pref = surat_nomor_prefix_for_jenis($jk);
                $rom = surat_nomor_bulan_romawi((int) date('n'));
                $contoh = str_pad((string) $next, 4, '0', STR_PAD_LEFT) . '/' . $pref . '/' . $rom . '/' . $th;
                ?>
                <tr>
                    <td><?= htmlspecialchars($jenisCetakList[$jk] ?? $jk) ?></td>
                    <td><?= (int) $th ?></td>
                    <td class="text-end font-monospace"><?= (int) $sq ?></td>
                    <td class="small font-monospace text-muted"><?= htmlspecialchars($contoh) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<p class="small text-muted mt-3 mb-0">
    <a href="<?= htmlspecialchars(app_href('/admin/rekap_surat_izin.php')) ?>">Rekap surat izin</a> ·
    <a href="<?= htmlspecialchars(app_href('/admin/rekap_surat_sp.php')) ?>">Rekap surat SP</a>
</p>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
