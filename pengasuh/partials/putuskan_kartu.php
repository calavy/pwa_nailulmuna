<?php

declare(strict_types=1);

/**
 * Kartu Putuskan — individu.
 *
 * @var PDO $pdo
 * @var array<string, mixed> $iz
 * @var array<string, mixed> $alpaCek
 * @var string $izinAksiHref
 */

if (!function_exists('pengasuh_putuskan_status_alpa')) {
    require_once __DIR__ . '/../../helpers/pengasuh_putuskan_ui.php';
}

$nama = (string) ($iz['nama_santri'] ?? '');
$tingkat = trim((string) ($iz['tingkatan'] ?? '')) ?: '—';
$jenisLabel = pengasuh_putuskan_jenis_label($pdo, $iz);
$hariIzin = pengasuh_putuskan_hari_diajukan($iz);
$saranHari = (int) ($iz['petugas_saran_hari'] ?? 0);
$alasanSatu = pengasuh_putuskan_alasan_satu_kalimat($iz);
$statusAlpa = pengasuh_putuskan_status_alpa($pdo, $iz, $alpaCek);
$petugasNama = trim((string) ($iz['petugas_nama'] ?? ''));
$catatanPetugas = trim((string) ($iz['petugas_catatan'] ?? ''));
$alasanPenanda = trim((string) ($iz['alasan_penanda'] ?? ''));
$alpaCount = (int) ($alpaCek['alpa_count'] ?? 0);
$alpaHari = (int) ($alpaCek['hari'] ?? 0);
$alpaMsg = trim((string) ($alpaCek['message'] ?? ''));
$attention = $statusAlpa !== 'terpenuhi' || (!empty($alpaCek['subject']) && empty($alpaCek['allowed']));
$izTanggal = app_format_izin_rentang(
    (string) ($iz['tanggal_mulai'] ?? ''),
    (string) ($iz['tanggal_selesai'] ?? ''),
    substr((string) ($iz['jam_mulai'] ?? ''), 0, 5),
    substr((string) ($iz['jam_selesai'] ?? ''), 0, 5)
);
$hariTeks = $hariIzin . ' hari';
if ($saranHari > 0) {
    $hariTeks .= ' (saran petugas: ' . $saranHari . ' hari)';
}
$badgeClass = $statusAlpa === 'terpenuhi' ? 'pg-putuskan-badge--ok' : 'pg-putuskan-badge--warn';
?>
<article class="pg-putuskan-card pg-izin-card<?= $attention ? ' pg-putuskan-card--attention' : '' ?>">
    <div class="pg-putuskan-card__head" data-pg-putuskan-toggle role="button" tabindex="0" aria-expanded="false">
        <h2 class="pg-putuskan-card__title"><?= htmlspecialchars($nama) ?></h2>
        <p class="pg-putuskan-card__sub"><?= htmlspecialchars($tingkat) ?> · <?= htmlspecialchars($jenisLabel) ?></p>
        <ul class="pg-putuskan-answers">
            <li>
                <span class="pg-putuskan-answers__k">Berapa hari</span>
                <?= htmlspecialchars($hariTeks) ?>
            </li>
            <li>
                <span class="pg-putuskan-answers__k">Alasan</span>
                <?= htmlspecialchars($alasanSatu) ?>
            </li>
            <li>
                <span class="pg-putuskan-answers__k">Syarat alpa</span>
                <span class="pg-putuskan-badge <?= $badgeClass ?>"><?= htmlspecialchars($statusAlpa) ?></span>
            </li>
        </ul>
        <p class="pg-putuskan-filter">
            Disaring oleh <?= htmlspecialchars($petugasNama !== '' ? $petugasNama : 'petugas') ?>
        </p>
    </div>

    <div class="pg-putuskan-actions pg-putuskan-actions--hari">
        <?php foreach ([3, 2, 1] as $hariTombol): ?>
            <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-hari-form">
                <input type="hidden" name="action" value="setujui_pengasuh">
                <input type="hidden" name="izin_id" value="<?= (int) ($iz['id'] ?? 0) ?>">
                <input type="hidden" name="hari" value="<?= $hariTombol ?>">
                <button type="submit" class="btn pg-putuskan-btn pg-putuskan-btn--ok<?= $saranHari === $hariTombol ? ' pg-putuskan-btn--saran' : '' ?>">
                    Setujui <?= $hariTombol ?> hari<?= $saranHari === $hariTombol ? ' ★' : '' ?>
                </button>
            </form>
        <?php endforeach; ?>
        <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-tolak-form" data-confirm="Tolak permohonan izin ini?">
            <input type="hidden" name="action" value="tolak_pengasuh">
            <input type="hidden" name="izin_id" value="<?= (int) ($iz['id'] ?? 0) ?>">
            <button type="submit" class="btn pg-putuskan-btn pg-putuskan-btn--no">Tolak</button>
        </form>
    </div>

    <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-setujui-form d-inline"
        <?= perizinan_pengasuh_setujui_form_attrs($pdo, $iz, $nama, $izTanggal, $alpaCek) ?>>
        <input type="hidden" name="action" value="setujui_pengasuh">
        <input type="hidden" name="izin_id" value="<?= (int) ($iz['id'] ?? 0) ?>">
        <input type="hidden" name="ubah_jadwal" value="1">
        <button type="submit" class="btn btn-link pg-putuskan-ubah px-0">Ubah jadwal</button>
    </form>

    <div class="pg-putuskan-detail">
        <p class="mb-2"><strong>Jadwal diajukan:</strong> <?= htmlspecialchars($izTanggal !== '' ? $izTanggal : '—') ?></p>
        <p class="mb-2">
            <strong>Riwayat alpa:</strong>
            <?php if (!empty($alpaCek['subject'])): ?>
                <?= (int) $alpaCount ?> alpa
                <?php if ($alpaHari > 0): ?> dalam <?= (int) $alpaHari ?> hari terakhir<?php endif; ?>.
                <?php if ($alpaMsg !== ''): ?>
                    <?= htmlspecialchars($alpaMsg) ?>
                <?php endif; ?>
            <?php else: ?>
                Tidak dihitung untuk jenis izin ini (misalnya sakit).
            <?php endif; ?>
        </p>
        <?php if ($catatanPetugas !== ''): ?>
            <p class="mb-2"><strong>Catatan petugas:</strong> <?= htmlspecialchars($catatanPetugas) ?></p>
        <?php endif; ?>
        <?php if ($alasanPenanda !== ''): ?>
            <p class="mb-2"><strong>Catatan penanda:</strong> <?= htmlspecialchars($alasanPenanda) ?></p>
        <?php endif; ?>
        <p class="mb-0 text-muted">Foto rekomendasi kesehatan ditampilkan bila sudah tersedia di berkas izin (belum ada di kartu ini).</p>
    </div>
</article>
