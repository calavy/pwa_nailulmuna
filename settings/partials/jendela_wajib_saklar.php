<?php

declare(strict_types=1);

/**
 * Saklar scan lewat jendela petugas. Hanya disertakan untuk admin.
 *
 * @var PDO $pdo
 */
$saklarHidup = function_exists('sesi_presensi_jendela_wajib') && sesi_presensi_jendela_wajib($pdo);
$diubahOleh = trim((string) app_setting($pdo, 'presensi_jendela_wajib_diubah_oleh', ''));
$diubahPada = trim((string) app_setting($pdo, 'presensi_jendela_wajib_diubah_pada', ''));
$berlakuSejak = trim((string) app_setting($pdo, 'presensi_jendela_berlaku_sejak', ''));
?>
<div class="card shadow-sm border-0 mb-3">
    <div class="card-body">
        <h2 class="h6 mb-2">Jendela presensi</h2>
        <form method="post" class="d-flex flex-column gap-2">
            <input type="hidden" name="action" value="simpan_jendela_wajib">
            <input type="hidden" name="presensi_jendela_wajib" value="0">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="presensi_jendela_wajib" id="presensi-jendela-wajib" value="1" <?= $saklarHidup ? 'checked' : '' ?>>
                <label class="form-check-label" for="presensi-jendela-wajib">Wajib buka jendela sebelum scan</label>
            </div>
            <p class="text-warning small mb-0">Jika hidup, scan ditolak bila petugas belum membuka jendela. Syarat izin menghitung ALPA mulai hari berikutnya, supaya ALPA aturan jam jadwal pada hari saklar dihidupkan tidak ikut terhitung. Mematikan lalu menghidupkan lagi mengganti tanggal itu dengan hari berikutnya yang baru; ALPA sebelumnya tetap tersimpan, tetapi tidak masuk hitungan.</p>
            <?php if ($berlakuSejak !== ''): ?>
                <p class="text-muted small mb-0">Tanggal mulai tersimpan: <?= htmlspecialchars($berlakuSejak) ?>. <?= $saklarHidup ? 'Sedang dipakai.' : 'Tidak dipakai selama saklar mati.' ?></p>
            <?php endif; ?>
            <?php if ($diubahPada !== ''): ?>
                <p class="text-muted small mb-0">Terakhir diubah <?= htmlspecialchars($diubahOleh !== '' ? $diubahOleh : 'admin') ?> pada <?= htmlspecialchars($diubahPada) ?>.</p>
            <?php endif; ?>
            <div>
                <button type="submit" class="btn btn-primary btn-sm">Simpan saklar</button>
            </div>
        </form>
    </div>
</div>
