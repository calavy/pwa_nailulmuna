<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/rekap_periode.php';
require_once __DIR__ . '/../helpers/hijri_kalender.php';
require_once __DIR__ . '/../helpers/rekap_keaktifan.php';
require_once __DIR__ . '/../helpers/penilaian_kehadiran_kredit.php';
require_once __DIR__ . '/../helpers/santri_list_sort.php';

require_roles(['admin', 'pengurus', 'petugas_absensi']);
ensure_pondok_settings_defaults($pdo);

if (!table_exists($pdo, 'presensi')) {
    set_flash('error', 'Tabel presensi belum ada.');
    header('Location: ' . app_href('/dashboard.php'));
    exit;
}

$periode = rekap_resolve_periode($pdo, $_GET);
$startDate = (string) $periode['start_date'];
$endDate = (string) $periode['end_date'];
$periodeLabel = (string) $periode['label'];
$tingkatan = trim((string) ($_GET['tingkatan'] ?? ''));
$santriId = (int) ($_GET['santri_id'] ?? 0);
$kegiatanId = (int) ($_GET['kegiatan_id'] ?? 0);
$nisCari = trim((string) ($_GET['nis'] ?? ''));
$modeRiwayat = trim((string) ($_GET['riwayat'] ?? '')) === '1' || $nisCari !== '';
$nisTarget = $nisCari !== '' ? $nisCari : penilaian_kehadiran_kredit_nis_target();

$kegiatanList = table_exists($pdo, 'kegiatan')
    ? $pdo->query('SELECT id, nama_kegiatan FROM kegiatan WHERE is_active = 1 ORDER BY nama_kegiatan ASC')->fetchAll(PDO::FETCH_ASSOC)
    : [];
$hijriMonths = hijri_nama_bulan_list();
santri_list_sort_mode($_GET['santri_sort'] ?? null);
$santriList = $pdo->query('SELECT id, nama_santri, nis, tingkatan FROM santri ORDER BY ' . santri_list_order_sql('santri'))->fetchAll();

$santriTarget = penilaian_kehadiran_kredit_cari_santri_nis($pdo, $nisTarget);
$targetDitemukan = $santriTarget !== null;
$pakaiFallback = false;
$santriLokal = penilaian_kehadiran_kredit_santri_lokal_berdata($pdo);
$bobotKredit = penilaian_kehadiran_kredit_bobot($pdo);
if (!$targetDitemukan) {
    $pakaiFallback = true;
    $fallbackPilih = penilaian_kehadiran_kredit_pilih_fallback_lokal($pdo, $bobotKredit);
    if ($santriId <= 0 && is_array($fallbackPilih)) {
        $santriTarget = $fallbackPilih['santri'];
    }
}
if ($santriId <= 0 && $santriTarget !== null && ($modeRiwayat || $nisCari !== '')) {
    $santriId = (int) $santriTarget['id'];
}

$hasilValidasi = null;
$validasiHafidz = null;
$cekEkspektasiHafidz = $targetDitemukan && $nisTarget === penilaian_kehadiran_kredit_nis_target();
if ($santriTarget !== null) {
    $hasilValidasi = penilaian_kehadiran_kredit_hitung_santri_riwayat($pdo, $santriTarget, $bobotKredit);
    if ($cekEkspektasiHafidz && is_array($hasilValidasi)) {
        $validasiHafidz = penilaian_kehadiran_kredit_validasi_hafidz($hasilValidasi['rincian']);
    }
}

if ($modeRiwayat && $santriTarget !== null) {
    $rentangRiwayat = penilaian_kehadiran_kredit_rentang_presensi($pdo, (int) $santriTarget['id']);
    if ($rentangRiwayat !== null) {
        $startDate = $rentangRiwayat[0];
        $endDate = $rentangRiwayat[1];
        $periodeLabel = 'Seluruh riwayat ' . $startDate . ' s.d. ' . $endDate;
    }
}

$kalKey = $modeRiwayat ? null : ($periode['kalender_hijriyah_key'] ?? null);
$rawRows = rekap_keaktifan_fetch_eligible_rows($pdo, $startDate, $endDate, $santriId > 0 ? [$santriId] : [], $kegiatanId, false, is_string($kalKey) ? $kalKey : null);
if ($tingkatan !== '') {
    $rawRows = array_values(array_filter($rawRows, static function (array $row) use ($tingkatan): bool {
        return strtolower((string) ($row['tingkatan'] ?? '')) === strtolower($tingkatan);
    }));
}
if ($santriId > 0) {
    $rawRows = array_values(array_filter($rawRows, static function (array $row) use ($santriId): bool {
        return (int) ($row['santri_id'] ?? 0) === $santriId;
    }));
}
$ranked = rekap_keaktifan_build_per_santri($rawRows);
$byKegiatan = rekap_keaktifan_build_per_kegiatan($rawRows);

$barisSantri = [];
$peringatanBucket = 0;
foreach ($ranked as $row) {
    $lama = (float) ($row['persen_hadir'] ?? 0);
    $row = penilaian_kehadiran_kredit_apply_to_stats($row, $bobotKredit);
    $row['persen_lama'] = $lama;
    $row['selisih'] = round(((float) $row['persen_kredit']) - $lama, 1);
    if (empty($row['bucket_cocok'])) {
        $peringatanBucket++;
    }
    $barisSantri[] = $row;
}

$barisKegiatan = [];
foreach ($byKegiatan as $namaKg => $kg) {
    $total = (int) ($kg['total'] ?? 0);
    $hadir = (int) ($kg['hadir'] ?? 0);
    $pctLama = $total > 0 ? round(($hadir / $total) * 100, 1) : 0.0;
    $kg = penilaian_kehadiran_kredit_apply_to_stats($kg, $bobotKredit);
    $kg['nama_kegiatan'] = (string) $namaKg;
    $kg['persen_lama'] = $pctLama;
    $kg['selisih'] = round(((float) $kg['persen_kredit']) - $pctLama, 1);
    if (empty($kg['bucket_cocok'])) {
        $peringatanBucket++;
    }
    $barisKegiatan[] = $kg;
}

$pageTitle = 'Uji persentase kredit';
$bodyClass = 'rekap-uji-kredit-page';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="<?= htmlspecialchars(app_href('/settings/peraturan.php')) ?>">Pengaturan Peraturan</a></p>
    <h1 class="h4 mb-1">Uji coba persentase kehadiran (sistem kredit)</h1>
    <p class="text-muted mb-0 small">Mode preview. Rekap resmi, rekap PKPPS, dan rekap per kegiatan tidak diubah.</p>
</div>

<div class="alert alert-warning small">
    Halaman ini hanya untuk validasi rumus baru. Angka di rekap yang sedang berjalan tetap memakai rumus lama.
</div>

<?php if ($nisCari !== '' || $targetDitemukan || $pakaiFallback): ?>
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h6 mb-2">Validasi target NIS <?= htmlspecialchars($nisTarget) ?></h2>
        <?php if (!$targetDitemukan): ?>
            <div class="alert alert-warning small">
                Santri NIS <?= htmlspecialchars($nisTarget) ?> tidak ada di database lokal.
                Uji memakai data santri lokal yang tersedia. Ekspektasi Pesolatan 85,7% dan Juz 'Amma 100% tidak dipaksa pada data fallback.
            </div>
            <?php if ($santriLokal !== []): ?>
                <p class="small mb-2">Santri lokal berdata:</p>
                <ul class="small">
                    <?php foreach ($santriLokal as $lok): ?>
                        <li>
                            <a href="<?= htmlspecialchars(app_href('/rekap/uji_persen_kredit.php?nis=' . rawurlencode((string) $lok['nis']) . '&riwayat=1')) ?>">
                                <?= htmlspecialchars((string) $lok['nama_santri']) ?> (<?= htmlspecialchars((string) $lok['nis']) ?>)
                            </a>
                            · <?= (int) $lok['jumlah'] ?> presensi
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php else: ?>
            <p class="small mb-2">
                Target: <strong><?= htmlspecialchars((string) $santriTarget['nama_santri']) ?></strong>
                · NIS <?= htmlspecialchars((string) $santriTarget['nis']) ?>
                · seluruh riwayat presensi.
            </p>
        <?php endif; ?>

        <?php if (is_array($hasilValidasi)): ?>
            <p class="small text-muted">
                <?= htmlspecialchars((string) ($hasilValidasi['santri']['nama_santri'] ?? '')) ?>
                · NIS <?= htmlspecialchars((string) ($hasilValidasi['santri']['nis'] ?? '')) ?>
                · <?= htmlspecialchars((string) $hasilValidasi['start']) ?> s.d. <?= htmlspecialchars((string) $hasilValidasi['end']) ?>
            </p>
            <?php if ($cekEkspektasiHafidz && is_array($validasiHafidz)): ?>
                <ul class="small mb-3">
                    <li>
                        Pesolatan:
                        <?php if ($validasiHafidz['pesolatan'] === null): ?>
                            kegiatan tidak ditemukan.
                        <?php else: ?>
                            <?= htmlspecialchars(number_format((float) $validasiHafidz['pesolatan']['persen_kredit'], 1, ',', '.')) ?>%
                            (ekspektasi sekitar 85,7%)
                            · <?= !empty($validasiHafidz['pesolatan_lulus']) ? 'lulus' : 'belum cocok' ?>
                        <?php endif; ?>
                    </li>
                    <li>
                        Juz 'Amma:
                        <?php if ($validasiHafidz['juz_amma'] === null): ?>
                            kegiatan tidak ditemukan.
                        <?php else: ?>
                            <?= htmlspecialchars(number_format((float) $validasiHafidz['juz_amma']['persen_kredit'], 1, ',', '.')) ?>%
                            (ekspektasi 100%)
                            · <?= !empty($validasiHafidz['juz_amma_lulus']) ? 'lulus' : 'belum cocok' ?>
                        <?php endif; ?>
                    </li>
                </ul>
            <?php endif; ?>
            <div class="table-responsive">
                <table class="table table-sm table-striped align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Kegiatan</th>
                        <th class="text-center">H</th>
                        <th class="text-center">T</th>
                        <th class="text-center">S</th>
                        <th class="text-center">I</th>
                        <th class="text-center">A</th>
                        <th class="text-center">N.HARI</th>
                        <th class="text-center">Kredit</th>
                        <th class="text-center">% Kredit</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($hasilValidasi['rincian'] as $kg): ?>
                        <tr>
                            <td class="fw-semibold"><?= htmlspecialchars((string) ($kg['nama_kegiatan'] ?? '')) ?></td>
                            <td class="text-center"><?= (int) ($kg['hadir'] ?? 0) ?></td>
                            <td class="text-center"><?= (int) ($kg['telat'] ?? 0) ?></td>
                            <td class="text-center"><?= (int) ($kg['sakit'] ?? 0) ?></td>
                            <td class="text-center"><?= (int) ($kg['izin'] ?? 0) ?></td>
                            <td class="text-center"><?= (int) ($kg['alpa'] ?? 0) ?></td>
                            <td class="text-center"><?= (int) ($kg['total'] ?? 0) ?></td>
                            <td class="text-center"><?= htmlspecialchars(number_format((float) ($kg['kredit'] ?? 0), 2, ',', '.')) ?></td>
                            <td class="text-center fw-semibold"><?= htmlspecialchars(number_format((float) ($kg['persen_kredit'] ?? 0), 1, ',', '.')) ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (($hasilValidasi['rincian'] ?? []) === []): ?>
                        <tr><td colspan="9" class="text-center text-muted">Tidak ada slot kegiatan terhitung untuk santri ini.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <p class="mb-1"><strong>Rumus uji:</strong> <?= htmlspecialchars(penilaian_kehadiran_kredit_rumus($pdo)) ?></p>
        <p class="small text-muted mb-3">
            Bobot saat ini:
            H <?= htmlspecialchars(penilaian_kehadiran_kredit_format_bobot($bobotKredit['hadir'])) ?>
            · T <?= htmlspecialchars(penilaian_kehadiran_kredit_format_bobot($bobotKredit['telat'])) ?>
            · S <?= htmlspecialchars(penilaian_kehadiran_kredit_format_bobot($bobotKredit['sakit'])) ?>
            · I <?= htmlspecialchars(penilaian_kehadiran_kredit_format_bobot($bobotKredit['izin'])) ?>
            · A <?= htmlspecialchars(penilaian_kehadiran_kredit_format_bobot($bobotKredit['alpa'])) ?>.
            N.HARI = jumlah slot kegiatan terhitung, sama seperti rekap keaktifan.
        </p>
        <?php
        $formAction = app_href('/rekap/uji_persen_kredit.php');
        $rekapPeriodeExtraSlot = '
            <div class="col-md-2">
                <label class="form-label small mb-0">Kegiatan</label>
                <select class="form-select form-select-sm" name="kegiatan_id">
                    <option value="0">Semua kegiatan</option>';
        foreach ($kegiatanList as $kg) {
            $rekapPeriodeExtraSlot .= '<option value="' . (int) $kg['id'] . '"' . ($kegiatanId === (int) $kg['id'] ? ' selected' : '') . '>' . htmlspecialchars((string) $kg['nama_kegiatan']) . '</option>';
        }
        $rekapPeriodeExtraSlot .= '
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-0">Tingkatan</label>
                <input class="form-control form-control-sm" type="text" name="tingkatan" value="' . htmlspecialchars($tingkatan) . '" placeholder="Opsional">
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-0">Santri</label>
                <select class="form-select form-select-sm" name="santri_id">
                    <option value="0">Semua santri</option>';
        foreach ($santriList as $santriOption) {
            $rekapPeriodeExtraSlot .= '<option value="' . (int) $santriOption['id'] . '"' . ((int) $santriOption['id'] === $santriId ? ' selected' : '') . '>'
                . htmlspecialchars((string) $santriOption['nama_santri']) . ' (' . htmlspecialchars((string) $santriOption['nis']) . ')</option>';
        }
        $rekapPeriodeExtraSlot .= '
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-0">NIS target</label>
                <input class="form-control form-control-sm" type="text" name="nis" value="' . htmlspecialchars($nisCari !== '' ? $nisCari : $nisTarget) . '" placeholder="887">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-0">Riwayat</label>
                <select class="form-select form-select-sm" name="riwayat">
                    <option value="0"' . (!$modeRiwayat ? ' selected' : '') . '>Filter bulan</option>
                    <option value="1"' . ($modeRiwayat ? ' selected' : '') . '>Seluruh riwayat</option>
                </select>
            </div>';
        $judulPeriode = $periodeLabel;
        require __DIR__ . '/../includes/partials/rekap_kalender_bulan_filter.php';
        unset($rekapPeriodeExtraSlot, $formAction);
        $periodeLabel = $judulPeriode;
        ?>
    </div>
</div>

<?php if ($peringatanBucket > 0): ?>
    <div class="alert alert-danger small">
        Ada <?= (int) $peringatanBucket ?> baris dengan H+T+S+I+A tidak sama dengan N.HARI. Cek bucket sebelum memakai persen kredit.
    </div>
<?php endif; ?>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h6 mb-3">Per santri · <?= htmlspecialchars($periodeLabel) ?></h2>
        <div class="table-responsive">
            <table class="table table-sm table-striped align-middle mb-0">
                <thead>
                <tr>
                    <th>Santri</th>
                    <th>Tingkatan</th>
                    <th class="text-center">H</th>
                    <th class="text-center">T</th>
                    <th class="text-center">S</th>
                    <th class="text-center">I</th>
                    <th class="text-center">A</th>
                    <th class="text-center">N.HARI</th>
                    <th class="text-center">Kredit</th>
                    <th class="text-center">% PRESNA</th>
                    <th class="text-center">% Kredit</th>
                    <th class="text-center">Selisih</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($barisSantri as $row): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= htmlspecialchars((string) ($row['nama_santri'] ?? '')) ?></div>
                            <div class="small text-muted"><?= htmlspecialchars((string) ($row['nis'] ?? '')) ?></div>
                        </td>
                        <td><?= htmlspecialchars((string) ($row['tingkatan'] ?? '')) ?></td>
                        <td class="text-center"><?= (int) ($row['hadir'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($row['telat'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($row['sakit'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($row['izin'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($row['alpa'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($row['total'] ?? 0) ?></td>
                        <td class="text-center"><?= htmlspecialchars(number_format((float) ($row['kredit'] ?? 0), 2, ',', '.')) ?></td>
                        <td class="text-center"><?= htmlspecialchars(number_format((float) ($row['persen_lama'] ?? 0), 1, ',', '.')) ?>%</td>
                        <td class="text-center fw-semibold"><?= htmlspecialchars(number_format((float) ($row['persen_kredit'] ?? 0), 1, ',', '.')) ?>%</td>
                        <td class="text-center"><?= htmlspecialchars(number_format((float) ($row['selisih'] ?? 0), 1, ',', '.')) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($barisSantri === []): ?>
                    <tr><td colspan="12" class="text-center text-muted">Tidak ada data pada periode ini.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h6 mb-3">Per kegiatan · pembanding rumus Hadir ÷ Total</h2>
        <div class="table-responsive">
            <table class="table table-sm table-striped align-middle mb-0">
                <thead>
                <tr>
                    <th>Kegiatan</th>
                    <th class="text-center">Santri</th>
                    <th class="text-center">H</th>
                    <th class="text-center">T</th>
                    <th class="text-center">S</th>
                    <th class="text-center">I</th>
                    <th class="text-center">A</th>
                    <th class="text-center">N.HARI</th>
                    <th class="text-center">Kredit</th>
                    <th class="text-center">% Hadir÷Total</th>
                    <th class="text-center">% Kredit</th>
                    <th class="text-center">Selisih</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($barisKegiatan as $kg): ?>
                    <tr>
                        <td class="fw-semibold"><?= htmlspecialchars((string) ($kg['nama_kegiatan'] ?? '')) ?></td>
                        <td class="text-center"><?= (int) ($kg['santri_count'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($kg['hadir'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($kg['telat'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($kg['sakit'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($kg['izin'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($kg['alpa'] ?? 0) ?></td>
                        <td class="text-center"><?= (int) ($kg['total'] ?? 0) ?></td>
                        <td class="text-center"><?= htmlspecialchars(number_format((float) ($kg['kredit'] ?? 0), 2, ',', '.')) ?></td>
                        <td class="text-center"><?= htmlspecialchars(number_format((float) ($kg['persen_lama'] ?? 0), 1, ',', '.')) ?>%</td>
                        <td class="text-center fw-semibold"><?= htmlspecialchars(number_format((float) ($kg['persen_kredit'] ?? 0), 1, ',', '.')) ?>%</td>
                        <td class="text-center"><?= htmlspecialchars(number_format((float) ($kg['selisih'] ?? 0), 1, ',', '.')) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($barisKegiatan === []): ?>
                    <tr><td colspan="12" class="text-center text-muted">Tidak ada data pada periode ini.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
