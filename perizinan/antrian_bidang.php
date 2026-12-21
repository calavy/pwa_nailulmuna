<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/izin_alur.php';
require_once __DIR__ . '/../helpers/izin_bidang.php';

require_roles(['admin', 'pengurus', 'pengasuh', 'kiai', 'petugas_absensi']);

izin_bidang_ensure($pdo);

$tahapBoleh = izin_bidang_tahap_yang_boleh_user();
if ($tahapBoleh === [] && !(function_exists('is_super_admin') && is_super_admin())) {
    http_response_code(403);
    echo 'Akses ditolak: akun belum memiliki peran bidang izin (Koordinator/A\'wan/Kabid/Pengasuh).';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $izinId = (int) ($_POST['izin_id'] ?? 0);
    $aksi = (string) ($_POST['aksi'] ?? '');
    if ($aksi === 'tolak') {
        $hasil = izin_bidang_tolak($pdo, $izinId, trim((string) ($_POST['catatan'] ?? '')));
    } else {
        $hasil = izin_bidang_setujui($pdo, $izinId, trim((string) ($_POST['catatan'] ?? '')));
    }
    set_flash($hasil['ok'] ? 'success' : 'error', (string) $hasil['message']);
    header('Location: ' . app_href('/perizinan/antrian_bidang.php'));
    exit;
}

$baris = izin_bidang_antrian_list($pdo, $tahapBoleh, 100);
$hubLabel = izin_bidang_hubungan_label();

$pageTitle = 'Antrian persetujuan bidang';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="<?= htmlspecialchars(app_href('/perizinan/hub.php')) ?>">Perizinan</a></p>
    <h1 class="h4 mb-1">Antrian persetujuan bidang</h1>
    <p class="text-muted mb-0">
        Izin sakit → Koordinator Kesehatan (fallback A'wan 6 jam).
        Izin selain sakit → Koordinator Ketertiban (fallback A'wan 6 jam).
        Eskalasi Kabid Asrama 12 jam. Izin tugas butuh Kabid. Pengasuh: darurat &amp; perpanjangan kedua.
        Tidak ada pemilihan sub asrama.
    </p>
    <?php if ($tahapBoleh !== []): ?>
        <p class="small text-muted mt-1 mb-0">Peran Anda: <?= htmlspecialchars(implode(', ', array_map('izin_bidang_label_tahap', $tahapBoleh))) ?></p>
    <?php endif; ?>
</div>

<?php if ($baris === []): ?>
    <div class="alert alert-light border">Tidak ada permohonan pada tahap yang menjadi wewenang Anda.</div>
<?php else: ?>
    <div class="d-flex flex-column gap-3">
        <?php foreach ($baris as $row):
            $tahap = (string) ($row['tahap_izin'] ?? '');
            $hari = (int) ($row['hari_diajukan'] ?? 0);
            if ($hari <= 0) {
                $hari = izin_alur_hitung_hari((string) ($row['tanggal_mulai'] ?? ''), (string) ($row['tanggal_selesai'] ?? ''));
            }
            $hub = (string) ($row['keluarga_inti_hubungan'] ?? '');
            $ulang = (int) ($row['keluarga_inti_ulang_1bln'] ?? 0) === 1;
            $pendingPerpanjang = trim((string) ($row['perpanjangan_pending_tgl'] ?? '')) !== '';
            ?>
            <article class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                        <div>
                            <div class="fw-semibold"><?= htmlspecialchars((string) ($row['nama_santri'] ?? '')) ?></div>
                            <div class="small text-muted"><?= htmlspecialchars((string) ($row['nis'] ?? '')) ?> · <?= htmlspecialchars((string) ($row['tingkatan'] ?? '')) ?></div>
                        </div>
                        <span class="badge text-bg-secondary align-self-start"><?= htmlspecialchars(izin_bidang_label_tahap($tahap)) ?></span>
                    </div>
                    <dl class="row small mb-2">
                        <dt class="col-5">Jenis</dt>
                        <dd class="col-7 mb-1"><?= htmlspecialchars((string) ($row['jenis_izin'] ?? '')) ?><?= $hari > 0 ? ' · ' . (int) $hari . ' hari' : '' ?></dd>
                        <dt class="col-5">Alasan</dt>
                        <dd class="col-7 mb-1"><?= htmlspecialchars(trim((string) ($row['alasan'] ?? '')) !== '' ? (string) $row['alasan'] : '—') ?></dd>
                        <?php if (trim((string) ($row['keluarga_inti_nama'] ?? '')) !== ''): ?>
                            <dt class="col-5">Keluarga inti</dt>
                            <dd class="col-7 mb-1">
                                <?= htmlspecialchars((string) $row['keluarga_inti_nama']) ?>
                                (<?= htmlspecialchars($hubLabel[$hub] ?? $hub) ?>)
                                <?php if ($ulang): ?>
                                    <span class="badge text-bg-warning">Ulang &lt;1 bulan</span>
                                <?php endif; ?>
                            </dd>
                        <?php endif; ?>
                        <?php if ($pendingPerpanjang): ?>
                            <dt class="col-5">Perpanjangan ke-2</dt>
                            <dd class="col-7 mb-1">
                                Sampai <?= htmlspecialchars((string) $row['perpanjangan_pending_tgl']) ?>
                                — <?= htmlspecialchars((string) ($row['perpanjangan_pending_alasan'] ?? '')) ?>
                            </dd>
                        <?php endif; ?>
                        <?php if (trim((string) ($row['izin_eskalasi_ke'] ?? '')) !== ''): ?>
                            <dt class="col-5">Eskalasi SLA</dt>
                            <dd class="col-7 mb-1"><?= htmlspecialchars(izin_bidang_label_tahap((string) $row['izin_eskalasi_ke'])) ?></dd>
                        <?php endif; ?>
                    </dl>
                    <?php if (trim((string) ($row['petugas_catatan'] ?? '')) !== ''): ?>
                        <p class="small mb-2">Catatan petugas: <?= htmlspecialchars((string) $row['petugas_catatan']) ?></p>
                    <?php endif; ?>
                    <form method="post" class="row g-2 align-items-end">
                        <input type="hidden" name="izin_id" value="<?= (int) $row['id'] ?>">
                        <div class="col-md-6">
                            <label class="form-label small mb-1">Catatan</label>
                            <input type="text" class="form-control form-control-sm" name="catatan" maxlength="500" placeholder="Catatan keputusan">
                        </div>
                        <div class="col-md-6 d-flex gap-2">
                            <button type="submit" class="btn btn-success btn-sm" name="aksi" value="setujui">Setujui</button>
                            <button type="submit" class="btn btn-outline-danger btn-sm" name="aksi" value="tolak">Tolak</button>
                        </div>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
