<?php

declare(strict_types=1);

/**
 * Ringkasan sesi tanpa jendela petugas. Kosong bila saklar mati.
 *
 * @var PDO $pdo
 * @var string $tanggal
 */
if (!isset($pdo) || !$pdo instanceof PDO) {
    return;
}
if (!function_exists('sesi_presensi_jendela_wajib')) {
    require_once __DIR__ . '/../../helpers/sesi_presensi.php';
}
if (!sesi_presensi_jendela_wajib($pdo)) {
    return;
}
$tanggalRingkas = isset($tanggal) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $tanggal) ? (string) $tanggal : date('Y-m-d');
if (sesi_presensi_rekap_pakai_jam_jadwal($pdo, $tanggalRingkas)) {
    ?>
    <div class="alert alert-light border small mb-3">ALPA pada tanggal ini dihitung dengan aturan jam jadwal. Angka itu tetap tampil dan barisnya tidak dihapus.</div>
    <?php
    return;
}
$ringkasSesi = sesi_presensi_ringkasan_tidak_tercatat($pdo, $tanggalRingkas);
if (empty($ringkasSesi['siap'])) {
    return;
}
?>
<div class="card shadow-sm border-0 mb-3">
    <div class="card-body py-3">
        <h2 class="h6 mb-1">Sesi tidak tercatat</h2>
        <p class="text-muted small mb-2"><?= htmlspecialchars($tanggalRingkas) ?> · <?= (int) ($ringkasSesi['jumlah'] ?? 0) ?> slot tanpa jendela petugas. Slot ini tidak menjadi ALPA.</p>
        <?php if (($ringkasSesi['baris'] ?? []) === []): ?>
            <p class="small mb-0">Semua slot hari ini punya sesi.</p>
        <?php else: ?>
            <ul class="list-group list-group-flush">
                <?php foreach ($ringkasSesi['baris'] as $baris): ?>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span><?= htmlspecialchars(($baris['petugas_nama'] ?? '') !== '' ? (string) $baris['petugas_nama'] : 'Tanpa petugas tetap') ?></span>
                        <span class="badge text-bg-secondary"><?= (int) ($baris['jumlah'] ?? 0) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
