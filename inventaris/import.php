<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/excel.php';
require_once __DIR__ . '/../helpers/inventaris_barang.php';
require_once __DIR__ . '/../helpers/user_permissions.php';

migrate_inventaris_barang_permission($pdo);
require_roles(['admin', 'pengurus']);
ensure_inventaris_barang_tables($pdo);

if (($_GET['template'] ?? '') === 'xlsx') {
    send_xlsx_download(
        'template_impor_kelengkapan_barang.xlsx',
        inventaris_barang_import_template_baris(),
        'Kelengkapan Barang'
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['file_import']) || !is_array($_FILES['file_import']) || (int) ($_FILES['file_import']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        set_flash('error', 'File impor tidak valid.');
        header('Location: ' . app_href('/inventaris/import.php'));
        exit;
    }

    $nama = (string) ($_FILES['file_import']['name'] ?? '');
    $tmp = (string) ($_FILES['file_import']['tmp_name'] ?? '');
    try {
        $hasil = inventaris_barang_import_file($pdo, $nama, $tmp);
        $pesan = inventaris_barang_import_pesan($hasil);
        set_flash($pesan['jenis'], $pesan['pesan']);
    } catch (Throwable $e) {
        set_flash('error', 'Impor gagal: ' . $e->getMessage());
    }

    header('Location: ' . app_href('/inventaris/import.php'));
    exit;
}

$pageTitle = 'Impor Barang';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="<?= htmlspecialchars(app_href('/menu/menu_hub.php?id=menu-grp-santri')) ?>">SDM</a></p>
    <h1 class="h4 mb-1">Impor kelengkapan barang</h1>
    <p class="text-muted mb-0">Unggah Excel atau CSV. Barang baru ditambahkan. Barang yang kodenya sudah ada diperbarui.</p>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <form method="post" enctype="multipart/form-data" class="row g-3">
            <div class="col-md-8">
                <label class="form-label" for="file_import">File .xlsx atau .csv</label>
                <input id="file_import" type="file" class="form-control" name="file_import" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required>
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <button class="btn btn-success w-100">Impor sekarang</button>
            </div>
        </form>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <a class="btn btn-outline-success btn-sm" href="<?= htmlspecialchars(app_href('/inventaris/import.php?template=xlsx')) ?>">
                <i class="fa-solid fa-file-excel me-1"></i>Unduh template Excel
            </a>
            <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(app_href('/inventaris/index.php')) ?>">Kembali ke daftar</a>
        </div>
        <hr>
        <h2 class="h6">Kolom</h2>
        <p class="mb-2">Wajib: <code>kode_lokasi</code>, <code>kode_kategori</code>, dan <code>nama</code>. Kode lokasi dan kategori harus sudah ada di setelan kode sheet.</p>
        <p class="mb-2"><code>nomor_urut</code> boleh kosong untuk barang baru; nomor berikutnya diisi otomatis. Untuk memperbarui barang yang sudah ada, isi nomor urut yang sama. Kode disusun <code>LOKASI-KATEGORI-URUT</code>.</p>
        <p class="small text-muted mb-2">Kolom lain: <code><?= htmlspecialchars(implode(', ', inventaris_barang_import_kolom())) ?></code></p>
        <ul class="small mb-0">
            <li>Status barang: <?= htmlspecialchars(implode(', ', inventaris_barang_status_pakai_options())) ?>. Kosong menjadi Tersedia.</li>
            <li>Kondisi: <?= htmlspecialchars(implode(', ', inventaris_barang_kondisi_options())) ?>. Kosong menjadi Baik.</li>
            <li>Kelengkapan: <?= htmlspecialchars(implode(', ', inventaris_barang_status_options())) ?>. Kosong menjadi Lengkap.</li>
            <li><code>aktif</code> kosong atau 1 berarti aktif. Isi 0 atau nonaktif untuk menonaktifkan.</li>
            <li><code>tanggal_cek</code> memakai bentuk 2026-11-28 atau 28/11/2026.</li>
            <li><code>komponen</code> memakai bentuk <code>nama|status|catatan; nama|status</code>. Kolom kosong saat perbarui tidak menghapus komponen yang sudah ada.</li>
            <li>Kolom yang tidak ada di file tidak menimpa data lama. Dua baris berkode sama: baris terakhir yang dipakai.</li>
        </ul>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
