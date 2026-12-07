<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/izin_alur.php';

require_roles(['admin', 'pengurus', 'petugas_absensi', 'kiai']);

$laporan = izin_alur_laporan_petugas($pdo);

$pageTitle = 'Laporan petugas izin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="<?= htmlspecialchars(app_href('/perizinan/hub.php')) ?>">Perizinan</a></p>
    <h1 class="h4 mb-1">Laporan petugas</h1>
    <p class="text-muted mb-0">Satu baris per petugas: jumlah izin yang ia tangani, jumlah yang melewati batas syarat alpa, dan rata-rata hari.</p>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Petugas</th>
                    <th class="text-end">Diajukan</th>
                    <th class="text-end">Melewati syarat alpa</th>
                    <th class="text-end">Rata-rata hari</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($laporan === []): ?>
                    <tr><td colspan="4" class="text-muted text-center py-4">Belum ada izin yang ditangani petugas.</td></tr>
                <?php else: ?>
                    <?php foreach ($laporan as $baris): ?>
                        <tr>
                            <td><?= htmlspecialchars((string) ($baris['petugas_nama'] ?? '')) ?></td>
                            <td class="text-end"><?= (int) ($baris['jumlah_diajukan'] ?? 0) ?></td>
                            <td class="text-end"><?= (int) ($baris['jumlah_melewati'] ?? 0) ?></td>
                            <td class="text-end"><?= htmlspecialchars((string) ($baris['rata_hari'] ?? '0')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
