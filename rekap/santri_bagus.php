<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/rekap_periode.php';
require_once __DIR__ . '/../helpers/hijri_kalender.php';
require_once __DIR__ . '/../helpers/presensi_jadwal.php';
require_once __DIR__ . '/../helpers/rekap_keaktifan.php';
require_once __DIR__ . '/../helpers/penilaian_kehadiran_kredit.php';
require_once __DIR__ . '/../helpers/pondok_cetak.php';

$rekapKeaktifanPagePath = (string) ($rekapKeaktifanBasePath ?? '/rekap/santri_bagus.php');
$rekapKeaktifanModulKicker = (string) ($rekapKeaktifanModulLabel ?? 'Modul Kajian · Poin & Keaktifan');

require_roles(['admin', 'pengurus', 'petugas_absensi']);

if (!table_exists($pdo, 'presensi')) {
    set_flash('error', 'Tabel presensi belum ada.');
    header('Location: ' . app_href('/dashboard.php'));
    exit;
}

$periode = rekap_resolve_periode($pdo, $_GET);
$mode = $periode['mode'];
$month = $periode['month'];
$year = $periode['year'];
$startDate = $periode['start_date'];
$endDate = $periode['end_date'];
$periodeLabel = $periode['label'];
$tanggalBatasData = penilaian_kehadiran_kredit_tanggal_batas_data($pdo, (string) $endDate);
$tanggalBatasDataLabel = $tanggalBatasData !== ''
    ? date('d-m-Y', strtotime($tanggalBatasData) ?: time())
    : '—';
$tingkatan = trim((string) ($_GET['tingkatan'] ?? ''));
$santriId = (int) ($_GET['santri_id'] ?? 0);
$kegiatanId = (int) ($_GET['kegiatan_id'] ?? 0);
$tampilan = trim((string) ($_GET['tampilan'] ?? 'semua'));
if (!in_array($tampilan, ['semua', 'santri', 'kegiatan', 'tingkatan'], true)) {
    $tampilan = 'semua';
}
if ($santriId > 0) {
    $tampilan = 'santri';
}
$paper = strtoupper((string) ($_GET['paper'] ?? 'A4'));
if (!in_array($paper, ['A4', 'F4'], true)) {
    $paper = 'A4';
}

$kegiatanList = table_exists($pdo, 'kegiatan')
    ? $pdo->query('SELECT id, nama_kegiatan FROM kegiatan WHERE is_active = 1 ORDER BY nama_kegiatan ASC')->fetchAll(PDO::FETCH_ASSOC)
    : [];
$hijriMonths = hijri_nama_bulan_list();
require_once __DIR__ . '/../helpers/santri_list_sort.php';
santri_list_sort_mode($_GET['santri_sort'] ?? null);
$santriList = $pdo->query('SELECT id, nama_santri, nis, tingkatan FROM santri ORDER BY ' . santri_list_order_sql('santri'))->fetchAll();
$selectedSantri = null;
foreach ($santriList as $santriOption) {
    if ((int) $santriOption['id'] === $santriId) {
        $selectedSantri = $santriOption;
        break;
    }
}

$kalKey = $periode['kalender_hijriyah_key'] ?? null;
rekap_keaktifan_prepare_periode_presensi($pdo, $startDate, $endDate);
$rawRows = rekap_keaktifan_fetch_eligible_rows($pdo, $startDate, $endDate, [], $kegiatanId, false, $kalKey);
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

$goodMax = (int) app_setting($pdo, 'kategori_baik_max', '1');
$mediumMax = (int) app_setting($pdo, 'kategori_sedang_max', '3');
$ranked = rekap_keaktifan_build_per_santri($rawRows, $goodMax, $mediumMax);
$bobotKredit = penilaian_kehadiran_kredit_bobot($pdo);
foreach ($ranked as $idx => $row) {
    $row = penilaian_kehadiran_kredit_apply_to_stats($row, $bobotKredit);
    $nHari = (int) ($row['total'] ?? 0);
    $row['kategori'] = $nHari > 0
        ? penilaian_kehadiran_predikat((float) ($row['persen_kredit'] ?? 0))
        : '';
    $ranked[$idx] = $row;
}
usort($ranked, static function (array $a, array $b): int {
    $cmp = ((float) ($b['persen_kredit'] ?? 0)) <=> ((float) ($a['persen_kredit'] ?? 0));
    if ($cmp !== 0) {
        return $cmp;
    }
    $cmpAlpa = ((int) ($a['alpa'] ?? 0)) <=> ((int) ($b['alpa'] ?? 0));
    if ($cmpAlpa !== 0) {
        return $cmpAlpa;
    }

    return strcmp((string) ($a['nama_santri'] ?? ''), (string) ($b['nama_santri'] ?? ''));
});
$byKegiatan = rekap_keaktifan_build_per_kegiatan($rawRows);
$byTingkatan = rekap_keaktifan_build_per_tingkatan($ranked);
$kreditBySantriId = [];
foreach ($ranked as $row) {
    $kreditBySantriId[(int) ($row['santri_id'] ?? 0)] = $row;
}
foreach ($byTingkatan as $tg => $data) {
    $data = penilaian_kehadiran_kredit_apply_to_stats($data, $bobotKredit);
    foreach (($data['santri_by_kategori'] ?? []) as $kat => $santriKat) {
        if (!is_array($santriKat)) {
            continue;
        }
        foreach ($santriKat as $sIdx => $sRow) {
            $sid = (int) ($sRow['santri_id'] ?? 0);
            if (!isset($kreditBySantriId[$sid])) {
                continue;
            }
            $santriKat[$sIdx]['persen_kredit'] = $kreditBySantriId[$sid]['persen_kredit'];
            $santriKat[$sIdx]['kategori'] = $kreditBySantriId[$sid]['kategori'];
        }
        $data['santri_by_kategori'][$kat] = $santriKat;
    }
    $byTingkatan[$tg] = $data;
}

$byTingkatanChart = $byTingkatan;
$tingkatanKategoriPersen = rekap_keaktifan_kategori_persen_per_tingkatan($byTingkatanChart);
$tingkatanKategoriChart = rekap_keaktifan_chart_tingkatan_kategori($tingkatanKategoriPersen);
$showTingkatanKategoriChart = $santriId <= 0 && $tingkatanKategoriPersen !== [];

$kegiatanTanpaScan = [];
$santriTanpaScan = [];
if ($tampilan === 'semua') {
    $kegiatanTanpaScan = rekap_keaktifan_kegiatan_tanpa_scan_bulan(
        $pdo,
        $startDate,
        $endDate,
        $tingkatan !== '' ? $tingkatan : null,
        $kegiatanId
    );
    $santriTanpaScan = rekap_keaktifan_santri_tanpa_scan_bulan(
        $pdo,
        $startDate,
        $endDate,
        $tingkatan !== '' ? $tingkatan : null
    );
}
$showKegiatanTanpaScan = $santriId <= 0;
$showSantriTanpaScan = $santriId <= 0;

$totalSantriRekap = count($ranked);
$totalHadir = array_sum(array_column($ranked, 'hadir'));
$totalIzin = array_sum(array_column($ranked, 'izin'));
$totalSakit = array_sum(array_column($ranked, 'sakit'));
$totalAlpa = array_sum(array_column($ranked, 'alpa'));
$totalTelat = array_sum(array_column($ranked, 'telat'));
$totalPresensi = array_sum(array_column($ranked, 'total'));
$rataHadir = $totalSantriRekap > 0
    ? round(array_sum(array_column($ranked, 'persen_kredit')) / $totalSantriRekap, 1)
    : 0;

$cakupanLabel = 'Semua Santri';
if ($selectedSantri) {
    $cakupanLabel = 'Per Santri — ' . (string) $selectedSantri['nama_santri'] . ' (' . (string) $selectedSantri['nis'] . ')';
} elseif ($tingkatan !== '') {
    $cakupanLabel = 'Per Tingkatan — ' . $tingkatan;
} elseif ($kegiatanId > 0) {
    foreach ($kegiatanList as $kg) {
        if ((int) $kg['id'] === $kegiatanId) {
            $cakupanLabel = 'Per Kegiatan — ' . (string) $kg['nama_kegiatan'];
            break;
        }
    }
}

$kopRekap = pondok_kop_data($pdo);
$namaPonpes = (string) $kopRekap['nama_ponpes'];
$jenisPendidikan = (string) $kopRekap['jenis_pendidikan'];
$alamatPonpes = (string) ($kopRekap['alamat_ponpes'] !== '' ? $kopRekap['alamat_ponpes'] : '-');
$logo = (string) ($kopRekap['logo_href'] ?? '');
$telpPonpes = (string) $kopRekap['telp_ponpes'];
$websitePonpes = (string) $kopRekap['website_ponpes'];
$namaPengasuh = (string) $kopRekap['nama_pengasuh'];
$namaKetuaYayasan = (string) $kopRekap['nama_ketua_yayasan'];
$pageTitle = 'Rekap Keaktifan Santri';

$buildQuery = static function (array $overrides = []) use ($mode, $month, $year, $tingkatan, $santriId, $kegiatanId, $tampilan, $paper, $rekapKeaktifanPagePath): string {
    $q = [
        'mode' => $mode,
        'month' => $month,
        'year' => $year,
        'tingkatan' => $tingkatan,
        'santri_id' => $santriId,
        'kegiatan_id' => $kegiatanId,
        'tampilan' => $tampilan,
        'paper' => $paper,
    ];
    foreach ($overrides as $k => $v) {
        $q[$k] = $v;
    }

    return app_href($rekapKeaktifanPagePath . '?' . http_build_query($q));
};

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3 print-controls">
    <p class="page-intro-kicker mb-1"><?= htmlspecialchars($rekapKeaktifanModulKicker) ?></p>
    <h1 class="h4 mb-1">Rekap Keaktifan Santri</h1>
    <p class="text-muted mb-0 small">
        Hanya presensi yang <strong>terikat jadwal</strong> (tingkatan santri masuk jadwal kegiatan).
        Santri di luar jadwal tidak dihitung ALPA walau tidak scan.
    </p>
</div>

<div class="card shadow-sm mb-4 print-controls">
    <div class="card-body">
        <form method="get" class="mb-0">
            <?php
            $wrapCard = false;
            $formAction = app_href($rekapKeaktifanPagePath);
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
            <div class="col-md-2">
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
                <label class="form-label small mb-0">Tampilan</label>
                <select class="form-select form-select-sm" name="tampilan">
                    <option value="semua"' . ($tampilan === 'semua' ? ' selected' : '') . '>Semua (tabel)</option>
                    <option value="santri"' . ($tampilan === 'santri' ? ' selected' : '') . '>Per santri</option>
                    <option value="kegiatan"' . ($tampilan === 'kegiatan' ? ' selected' : '') . '>Per kegiatan</option>
                    <option value="tingkatan"' . ($tampilan === 'tingkatan' ? ' selected' : '') . '>Per tingkatan</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-0">Kertas</label>
                <select class="form-select form-select-sm" name="paper">
                    <option value="A4"' . ($paper === 'A4' ? ' selected' : '') . '>A4</option>
                    <option value="F4"' . ($paper === 'F4' ? ' selected' : '') . '>F4</option>
                </select>
            </div>
            <div class="col-md-auto d-flex flex-wrap gap-1 align-items-end">
                <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">Cetak</button>
            </div>';
            require __DIR__ . '/../includes/partials/rekap_kalender_bulan_filter.php';
            unset($rekapPeriodeExtraSlot, $formAction);
            ?>
            <div class="mt-2 d-flex flex-wrap gap-2">
                <a href="<?= htmlspecialchars(app_href('/rekap/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Rekap presensi</a>
                <?php if ($rekapKeaktifanPagePath !== '/yayasan/operasional.php'): ?>
                <a href="<?= htmlspecialchars(app_href('/yayasan/operasional.php#yp-keaktifan-bulan')) ?>" class="btn btn-outline-secondary btn-sm">Dashboard Yayasan</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="print-kop print-header">
    <div class="print-kop-row">
        <?php if ($logo): ?>
            <img src="<?= htmlspecialchars($logo) ?>" alt="logo" class="print-kop-logo">
        <?php endif; ?>
        <div class="print-kop-brand">
            <p class="print-kop-small"><?= htmlspecialchars($jenisPendidikan !== '' ? $jenisPendidikan : 'Lembaga Pondok Pesantren') ?></p>
            <h1 class="print-kop-title"><?= htmlspecialchars($namaPonpes) ?></h1>
            <p class="print-kop-addr"><?= htmlspecialchars($alamatPonpes) ?></p>
            <?php if ($telpPonpes !== '' || $websitePonpes !== ''): ?>
                <p class="print-kop-contact">
                    <?php if ($telpPonpes !== ''): ?>Telp: <?= htmlspecialchars($telpPonpes) ?><?php endif; ?>
                    <?php if ($telpPonpes !== '' && $websitePonpes !== ''): ?> | <?php endif; ?>
                    <?php if ($websitePonpes !== ''): ?>Website: <?= htmlspecialchars($websitePonpes) ?><?php endif; ?>
                </p>
            <?php endif; ?>
        </div>
    </div>
    <p class="print-kop-meta">Dicetak pada <?= htmlspecialchars(date('d-m-Y H:i')) ?> WIB</p>
</div>

<div class="rekap-print-title">
    <h2>REKAP KEAKTIFAN SANTRI</h2>
    <p>Periode <?= htmlspecialchars($periodeLabel) ?></p>
    <p>Tanggal batas data <?= htmlspecialchars($tanggalBatasDataLabel) ?></p>
</div>

<div class="rekap-print-info">
    <table>
        <tr>
            <td>Jenis Rekap</td>
            <td>: <?= htmlspecialchars($cakupanLabel) ?></td>
        </tr>
        <tr>
            <td>Periode</td>
            <td>: <?= htmlspecialchars(date('d-m-Y', strtotime($startDate))) ?> s.d <?= htmlspecialchars(date('d-m-Y', strtotime($endDate))) ?></td>
        </tr>
        <tr>
            <td>Tanggal batas data</td>
            <td>: <?= htmlspecialchars($tanggalBatasDataLabel) ?></td>
        </tr>
        <tr>
            <td>Jumlah Santri</td>
            <td>: <?= (int) $totalSantriRekap ?> santri</td>
        </tr>
        <tr>
            <td>Rata-rata Kehadiran</td>
            <td>: <?= htmlspecialchars((string) $rataHadir) ?>%</td>
        </tr>
    </table>
</div>

<div class="row g-3 mb-3 print-controls">
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Santri</div>
            <div class="app-mini-stat-value"><?= (int) $totalSantriRekap ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Hadir</div>
            <div class="app-mini-stat-value text-success"><?= (int) $totalHadir ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Alpa</div>
            <div class="app-mini-stat-value text-danger"><?= (int) $totalAlpa ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">% Hadir</div>
            <div class="app-mini-stat-value"><?= htmlspecialchars((string) $rataHadir) ?>%</div>
        </div>
    </div>
</div>

<p class="text-muted small mb-3 rekap-keaktifan-meta">
    <?= htmlspecialchars($cakupanLabel) ?> · <?= htmlspecialchars(date('d-m-Y', strtotime($startDate))) ?> s.d. <?= htmlspecialchars(date('d-m-Y', strtotime($endDate))) ?>
    · Tanggal batas data <?= htmlspecialchars($tanggalBatasDataLabel) ?>
    · <?= htmlspecialchars(rekap_keaktifan_rekap_footnote($pdo)) ?>
</p>

<div class="card shadow-sm mb-4 keaktifan-kriteria-legend print-controls">
    <div class="card-body py-3">
        <h2 class="h6 mb-2">Kriteria penilaian kehadiran</h2>
        <div class="d-flex flex-wrap gap-2">
            <span class="badge text-bg-success">Baik: 81–100%</span>
            <span class="badge text-bg-info">Cukup: 61–80%</span>
            <span class="badge text-bg-warning">Sedang: 41–60%</span>
            <span class="badge text-bg-kurang">Kurang: 21–40%</span>
            <span class="badge text-bg-danger">Buruk: ≤ 20%</span>
        </div>
        <p class="small text-muted mb-0 mt-2"><?= htmlspecialchars(penilaian_kehadiran_kredit_rumus($pdo)) ?>. N.HARI = jumlah slot kegiatan terhitung. Predikat dihitung dari persen kredit. HADIR lewat batas telat dihitung Telat (kecuali saklar Telat dihitung Hadir aktif). Rekap per kegiatan tetap memakai Hadir ÷ Total.</p>
    </div>
</div>

<?php if ($showTingkatanKategoriChart): ?>
<div id="grafik-keaktifan-tingkatan" class="card shadow-sm mb-4 keaktifan-tingkatan-chart-card print-controls">
    <div class="card-body">
        <h2 class="h6 mb-1">Perbandingan kategori keaktifan per tingkatan</h2>
        <p class="small text-muted mb-3">
            Bulan <?= htmlspecialchars($periodeLabel) ?>
            (<?= $mode === 'hijriyah' ? 'kalender Hijriyah' : 'kalender Masehi' ?>).
            Persentase dihitung dari jumlah santri per tingkatan pada periode ini.
            <?= $kegiatanId > 0 ? 'Hanya kegiatan terpilih.' : 'Semua kegiatan jadwal.' ?>
        </p>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-striped rekap-official-table mb-0">
                <thead>
                <tr>
                    <th>Tingkatan</th>
                    <th class="text-center">Santri</th>
                    <?php foreach (rekap_keaktifan_kategori_urutan() as $katKey): ?>
                        <th class="text-center text-<?= htmlspecialchars(rekap_keaktifan_kategori_badge_class($katKey)) ?>"><?= htmlspecialchars($katKey) ?></th>
                    <?php endforeach; ?>
                    <?php foreach (rekap_keaktifan_kategori_perbandingan() as $katKey): ?>
                        <th class="text-center text-<?= htmlspecialchars(rekap_keaktifan_kategori_badge_class($katKey)) ?>">% <?= htmlspecialchars($katKey) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($tingkatanKategoriPersen as $tg => $tkRow): ?>
                    <tr>
                        <td class="fw-semibold"><?= htmlspecialchars((string) $tg) ?></td>
                        <td class="text-center"><?= (int) $tkRow['santri_count'] ?></td>
                        <?php foreach (rekap_keaktifan_kategori_urutan() as $katKey): ?>
                            <td class="text-center"><?= (int) ($tkRow['kategori'][$katKey] ?? 0) ?></td>
                        <?php endforeach; ?>
                        <?php foreach (rekap_keaktifan_kategori_perbandingan() as $katKey): ?>
                            <td class="text-center fw-semibold"><?= htmlspecialchars((string) ($tkRow['persen'][$katKey] ?? 0)) ?>%</td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="row g-3">
            <div class="col-12 col-xl-7">
                <h3 class="h6 text-secondary">Diagram batang — Baik, Sedang, Buruk (%)</h3>
                <div class="position-relative" style="min-height: 300px;">
                    <canvas id="chartKeaktifanTingkatanGrouped" aria-label="Grafik perbandingan Baik Sedang Buruk per tingkatan"></canvas>
                </div>
            </div>
            <div class="col-12 col-xl-5">
                <h3 class="h6 text-secondary">Komposisi kategori per tingkatan (100%)</h3>
                <div class="position-relative" style="min-height: 300px;">
                    <canvas id="chartKeaktifanTingkatanStacked" aria-label="Grafik komposisi kategori keaktifan per tingkatan"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($showKegiatanTanpaScan): ?>
<div class="card shadow-sm mb-4 keaktifan-kegiatan-kosong-card print-controls">
    <div class="card-body">
        <h2 class="h6 mb-1">Jadwal tanpa scan hadir</h2>
        <p class="small text-muted mb-3">
            Periode <strong><?= htmlspecialchars($periodeLabel) ?></strong>
            (<?= $mode === 'hijriyah' ? 'bulan Hijriyah' : 'bulan Masehi' ?>:
            <?= htmlspecialchars(date('d-m-Y', strtotime($startDate))) ?> s.d. <?= htmlspecialchars(date('d-m-Y', strtotime($endDate))) ?>).
            Setiap angka = satu waktu/jadwal kegiatan tanpa scan <strong>hadir</strong> (bukan jumlah santri).
            <?= $tingkatan !== '' ? 'Filter tingkatan: <strong>' . htmlspecialchars($tingkatan) . '</strong>.' : '' ?>
            <?= $kegiatanId > 0 ? 'Filter kegiatan aktif.' : '' ?>
        </p>
        <?php if ($kegiatanTanpaScan === []): ?>
            <div class="alert alert-success py-2 mb-0 small">
                Semua jadwal kegiatan yang sudah lewat waktu pada periode ini sudah pernah discan hadir oleh santri.
            </div>
        <?php else: ?>
            <?php
            $ktsJadwalTotal = rekap_keaktifan_kegiatan_tanpa_scan_total_jadwal($kegiatanTanpaScan);
            $ktsKegiatanTotal = count(rekap_keaktifan_kegiatan_tanpa_scan_group_by_kegiatan($kegiatanTanpaScan));
            ?>
            <p class="small text-muted mb-2">
                Total <strong><?= (int) $ktsJadwalTotal ?></strong> waktu tanpa scan
                pada <strong><?= (int) $ktsKegiatanTotal ?></strong> kegiatan.
            </p>
            <?php
            $ktsSlotRows = $kegiatanTanpaScan;
            $ktsListPrefix = 'santri-bagus';
            require __DIR__ . '/../includes/partials/kegiatan_tanpa_scan_grouped.php';
            ?>
            <p class="small text-muted mb-0 mt-2">
                Total: <strong><?= (int) $ktsJadwalTotal ?></strong> waktu tanpa scan hadir pada periode ini.
            </p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($showSantriTanpaScan): ?>
<div class="card shadow-sm mb-4 keaktifan-santri-kosong-card print-controls">
    <div class="card-body">
        <h2 class="h6 mb-1">Santri tanpa scan hadir sama sekali</h2>
        <p class="small text-muted mb-3">
            Periode <strong><?= htmlspecialchars($periodeLabel) ?></strong>
            (<?= $mode === 'hijriyah' ? 'bulan Hijriyah' : 'bulan Masehi' ?>).
            Santri aktif yang <strong>masuk jadwal</strong> kegiatan pada bulan ini tetapi tidak pernah scan status <strong>hadir</strong>.
            <?= $tingkatan !== '' ? 'Filter tingkatan: <strong>' . htmlspecialchars($tingkatan) . '</strong>.' : '' ?>
        </p>
        <?php if ($santriTanpaScan === []): ?>
            <div class="alert alert-success py-2 mb-0 small">
                Semua santri yang terikat jadwal pada periode ini sudah pernah scan hadir minimal sekali.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-striped rekap-official-table mb-3">
                    <thead>
                    <tr>
                        <th style="width:3rem">No</th>
                        <th>NIS</th>
                        <th>Nama santri</th>
                        <th>Tingkatan</th>
                        <th class="text-center">Hari wajib</th>
                        <th class="text-center">Slot jadwal</th>
                        <th class="print-controls"></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($santriTanpaScan as $idx => $sRow): ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td><?= htmlspecialchars((string) $sRow['nis']) ?></td>
                            <td class="fw-semibold text-danger"><?= htmlspecialchars((string) $sRow['nama_santri']) ?></td>
                            <td><?= htmlspecialchars((string) $sRow['tingkatan']) ?></td>
                            <td class="text-center"><?= (int) $sRow['hari_wajib'] ?></td>
                            <td class="text-center"><?= (int) $sRow['slot_wajib'] ?></td>
                            <td class="print-controls">
                                <a href="<?= htmlspecialchars($buildQuery(['santri_id' => (int) $sRow['santri_id'], 'tampilan' => 'santri'])) ?>" class="btn btn-sm btn-outline-primary">Kartu</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="small text-muted mb-0">
                Total: <strong><?= count($santriTanpaScan) ?></strong> santri belum pernah scan hadir pada bulan ini.
            </p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($tampilan === 'santri'): ?>
    <?php if ($ranked === []): ?>
        <div class="alert alert-light border">Tidak ada data keaktifan pada filter ini.</div>
    <?php else: ?>
        <div class="row g-3 keaktifan-card-grid">
            <?php foreach ($ranked as $row): ?>
                <?php
                $badge = rekap_keaktifan_kategori_badge_class((string) $row['kategori']);
                $colClass = $santriId > 0 ? 'col-12' : 'col-12 col-md-6 col-xl-4';
                ?>
                <div class="<?= htmlspecialchars($colClass) ?>">
                    <article class="card keaktifan-santri-card h-100 border-0 shadow-sm">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div class="min-w-0">
                                    <h2 class="h6 mb-0"><?= htmlspecialchars((string) $row['nama_santri']) ?></h2>
                                    <p class="small text-muted mb-0">NIS <?= htmlspecialchars((string) $row['nis']) ?> · <?= htmlspecialchars((string) $row['tingkatan']) ?></p>
                                </div>
                                <span class="badge text-bg-<?= htmlspecialchars($badge) ?>"><?= htmlspecialchars((string) $row['kategori']) ?></span>
                            </div>
                            <div class="row g-3 align-items-center mb-3">
                                <div class="col-auto">
                                    <div class="keaktifan-ring" style="--pct: <?= min(100, max(0, (float) ($row['persen_kredit'] ?? 0))) ?>;">
                                        <div class="keaktifan-ring-inner">
                                            <span class="keaktifan-ring-value"><?= htmlspecialchars((string) ($row['persen_kredit'] ?? 0)) ?>%</span>
                                            <span class="keaktifan-ring-label">Hadir</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="row g-2 text-center keaktifan-stat-row">
                                        <div class="col">
                                            <div class="keaktifan-stat keaktifan-stat--hadir">
                                                <div class="keaktifan-stat-n"><?= (int) $row['hadir'] ?></div>
                                                <div class="keaktifan-stat-l">Hadir</div>
                                            </div>
                                        </div>
                                        <div class="col">
                                            <div class="keaktifan-stat keaktifan-stat--telat">
                                                <div class="keaktifan-stat-n"><?= (int) ($row['telat'] ?? 0) ?></div>
                                                <div class="keaktifan-stat-l">Telat</div>
                                            </div>
                                        </div>
                                        <div class="col">
                                            <div class="keaktifan-stat keaktifan-stat--alpa">
                                                <div class="keaktifan-stat-n"><?= (int) $row['alpa'] ?></div>
                                                <div class="keaktifan-stat-l">Alpa</div>
                                            </div>
                                        </div>
                                        <div class="col">
                                            <div class="keaktifan-stat keaktifan-stat--izin">
                                                <div class="keaktifan-stat-n"><?= (int) $row['izin'] ?></div>
                                                <div class="keaktifan-stat-l">Izin</div>
                                            </div>
                                        </div>
                                        <div class="col">
                                            <div class="keaktifan-stat keaktifan-stat--sakit">
                                                <div class="keaktifan-stat-n"><?= (int) $row['sakit'] ?></div>
                                                <div class="keaktifan-stat-l">Sakit</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php if (!empty($row['per_kegiatan'])): ?>
                                <section class="keaktifan-kegiatan-block mt-2">
                                    <h3 class="h6 text-uppercase text-muted fw-bold mb-2">Rincian per kegiatan</h3>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered keaktifan-kegiatan-table mb-0">
                                            <thead>
                                            <tr>
                                                <th>Kegiatan</th>
                                                <th class="text-center">Hadir</th>
                                                <th class="text-center">Telat</th>
                                                <th class="text-center">Alpa</th>
                                                <th class="text-center">Izin</th>
                                                <th class="text-center">Sakit</th>
                                                <th class="text-center">Total</th>
                                                <th class="text-center">%</th>
                                                <th class="text-center">Kategori</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            <?php foreach ($row['per_kegiatan'] as $namaKg => $kg): ?>
                                                <?php $kgBadge = rekap_keaktifan_kategori_badge_class((string) ($kg['kategori'] ?? 'Buruk')); ?>
                                                <tr>
                                                    <td class="fw-semibold"><?= htmlspecialchars($namaKg) ?></td>
                                                    <td class="text-center text-success"><?= (int) $kg['hadir'] ?></td>
                                                    <td class="text-center"><?= (int) ($kg['telat'] ?? 0) ?></td>
                                                    <td class="text-center text-danger"><?= (int) $kg['alpa'] ?></td>
                                                    <td class="text-center"><?= (int) $kg['izin'] ?></td>
                                                    <td class="text-center"><?= (int) $kg['sakit'] ?></td>
                                                    <td class="text-center"><?= (int) $kg['total'] ?></td>
                                                    <td class="text-center"><?= htmlspecialchars((string) ($kg['persen_hadir'] ?? 0)) ?>%</td>
                                                    <td class="text-center">
                                                        <span class="badge text-bg-<?= htmlspecialchars($kgBadge) ?>"><?= htmlspecialchars((string) ($kg['kategori'] ?? '-')) ?></span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            <?php endif; ?>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif ($tampilan === 'kegiatan'): ?>
    <div class="card shadow-sm rekap-official-card">
        <div class="card-body">
            <h2 class="h5 print-controls">Rekap per kegiatan</h2>
            <div class="table-responsive">
                <table class="table table-sm table-striped rekap-official-table">
                    <thead>
                    <tr>
                        <th>Kegiatan</th>
                        <th class="text-center">Santri</th>
                        <th class="text-center">Hadir</th>
                        <th class="text-center">Telat</th>
                        <th class="text-center">Alpa</th>
                        <th class="text-center">Izin</th>
                        <th class="text-center">Sakit</th>
                        <th class="text-center">Total</th>
                        <th class="text-center">% Hadir</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($byKegiatan as $namaKg => $kg): ?>
                        <?php $pct = (int) $kg['total'] > 0 ? round(((int) $kg['hadir'] / (int) $kg['total']) * 100, 1) : 0; ?>
                        <tr>
                            <td class="fw-semibold"><?= htmlspecialchars($namaKg) ?></td>
                            <td class="text-center"><?= (int) $kg['santri_count'] ?></td>
                            <td class="text-center text-success"><?= (int) $kg['hadir'] ?></td>
                            <td class="text-center"><?= (int) ($kg['telat'] ?? 0) ?></td>
                            <td class="text-center text-danger"><?= (int) $kg['alpa'] ?></td>
                            <td class="text-center"><?= (int) $kg['izin'] ?></td>
                            <td class="text-center"><?= (int) $kg['sakit'] ?></td>
                            <td class="text-center"><?= (int) $kg['total'] ?></td>
                            <td class="text-center"><?= htmlspecialchars((string) $pct) ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($byKegiatan === []): ?>
                        <tr><td colspan="9" class="text-center text-muted">Tidak ada data.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

<?php elseif ($tampilan === 'tingkatan'): ?>
    <?php if ($byTingkatan === []): ?>
        <div class="alert alert-light border">Tidak ada data keaktifan per tingkatan.</div>
    <?php else: ?>
        <div class="card shadow-sm rekap-official-card mb-4">
            <div class="card-body">
                <h2 class="h5 print-controls">Ringkasan per tingkatan</h2>
                <div class="table-responsive">
                    <table class="table table-sm table-striped rekap-official-table">
                        <thead>
                        <tr>
                            <th>Tingkatan</th>
                            <th class="text-center">Santri</th>
                            <th class="text-center">Hadir</th>
                            <th class="text-center">Telat</th>
                            <th class="text-center">Alpa</th>
                            <th class="text-center">Izin</th>
                            <th class="text-center">Sakit</th>
                            <th class="text-center">Total</th>
                            <th class="text-center">% Hadir</th>
                            <?php foreach (rekap_keaktifan_kategori_urutan() as $katKey): ?>
                                <th class="text-center text-<?= htmlspecialchars(rekap_keaktifan_kategori_badge_class($katKey)) ?>"><?= htmlspecialchars($katKey) ?></th>
                            <?php endforeach; ?>
                            <?php foreach (rekap_keaktifan_kategori_perbandingan() as $katKey): ?>
                                <th class="text-center text-<?= htmlspecialchars(rekap_keaktifan_kategori_badge_class($katKey)) ?>">% <?= htmlspecialchars($katKey) ?></th>
                            <?php endforeach; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($byTingkatan as $tg => $data): ?>
                            <?php
                            $tkPersen = $tingkatanKategoriPersen[$tg]['persen'] ?? [];
                            $tkTotal = (int) ($data['santri_count'] ?? 0);
                            ?>
                            <tr>
                                <td class="fw-semibold"><?= htmlspecialchars($tg) ?></td>
                                <td class="text-center"><?= $tkTotal ?></td>
                                <td class="text-center text-success"><?= (int) $data['hadir'] ?></td>
                                <td class="text-center"><?= (int) ($data['telat'] ?? 0) ?></td>
                                <td class="text-center text-danger"><?= (int) $data['alpa'] ?></td>
                                <td class="text-center"><?= (int) $data['izin'] ?></td>
                                <td class="text-center"><?= (int) $data['sakit'] ?></td>
                                <td class="text-center"><?= (int) $data['total'] ?></td>
                                <td class="text-center"><?= htmlspecialchars((string) ($data['persen_kredit'] ?? 0)) ?>%</td>
                                <?php foreach (rekap_keaktifan_kategori_urutan() as $katKey): ?>
                                    <td class="text-center fw-semibold"><?= (int) ($data['kategori'][$katKey] ?? 0) ?></td>
                                <?php endforeach; ?>
                                <?php foreach (rekap_keaktifan_kategori_perbandingan() as $katKey): ?>
                                    <td class="text-center fw-semibold"><?= htmlspecialchars((string) ($tkPersen[$katKey] ?? ($tkTotal > 0 ? round(((int) ($data['kategori'][$katKey] ?? 0) / $tkTotal) * 100, 1) : 0))) ?>%</td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php
        $openTingkatanLazy = trim((string) ($_GET['open_tingkatan'] ?? ''));
        $tgIdx = 0;
        foreach ($byTingkatan as $tg => $data):
            $tgOpen = $openTingkatanLazy !== '' && strcasecmp($openTingkatanLazy, (string) $tg) === 0;
            ?>
            <div class="card shadow-sm mb-3 keaktifan-tingkatan-card">
                <button
                    type="button"
                    class="card-header bg-white border-0 d-flex flex-wrap justify-content-between align-items-center gap-2 py-3 w-100 text-start keaktifan-tingkatan-toggle"
                    data-bs-toggle="collapse"
                    data-bs-target="#tg-detail-<?= (int) $tgIdx ?>"
                    aria-expanded="<?= $tgOpen ? 'true' : 'false' ?>"
                    data-tingkatan-lazy="<?= htmlspecialchars((string) $tg) ?>"
                >
                    <h2 class="h5 mb-0">Tingkatan <?= htmlspecialchars((string) $tg) ?></h2>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <?php foreach (rekap_keaktifan_kategori_urutan() as $katKey): ?>
                            <?php $katBadge = rekap_keaktifan_kategori_badge_class($katKey); ?>
                            <?php $katCount = (int) ($data['kategori'][$katKey] ?? 0); ?>
                            <?php if ($katCount > 0): ?>
                                <span class="badge text-bg-<?= htmlspecialchars($katBadge) ?>"><?= htmlspecialchars($katKey) ?>: <?= $katCount ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <i class="fa-solid fa-chevron-down small text-muted"></i>
                    </div>
                </button>
                <div id="tg-detail-<?= (int) $tgIdx ?>" class="collapse<?= $tgOpen ? ' show' : '' ?>">
                    <div class="card-body pt-0" data-lazy-tingkatan-body data-loaded="<?= $tgOpen ? '1' : '0' ?>" data-tingkatan="<?= htmlspecialchars((string) $tg) ?>">
                        <?php if ($tgOpen): ?>
                            <?php require __DIR__ . '/../includes/partials/rekap_tingkatan_santri_tables.php'; ?>
                        <?php else: ?>
                            <p class="small text-muted mb-0 py-2"><i class="fa-solid fa-spinner fa-spin me-1 d-none keaktifan-tg-spinner"></i><span class="keaktifan-tg-hint">Buka untuk memuat daftar santri…</span></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php
            $tgIdx++;
        endforeach; ?>
    <?php endif; ?>

<?php else: ?>
    <div class="card shadow-sm rekap-official-card">
        <div class="card-body">
            <h2 class="h5 print-controls">Daftar keaktifan (semua santri)</h2>
            <div class="table-responsive">
                <table class="table table-sm table-striped rekap-official-table">
                    <thead>
                    <tr>
                        <th>No</th>
                        <th>NIS</th>
                        <th>Nama</th>
                        <th>Tingkatan</th>
                        <th>Hadir</th>
                        <th>Telat</th>
                        <th>Alpa</th>
                        <th>Izin</th>
                        <th>Sakit</th>
                        <th>Total</th>
                        <th>% Hadir</th>
                        <th>Kategori</th>
                        <th class="print-controls"></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($ranked as $idx => $row): ?>
                        <?php $badge = rekap_keaktifan_kategori_badge_class((string) $row['kategori']); ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td><?= htmlspecialchars((string) $row['nis']) ?></td>
                            <td><?= htmlspecialchars((string) $row['nama_santri']) ?></td>
                            <td><?= htmlspecialchars((string) $row['tingkatan']) ?></td>
                            <td class="text-center"><?= (int) $row['hadir'] ?></td>
                            <td class="text-center"><?= (int) ($row['telat'] ?? 0) ?></td>
                            <td class="text-center"><?= (int) $row['alpa'] ?></td>
                            <td class="text-center"><?= (int) $row['izin'] ?></td>
                            <td class="text-center"><?= (int) $row['sakit'] ?></td>
                            <td class="text-center"><?= (int) $row['total'] ?></td>
                            <td class="text-center"><?= htmlspecialchars((string) ($row['persen_kredit'] ?? 0)) ?>%</td>
                            <td><span class="badge text-bg-<?= htmlspecialchars($badge) ?>"><?= htmlspecialchars((string) $row['kategori']) ?></span></td>
                            <td class="print-controls">
                                <a href="<?= htmlspecialchars($buildQuery(['santri_id' => (int) $row['santri_id'], 'tampilan' => 'santri'])) ?>" class="btn btn-sm btn-outline-primary">Kartu</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($ranked === []): ?>
                        <tr><td colspan="13" class="text-center text-muted">Tidak ada data pada filter ini.</td></tr>
                    <?php endif; ?>
                    </tbody>
                    <?php if ($ranked !== []): ?>
                        <tfoot class="rekap-print-total">
                        <tr>
                            <th colspan="4">Total</th>
                            <th><?= (int) $totalHadir ?></th>
                            <th><?= (int) $totalTelat ?></th>
                            <th><?= (int) $totalAlpa ?></th>
                            <th><?= (int) $totalIzin ?></th>
                            <th><?= (int) $totalSakit ?></th>
                            <th><?= (int) $totalPresensi ?></th>
                            <th><?= htmlspecialchars((string) $rataHadir) ?>%</th>
                            <th colspan="2">-</th>
                        </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="rekap-signature">
    <div class="rekap-signature-box">
        <p>Mengetahui,</p>
        <p class="rekap-signature-role">Ketua Yayasan</p>
        <div class="rekap-signature-space"></div>
        <p class="rekap-signature-name"><?= htmlspecialchars($namaKetuaYayasan !== '' ? $namaKetuaYayasan : '................................') ?></p>
    </div>
    <div class="rekap-signature-box">
        <p>Mengetahui,</p>
        <p class="rekap-signature-role">Pengasuh</p>
        <div class="rekap-signature-space"></div>
        <p class="rekap-signature-name"><?= htmlspecialchars($namaPengasuh !== '' ? $namaPengasuh : '................................') ?></p>
    </div>
    <div class="rekap-signature-box">
        <p>Muntilan, <?= htmlspecialchars(date('d-m-Y')) ?></p>
        <p class="rekap-signature-role">Petugas Rekap</p>
        <div class="rekap-signature-space"></div>
        <p class="rekap-signature-name"><?= htmlspecialchars((string) ($_SESSION['user']['nama'] ?? 'Petugas')) ?></p>
    </div>
</div>

<style>
    .rekap-print-title,
    .rekap-print-info,
    .rekap-signature {
        display: none;
    }
    .keaktifan-santri-card { border-radius: 12px; overflow: hidden; }
    .keaktifan-ring {
        --ring-size: 88px;
        width: var(--ring-size);
        height: var(--ring-size);
        border-radius: 50%;
        background: conic-gradient(#198754 calc(var(--pct) * 1%), #e9ecef 0);
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .keaktifan-ring-inner {
        width: calc(var(--ring-size) - 14px);
        height: calc(var(--ring-size) - 14px);
        border-radius: 50%;
        background: var(--bs-body-bg, #fff);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        line-height: 1.1;
    }
    .keaktifan-ring-value { font-weight: 700; font-size: 1rem; }
    .keaktifan-ring-label { font-size: 0.65rem; color: #6c757d; text-transform: uppercase; }
    .keaktifan-stat { padding: 0.35rem 0.25rem; border-radius: 8px; background: #f8f9fa; }
    .keaktifan-stat-n { font-weight: 700; font-size: 1.05rem; }
    .keaktifan-stat-l { font-size: 0.65rem; color: #6c757d; text-transform: uppercase; }
    .keaktifan-stat--hadir .keaktifan-stat-n { color: #198754; }
    .keaktifan-stat--telat .keaktifan-stat-n { color: #6f42c1; }
    .keaktifan-stat--alpa .keaktifan-stat-n { color: #dc3545; }
    .keaktifan-stat--izin .keaktifan-stat-n { color: #0d6efd; }
    .keaktifan-stat--sakit .keaktifan-stat-n { color: #fd7e14; }
    .keaktifan-kegiatan-table th { font-size: 0.75rem; white-space: nowrap; }
    .keaktifan-tingkatan-card { break-inside: avoid; }
    .keaktifan-tingkatan-chart-card { break-inside: avoid; }

    @media print {
        @page { size: <?= $paper === 'F4' ? '8.5in 13in' : 'A4' ?> portrait; margin: 12mm; }
        .navbar, .app-sidebar, .offcanvas, .print-controls, .keaktifan-kriteria-legend, .keaktifan-tingkatan-chart-card, .keaktifan-kegiatan-kosong-card, .keaktifan-santri-kosong-card { display: none !important; }
        body { background: #fff !important; }
        .app-content, .app-main, main { padding: 0 !important; margin: 0 !important; }
        .rekap-print-title {
            display: block;
            text-align: center;
            margin: 14px 0 10px;
        }
        .rekap-print-title h2 {
            margin: 0;
            font-size: 12pt;
            font-weight: 800;
            color: #111827;
            text-decoration: underline;
            letter-spacing: 0.3px;
        }
        .rekap-print-title p {
            margin: 2px 0 0;
            font-size: 8.5pt;
            color: #334155;
        }
        .rekap-print-info {
            display: block;
            margin: 0 0 10px;
            font-size: 8.4pt;
            color: #111827;
        }
        .rekap-print-info table {
            width: 100%;
            border-collapse: collapse;
        }
        .rekap-print-info td {
            padding: 1px 0;
            vertical-align: top;
        }
        .rekap-print-info td:first-child {
            width: 120px;
            font-weight: 700;
        }
        .rekap-official-card {
            border: none !important;
            box-shadow: none !important;
            background: transparent !important;
        }
        .rekap-official-card .card-body {
            padding: 0 !important;
        }
        .table-responsive {
            overflow: visible !important;
        }
        .rekap-official-table,
        .keaktifan-kegiatan-table {
            width: 100% !important;
            border-collapse: collapse !important;
            font-size: 7.8pt !important;
            color: #111827 !important;
        }
        .rekap-official-table th,
        .rekap-official-table td,
        .keaktifan-kegiatan-table th,
        .keaktifan-kegiatan-table td {
            border: 1px solid #334155 !important;
            padding: 4px 5px !important;
            vertical-align: middle !important;
        }
        .rekap-official-table thead th,
        .rekap-print-total th,
        .keaktifan-kegiatan-table thead th {
            background: #f1f5f9 !important;
            font-weight: 800 !important;
            text-align: center !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .rekap-signature {
            display: flex;
            justify-content: space-between;
            gap: 40px;
            margin-top: 22px;
            font-size: 8.5pt;
            break-inside: avoid;
        }
        .rekap-signature-box {
            width: 42%;
            text-align: center;
        }
        .rekap-signature-box p {
            margin: 0 0 2px;
        }
        .rekap-signature-role {
            font-weight: 600;
        }
        .rekap-signature-space {
            height: 22mm;
        }
        .rekap-signature-name {
            border-top: 1px solid #111827;
            padding-top: 6px;
            font-weight: 700;
        }
        .keaktifan-santri-card,
        .keaktifan-tingkatan-card {
            break-inside: avoid;
            border: 1px solid #dee2e6 !important;
            box-shadow: none !important;
            margin-bottom: 12px;
        }
        .keaktifan-santri-card .card-body {
            padding: 10px !important;
        }
    }
</style>

<?php if ($showTingkatanKategoriChart): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    const labels = <?= json_encode($tingkatanKategoriChart['labels'], JSON_UNESCAPED_UNICODE) ?>;
    const grouped = <?= json_encode($tingkatanKategoriChart['datasets'], JSON_UNESCAPED_UNICODE) ?>;
    const stacked = <?= json_encode($tingkatanKategoriChart['stacked_datasets'], JSON_UNESCAPED_UNICODE) ?>;

    const groupedEl = document.getElementById('chartKeaktifanTingkatanGrouped');
    if (groupedEl && labels.length) {
        new Chart(groupedEl, {
            type: 'bar',
            data: { labels: labels, datasets: grouped },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100,
                        ticks: { callback: function (v) { return v + '%'; } },
                        title: { display: true, text: 'Persentase santri' }
                    }
                },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                return ctx.dataset.label + ': ' + ctx.parsed.y + '%';
                            }
                        }
                    }
                }
            }
        });
    }

    const stackedEl = document.getElementById('chartKeaktifanTingkatanStacked');
    if (stackedEl && labels.length) {
        new Chart(stackedEl, {
            type: 'bar',
            data: { labels: labels, datasets: stacked },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: { stacked: true },
                    y: {
                        stacked: true,
                        beginAtZero: true,
                        max: 100,
                        ticks: { callback: function (v) { return v + '%'; } }
                    }
                },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                return ctx.dataset.label + ': ' + ctx.parsed.y + '%';
                            }
                        }
                    }
                }
            }
        });
    }
})();
</script>
<?php endif; ?>
<?php if ($tampilan === 'tingkatan' && $byTingkatan !== []): ?>
<script>
window.__rekapTingkatanLazy = <?= json_encode([
    'apiUrl' => app_href('/api/rekap/santri_bagus_tingkatan.php'),
    'params' => array_filter([
        'mode' => $mode,
        'month' => $month,
        'year' => $year,
        'kegiatan_id' => $kegiatanId > 0 ? $kegiatanId : null,
    ], static fn ($v) => $v !== null && $v !== ''),
], JSON_UNESCAPED_UNICODE) ?>;

(function () {
    function loadTingkatanBody(body) {
        if (!body || body.dataset.loaded === '1' || body.dataset.loaded === 'loading') {
            return;
        }
        var cfg = window.__rekapTingkatanLazy;
        var tingkatan = body.getAttribute('data-tingkatan') || '';
        if (!cfg || !cfg.apiUrl || !tingkatan) {
            return;
        }
        body.dataset.loaded = 'loading';
        var spinner = body.querySelector('.keaktifan-tg-spinner');
        var hint = body.querySelector('.keaktifan-tg-hint');
        if (spinner) spinner.classList.remove('d-none');
        if (hint) hint.textContent = 'Memuat daftar santri…';
        var params = new URLSearchParams(cfg.params || {});
        params.set('tingkatan', tingkatan);
        fetch(cfg.apiUrl + '?' + params.toString(), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data && data.ok && typeof data.html === 'string') {
                    body.innerHTML = data.html;
                    body.dataset.loaded = '1';
                } else {
                    body.dataset.loaded = '0';
                    if (hint) hint.textContent = (data && data.message) ? data.message : 'Gagal memuat.';
                }
            })
            .catch(function () {
                body.dataset.loaded = '0';
                if (hint) hint.textContent = 'Gagal memuat. Coba lagi.';
            })
            .finally(function () {
                if (spinner) spinner.classList.add('d-none');
            });
    }

    document.querySelectorAll('.keaktifan-tingkatan-card .collapse').forEach(function (panel) {
        panel.addEventListener('show.bs.collapse', function () {
            var body = panel.querySelector('[data-lazy-tingkatan-body]');
            loadTingkatanBody(body);
        });
    });
})();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
