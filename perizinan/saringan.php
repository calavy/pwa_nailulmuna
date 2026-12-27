<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/izin_alur.php';
require_once __DIR__ . '/../helpers/user_kerabat_santri.php';

require_roles(['admin', 'pengurus', 'petugas_absensi']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $izinId = (int) ($_POST['izin_id'] ?? 0);
    $aksi = (string) ($_POST['aksi'] ?? '');
    if ($aksi === 'tolak') {
        $hasil = izin_alur_petugas_tolak($pdo, $izinId, trim((string) ($_POST['catatan'] ?? '')));
    } else {
        $hasil = izin_alur_petugas_teruskan(
            $pdo,
            $izinId,
            (int) ($_POST['saran_hari'] ?? 0),
            trim((string) ($_POST['catatan'] ?? ''))
        );
    }
    set_flash($hasil['ok'] ? 'success' : 'error', (string) $hasil['message']);
    header('Location: ' . app_href('/perizinan/saringan.php'));
    exit;
}

require_once __DIR__ . '/../helpers/izin_tahap_notif.php';
izin_tahap_proses_antrian($pdo, 100);
$baris = izin_alur_saringan_list($pdo, 100);
user_kerabat_ensure_schema($pdo);
$userLoginId = (int) ($_SESSION['user']['id'] ?? 0);

$pageTitle = 'Saringan petugas';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="<?= htmlspecialchars(app_href('/perizinan/hub.php')) ?>">Perizinan</a></p>
    <h1 class="h4 mb-1">Saringan petugas</h1>
    <p class="text-muted mb-0">
        Petugas menyaring syarat alpa (tidak dapat melewatinya). Setelah lolos, antre ke
        Koordinator Kesehatan (izin sakit) atau Koordinator Ketertiban (selain sakit) —
        tanpa pemilihan sub asrama.
        <a href="<?= htmlspecialchars(app_href('/perizinan/antrian_bidang.php')) ?>">Buka antrian bidang</a>.
    </p>
</div>

<?php if ($baris === []): ?>
    <div class="alert alert-light border">Tidak ada permohonan yang menunggu saringan.</div>
<?php else: ?>
    <div class="d-flex flex-column gap-3">
        <?php foreach ($baris as $row):
            $lolos = (int) ($row['melewati_syarat_alpa'] ?? 0) !== 1;
            $boleh = izin_alur_boleh_teruskan($row);
            $jalur = (string) ($row['jalur_izin'] ?? '');
            $hari = (int) ($row['hari_diajukan'] ?? 0);
            if ($hari <= 0) {
                $hari = izin_alur_hitung_hari((string) ($row['tanggal_mulai'] ?? ''), (string) ($row['tanggal_selesai'] ?? ''));
            }
            $jenisLabel = $jalur === 'keluar'
                ? izin_alur_label_keluar((string) ($row['keluar_jenis'] ?? ''))
                : 'Izin pulang';
            $khusus = (int) ($row['izin_khusus'] ?? 0) === 1;
            $kunciKerabat = user_kerabat_santri_terkait($pdo, $userLoginId, (int) ($row['santri_id'] ?? 0));
            ?>
            <article class="card shadow-sm">
                <div class="card-body">
                    <div class="fw-semibold"><?= htmlspecialchars((string) ($row['nama_santri'] ?? '')) ?></div>
                    <div class="small text-muted mb-2"><?= htmlspecialchars((string) ($row['nis'] ?? '')) ?> · <?= htmlspecialchars((string) ($row['tingkatan'] ?? '')) ?></div>
                    <dl class="row small mb-3">
                        <dt class="col-5">Izin</dt>
                        <dd class="col-7 mb-1"><?= (int) $hari ?> hari · <?= htmlspecialchars($jenisLabel) ?></dd>
                        <dt class="col-5">Alasan</dt>
                        <dd class="col-7 mb-1"><?= htmlspecialchars(trim((string) ($row['alasan'] ?? '')) !== '' ? (string) $row['alasan'] : '—') ?></dd>
                        <dt class="col-5">Syarat alpa</dt>
                        <dd class="col-7 mb-1"><?= $lolos ? 'lolos' : 'tidak lolos' ?></dd>
                    </dl>
                    <?php if (!$lolos && trim((string) ($row['alasan_penanda'] ?? '')) !== ''): ?>
                        <p class="small text-danger"><?= htmlspecialchars((string) $row['alasan_penanda']) ?></p>
                    <?php endif; ?>
                    <?php if (trim((string) ($row['penanggung_jawab_izin'] ?? '')) !== ''): ?>
                        <p class="small mb-2">Penanggung jawab: <?= htmlspecialchars((string) $row['penanggung_jawab_izin']) ?></p>
                    <?php endif; ?>
                    <?php if (trim((string) ($row['alasan_khusus'] ?? '')) !== ''): ?>
                        <p class="small mb-2">Alasan khusus: <?= htmlspecialchars((string) $row['alasan_khusus']) ?></p>
                    <?php endif; ?>
                    <?php if ($kunciKerabat): ?>
                        <div class="alert alert-warning small mb-0"><?= htmlspecialchars(user_kerabat_pesan_kunci()) ?></div>
                    <?php else: ?>
                    <form method="post" class="row g-2 align-items-end">
                        <input type="hidden" name="izin_id" value="<?= (int) $row['id'] ?>">
                        <?php if ($boleh): ?>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Saran hari<?= $khusus ? ' (wajib)' : '' ?></label>
                                <input type="number" class="form-control form-control-sm" name="saran_hari" min="1" max="30" value="<?= (int) $hari ?>" <?= $khusus ? 'required' : '' ?>>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small mb-1">Catatan petugas</label>
                                <input type="text" class="form-control form-control-sm" name="catatan" maxlength="500" placeholder="<?= $khusus ? 'Hasil pemeriksaan sie kesehatan' : 'Catatan saringan' ?>">
                            </div>
                            <div class="col-md-4 d-flex gap-2">
                                <button type="submit" class="btn btn-success btn-sm" name="aksi" value="teruskan"><?= $jalur === 'keluar' ? 'Loloskan ke Ketertiban' : 'Teruskan ke bidang' ?></button>
                                <button type="submit" class="btn btn-outline-danger btn-sm" name="aksi" value="tolak">Tolak</button>
                            </div>
                        <?php else: ?>
                            <div class="col-md-8">
                                <label class="form-label small mb-1">Alasan tolak</label>
                                <input type="text" class="form-control form-control-sm" name="catatan" maxlength="255" value="<?= htmlspecialchars((string) ($row['alasan_penanda'] ?? 'Tidak lolos syarat alpa')) ?>">
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-outline-danger btn-sm" name="aksi" value="tolak">Tolak</button>
                                <div class="form-text">Tidak bisa diteruskan. Petugas tidak melewati syarat alpa.</div>
                            </div>
                        <?php endif; ?>
                    </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
