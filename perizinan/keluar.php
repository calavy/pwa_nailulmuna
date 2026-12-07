<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/izin_alur.php';
require_once __DIR__ . '/../helpers/santri_operasional.php';
require_once __DIR__ . '/../helpers/santri_list_sort.php';

require_roles(['admin', 'pengurus', 'petugas_absensi']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ids = array_map('intval', (array) ($_POST['santri_id'] ?? []));
    $hasil = izin_alur_ajukan_keluar($pdo, $ids, $_POST, (int) ($_SESSION['user']['id'] ?? 0));
    set_flash($hasil['ok'] ? 'success' : 'error', (string) $hasil['message']);
    header('Location: ' . app_href($hasil['ok'] ? '/perizinan/saringan.php' : '/perizinan/keluar.php'));
    exit;
}

$sqlAktif = santri_sql_aktif_only('s');
$santriList = $pdo->query('SELECT id, nama_santri, nis, tingkatan FROM santri s WHERE ' . $sqlAktif . ' ORDER BY ' . santri_list_order_sql('s'))->fetchAll(PDO::FETCH_ASSOC) ?: [];
$jadwal = trim((string) app_setting($pdo, 'izin_jadwal_belanja', ''));
$hariIni = izin_alur_hari_dalam_jadwal_belanja($pdo, date('Y-m-d'));
$bolehKhusus = izin_alur_boleh_alasan_khusus();

$pageTitle = 'Izin keluar asrama';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="<?= htmlspecialchars(app_href('/perizinan/hub.php')) ?>">Perizinan</a></p>
    <h1 class="h4 mb-1">Izin keluar asrama</h1>
    <p class="text-muted mb-0">Diajukan pengurus, wajib ada penanggung jawab. Petugas menyaring syarat alpa. Pengasuh hanya menerima ringkasan.</p>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <p class="small mb-2">Jadwal keperluan pribadi (belanja): <strong><?= $jadwal !== '' ? htmlspecialchars($jadwal) : 'belum diisi' ?></strong>.</p>
        <p class="small text-muted mb-0">
            <?php if ($hariIni): ?>
                Hari ini masuk jadwal. Keperluan pribadi boleh diajukan berombongan dan dikawal satu pengurus.
            <?php elseif ($bolehKhusus): ?>
                Di luar jadwal. Petugas dapat mengajukan keperluan pribadi hanya dengan alasan khusus.
            <?php else: ?>
                Di luar jadwal. Pengurus tidak dapat mengajukan keperluan pribadi. Minta petugas bila ada alasan khusus.
            <?php endif; ?>
        </p>
    </div>
</div>

<form method="post" class="card shadow-sm">
    <div class="card-body row g-3">
        <div class="col-12">
            <label class="form-label">Santri</label>
            <select class="form-select" name="santri_id[]" multiple required size="8">
                <?php foreach ($santriList as $s): ?>
                    <option value="<?= (int) $s['id'] ?>"><?= htmlspecialchars((string) $s['nama_santri']) ?> · <?= htmlspecialchars((string) ($s['tingkatan'] ?? '-')) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="form-text">Tugas kelas atau tugas pondok boleh satu santri. Keperluan pribadi minimal dua santri.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label">Jenis</label>
            <select class="form-select" name="keluar_jenis" required>
                <option value="tugas_kelas">Tugas kelas</option>
                <option value="tugas_pondok">Tugas pondok</option>
                <option value="keperluan_pribadi">Keperluan pribadi (belanja)</option>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label">Penanggung jawab</label>
            <input type="text" class="form-control" name="penanggung_jawab" required maxlength="120" value="<?= htmlspecialchars((string) ($_SESSION['user']['nama'] ?? '')) ?>" placeholder="Pengurus yang mengawal">
        </div>
        <div class="col-md-3">
            <label class="form-label">Mulai</label>
            <input type="date" class="form-control" name="tanggal_mulai" required value="<?= date('Y-m-d') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">Selesai</label>
            <input type="date" class="form-control" name="tanggal_selesai" required value="<?= date('Y-m-d') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">Jam mulai</label>
            <input type="text" class="form-control" name="jam_mulai" required value="08:00" <?= app_time_input_attrs() ?>>
        </div>
        <div class="col-md-3">
            <label class="form-label">Jam selesai</label>
            <input type="text" class="form-control" name="jam_selesai" required value="16:00" <?= app_time_input_attrs() ?>>
        </div>
        <div class="col-md-6">
            <label class="form-label">Tujuan</label>
            <input type="text" class="form-control" name="tujuan" required maxlength="255" placeholder="Misalnya belanja keperluan kelas">
        </div>
        <div class="col-md-6">
            <label class="form-label">Alasan</label>
            <input type="text" class="form-control" name="alasan" maxlength="500" placeholder="Keperluan tugas atau belanja">
        </div>
        <div class="col-12">
            <label class="form-label">Alasan khusus (di luar jadwal belanja)</label>
            <textarea class="form-control" name="alasan_khusus" rows="2" maxlength="500" placeholder="Wajib diisi petugas jika keperluan pribadi di luar jadwal"></textarea>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-primary">Ajukan ke saringan petugas</button>
        </div>
    </div>
</form>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
