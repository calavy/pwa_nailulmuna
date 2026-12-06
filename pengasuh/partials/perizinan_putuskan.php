<?php

declare(strict_types=1);

/**
 * Tampilan Putuskan untuk role kiai.
 *
 * @var list<array<string,mixed>> $rombonganPending
 * @var list<array<string,mixed>> $individuRows
 * @var list<array<string,mixed>> $munawibPending
 * @var array<int, array<string,mixed>> $izinAlpaMap
 * @var array<int, array<string,mixed>> $rombonganAnggotaTk
 * @var string $izinAksiHref
 * @var PDO $pdo
 */

require_once __DIR__ . '/../../helpers/pengasuh_putuskan_ui.php';

// Tertua di atas: query default DESC → balik untuk tampilan kiai.
$individuTampil = array_reverse($individuRows);
$kosong = $individuTampil === [] && $rombonganPending === [] && $munawibPending === [];
?>
<div class="pg-putuskan">
    <div id="pg-izin-flash" class="alert d-none mb-3" role="status"></div>

    <?php if ($kosong): ?>
        <div class="pg-putuskan__empty">Tidak ada yang perlu diputuskan</div>
    <?php else: ?>

        <?php if ($rombonganPending !== []): ?>
            <div class="pg-putuskan-section-label">Rombongan</div>
            <?php foreach ($rombonganPending as $rm):
                $rid = (int) $rm['id'];
                $rmRingkas = perizinan_alpa_pilih_rombongan($izinAlpaMap, $rm['izin_ids'] ?? []);
                $alpaCek = $rmRingkas['cek'];
                $blokirR = (int) $rmRingkas['blokir'];
                $rmJudul = 'Rombongan · ' . (int) $rm['jumlah'] . ' santri';
                $rmTanggal = app_format_izin_rentang(
                    (string) $rm['tanggal_mulai'],
                    (string) $rm['tanggal_selesai'],
                    substr((string) $rm['jam_mulai'], 0, 5),
                    substr((string) $rm['jam_selesai'], 0, 5)
                );
                $rmNote = $blokirR > 0
                    ? ($blokirR . ' dari ' . (int) $rm['jumlah'] . ' santri terhalang ALPA')
                    : '';
                $rmAlasan = trim((string) ($rm['alasan'] ?? ''));
                ?>
                <article class="pg-putuskan-card pg-izin-card pg-izin-card--rombongan<?= $blokirR > 0 ? ' pg-putuskan-card--attention' : '' ?>">
                    <h2 class="pg-putuskan-card__title"><?= htmlspecialchars($rmJudul) ?></h2>
                    <p class="pg-putuskan-card__sub"><?= htmlspecialchars($rmTanggal) ?><?= $rmAlasan !== '' ? ' · ' . htmlspecialchars($rmAlasan) : '' ?></p>
                    <?php
                    $anggotaGrouped = $rombonganAnggotaTk[$rid] ?? [];
                    require __DIR__ . '/../../includes/partials/perizinan_rombongan_tingkatan.php';
                    ?>
                    <div class="pg-putuskan-actions mt-3">
                        <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-setujui-form"
                            <?= perizinan_pengasuh_setujui_form_attrs($pdo, $rm, $rmJudul, $rmTanggal, $alpaCek, $rmNote !== '' ? ['data-alpa-rombongan-note' => $rmNote] : []) ?>>
                            <input type="hidden" name="action" value="setujui_rombongan_pengasuh">
                            <input type="hidden" name="rombongan_id" value="<?= $rid ?>">
                            <button type="submit" class="btn pg-putuskan-btn pg-putuskan-btn--ok pg-pengasuh-submit">Setujui</button>
                        </form>
                        <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-tolak-form" data-confirm="Tolak izin rombongan ini?">
                            <input type="hidden" name="action" value="tolak_rombongan_pengasuh">
                            <input type="hidden" name="rombongan_id" value="<?= $rid ?>">
                            <button type="submit" class="btn pg-putuskan-btn pg-putuskan-btn--no">Tolak</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($munawibPending !== []): ?>
            <div class="pg-putuskan-section-label">Munawib</div>
            <?php foreach ($munawibPending as $mp):
                $mpNama = (string) ($mp['nama_pembimbing'] ?? 'Pembimbing');
                $mpRentang = app_format_izin_rentang(
                    (string) ($mp['tanggal_mulai'] ?? ''),
                    (string) ($mp['tanggal_selesai'] ?? ''),
                    '',
                    ''
                );
                $mpMw = trim((string) ($mp['munawib_nama'] ?? ''));
                $mpAlasan = trim((string) ($mp['alasan'] ?? ''));
                ?>
                <article class="pg-putuskan-card pg-izin-card">
                    <h2 class="pg-putuskan-card__title"><?= htmlspecialchars($mpNama) ?></h2>
                    <p class="pg-putuskan-card__sub">
                        <?= htmlspecialchars($mpRentang) ?>
                        · <?= htmlspecialchars((string) ($mp['nama_kegiatan'] ?? 'Kegiatan')) ?>
                        → <?= htmlspecialchars($mpMw !== '' ? $mpMw : 'Belum dipilih') ?>
                    </p>
                    <?php if ($mpAlasan !== ''): ?>
                        <p class="mb-2"><?= htmlspecialchars($mpAlasan) ?></p>
                    <?php endif; ?>
                    <div class="pg-putuskan-actions">
                        <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-setujui-form">
                            <input type="hidden" name="action" value="setujui_munawib_pengasuh">
                            <input type="hidden" name="pengajuan_id" value="<?= (int) ($mp['id'] ?? 0) ?>">
                            <button type="submit" class="btn pg-putuskan-btn pg-putuskan-btn--ok">Setujui</button>
                        </form>
                        <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-tolak-form" data-confirm="Tolak pengajuan munawib ini?">
                            <input type="hidden" name="action" value="tolak_munawib_pengasuh">
                            <input type="hidden" name="pengajuan_id" value="<?= (int) ($mp['id'] ?? 0) ?>">
                            <button type="submit" class="btn pg-putuskan-btn pg-putuskan-btn--no">Tolak</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($individuTampil !== []): ?>
            <div class="pg-putuskan-section-label">Izin santri</div>
            <div class="pg-izin-list">
                <?php foreach ($individuTampil as $iz):
                    $alpaCek = $izinAlpaMap[(int) ($iz['id'] ?? 0)] ?? ['subject' => false, 'allowed' => true];
                    require __DIR__ . '/putuskan_kartu.php';
                endforeach; ?>
            </div>
        <?php endif; ?>

    <?php endif; ?>
</div>
