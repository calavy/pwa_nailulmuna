<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/presensi_petugas_halaman.php';

require_roles(['admin', 'pengurus', 'petugas_absensi']);

$hariKe = (int) ($_POST['hari'] ?? $_GET['hari'] ?? date('N'));
if ($hariKe < 1 || $hariKe > 7) {
    $hariKe = (int) date('N');
}
$hariLabel = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

ensure_jadwal_petugas_jamaah_santri_columns($pdo);
presensi_scan_perangkat_ensure_schema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = trim((string) ($_POST['action'] ?? ''));
    if ($aksi === 'simpan_petugas_jamaah') {
        $idsRaw = (string) ($_POST['jadwal_ids'] ?? '');
        $ids = array_filter(array_map('intval', explode(',', $idsRaw)));
        $hasil = presensi_petugas_jamaah_simpan_grup(
            $pdo,
            $ids,
            (int) ($_POST['pembuka_santri_id'] ?? 0),
            (int) ($_POST['petugas1_santri_id'] ?? 0),
            (int) ($_POST['petugas2_santri_id'] ?? 0)
        );
        set_flash($hasil['ok'] ? 'success' : 'error', (string) $hasil['pesan']);
    }
    header('Location: ' . app_href('/presensi/petugas.php?hari=' . $hariKe));
    exit;
}

$perangkatAktif = presensi_scan_perangkat_daftar($pdo, 'aktif');
$jamaahBaris = presensi_petugas_jamaah_baris($pdo, $hariKe);
$taalimBaris = presensi_petugas_taalim_baris($pdo, $hariKe);
$santriOpsi = presensi_petugas_daftar_santri_opsi($pdo);

$pageTitle = 'Petugas & Perangkat';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid py-3" style="max-width:1100px">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div>
            <h1 class="h4 mb-1">Petugas &amp; Perangkat</h1>
            <p class="text-muted small mb-0">
                Sekali lihat: whitelist HP, petugas Jamaah (Imam / Petugas 1 / Petugas 2), dan pembuka Ta'lim.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(app_href('/presensi/perangkat.php')) ?>">Kelola perangkat</a>
            <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(app_href('/jadwal/index.php?tab=jamaah_munawib')) ?>">Munawib Jama'ah</a>
            <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(app_href('/presensi/jendela.php')) ?>">Jendela presensi</a>
        </div>
    </div>

    <form method="get" class="mb-3">
        <label class="form-label small mb-1" for="hari-petugas">Hari tampilan</label>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <select class="form-select form-select-sm" style="max-width:12rem" id="hari-petugas" name="hari" onchange="this.form.submit()">
                <?php foreach ($hariLabel as $hk => $hl): ?>
                    <option value="<?= $hk ?>" <?= $hk === $hariKe ? 'selected' : '' ?>><?= htmlspecialchars($hl) ?></option>
                <?php endforeach; ?>
            </select>
            <span class="small text-muted">Penugasan Jamaah diterapkan ke semua tingkatan dalam kelompok yang sama.</span>
        </div>
    </form>

    <?php /* —— A. Perangkat whitelist —— */ ?>
    <div class="border rounded p-3 mb-4 bg-white">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <h2 class="h6 mb-0">Perangkat scan whitelist</h2>
            <a class="btn btn-sm btn-primary" href="<?= htmlspecialchars(app_href('/presensi/perangkat.php')) ?>">Kelola di Perangkat scan</a>
        </div>
        <?php if ($perangkatAktif === []): ?>
            <p class="small text-muted mb-0">Belum ada HP terdaftar. Buat undangan di halaman perangkat.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th>Nama</th>
                        <th>Pos</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($perangkatAktif as $p): ?>
                        <?php $pecah = presensi_petugas_pecah_label_perangkat((string) ($p['label'] ?? '')); ?>
                        <tr>
                            <td><?= htmlspecialchars($pecah['nama']) ?></td>
                            <td class="small"><?= htmlspecialchars($pecah['pos']) ?></td>
                            <td class="small">
                                <span class="badge text-bg-success"><?= htmlspecialchars((string) ($p['status'] ?? 'aktif')) ?></span>
                                <span class="text-muted">#<?= (int) ($p['id'] ?? 0) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="form-text small mb-0 mt-1">Pos dari label undangan, contoh: <code>HP Pak Ahmad @ Masjid</code>.</p>
        <?php endif; ?>
    </div>

    <?php /* —— B. Jadwal Petugas Jamaah —— */ ?>
    <div class="border rounded p-3 mb-4 bg-white">
        <h2 class="h6 mb-2">Jadwal petugas Jamaah — <?= htmlspecialchars($hariLabel[$hariKe] ?? '') ?></h2>
        <p class="small text-muted mb-3">
            Scan pertama setelah jam mulai oleh Imam, Petugas 1, Petugas 2, atau Munawib harian membuka sesi.
            Ta'lim tidak memakai Petugas 1/2.
        </p>
        <?php if ($jamaahBaris === []): ?>
            <p class="small text-muted mb-0">Tidak ada jadwal Jamaah untuk hari ini.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th>Waktu / Sholat</th>
                        <th>Kelompok</th>
                        <th>Imam</th>
                        <th>Petugas 1</th>
                        <th>Petugas 2</th>
                        <th>Munawib harian</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($jamaahBaris as $baris): ?>
                        <?php
                        $modalId = 'modal-petugas-' . preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $baris['kunci']);
                        $jamTampil = substr((string) $baris['jam_mulai'], 0, 5) . '–' . substr((string) $baris['jam_selesai'], 0, 5);
                        ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars((string) $baris['nama_kegiatan']) ?></strong>
                                <div class="small text-muted"><?= htmlspecialchars($jamTampil) ?></div>
                            </td>
                            <td><?= htmlspecialchars((string) $baris['kelompok_label']) ?></td>
                            <td class="small"><?= htmlspecialchars((string) ($baris['imam_nama'] !== '' ? $baris['imam_nama'] : '—')) ?></td>
                            <td class="small"><?= htmlspecialchars((string) ($baris['petugas1_nama'] !== '' ? $baris['petugas1_nama'] : '—')) ?></td>
                            <td class="small"><?= htmlspecialchars((string) ($baris['petugas2_nama'] !== '' ? $baris['petugas2_nama'] : '—')) ?></td>
                            <td class="small">
                                <?php if ((string) ($baris['munawib_nama'] ?? '') !== ''): ?>
                                    <?= htmlspecialchars((string) $baris['munawib_nama']) ?>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                    <a class="small ms-1" href="<?= htmlspecialchars(app_href('/jadwal/index.php?tab=jamaah_munawib')) ?>">atur</a>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#<?= htmlspecialchars($modalId) ?>">Edit</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php foreach ($jamaahBaris as $baris): ?>
                <?php
                $modalId = 'modal-petugas-' . preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $baris['kunci']);
                $jamTampil = substr((string) $baris['jam_mulai'], 0, 5) . '–' . substr((string) $baris['jam_selesai'], 0, 5);
                $fields = [
                    'pembuka_santri_id' => ['label' => 'Imam', 'val' => (int) $baris['pembuka_santri_id']],
                    'petugas1_santri_id' => ['label' => 'Petugas 1', 'val' => (int) $baris['petugas1_santri_id']],
                    'petugas2_santri_id' => ['label' => 'Petugas 2', 'val' => (int) $baris['petugas2_santri_id']],
                ];
                ?>
                <div class="modal fade" id="<?= htmlspecialchars($modalId) ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <form method="post" class="modal-content">
                            <input type="hidden" name="action" value="simpan_petugas_jamaah">
                            <input type="hidden" name="hari" value="<?= (int) $hariKe ?>">
                            <input type="hidden" name="jadwal_ids" value="<?= htmlspecialchars(implode(',', $baris['jadwal_ids'])) ?>">
                            <div class="modal-header">
                                <h3 class="modal-title h6 mb-0">
                                    <?= htmlspecialchars((string) $baris['nama_kegiatan']) ?>
                                    · <?= htmlspecialchars((string) $baris['kelompok_label']) ?>
                                    · <?= htmlspecialchars($jamTampil) ?>
                                </h3>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                            </div>
                            <div class="modal-body">
                                <p class="small text-muted">Diterapkan ke <?= count($baris['jadwal_ids']) ?> slot tingkatan dalam kelompok ini.</p>
                                <?php foreach ($fields as $fname => $fmeta): ?>
                                    <div class="mb-2">
                                        <label class="form-label small mb-0" for="<?= htmlspecialchars($modalId . '-' . $fname) ?>"><?= htmlspecialchars($fmeta['label']) ?> (santri)</label>
                                        <select class="form-select form-select-sm" id="<?= htmlspecialchars($modalId . '-' . $fname) ?>" name="<?= htmlspecialchars($fname) ?>">
                                            <option value="0">— Belum ditentukan —</option>
                                            <?php foreach ($santriOpsi as $s): ?>
                                                <?php
                                                $sk = $s['kelompok'] ?? null;
                                                if ($sk !== null && $sk !== (string) $baris['kelompok']) {
                                                    continue;
                                                }
                                                $labelS = $s['nama'] . ($s['nis'] !== '' ? ' · ' . $s['nis'] : '');
                                                ?>
                                                <option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === (int) $fmeta['val'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($labelS) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endforeach; ?>
                                <p class="form-text small mb-0">Munawib harian diatur di halaman Munawib Jama'ah (bukan di sini).</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php /* —— C. Ringkas Ta'lim —— */ ?>
    <div class="border rounded p-3 mb-4 bg-white">
        <h2 class="h6 mb-2">Jadwal pembuka Ta'lim — <?= htmlspecialchars($hariLabel[$hariKe] ?? '') ?></h2>
        <p class="small text-muted mb-3">Cukup Pembimbing dan Munawib. Tanpa Petugas 1 / Petugas 2.</p>
        <?php if ($taalimBaris === []): ?>
            <p class="small text-muted mb-0">Tidak ada jadwal Ta'lim untuk hari ini.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th>Waktu / Kegiatan</th>
                        <th>Tingkatan</th>
                        <th>Pembimbing</th>
                        <th>Munawib</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($taalimBaris as $t): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars((string) $t['nama_kegiatan']) ?></strong>
                                <div class="small text-muted"><?= htmlspecialchars(substr((string) $t['jam_mulai'], 0, 5) . '–' . substr((string) $t['jam_selesai'], 0, 5)) ?></div>
                            </td>
                            <td class="small"><?= htmlspecialchars((string) $t['tingkatan']) ?></td>
                            <td class="small"><?= htmlspecialchars((string) ($t['pembimbing_nama'] !== '' ? $t['pembimbing_nama'] : '—')) ?></td>
                            <td class="small"><?= htmlspecialchars((string) ($t['munawib_nama'] !== '' ? $t['munawib_nama'] : '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="form-text small mb-0 mt-1">
                Ubah pembimbing di <a href="<?= htmlspecialchars(app_href('/jadwal/index.php')) ?>">Jadwal</a>;
                data munawib di <a href="<?= htmlspecialchars(app_href('/pembimbing/munawib.php')) ?>">Data Munawib</a>.
            </p>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
