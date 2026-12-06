<?php

declare(strict_types=1);

/**
 * Tampilan lama untuk admin/pengurus (bukan shell kiai).
 *
 * @var bool $isPengasuhOnly
 * @var list<array<string,mixed>> $rombonganPending
 * @var list<array<string,mixed>> $individuRows
 * @var list<array<string,mixed>> $munawibPending
 * @var array<int, array<string,mixed>> $izinAlpaMap
 * @var array<int, array<string,mixed>> $rombonganAnggotaTk
 * @var string $izinAksiHref
 * @var PDO $pdo
 */
?>
<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="<?= htmlspecialchars(app_href('/pengasuh/dashboard.php')) ?>">Pengasuh</a> · Perizinan</p>
    <h1 class="h4 mb-1">Persetujuan Izin</h1>
    <p class="text-muted mb-0">
        Setelah disetujui, izin langsung aktif (QR) — pengurus mencetak surat.
        <?php if (!$isPengasuhOnly): ?>
            <a href="<?= htmlspecialchars(app_href('/perizinan/index.php')) ?>">Modul perizinan pengurus</a>
        <?php endif; ?>
    </p>
</div>

<?php
$ringkasanKeluar = izin_alur_ringkasan_keluar($pdo, 7);
if ($ringkasanKeluar !== []):
?>
<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold">Ringkasan izin keluar</div>
    <div class="card-body">
        <p class="small text-muted">Izin keluar yang sudah lolos saringan petugas. Tidak perlu disetujui satu per satu.</p>
        <ul class="small mb-0">
            <?php foreach (array_slice($ringkasanKeluar, 0, 8) as $rk): ?>
                <li>
                    <?= htmlspecialchars((string) ($rk['nama_santri'] ?? '')) ?>
                    · <?= htmlspecialchars(izin_alur_label_keluar((string) ($rk['keluar_jenis'] ?? ''))) ?>
                    · <?= (int) ($rk['hari_diajukan'] ?? 1) ?> hari
                    <?php if (trim((string) ($rk['penanggung_jawab_izin'] ?? '')) !== ''): ?>
                        · PJ <?= htmlspecialchars((string) $rk['penanggung_jawab_izin']) ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>

<?php if ($rombonganPending !== []): ?>
<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold">Rombongan</div>
    <div class="card-body">
        <div class="pg-izin-list">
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
            $rmMeta = $rmTanggal;
            if ($rmAlasan !== '') {
                $rmMeta .= ' · ' . $rmAlasan;
            }
            ?>
            <article class="pg-izin-card pg-izin-card--rombongan">
                <div class="pg-izin-card__body">
                    <div class="fw-semibold"><?= htmlspecialchars($rmJudul) ?></div>
                    <div class="small text-muted pg-izin-card__meta"<?= $rmAlasan !== '' ? ' title="' . htmlspecialchars($rmMeta) . '"' : '' ?>><?= htmlspecialchars($rmMeta) ?></div>
                    <?php
                    $anggotaGrouped = $rombonganAnggotaTk[$rid] ?? [];
                    require __DIR__ . '/../../includes/partials/perizinan_rombongan_tingkatan.php';
                    ?>
                </div>
                <div class="pg-izin-card__actions">
                    <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-setujui-form"
                        <?= perizinan_pengasuh_setujui_form_attrs($pdo, $rm, $rmJudul, $rmTanggal, $alpaCek, $rmNote !== '' ? ['data-alpa-rombongan-note' => $rmNote] : []) ?>>
                        <input type="hidden" name="action" value="setujui_rombongan_pengasuh">
                        <input type="hidden" name="rombongan_id" value="<?= $rid ?>">
                        <button type="submit" class="btn btn-success btn-sm pg-pengasuh-submit">Setujui</button>
                    </form>
                    <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-tolak-form" data-confirm="Tolak izin rombongan ini?">
                        <input type="hidden" name="action" value="tolak_rombongan_pengasuh">
                        <input type="hidden" name="rombongan_id" value="<?= $rid ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm">Tolak</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div id="pg-izin-flash" class="alert d-none mb-3" role="status"></div>

<?php if ($munawibPending !== []): ?>
<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
        <span>Pengganti munawib pembimbing</span>
        <span class="badge text-bg-warning"><?= count($munawibPending) ?></span>
    </div>
    <div class="card-body">
        <div class="pg-izin-list">
        <?php foreach ($munawibPending as $mp):
            $mpNama = (string) ($mp['nama_pembimbing'] ?? 'Pembimbing');
            $mpRentang = app_format_izin_rentang(
                (string) ($mp['tanggal_mulai'] ?? ''),
                (string) ($mp['tanggal_selesai'] ?? ''),
                '',
                ''
            );
            $mpMw = trim((string) ($mp['munawib_nama'] ?? ''));
            $mpMeta = $mpRentang . ' · ' . (string) ($mp['nama_kegiatan'] ?? 'Kegiatan')
                . ' → ' . ($mpMw !== '' ? $mpMw : 'Belum dipilih');
            $mpAlasan = trim((string) ($mp['alasan'] ?? ''));
            $mpMateri = pb_jadwal_materi_ringkas((string) ($mp['materi_pengganti'] ?? ''));
            ?>
            <article class="pg-izin-card">
                <div class="pg-izin-card__body">
                    <div class="fw-semibold"><?= htmlspecialchars($mpNama) ?></div>
                    <div class="small text-muted pg-izin-card__meta"><?= htmlspecialchars($mpMeta) ?></div>
                    <?php if ($mpAlasan !== ''): ?>
                    <div class="small mt-1"><span class="text-muted">Alasan:</span> <?= htmlspecialchars($mpAlasan) ?></div>
                    <?php endif; ?>
                    <?php if ($mpMateri !== ''): ?>
                    <div class="small text-muted"><?= htmlspecialchars($mpMateri) ?></div>
                    <?php endif; ?>
                </div>
                <div class="pg-izin-card__actions flex-column align-items-stretch gap-1">
                    <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-setujui-form">
                        <input type="hidden" name="action" value="setujui_munawib_pengasuh">
                        <input type="hidden" name="pengajuan_id" value="<?= (int) ($mp['id'] ?? 0) ?>">
                        <button type="submit" class="btn btn-success btn-sm w-100">Setujui munawib</button>
                    </form>
                    <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-tolak-form" data-confirm="Tolak pengajuan munawib ini?">
                        <input type="hidden" name="action" value="tolak_munawib_pengasuh">
                        <input type="hidden" name="pengajuan_id" value="<?= (int) ($mp['id'] ?? 0) ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm w-100">Tolak</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
        <span>Menunggu persetujuan</span>
        <span class="badge text-bg-warning"><?= count($individuRows) ?></span>
    </div>
    <div class="card-body">
        <?php if ($individuRows === []): ?>
            <div class="text-muted text-center py-4">Tidak ada izin yang menunggu.</div>
        <?php else: ?>
        <div class="pg-izin-list">
            <?php foreach ($individuRows as $iz):
                $alpaCek = $izinAlpaMap[(int) ($iz['id'] ?? 0)] ?? ['subject' => false, 'allowed' => true];
                $izNama = (string) ($iz['nama_santri'] ?? '');
                $izTanggal = app_format_izin_rentang(
                    (string) ($iz['tanggal_mulai'] ?? ''),
                    (string) ($iz['tanggal_selesai'] ?? ''),
                    substr((string) ($iz['jam_mulai'] ?? ''), 0, 5),
                    substr((string) ($iz['jam_selesai'] ?? ''), 0, 5)
                );
                $izAlasan = trim((string) ($iz['alasan'] ?? ''));
                $hariIzin = (int) ($iz['hari_diajukan'] ?? 0);
                if ($hariIzin <= 0) {
                    $hariIzin = izin_alur_hitung_hari((string) ($iz['tanggal_mulai'] ?? ''), (string) ($iz['tanggal_selesai'] ?? ''));
                }
                $lolosAlpa = (int) ($iz['melewati_syarat_alpa'] ?? 0) !== 1
                    && (empty($alpaCek['subject']) || !empty($alpaCek['allowed']));
                $petugasNama = trim((string) ($iz['petugas_nama'] ?? ''));
                $saranHari = (int) ($iz['petugas_saran_hari'] ?? 0);
                $catatanPetugas = trim((string) ($iz['petugas_catatan'] ?? ''));
                ?>
                <article class="pg-izin-card pg-izin-card--keputusan">
                    <div class="pg-izin-card__body">
                        <div class="fw-semibold"><?= htmlspecialchars($izNama) ?></div>
                        <dl class="row small mb-0 mt-1">
                            <dt class="col-5">Izin</dt>
                            <dd class="col-7 mb-1"><?= (int) $hariIzin ?> hari</dd>
                            <dt class="col-5">Alasan</dt>
                            <dd class="col-7 mb-1"><?= htmlspecialchars($izAlasan !== '' ? $izAlasan : '—') ?></dd>
                            <dt class="col-5">Syarat alpa</dt>
                            <dd class="col-7 mb-1"><?= $lolosAlpa ? 'lolos' : 'tidak lolos' ?></dd>
                        </dl>
                        <?php if ($petugasNama !== '' || $saranHari > 0 || $catatanPetugas !== ''): ?>
                            <p class="small text-muted mb-0 mt-1">
                                Petugas <?= htmlspecialchars($petugasNama !== '' ? $petugasNama : '—') ?>
                                <?php if ($saranHari > 0): ?>· saran <?= (int) $saranHari ?> hari<?php endif; ?>
                                <?php if ($catatanPetugas !== ''): ?>· <?= htmlspecialchars($catatanPetugas) ?><?php endif; ?>
                            </p>
                        <?php endif; ?>
                    </div>
                    <div class="pg-izin-card__actions pg-izin-card__actions--hari">
                        <?php foreach ([3, 2, 1] as $hariTombol): ?>
                        <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-hari-form">
                            <input type="hidden" name="action" value="setujui_pengasuh">
                            <input type="hidden" name="izin_id" value="<?= (int) $iz['id'] ?>">
                            <input type="hidden" name="hari" value="<?= $hariTombol ?>">
                            <button type="submit" class="btn btn-success btn-sm">Setujui <?= $hariTombol ?> hari</button>
                        </form>
                        <?php endforeach; ?>
                        <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-setujui-form"
                            <?= perizinan_pengasuh_setujui_form_attrs($pdo, $iz, $izNama, $izTanggal, $alpaCek) ?>>
                            <input type="hidden" name="action" value="setujui_pengasuh">
                            <input type="hidden" name="izin_id" value="<?= (int) $iz['id'] ?>">
                            <input type="hidden" name="ubah_jadwal" value="1">
                            <button type="submit" class="btn btn-outline-secondary btn-sm">Ubah jadwal</button>
                        </form>
                        <form method="post" action="<?= htmlspecialchars($izinAksiHref) ?>" class="pg-izin-tolak-form" data-confirm="Tolak permohonan izin ini?">
                            <input type="hidden" name="action" value="tolak_pengasuh">
                            <input type="hidden" name="izin_id" value="<?= (int) $iz['id'] ?>">
                            <button type="submit" class="btn btn-outline-danger btn-sm">Tolak</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
