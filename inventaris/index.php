<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/datetime_display.php';
require_once __DIR__ . '/../helpers/inventaris_barang.php';
require_once __DIR__ . '/../helpers/user_permissions.php';

migrate_inventaris_barang_permission($pdo);
require_roles(['admin', 'pengurus']);
ensure_inventaris_barang_tables($pdo);

$filter = [
    'q' => trim((string) ($_REQUEST['q'] ?? '')),
    'status' => trim((string) ($_REQUEST['status'] ?? '')),
    'status_pakai' => trim((string) ($_REQUEST['status_pakai'] ?? '')),
    'kondisi' => trim((string) ($_REQUEST['kondisi'] ?? '')),
    'nonaktif' => (string) ($_REQUEST['nonaktif'] ?? '') === '1' ? '1' : '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    if ($action === 'create' || $action === 'update') {
        $id = $action === 'update' ? (int) ($_POST['id'] ?? 0) : 0;
        $result = inventaris_barang_save($pdo, $_POST, $id);
        set_flash($result['ok'] ? 'success' : 'error', $result['message']);
        if ($result['ok'] && $action === 'create' && $result['id'] > 0) {
            header('Location: ' . app_href('/inventaris/label.php?id=' . $result['id']));
            exit;
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if (inventaris_barang_delete($pdo, $id)) {
            set_flash('success', 'Barang dan riwayat pengecekannya dihapus.');
        } else {
            set_flash('error', 'Barang tidak ditemukan.');
        }
    }
    $back = array_filter([
        'q' => $filter['q'],
        'status' => $filter['status'],
        'status_pakai' => $filter['status_pakai'],
        'kondisi' => $filter['kondisi'],
        'nonaktif' => $filter['nonaktif'],
    ], static fn($v) => $v !== '');
    $qs = $back === [] ? '' : ('?' . http_build_query($back));
    header('Location: ' . app_href('/inventaris/index.php') . $qs);
    exit;
}

$editId = (int) ($_GET['edit'] ?? 0);
$edit = $editId > 0 ? inventaris_barang_find($pdo, $editId) : null;
$komponenEdit = is_array($edit) ? inventaris_barang_komponen_list($pdo, (int) $edit['id']) : [];
$sheetEdit = is_array($edit)
    ? inventaris_barang_sheet_dari_baris($edit)
    : ['lokasi' => 'LAB', 'kategori' => 'PC', 'urut' => inventaris_barang_nomor_urut_berikutnya($pdo, 'LAB', 'PC'), 'induk' => ''];
$indukKunci = false;
$indukPrefill = null;
$indukPrefillId = (int) ($_GET['induk_id'] ?? 0);
if (!is_array($edit) && $indukPrefillId > 0) {
    $calonInduk = inventaris_barang_find($pdo, $indukPrefillId);
    if (is_array($calonInduk) && trim((string) ($calonInduk['kode'] ?? '')) !== '') {
        $indukPrefill = $calonInduk;
        $indukKunci = true;
        $sheetEdit['induk'] = strtoupper(trim((string) $calonInduk['kode']));
        $sheetInduk = inventaris_barang_sheet_dari_baris($calonInduk);
        if ($sheetInduk['lokasi'] !== '') {
            $sheetEdit['lokasi'] = $sheetInduk['lokasi'];
        }
        if ($sheetInduk['kategori'] !== '') {
            $sheetEdit['kategori'] = $sheetInduk['kategori'];
        }
        if ($sheetEdit['lokasi'] !== '' && $sheetEdit['kategori'] !== '') {
            $sheetEdit['urut'] = inventaris_barang_nomor_urut_berikutnya($pdo, $sheetEdit['lokasi'], $sheetEdit['kategori']);
        }
    }
}
$lokasiDetail = is_array($edit) ? inventaris_barang_lokasi_detail($edit) : '';
$kodePratinjau = inventaris_barang_susun_kode($sheetEdit['lokasi'], $sheetEdit['kategori'], $sheetEdit['urut']);
if ($kodePratinjau === '' && is_array($edit)) {
    $kodePratinjau = (string) $edit['kode'];
}
$pakaiKodeLama = is_array($edit) && ($sheetEdit['lokasi'] === '' || $sheetEdit['kategori'] === '' || $sheetEdit['urut'] === '');
$petaUrut = inventaris_barang_peta_urut($pdo);
$indukPilihan = [];
$stInduk = $pdo->query('SELECT id, kode, nama, kode_induk, is_aktif FROM inventaris_barang ORDER BY kode ASC');
foreach ($stInduk ? ($stInduk->fetchAll(PDO::FETCH_ASSOC) ?: []) : [] as $calonIndukRow) {
    $kodeCalon = strtoupper(trim((string) ($calonIndukRow['kode'] ?? '')));
    if ($kodeCalon === '') {
        continue;
    }
    if (is_array($edit) && (int) ($calonIndukRow['id'] ?? 0) === (int) $edit['id']) {
        continue;
    }
    $utama = trim((string) ($calonIndukRow['kode_induk'] ?? '')) === '';
    $indukSaatIni = $sheetEdit['induk'] !== '' && $kodeCalon === $sheetEdit['induk'];
    if ($utama || $indukSaatIni) {
        $indukPilihan[] = $calonIndukRow;
    }
}
$rows = inventaris_barang_list($pdo, $filter);
$ringkas = inventaris_barang_ringkas($pdo);
$qsKeep = array_filter([
    'q' => $filter['q'],
    'status' => $filter['status'],
    'status_pakai' => $filter['status_pakai'],
    'kondisi' => $filter['kondisi'],
    'nonaktif' => $filter['nonaktif'],
], static fn($v) => $v !== '');

$val = static function (string $key, string $default = '') use ($edit): string {
    if (!is_array($edit)) {
        return $default;
    }

    return (string) ($edit[$key] ?? $default);
};
$detailTerbuka = is_array($edit) && (
    $lokasiDetail !== ''
    || $val('nama_label') !== ''
    || $val('merk') !== ''
    || $val('asal_barang') !== ''
    || $val('penanggung_jawab') !== ''
    || $val('status_kelengkapan', 'Lengkap') !== 'Lengkap'
    || $val('tanggal_cek') !== ''
    || $val('catatan_kekurangan') !== ''
    || $val('keterangan') !== ''
    || $komponenEdit !== []
    || (int) ($edit['is_aktif'] ?? 1) !== 1
);
$judulForm = is_array($edit) ? 'Ubah barang' : ($indukKunci ? 'Tambah komponen' : 'Tambah barang');

$pageTitle = 'Kelengkapan Barang';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="<?= htmlspecialchars(app_href('/menu/menu_hub.php?id=menu-grp-santri')) ?>">SDM</a></p>
    <h1 class="h4 mb-1">Kelengkapan barang inventaris</h1>
    <p class="text-muted mb-0">Catat data barang beserta komponennya, unduh stiker, lalu tempelkan pada barang. Memindai kode QR menampilkan kelengkapan barang.</p>
</div>

<div class="row g-2 mb-3">
    <div class="col-4">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Barang aktif</div>
            <div class="app-mini-stat-value"><?= (int) $ringkas['aktif'] ?></div>
        </div>
    </div>
    <div class="col-4">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Lengkap</div>
            <div class="app-mini-stat-value"><?= (int) $ringkas['lengkap'] ?></div>
        </div>
    </div>
    <div class="col-4">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Tidak lengkap</div>
            <div class="app-mini-stat-value"><?= (int) $ringkas['kurang'] ?></div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 mb-0"><?= htmlspecialchars($judulForm) ?></h2>
            <?php if ($edit || $indukKunci): ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(app_href('/inventaris/index.php') . ($qsKeep === [] ? '' : ('?' . http_build_query($qsKeep)))) ?>">Batal</a>
            <?php endif; ?>
        </div>
        <?php if ($indukKunci && is_array($indukPrefill)): ?>
            <p class="small text-muted mb-3">Komponen untuk <strong><?= htmlspecialchars((string) $indukPrefill['kode']) ?></strong> · <?= htmlspecialchars((string) $indukPrefill['nama']) ?>. Kode induk sudah terisi dan dikunci.</p>
        <?php elseif (!$edit): ?>
            <p class="small text-muted mb-3">Isi data inti dulu. Detail tambahan boleh dilewati dan tetap bisa dilengkapi nanti.</p>
        <?php endif; ?>
        <form method="post" class="row g-3">
            <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
            <?php if ($edit): ?>
                <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
            <?php endif; ?>
            <?php foreach ($qsKeep as $keepKey => $keepVal): ?>
                <input type="hidden" name="<?= htmlspecialchars((string) $keepKey) ?>" value="<?= htmlspecialchars((string) $keepVal) ?>">
            <?php endforeach; ?>
            <div class="col-12">
                <div class="border border-success-subtle rounded-3 p-3 bg-success-subtle">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="small fw-bold text-success-emphasis">Format kode sheet · LOKASI-KATEGORI-URUT</div>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <a class="small" href="<?= htmlspecialchars(app_href('/inventaris/kode.php')) ?>">Atur kode</a>
                            <div class="small">Pratinjau: <code id="kode-pratinjau"><?= htmlspecialchars($kodePratinjau !== '' ? $kodePratinjau : '—') ?></code></div>
                        </div>
                    </div>
                    <?php if ($pakaiKodeLama): ?>
                        <p class="small mb-2">Kode saat ini <strong><?= htmlspecialchars((string) $edit['kode']) ?></strong> bukan format sheet. Isi ketiga kolom untuk menggantinya, atau biarkan kosong untuk mempertahankan kode lama.</p>
                    <?php endif; ?>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small mb-1" for="kode_lokasi">Kode lokasi</label>
                            <select name="kode_lokasi" id="kode_lokasi" class="form-select form-select-sm">
                                <option value="">—</option>
                                <?php foreach (inventaris_barang_lokasi_sheet() as $kodeLok => $namaLok): ?>
                                    <option value="<?= htmlspecialchars($kodeLok) ?>"<?= $sheetEdit['lokasi'] === $kodeLok ? ' selected' : '' ?>><?= htmlspecialchars($kodeLok . ' · ' . $namaLok) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1" for="kode_kategori">Kode kategori</label>
                            <select name="kode_kategori" id="kode_kategori" class="form-select form-select-sm">
                                <option value="">—</option>
                                <?php foreach (inventaris_barang_kategori_sheet() as $kodeKat => $metaKat): ?>
                                    <option value="<?= htmlspecialchars($kodeKat) ?>"<?= $sheetEdit['kategori'] === $kodeKat ? ' selected' : '' ?>><?= htmlspecialchars($kodeKat . ' · ' . $metaKat['label']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1" for="nomor_urut">No. urut</label>
                            <input type="text" name="nomor_urut" id="nomor_urut" class="form-control form-control-sm text-uppercase" maxlength="8" value="<?= htmlspecialchars($sheetEdit['urut']) ?>" placeholder="01" inputmode="numeric">
                        </div>
                    </div>
                    <p class="form-text mb-0 mt-2">Barang utama memakai kode seperti <code>LAB-PC-01</code>. Komponen yang perlu stiker sendiri dicatat terpisah dengan barang induk.</p>
                </div>
            </div>
            <div class="col-12">
                <label class="form-label small">Nama barang</label>
                <input type="text" name="nama" class="form-control" maxlength="160" required value="<?= htmlspecialchars($val('nama')) ?>" placeholder="Contoh: Komputer laboratorium">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small">Jumlah</label>
                <input type="number" name="jumlah" class="form-control" min="1" max="99999" value="<?= (int) ($edit['jumlah'] ?? 1) ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small">Satuan</label>
                <input type="text" name="satuan" class="form-control" maxlength="40" value="<?= htmlspecialchars($val('satuan', 'unit')) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small">Kondisi awal</label>
                <select name="kondisi" class="form-select">
                    <?php foreach (inventaris_barang_kondisi_options() as $opt): ?>
                        <option value="<?= htmlspecialchars($opt) ?>"<?= $val('kondisi', 'Baik') === $opt ? ' selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Status barang</label>
                <select name="status_barang" class="form-select">
                    <?php foreach (inventaris_barang_status_pakai_options() as $opt): ?>
                        <option value="<?= htmlspecialchars($opt) ?>"<?= $val('status_barang', 'Tersedia') === $opt ? ' selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <label class="form-label small mb-1" for="kode_induk">Kode induk (opsional, untuk komponen)</label>
                <?php if ($indukKunci): ?>
                    <input type="hidden" name="kode_induk" value="<?= htmlspecialchars($sheetEdit['induk']) ?>">
                    <select id="kode_induk" class="form-select" disabled>
                        <option value="<?= htmlspecialchars($sheetEdit['induk']) ?>" selected><?= htmlspecialchars($sheetEdit['induk'] . (is_array($indukPrefill) ? ' · ' . (string) $indukPrefill['nama'] : '')) ?></option>
                    </select>
                <?php else: ?>
                    <select name="kode_induk" id="kode_induk" class="form-select">
                        <option value="">Barang utama (tanpa induk)</option>
                        <?php foreach ($indukPilihan as $pilihanInduk): ?>
                            <?php $kodePilihan = strtoupper(trim((string) ($pilihanInduk['kode'] ?? ''))); ?>
                            <option value="<?= htmlspecialchars($kodePilihan) ?>"<?= $sheetEdit['induk'] === $kodePilihan ? ' selected' : '' ?>><?= htmlspecialchars($kodePilihan . ' · ' . (string) ($pilihanInduk['nama'] ?? '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <div class="form-text">Pilih barang utama yang sudah terdaftar. Tidak perlu mengetik kode manual.</div>
            </div>
            <div class="col-12">
                <button class="btn btn-link btn-sm p-0 text-decoration-none" type="button" data-bs-toggle="collapse" data-bs-target="#inventarisDetailTambahan" aria-expanded="<?= $detailTerbuka ? 'true' : 'false' ?>" aria-controls="inventarisDetailTambahan">
                    Detail Tambahan (opsional)
                </button>
                <div class="collapse<?= $detailTerbuka ? ' show' : '' ?> mt-2" id="inventarisDetailTambahan">
                    <div class="border rounded-3 p-3">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small" for="lokasi">Detail tempat</label>
                                <input type="text" name="lokasi" id="lokasi" class="form-control" maxlength="120" value="<?= htmlspecialchars($lokasiDetail) ?>" placeholder="Kamar, ruang, atau gedung">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small" for="nama_label">Nama label</label>
                                <input type="text" name="nama_label" id="nama_label" class="form-control" maxlength="160" value="<?= htmlspecialchars($val('nama_label')) ?>" placeholder="Nama pendek, jika berbeda dari nama barang">
                                <div class="form-text">Dipakai di daftar jika diisi. Teks besar pada stiker tetap kode barang.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Merk</label>
                                <input type="text" name="merk" class="form-control" maxlength="120" value="<?= htmlspecialchars($val('merk')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Asal barang</label>
                                <input type="text" name="asal_barang" class="form-control" maxlength="160" value="<?= htmlspecialchars($val('asal_barang')) ?>" placeholder="Contoh: pembelian, hibah, wakaf">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Penanggung jawab</label>
                                <input type="text" name="penanggung_jawab" class="form-control" maxlength="120" value="<?= htmlspecialchars($val('penanggung_jawab')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Kelengkapan</label>
                                <select name="status_kelengkapan" class="form-select">
                                    <?php foreach (inventaris_barang_status_options() as $opt): ?>
                                        <option value="<?= htmlspecialchars($opt) ?>"<?= $val('status_kelengkapan', 'Lengkap') === $opt ? ' selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Tanggal cek</label>
                                <input type="date" name="tanggal_cek" class="form-control" value="<?= htmlspecialchars($val('tanggal_cek')) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Catatan kekurangan</label>
                                <input type="text" name="catatan_kekurangan" class="form-control" maxlength="500" value="<?= htmlspecialchars($val('catatan_kekurangan')) ?>" placeholder="Apa yang kurang, jika tidak lengkap">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Keterangan</label>
                                <input type="text" name="keterangan" class="form-control" maxlength="500" value="<?= htmlspecialchars($val('keterangan')) ?>">
                            </div>
                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label small mb-0">Komponen barang</label>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="tambah-komponen">Tambah komponen</button>
                                </div>
                                <p class="form-text mt-0">Jika ada komponen, status kelengkapan barang mengikuti komponen: lengkap hanya bila semuanya lengkap.</p>
                                <div id="daftar-komponen" class="d-flex flex-column gap-2">
                                    <?php foreach ($komponenEdit as $komponen): ?>
                                        <div class="row g-2 komponen-baris">
                                            <div class="col-md-5">
                                                <input type="text" name="komponen_nama[]" class="form-control form-control-sm" maxlength="160" placeholder="Nama komponen" value="<?= htmlspecialchars((string) $komponen['nama']) ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <select name="komponen_status[]" class="form-select form-select-sm">
                                                    <?php foreach (inventaris_barang_status_options() as $opt): ?>
                                                        <option value="<?= htmlspecialchars($opt) ?>"<?= (string) $komponen['status'] === $opt ? ' selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <input type="text" name="komponen_catatan[]" class="form-control form-control-sm" maxlength="255" placeholder="Catatan" value="<?= htmlspecialchars((string) ($komponen['catatan'] ?? '')) ?>">
                                            </div>
                                            <div class="col-md-1">
                                                <button type="button" class="btn btn-sm btn-outline-danger w-100 hapus-komponen">Hapus</button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="col-12">
                                <input type="hidden" name="is_aktif" value="0">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_aktif" value="1" id="is_aktif"<?= !is_array($edit) || (int) ($edit['is_aktif'] ?? 1) === 1 ? ' checked' : '' ?>>
                                    <label class="form-check-label" for="is_aktif">Barang aktif</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-success"><?= $edit ? 'Simpan perubahan' : 'Simpan dan buat stiker' ?></button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h5 mb-0">Daftar barang</h2>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-sm btn-outline-success" href="<?= htmlspecialchars(app_href('/inventaris/import.php')) ?>"><i class="fa-solid fa-file-excel me-1"></i>Impor Excel</a>
                <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(app_href('/inventaris/kode.php')) ?>">Atur kode sheet</a>
                <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars(app_href('/inventaris/scan.php')) ?>"><i class="fa-solid fa-qrcode me-1"></i>Pindai barang</a>
            </div>
        </div>
        <form method="get" class="row g-2 align-items-end mb-3">
            <div class="col-md-4">
                <label class="form-label small">Cari</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= htmlspecialchars($filter['q']) ?>" placeholder="Nama, kode, lokasi, asal">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Kelengkapan</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach (inventaris_barang_status_options() as $opt): ?>
                        <option value="<?= htmlspecialchars($opt) ?>"<?= $filter['status'] === $opt ? ' selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Status barang</label>
                <select name="status_pakai" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach (inventaris_barang_status_pakai_options() as $opt): ?>
                        <option value="<?= htmlspecialchars($opt) ?>"<?= $filter['status_pakai'] === $opt ? ' selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Kondisi</label>
                <select name="kondisi" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach (inventaris_barang_kondisi_options() as $opt): ?>
                        <option value="<?= htmlspecialchars($opt) ?>"<?= $filter['kondisi'] === $opt ? ' selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <div class="form-check mt-4">
                    <input class="form-check-input" type="checkbox" name="nonaktif" value="1" id="nonaktif"<?= $filter['nonaktif'] === '1' ? ' checked' : '' ?>>
                    <label class="form-check-label small" for="nonaktif">Termasuk nonaktif</label>
                </div>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-sm btn-primary">Terapkan</button>
            </div>
        </form>

        <form id="form-cetak-label" method="post" action="<?= htmlspecialchars(app_href('/inventaris/label.php')) ?>"></form>
        <div class="d-flex justify-content-end mb-2">
            <button type="submit" class="btn btn-sm btn-outline-secondary" form="form-cetak-label">Stiker terpilih</button>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-striped align-middle">
                <thead>
                    <tr>
                        <th style="width:2rem;"><input type="checkbox" id="pilih-semua-barang" aria-label="Pilih semua"></th>
                        <th>Barang</th>
                        <th>Lokasi</th>
                        <th>Status</th>
                        <th>Kondisi</th>
                        <th>Kelengkapan</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $rowId = (int) $row['id'];
                        $editHref = app_href('/inventaris/index.php') . '?' . http_build_query($qsKeep + ['edit' => $rowId]);
                        $bolehTambahKomponen = trim((string) ($row['kode_induk'] ?? '')) === '';
                        $komponenHref = app_href('/inventaris/index.php') . '?' . http_build_query($qsKeep + ['induk_id' => $rowId]);
                        ?>
                        <tr>
                            <td><input type="checkbox" name="ids[]" value="<?= $rowId ?>" form="form-cetak-label" class="pilih-barang" aria-label="Pilih <?= htmlspecialchars((string) $row['nama']) ?>"></td>
                            <td>
                                <div class="fw-semibold"><?= htmlspecialchars((string) $row['nama']) ?></div>
                                <div class="small text-muted"><?= htmlspecialchars((string) $row['kode']) ?> · <?= htmlspecialchars((string) $row['kategori']) ?><?= (int) $row['is_aktif'] === 1 ? '' : ' · nonaktif' ?></div>
                                <?php if (trim((string) ($row['kode_induk'] ?? '')) !== ''): ?>
                                    <div class="small text-muted">Induk: <?= htmlspecialchars((string) $row['kode_induk']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?= htmlspecialchars((string) ($row['lokasi'] ?: '—')) ?>
                                <?php if ((string) ($row['asal_barang'] ?? '') !== ''): ?>
                                    <div class="text-muted">Asal: <?= htmlspecialchars((string) $row['asal_barang']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= inventaris_barang_badge_status_pakai((string) ($row['status_barang'] ?? 'Tersedia')) ?>"><?= htmlspecialchars((string) ($row['status_barang'] ?? 'Tersedia')) ?></span></td>
                            <td><span class="badge <?= inventaris_barang_badge_kondisi((string) $row['kondisi']) ?>"><?= htmlspecialchars((string) $row['kondisi']) ?></span></td>
                            <td>
                                <span class="badge <?= inventaris_barang_badge_status((string) $row['status_kelengkapan']) ?>"><?= htmlspecialchars((string) $row['status_kelengkapan']) ?></span>
                                <?php if ((int) ($row['komponen_total'] ?? 0) > 0): ?>
                                    <div class="small text-muted"><?= (int) $row['komponen_lengkap'] ?>/<?= (int) $row['komponen_total'] ?> komponen</div>
                                <?php endif; ?>
                                <?php if ((string) ($row['tanggal_cek'] ?? '') !== ''): ?>
                                    <div class="small text-muted"><?= htmlspecialchars(app_format_tanggal_id((string) $row['tanggal_cek'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(app_href('/inventaris/label.php?id=' . $rowId)) ?>">Stiker</a>
                                <?php if ($bolehTambahKomponen): ?>
                                    <a class="btn btn-sm btn-outline-success" href="<?= htmlspecialchars($komponenHref) ?>">+ Komponen</a>
                                <?php endif; ?>
                                <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars($editHref) ?>">Ubah</a>
                                <form method="post" class="d-inline" onsubmit="return confirm('Hapus barang ini beserta riwayat pengecekannya?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $rowId ?>">
                                    <?php foreach ($qsKeep as $keepKey => $keepVal): ?>
                                        <input type="hidden" name="<?= htmlspecialchars((string) $keepKey) ?>" value="<?= htmlspecialchars((string) $keepVal) ?>">
                                    <?php endforeach; ?>
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?>
                        <tr><td colspan="7" class="text-muted">Belum ada data.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<template id="template-komponen">
    <div class="row g-2 komponen-baris">
        <div class="col-md-5">
            <input type="text" name="komponen_nama[]" class="form-control form-control-sm" maxlength="160" placeholder="Nama komponen">
        </div>
        <div class="col-md-3">
            <select name="komponen_status[]" class="form-select form-select-sm">
                <?php foreach (inventaris_barang_status_options() as $opt): ?>
                    <option value="<?= htmlspecialchars($opt) ?>"><?= htmlspecialchars($opt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <input type="text" name="komponen_catatan[]" class="form-control form-control-sm" maxlength="255" placeholder="Catatan">
        </div>
        <div class="col-md-1">
            <button type="button" class="btn btn-sm btn-outline-danger w-100 hapus-komponen">Hapus</button>
        </div>
    </div>
</template>
<script>
(function () {
    var master = document.getElementById('pilih-semua-barang');
    if (master) {
        master.addEventListener('change', function () {
            document.querySelectorAll('.pilih-barang').forEach(function (box) {
                box.checked = master.checked;
            });
        });
    }
    var daftar = document.getElementById('daftar-komponen');
    var template = document.getElementById('template-komponen');
    var tambah = document.getElementById('tambah-komponen');
    if (!daftar || !template || !tambah) return;
    tambah.addEventListener('click', function () {
        daftar.appendChild(template.content.cloneNode(true));
    });
    daftar.addEventListener('click', function (event) {
        var btn = event.target.closest('.hapus-komponen');
        if (!btn) return;
        var row = btn.closest('.komponen-baris');
        if (row) row.remove();
    });
    if (!daftar.children.length) {
        daftar.appendChild(template.content.cloneNode(true));
    }
})();
(function () {
    var loc = document.getElementById('kode_lokasi');
    var cat = document.getElementById('kode_kategori');
    var seq = document.getElementById('nomor_urut');
    var preview = document.getElementById('kode-pratinjau');
    if (!loc || !cat || !seq || !preview) return;
    var peta = <?= json_encode($petaUrut, JSON_UNESCAPED_UNICODE) ?>;
    var asalLok = <?= json_encode($sheetEdit['lokasi']) ?>;
    var asalKat = <?= json_encode($sheetEdit['kategori']) ?>;
    var asalUrut = <?= json_encode($sheetEdit['urut']) ?>;
    var kodeAwal = <?= json_encode($kodePratinjau) ?>;
    var sedangUbah = <?= $edit ? 'true' : 'false' ?>;
    var urutManual = false;
    var digitUrut = <?= (int) inventaris_barang_digit_urut($pdo) ?>;
    function pad(n) {
        var teks = String(n);
        while (teks.length < digitUrut) teks = '0' + teks;
        return teks;
    }
    function susun() {
        var urut = String(seq.value || '').trim().toUpperCase();
        if (/^\d+$/.test(urut)) urut = pad(urut);
        if (!loc.value && !cat.value && !urut) {
            preview.textContent = kodeAwal || '—';
            return;
        }
        var bagian = [loc.value, cat.value, urut].filter(Boolean);
        preview.textContent = bagian.length ? bagian.join('-') : (kodeAwal || '—');
    }
    function sarankanUrut() {
        if (urutManual) {
            susun();
            return;
        }
        if (sedangUbah && loc.value === asalLok && cat.value === asalKat) {
            seq.value = asalUrut;
            susun();
            return;
        }
        if (!loc.value || !cat.value) {
            susun();
            return;
        }
        var terakhir = peta[loc.value + '|' + cat.value] || 0;
        seq.value = pad(terakhir + 1);
        susun();
    }
    seq.addEventListener('input', function () {
        urutManual = String(seq.value || '').trim() !== '';
        susun();
    });
    loc.addEventListener('change', sarankanUrut);
    cat.addEventListener('change', sarankanUrut);
    susun();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
