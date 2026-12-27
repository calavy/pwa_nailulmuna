<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/app_path.php';
require_once __DIR__ . '/../helpers/pengurus.php';
require_once __DIR__ . '/../helpers/akademik.php';

require_roles(['admin', 'pengurus']);
pengurus_ensure_schema($pdo);
if (function_exists('ensure_akademik_alumni_table')) {
    ensure_akademik_alumni_table($pdo);
}

require_once __DIR__ . '/../helpers/user_permissions.php';
$canMutate = (is_super_admin()
    || strtolower((string) ($_SESSION['user']['role'] ?? '')) === 'admin'
    || user_can_access_permission_key('pengurus_master'))
    && !user_is_kiai_monitor();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canMutate) {
    $action = trim((string) ($_POST['action'] ?? ''));
    if ($action === 'simpan') {
        $idEdit = (int) ($_POST['id'] ?? 0);
        $hasil = pengurus_simpan($pdo, $_POST, $idEdit);
        set_flash($hasil['ok'] ? 'success' : 'error', (string) $hasil['message']);
        header('Location: ' . app_href('/pengurus/index.php'));
        exit;
    }
    if ($action === 'status') {
        $idStatus = (int) ($_POST['id'] ?? 0);
        $statusBaru = trim((string) ($_POST['status'] ?? ''));
        $hasil = pengurus_set_status($pdo, $idStatus, $statusBaru);
        set_flash($hasil['ok'] ? 'success' : 'error', (string) $hasil['message']);
        header('Location: ' . app_href('/pengurus/index.php'));
        exit;
    }
}

$cari = trim((string) ($_GET['q'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));
$filterSumber = strtoupper(trim((string) ($_GET['sumber'] ?? '')));
$editId = (int) ($_GET['edit'] ?? 0);
$rows = pengurus_daftar($pdo, $cari, $filterStatus, $filterSumber);
$editRow = $editId > 0 ? pengurus_ambil($pdo, $editId) : null;
$sumberOpsi = pengurus_sumber_opsi();
$santriOpsi = pengurus_opsi_santri($pdo, false);
$alumniOpsi = pengurus_opsi_alumni($pdo);
$pembimbingOpsi = pengurus_opsi_pembimbing($pdo);
$waliOpsi = pengurus_opsi_wali($pdo);
$userOpsi = pengurus_opsi_user($pdo, $editId);
$totalAktif = 0;
$totalNonaktif = 0;
foreach (pengurus_daftar($pdo) as $hitung) {
    if ((string) ($hitung['status'] ?? '') === 'aktif') {
        $totalAktif++;
    } else {
        $totalNonaktif++;
    }
}

$pageTitle = 'Data Pengurus';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.pengurus-table thead th { background: #1e3a5f; color: #fff; font-weight: 600; white-space: nowrap; border-color: #1e3a5f; }
.pengurus-table tbody tr:hover { background: #f4f7fb; }
</style>

<div class="page-intro mb-3 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2">
    <div>
        <p class="page-intro-kicker mb-1">SDM · Pengurus</p>
        <h1 class="h4 mb-1">Data Pengurus</h1>
        <p class="text-muted mb-0 small">Master identitas pengurus pondok dengan Nomor Induk Pengurus. Akun login tetap dikelola di Kelola Akses User.</p>
    </div>
    <?php if ($canMutate): ?>
        <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#pengurusModal" id="btnTambahPengurus">
            <i class="fa-solid fa-plus me-1"></i>Tambah pengurus
        </button>
    <?php endif; ?>
</div>

<div class="row g-2 mb-3">
    <div class="col-6 col-md-3"><div class="sdm-stat-pill"><div class="sdm-stat-value"><?= $totalAktif + $totalNonaktif ?></div><div class="sdm-stat-label">Total</div></div></div>
    <div class="col-6 col-md-3"><div class="sdm-stat-pill"><div class="sdm-stat-value"><?= $totalAktif ?></div><div class="sdm-stat-label">Aktif</div></div></div>
    <div class="col-6 col-md-3"><div class="sdm-stat-pill"><div class="sdm-stat-value"><?= $totalNonaktif ?></div><div class="sdm-stat-label">Nonaktif</div></div></div>
    <div class="col-6 col-md-3"><div class="sdm-stat-pill"><div class="sdm-stat-value"><?= count($rows) ?></div><div class="sdm-stat-label">Tampil</div></div></div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small mb-1" for="pengurusCari">Cari</label>
                <input class="form-control form-control-sm" id="pengurusCari" type="search" name="q" value="<?= htmlspecialchars($cari) ?>" placeholder="NIP, nama, HP, NIS, jabatan">
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1" for="pengurusStatus">Status</label>
                <select class="form-select form-select-sm" id="pengurusStatus" name="status">
                    <option value="">Semua status</option>
                    <option value="aktif" <?= $filterStatus === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="nonaktif" <?= $filterStatus === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1" for="pengurusSumber">Sumber</label>
                <select class="form-select form-select-sm" id="pengurusSumber" name="sumber">
                    <option value="">Semua sumber</option>
                    <?php foreach ($sumberOpsi as $kode => $label): ?>
                        <option value="<?= htmlspecialchars($kode) ?>" <?= $filterSumber === $kode ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-sm btn-primary" type="submit">Filter</button>
                <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(app_href('/pengurus/index.php')) ?>">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 pengurus-table">
            <thead>
                <tr>
                    <th>NIP</th>
                    <th>Nama lengkap</th>
                    <th>No. HP</th>
                    <th>Jabatan</th>
                    <th>Bidang</th>
                    <th>Sumber</th>
                    <th>NIS terkait</th>
                    <th>Akun</th>
                    <th>Status</th>
                    <?php if ($canMutate): ?><th class="text-end">Aksi</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php
                $pid = (int) ($row['id'] ?? 0);
                $aktif = (string) ($row['status'] ?? '') === 'aktif';
                $sumber = (string) ($row['sumber_asal'] ?? 'LUAR');
                ?>
                <tr>
                    <td class="font-monospace small"><?= htmlspecialchars((string) ($row['nip_pengurus'] ?? '')) ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars((string) ($row['nama_lengkap'] ?? '')) ?></td>
                    <td><?= trim((string) ($row['no_hp'] ?? '')) !== '' ? htmlspecialchars((string) $row['no_hp']) : '<span class="text-muted">—</span>' ?></td>
                    <td><?= trim((string) ($row['jabatan'] ?? '')) !== '' ? htmlspecialchars((string) $row['jabatan']) : '<span class="text-muted">—</span>' ?></td>
                    <td><?= trim((string) ($row['bidang'] ?? '')) !== '' ? htmlspecialchars((string) $row['bidang']) : '<span class="text-muted">—</span>' ?></td>
                    <td><span class="badge text-bg-light text-dark border"><?= htmlspecialchars($sumberOpsi[$sumber] ?? $sumber) ?></span></td>
                    <td class="font-monospace small"><?= trim((string) ($row['nis_terkait'] ?? '')) !== '' ? htmlspecialchars((string) $row['nis_terkait']) : '<span class="text-muted">—</span>' ?></td>
                    <td><?= trim((string) ($row['user_username'] ?? '')) !== '' ? htmlspecialchars((string) $row['user_username']) : '<span class="text-muted">—</span>' ?></td>
                    <td><span class="badge <?= $aktif ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $aktif ? 'Aktif' : 'Nonaktif' ?></span></td>
                    <?php if ($canMutate): ?>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars(app_href('/pengurus/index.php?edit=' . $pid)) ?>">Edit</a>
                        <form method="post" class="d-inline">
                            <input type="hidden" name="action" value="status">
                            <input type="hidden" name="id" value="<?= $pid ?>">
                            <input type="hidden" name="status" value="<?= $aktif ? 'nonaktif' : 'aktif' ?>">
                            <button class="btn btn-sm btn-outline-secondary" type="submit"><?= $aktif ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?>
                <tr><td colspan="<?= $canMutate ? 10 : 9 ?>" class="text-center text-muted py-4">Belum ada data pengurus yang cocok.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canMutate): ?>
<div class="modal fade" id="pengurusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form method="post" id="pengurusForm" autocomplete="off">
                <input type="hidden" name="action" value="simpan">
                <input type="hidden" name="id" id="pengurusId" value="<?= $editRow ? (int) $editRow['id'] : 0 ?>">
                <div class="modal-header">
                    <h5 class="modal-title" id="pengurusModalTitle"><?= $editRow ? 'Edit pengurus' : 'Tambah pengurus' ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <?php if ($editRow): ?>
                        <p class="small mb-3">NIP: <strong class="font-monospace"><?= htmlspecialchars((string) $editRow['nip_pengurus']) ?></strong></p>
                    <?php else: ?>
                        <p class="small text-muted mb-3">NIP dibuat otomatis setelah disimpan, contoh <span class="font-monospace">PGR-<?= date('Y') ?>-001</span>.</p>
                    <?php endif; ?>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label" for="pengurusSumberAsal">Sumber asal</label>
                            <select class="form-select" name="sumber_asal" id="pengurusSumberAsal">
                                <?php foreach ($sumberOpsi as $kode => $label): ?>
                                    <option value="<?= htmlspecialchars($kode) ?>" <?= (($editRow['sumber_asal'] ?? 'LUAR') === $kode) ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pengurusStatusForm">Status</label>
                            <select class="form-select" name="status" id="pengurusStatusForm">
                                <option value="aktif" <?= (($editRow['status'] ?? 'aktif') === 'aktif') ? 'selected' : '' ?>>Aktif</option>
                                <option value="nonaktif" <?= (($editRow['status'] ?? '') === 'nonaktif') ? 'selected' : '' ?>>Nonaktif</option>
                            </select>
                        </div>
                        <div class="col-12" data-sumber-panel="SANTRI">
                            <label class="form-label" for="pengurusSantri">Pilih santri</label>
                            <select class="form-select" name="santri_id" id="pengurusSantri">
                                <option value="">— Cari / pilih santri —</option>
                                <?php foreach ($santriOpsi as $opt): ?>
                                    <option value="<?= (int) $opt['id'] ?>"
                                        data-nis="<?= htmlspecialchars($opt['nis']) ?>"
                                        data-nama="<?= htmlspecialchars($opt['nama']) ?>"
                                        data-hp="<?= htmlspecialchars($opt['no_hp']) ?>"
                                        <?= ((string) ($editRow['nis_terkait'] ?? '') === (string) $opt['nis'] && ($editRow['sumber_asal'] ?? '') === 'SANTRI') ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($opt['nama'] . ' (' . $opt['nis'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Nama, NIS, dan No. HP terisi otomatis. No. HP memakai nomor wali jika santri belum punya nomor sendiri.</div>
                        </div>
                        <div class="col-12 d-none" data-sumber-panel="PEMBIMBING">
                            <label class="form-label" for="pengurusPembimbing">Pilih pembimbing</label>
                            <select class="form-select" name="id_pembimbing" id="pengurusPembimbing">
                                <option value="">— Pilih pembimbing —</option>
                                <?php foreach ($pembimbingOpsi as $opt): ?>
                                    <option value="<?= (int) $opt['id'] ?>"
                                        data-nama="<?= htmlspecialchars($opt['nama']) ?>"
                                        data-hp="<?= htmlspecialchars($opt['no_hp']) ?>"
                                        <?= ((int) ($editRow['id_pembimbing'] ?? 0) === (int) $opt['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($opt['nama'] . ' (' . $opt['nip'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 d-none" data-sumber-panel="ALUMNI">
                            <label class="form-label" for="pengurusAlumni">Pilih alumni</label>
                            <select class="form-select" id="pengurusAlumni">
                                <option value="">— Cari / pilih alumni —</option>
                                <?php foreach ($alumniOpsi as $opt): ?>
                                    <option value="<?= htmlspecialchars($opt['nis']) ?>"
                                        data-nama="<?= htmlspecialchars($opt['nama']) ?>"
                                        data-hp="<?= htmlspecialchars($opt['no_hp']) ?>"
                                        <?= ((string) ($editRow['nis_terkait'] ?? '') === (string) $opt['nis'] && ($editRow['sumber_asal'] ?? '') === 'ALUMNI') ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($opt['nama'] . ' (' . $opt['nis'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($alumniOpsi === []): ?>
                                <div class="form-text">Belum ada data alumni. Isi NIS terkait secara manual jika perlu.</div>
                            <?php endif; ?>
                        </div>
                        <div class="col-12 d-none" data-sumber-panel="WALI_SANTRI">
                            <label class="form-label" for="pengurusWali">Pilih wali santri</label>
                            <select class="form-select" name="id_wali_santri" id="pengurusWali">
                                <option value="">— Pilih wali —</option>
                                <?php foreach ($waliOpsi as $opt): ?>
                                    <option value="<?= (int) $opt['id'] ?>"
                                        data-nama="<?= htmlspecialchars($opt['nama']) ?>"
                                        data-hp="<?= htmlspecialchars($opt['no_hp']) ?>"
                                        <?= ((int) ($editRow['id_wali_santri'] ?? 0) === (int) $opt['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($opt['nama'] . ($opt['nomor_id'] !== '' ? ' (' . $opt['nomor_id'] . ')' : '')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pengurusNama">Nama lengkap</label>
                            <input class="form-control" id="pengurusNama" type="text" name="nama_lengkap" required maxlength="120" value="<?= htmlspecialchars((string) ($editRow['nama_lengkap'] ?? '')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pengurusHp">No. HP</label>
                            <input class="form-control" id="pengurusHp" type="text" name="no_hp" maxlength="30" value="<?= htmlspecialchars((string) ($editRow['no_hp'] ?? '')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pengurusJabatan">Jabatan</label>
                            <input class="form-control" id="pengurusJabatan" type="text" name="jabatan" maxlength="80" value="<?= htmlspecialchars((string) ($editRow['jabatan'] ?? '')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pengurusBidang">Bidang</label>
                            <input class="form-control" id="pengurusBidang" type="text" name="bidang" maxlength="80" value="<?= htmlspecialchars((string) ($editRow['bidang'] ?? '')) ?>">
                        </div>
                        <div class="col-md-6" data-nis-wrap>
                            <label class="form-label" for="pengurusNis">NIS terkait</label>
                            <input class="form-control font-monospace" id="pengurusNis" type="text" name="nis_terkait" maxlength="32" value="<?= htmlspecialchars((string) ($editRow['nis_terkait'] ?? '')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pengurusUser">Tautkan akun login (opsional)</label>
                            <select class="form-select" name="user_id" id="pengurusUser">
                                <option value="">— Tidak ditautkan —</option>
                                <?php foreach ($userOpsi as $opt): ?>
                                    <option value="<?= (int) $opt['id'] ?>" <?= ((int) ($editRow['user_id'] ?? 0) === (int) $opt['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($opt['nama'] . ' (' . $opt['username'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <a class="btn btn-outline-secondary" href="<?= htmlspecialchars(app_href('/pengurus/index.php')) ?>">Batal</a>
                    <button class="btn btn-success" type="submit">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function () {
    var modalEl = document.getElementById('pengurusModal');
    var sumber = document.getElementById('pengurusSumberAsal');
    var nama = document.getElementById('pengurusNama');
    var hp = document.getElementById('pengurusHp');
    var nis = document.getElementById('pengurusNis');
    var santri = document.getElementById('pengurusSantri');
    var pembimbing = document.getElementById('pengurusPembimbing');
    var alumni = document.getElementById('pengurusAlumni');
    var wali = document.getElementById('pengurusWali');
    function panelAktif() {
        var nilai = sumber ? sumber.value : 'LUAR';
        document.querySelectorAll('[data-sumber-panel]').forEach(function (el) {
            el.classList.toggle('d-none', el.getAttribute('data-sumber-panel') !== nilai);
        });
        var nisWrap = document.querySelector('[data-nis-wrap]');
        if (nisWrap) {
            nisWrap.classList.toggle('d-none', nilai !== 'SANTRI' && nilai !== 'ALUMNI');
        }
        if (nis) {
            nis.readOnly = nilai === 'SANTRI';
        }
    }
    function isiDari(opt) {
        if (!opt) return;
        if (nama && opt.getAttribute('data-nama')) nama.value = opt.getAttribute('data-nama');
        if (hp) hp.value = opt.getAttribute('data-hp') || '';
        if (nis && opt.getAttribute('data-nis')) nis.value = opt.getAttribute('data-nis');
        if (nis && opt.value && alumni && opt === alumni.options[alumni.selectedIndex]) nis.value = opt.value;
    }
    if (sumber) sumber.addEventListener('change', panelAktif);
    if (santri) santri.addEventListener('change', function () { isiDari(santri.options[santri.selectedIndex]); });
    if (pembimbing) pembimbing.addEventListener('change', function () { isiDari(pembimbing.options[pembimbing.selectedIndex]); });
    if (alumni) alumni.addEventListener('change', function () { isiDari(alumni.options[alumni.selectedIndex]); });
    if (wali) wali.addEventListener('change', function () { isiDari(wali.options[wali.selectedIndex]); });
    panelAktif();
    <?php if ($editRow): ?>
    window.addEventListener('load', function () {
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    });
    <?php endif; ?>
})();
</script>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/footer.php';
