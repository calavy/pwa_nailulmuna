<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/sesi_presensi.php';
require_once __DIR__ . '/../helpers/presensi_scan_perangkat.php';

require_roles(['admin', 'pengurus', 'petugas_absensi']);

$role = strtolower((string) ($_SESSION['user']['role'] ?? ''));
$superAdmin = function_exists('is_super_admin') && is_super_admin();
if (!sesi_presensi_boleh_membuka($role, $superAdmin)) {
    set_flash('error', 'Halaman jendela presensi hanya untuk petugas absensi, pengurus, dan admin.');
    header('Location: ' . app_href('/dashboard.php'));
    exit;
}

$userId = (int) ($_SESSION['user']['id'] ?? 0);
$userNama = trim((string) ($_SESSION['user']['nama'] ?? ''));
$tanggal = date('Y-m-d');
$hariKe = (int) date('N');
$hariLabel = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'][$hariKe] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = trim((string) ($_POST['action'] ?? ''));
    $alasan = trim((string) ($_POST['alasan_pengganti'] ?? ''));
    if ($aksi === 'buka') {
        $hasil = sesi_presensi_buka(
            $pdo,
            (int) ($_POST['jadwal_kegiatan_id'] ?? 0),
            $tanggal,
            $userId,
            $userNama,
            $role,
            $superAdmin,
            $alasan
        );
        set_flash($hasil['ok'] ? 'success' : 'error', (string) ($hasil['pesan'] ?? ''));
    } elseif ($aksi === 'buka_semua') {
        $hasil = sesi_presensi_buka_banyak(
            $pdo,
            is_array($_POST['jadwal_kegiatan_id'] ?? null) ? $_POST['jadwal_kegiatan_id'] : [],
            $tanggal,
            $userId,
            $userNama,
            $role,
            $superAdmin,
            $alasan
        );
        set_flash($hasil['ok'] ? 'success' : 'error', (string) ($hasil['pesan'] ?? ''));
    } elseif ($aksi === 'tutup') {
        $hasil = sesi_presensi_tutup($pdo, (int) ($_POST['sesi_id'] ?? 0), $userId);
        set_flash($hasil['ok'] ? 'success' : 'error', (string) ($hasil['pesan'] ?? ''));
    } elseif ($aksi === 'tutup_semua') {
        $hasil = sesi_presensi_tutup_banyak(
            $pdo,
            is_array($_POST['sesi_id'] ?? null) ? $_POST['sesi_id'] : [],
            $userId
        );
        set_flash($hasil['ok'] ? 'success' : 'error', (string) ($hasil['pesan'] ?? ''));
    }
    header('Location: ' . app_href('/presensi/jendela.php'));
    exit;
}

$siap = sesi_presensi_siap($pdo);
if ($siap) {
    sesi_presensi_ensure_mode_buka_column($pdo);
}
$hasModeBuka = $siap && column_exists($pdo, 'sesi_presensi', 'mode_buka');
$slot = [];
if ($siap) {
    $stmt = $pdo->prepare('
        SELECT j.id, j.kegiatan_id, j.tingkatan, j.jam_mulai, j.jam_selesai, j.petugas_user_id,
               k.nama_kegiatan,
               COALESCE(u.nama, "") AS petugas_nama,
               s.id AS sesi_id, s.status AS sesi_status, s.dibuka_oleh_nama, s.dibuka_pada,
               s.pengganti, s.alasan_pengganti, s.batas_tutup, s.ditutup_pada, s.tutup_otomatis
               ' . ($hasModeBuka ? ', s.mode_buka' : ', "Normal" AS mode_buka') . '
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id AND k.is_active = 1
        LEFT JOIN users u ON u.id = j.petugas_user_id
        LEFT JOIN sesi_presensi s ON s.jadwal_kegiatan_id = j.id AND s.tanggal = :tanggal
        WHERE (j.hari_ke = 0 OR j.hari_ke = :hari)
          AND UPPER(COALESCE(k.kategori_kegiatan, "TAALIM")) <> "EXTRA"
        ORDER BY j.jam_mulai ASC, k.nama_kegiatan ASC, j.tingkatan ASC
    ');
    $stmt->execute(['tanggal' => $tanggal, 'hari' => $hariKe]);
    $slot = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$pageTitle = 'Jendela presensi';
require_once __DIR__ . '/../includes/header.php';
$saklarHidup = sesi_presensi_jendela_wajib($pdo);
$sekarang = time();
?>
<div class="container-fluid py-3" style="max-width:960px">
    <h1 class="h4 mb-1">Jendela presensi</h1>
    <p class="text-muted small mb-3">
        <?= htmlspecialchars($hariLabel) ?>, <?= htmlspecialchars($tanggal) ?>.
        Satu baris jadwal untuk satu tingkatan adalah satu sesi.
        <?php if ($saklarHidup): ?>
            Saklar jendela wajib hidup: scan ditolak bila sesi tidak terbuka atau sudah lewat batas.
        <?php else: ?>
            Saklar jendela wajib mati: scan masih mengikuti jam jadwal.
        <?php endif; ?>
        PKPPS dan kegiatan khusus tetap mengikuti jamnya sendiri.
        Petugas utama membuka lewat Multi Scan setelah jam mulai (WIB).
        Buka manual Ketertiban di sini baru aktif mulai <strong>H+<?= (int) sesi_presensi_menit_buka_manual() ?></strong> menit, wajib isi alasan.
    </p>
    <p class="mb-3">
        <a href="<?= htmlspecialchars(app_href('/presensi/scan.php')) ?>">Buka scan</a>
        ·
        <a href="<?= htmlspecialchars(app_href('/presensi/petugas.php')) ?>">Petugas &amp; Perangkat</a>
    </p>

    <?php
    $matriksPadaHalamanPerangkat = false;
    $matriksTampilkanLinkPerangkat = true;
    require __DIR__ . '/_matriks_perangkat_pembuka.inc.php';
    ?>

    <?php if (!$siap): ?>
        <div class="alert alert-warning">Tabel sesi belum ada. Jalankan migrasi 002 di ruang latihan.</div>
    <?php elseif ($slot === []): ?>
        <div class="alert alert-light border">Tidak ada jadwal kegiatan untuk hari ini.</div>
    <?php else: ?>
        <?php
        $kelompok = [];
        foreach ($slot as $baris) {
            $kunci = (int) ($baris['kegiatan_id'] ?? 0)
                . '|' . substr((string) ($baris['jam_mulai'] ?? ''), 0, 8)
                . '|' . substr((string) ($baris['jam_selesai'] ?? ''), 0, 8);
            $kelompok[$kunci][] = $baris;
        }
        ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th>Kegiatan</th>
                        <th>Tingkatan</th>
                        <th>Jam jadwal</th>
                        <th>Petugas tetap</th>
                        <th>Sesi</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($kelompok as $anggota): ?>
                    <?php
                    $pertama = $anggota[0];
                    $bukaIds = [];
                    $tutupIds = [];
                    $belumJamMulaiGrup = false;
                    $belumH10Grup = false;
                    $pesanKunciGrup = '';
                    foreach ($anggota as $calon) {
                        $sid = (int) ($calon['sesi_id'] ?? 0);
                        $st = (string) ($calon['sesi_status'] ?? '');
                        if ($sid <= 0) {
                            $cekManual = sesi_presensi_boleh_buka_manual($tanggal, (string) ($calon['jam_mulai'] ?? ''));
                            if (!empty($cekManual['ok'])) {
                                $bukaIds[] = (int) $calon['id'];
                            } else {
                                if (sesi_presensi_sebelum_jam_mulai($tanggal, (string) ($calon['jam_mulai'] ?? ''))) {
                                    $belumJamMulaiGrup = true;
                                } else {
                                    $belumH10Grup = true;
                                }
                                if ($pesanKunciGrup === '') {
                                    $pesanKunciGrup = (string) ($cekManual['pesan'] ?? '');
                                }
                            }
                        } elseif ($st === 'terbuka') {
                            $tutupIds[] = $sid;
                        }
                    }
                    ?>
                    <tr class="table-light">
                        <td colspan="6">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <strong><?= htmlspecialchars((string) $pertama['nama_kegiatan']) ?></strong>
                                <span class="text-muted small"><?= htmlspecialchars(substr((string) $pertama['jam_mulai'], 0, 5)) ?>–<?= htmlspecialchars(substr((string) $pertama['jam_selesai'], 0, 5)) ?></span>
                                <?php if ($bukaIds === [] && ($belumJamMulaiGrup || $belumH10Grup)): ?>
                                    <span class="badge text-bg-secondary ms-auto"><?= htmlspecialchars($pesanKunciGrup !== '' ? $pesanKunciGrup : sesi_presensi_pesan_belum_jam_mulai((string) ($pertama['jam_mulai'] ?? ''))) ?></span>
                                <?php elseif (count($bukaIds) > 1): ?>
                                    <form method="post" class="d-flex flex-wrap gap-1 ms-auto">
                                        <input type="hidden" name="action" value="buka_semua">
                                        <?php foreach ($bukaIds as $bid): ?>
                                            <input type="hidden" name="jadwal_kegiatan_id[]" value="<?= $bid ?>">
                                        <?php endforeach; ?>
                                        <input type="text" name="alasan_pengganti" class="form-control form-control-sm" maxlength="255" required placeholder="Alasan buka manual">
                                        <button type="submit" class="btn btn-warning btn-sm">Buka manual semua</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (count($tutupIds) > 1): ?>
                                    <form method="post" class="<?= count($bukaIds) > 1 ? '' : 'ms-auto' ?>">
                                        <input type="hidden" name="action" value="tutup_semua">
                                        <?php foreach ($tutupIds as $tid): ?>
                                            <input type="hidden" name="sesi_id[]" value="<?= $tid ?>">
                                        <?php endforeach; ?>
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Tutup semua tingkatan</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php foreach ($anggota as $baris): ?>
                    <?php
                    $sesiId = (int) ($baris['sesi_id'] ?? 0);
                    $status = (string) ($baris['sesi_status'] ?? '');
                    $batas = strtotime((string) ($baris['batas_tutup'] ?? ''));
                    $lewat = $status === 'terbuka' && $batas !== false && $sekarang > $batas;
                    $petugasId = (int) ($baris['petugas_user_id'] ?? 0);
                    $cekManualBaris = $sesiId <= 0
                        ? sesi_presensi_boleh_buka_manual($tanggal, (string) ($baris['jam_mulai'] ?? ''))
                        : ['ok' => false, 'pesan' => '', 'menit' => 0];
                    $bolehManual = $sesiId <= 0 && !empty($cekManualBaris['ok']);
                    $belumJamMulai = $sesiId <= 0 && sesi_presensi_sebelum_jam_mulai($tanggal, (string) ($baris['jam_mulai'] ?? ''));
                    $modeBuka = trim((string) ($baris['mode_buka'] ?? ''));
                    if ($sesiId <= 0) {
                        if ($belumJamMulai) {
                            $label = 'Belum jam mulai';
                        } elseif (!$bolehManual) {
                            $label = 'Menunggu H+' . sesi_presensi_menit_buka_manual();
                        } else {
                            $label = 'Siap buka manual';
                        }
                    } elseif ($lewat) {
                        $label = 'Lewat batas';
                    } elseif ($status === 'terbuka') {
                        $label = 'Terbuka';
                    } else {
                        $label = 'Ditutup';
                    }
                    ?>
                    <tr>
                        <td><?= htmlspecialchars((string) $baris['nama_kegiatan']) ?></td>
                        <td><?= htmlspecialchars((string) $baris['tingkatan']) ?></td>
                        <td class="text-nowrap"><?= htmlspecialchars(substr((string) $baris['jam_mulai'], 0, 5)) ?>–<?= htmlspecialchars(substr((string) $baris['jam_selesai'], 0, 5)) ?></td>
                        <td><?= $petugasId > 0 ? htmlspecialchars((string) $baris['petugas_nama']) : '—' ?></td>
                        <td>
                            <div><?= htmlspecialchars($label) ?></div>
                            <?php if ($sesiId <= 0 && !$bolehManual): ?>
                                <div class="small text-muted"><?= htmlspecialchars((string) ($cekManualBaris['pesan'] ?? sesi_presensi_pesan_belum_jam_mulai((string) ($baris['jam_mulai'] ?? '')))) ?></div>
                            <?php endif; ?>
                            <?php if ($sesiId > 0): ?>
                                <div class="small text-muted">
                                    <?= htmlspecialchars($modeBuka !== '' ? $modeBuka : 'Normal') ?>
                                    · <?= htmlspecialchars((string) ($baris['dibuka_oleh_nama'] ?? '')) ?>
                                    · <?= htmlspecialchars(substr((string) ($baris['dibuka_pada'] ?? ''), 11, 5)) ?> WIB
                                    <?php if (trim((string) ($baris['alasan_pengganti'] ?? '')) !== ''): ?>
                                        · alasan: <?= htmlspecialchars((string) ($baris['alasan_pengganti'] ?? '')) ?>
                                    <?php endif; ?>
                                    <?php if ($status === 'terbuka' || $lewat): ?>
                                        · batas <?= htmlspecialchars(substr((string) ($baris['batas_tutup'] ?? ''), 11, 5)) ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php if ($bolehManual): ?>
                                <form method="post" class="d-flex flex-column gap-1">
                                    <input type="hidden" name="action" value="buka">
                                    <input type="hidden" name="jadwal_kegiatan_id" value="<?= (int) $baris['id'] ?>">
                                    <input type="text" name="alasan_pengganti" class="form-control form-control-sm" maxlength="255" required placeholder="Alasan buka manual">
                                    <button type="submit" class="btn btn-warning btn-sm">Buka Manual</button>
                                </form>
                            <?php elseif ($sesiId <= 0): ?>
                                <button type="button" class="btn btn-secondary btn-sm" disabled title="<?= htmlspecialchars((string) ($cekManualBaris['pesan'] ?? '')) ?>">
                                    <?= $belumJamMulai ? 'Belum waktunya' : 'Terkunci H+' . sesi_presensi_menit_buka_manual() ?>
                                </button>
                            <?php elseif ($status === 'terbuka'): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="tutup">
                                    <input type="hidden" name="sesi_id" value="<?= $sesiId ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm">Tutup</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
