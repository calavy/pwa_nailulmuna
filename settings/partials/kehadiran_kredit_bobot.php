<?php

declare(strict_types=1);

/**
 * Kartu uji coba bobot persentase kehadiran sistem kredit.
 * Hanya super admin. Tidak mengubah rumus rekap resmi.
 *
 * @var PDO $pdo
 */
if (!isset($pdo) || !($pdo instanceof PDO) || !function_exists('is_super_admin') || !is_super_admin()) {
    return;
}
require_once __DIR__ . '/../../helpers/penilaian_kehadiran_kredit.php';
$bobotKredit = penilaian_kehadiran_kredit_bobot($pdo);
?>
<form method="post" class="card shadow-sm mb-4">
    <div class="card-body py-3">
        <h2 class="h6 mb-2">Uji coba persentase kehadiran (sistem kredit)</h2>
        <input type="hidden" name="action" value="save_kehadiran_kredit_bobot">
        <p class="small text-muted mb-3">
            Bobot pecahan 0–1 untuk rumus uji coba. Rekap resmi, rekap PKPPS, dan rekap per kegiatan tidak memakai angka ini.
            Hasil hitungan bisa dicek di
            <a href="<?= htmlspecialchars(app_href('/rekap/uji_persen_kredit.php')) ?>">halaman uji persentase kredit</a>.
        </p>
        <div class="row g-2 mb-3">
            <div class="col">
                <label class="form-label small mb-0" for="kreditBobotHadir">Hadir (H)</label>
                <input type="number" class="form-control form-control-sm" id="kreditBobotHadir" name="kehadiran_kredit_bobot_hadir" min="0" max="1" step="0.01" value="<?= htmlspecialchars(number_format((float) $bobotKredit['hadir'], 2, '.', '')) ?>" required>
            </div>
            <div class="col">
                <label class="form-label small mb-0" for="kreditBobotTelat">Telat (T)</label>
                <input type="number" class="form-control form-control-sm" id="kreditBobotTelat" name="kehadiran_kredit_bobot_telat" min="0" max="1" step="0.01" value="<?= htmlspecialchars(number_format((float) $bobotKredit['telat'], 2, '.', '')) ?>" required>
            </div>
            <div class="col">
                <label class="form-label small mb-0" for="kreditBobotSakit">Sakit (S)</label>
                <input type="number" class="form-control form-control-sm" id="kreditBobotSakit" name="kehadiran_kredit_bobot_sakit" min="0" max="1" step="0.01" value="<?= htmlspecialchars(number_format((float) $bobotKredit['sakit'], 2, '.', '')) ?>" required>
            </div>
            <div class="col">
                <label class="form-label small mb-0" for="kreditBobotIzin">Izin (I)</label>
                <input type="number" class="form-control form-control-sm" id="kreditBobotIzin" name="kehadiran_kredit_bobot_izin" min="0" max="1" step="0.01" value="<?= htmlspecialchars(number_format((float) $bobotKredit['izin'], 2, '.', '')) ?>" required>
            </div>
            <div class="col">
                <label class="form-label small mb-0" for="kreditBobotAlpa">Alpa (A)</label>
                <input type="number" class="form-control form-control-sm" id="kreditBobotAlpa" name="kehadiran_kredit_bobot_alpa" min="0" max="1" step="0.01" value="<?= htmlspecialchars(number_format((float) $bobotKredit['alpa'], 2, '.', '')) ?>" required>
            </div>
        </div>
        <p class="small text-muted mb-2"><?= htmlspecialchars(penilaian_kehadiran_kredit_rumus($pdo)) ?>. N.HARI = jumlah slot kegiatan terhitung.</p>
        <button type="submit" class="btn btn-sm btn-outline-primary">Simpan bobot kredit</button>
    </div>
</form>
