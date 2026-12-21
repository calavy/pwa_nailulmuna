<?php

declare(strict_types=1);

/**
 * Toolbar fokus jadwal — satu baris desktop, ringkas mobile.
 *
 * @var string $activeTab
 * @var callable $jadwalTabQs
 * @var string $jadwalDensity comfort|full
 * @var bool $jadwalPembimbingScope
 * @var int $totalKegiatan
 * @var int $totalJadwal
 * @var string $filterKat
 * @var int $filterKegiatanId
 * @var string $filterTingkatan
 * @var int $filterHari
 * @var int $filterPembimbingId
 * @var array<int,string> $hari
 * @var list<array<string,mixed>> $kegiatanListAktif
 * @var list<string> $tingkatanList
 * @var list<array<string,mixed>> $pembimbingList
 * @var string $tampilanGrup
 * @var string $viewKat taalim|jamaah
 */
$isJadwalUtama = !in_array($activeTab, ['jamaah', 'jamaah_munawib'], true);
$viewKat = in_array(($viewKat ?? 'taalim'), ['taalim', 'jamaah'], true) ? ($viewKat ?? 'taalim') : 'taalim';
$isJadwalUtamaTab = in_array($activeTab, ['minggu', 'daftar', 'tabel'], true);
$filterPembimbingId = (int) ($filterPembimbingId ?? 0);
$pembimbingList = $pembimbingList ?? [];
$filterActive = (!$isJadwalUtamaTab && $filterKat !== '') || $filterKegiatanId > 0
    || ($filterTingkatan !== '' && $filterTingkatan !== 'Semua Tingkatan')
    || ($filterHari >= 1 && $filterHari <= 7)
    || ($filterPembimbingId > 0 && !($jadwalPembimbingScope ?? false));

$filterKegiatanNama = '';
if ($filterKegiatanId > 0) {
    foreach ($kegiatanListAktif as $kgChip) {
        if ((int) ($kgChip['id'] ?? 0) === $filterKegiatanId) {
            $filterKegiatanNama = (string) ($kgChip['nama_kegiatan'] ?? '');
            break;
        }
    }
}
$filterKatLabel = match ($filterKat) {
    'TAALIM' => "Ta'lim",
    'JAMAAH' => "Jama'ah",
    'EXTRA' => 'Extra',
    default => '',
};
$filterPembimbingNama = '';
if ($filterPembimbingId > 0) {
    foreach ($pembimbingList as $pbChip) {
        if ((int) ($pbChip['id'] ?? 0) === $filterPembimbingId) {
            $filterPembimbingNama = (string) ($pbChip['nama_pembimbing'] ?? '');
            break;
        }
    }
}
?>
<div class="jadwal-toolbar mb-3">
    <div class="jadwal-toolbar__row">
        <div class="jadwal-toolbar__left">
            <?php if (!$isJadwalUtama): ?>
                <a class="btn btn-outline-secondary btn-sm jadwal-toolbar__back d-none d-lg-inline-flex" href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs('minggu'))) ?>">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
            <?php endif; ?>
            <div class="jadwal-toolbar__title-wrap">
                <h1 class="jadwal-toolbar__title h5 mb-0">Jadwal Kegiatan</h1>
                <?php if ($isJadwalUtama): ?>
                    <span class="jadwal-toolbar__stats d-none d-lg-inline text-muted small">
                        <?= (int) $totalKegiatan ?> kegiatan · <?= (int) $totalJadwal ?> slot
                    </span>
                <?php else: ?>
                    <span class="jadwal-toolbar__stats text-muted small">
                        <?= $activeTab === 'jamaah' ? 'Atur waktu Jama\'ah' : 'Munawib Jama\'ah' ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($isJadwalUtama): ?>
        <div class="jadwal-toolbar__center d-none d-lg-flex">
            <div class="btn-group btn-group-sm jadwal-toolbar__tabs" role="tablist">
                <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs('minggu'))) ?>"
                   class="btn btn-outline-primary<?= $activeTab === 'minggu' ? ' active' : '' ?>">Mingguan</a>
                <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs('daftar'))) ?>"
                   class="btn btn-outline-primary<?= $activeTab === 'daftar' ? ' active' : '' ?>">Daftar</a>
                <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs('tabel'))) ?>"
                   class="btn btn-outline-primary<?= $activeTab === 'tabel' ? ' active' : '' ?>">Tabel</a>
            </div>
        </div>
        <div class="jadwal-toolbar__center-mobile d-lg-none">
            <div class="btn-group btn-group-sm jadwal-toolbar__tabs w-100" role="tablist">
                <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs('minggu'))) ?>"
                   class="btn btn-outline-primary flex-fill<?= $activeTab === 'minggu' ? ' active' : '' ?>">Mgg</a>
                <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs('daftar'))) ?>"
                   class="btn btn-outline-primary flex-fill<?= $activeTab === 'daftar' ? ' active' : '' ?>">Daftar</a>
                <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs('tabel'))) ?>"
                   class="btn btn-outline-primary flex-fill<?= $activeTab === 'tabel' ? ' active' : '' ?>">Tabel</a>
            </div>
        </div>
        <?php endif; ?>

        <div class="jadwal-toolbar__right">
            <?php if ($isJadwalUtama && ($showJadwalAksi ?? true)): ?>
            <div class="btn-group btn-group-sm jadwal-toolbar__add">
                <button type="button" class="btn btn-success jadwal-panel-toggle" data-panel="jadwal" aria-expanded="false">
                    <i class="fa-solid fa-plus me-1"></i><span class="d-none d-sm-inline">Tambah jadwal</span><span class="d-sm-none">Tambah</span>
                </button>
                <button type="button" class="btn btn-success dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="visually-hidden">Opsi tambah</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li>
                        <button type="button" class="dropdown-item jadwal-panel-toggle" data-panel="kegiatan">
                            <i class="fa-solid fa-bookmark me-2 text-muted"></i>Tambah kegiatan cepat
                        </button>
                    </li>
                    <li>
                        <a class="dropdown-item" href="<?= htmlspecialchars(app_href('/jadwal/kegiatan.php')) ?>">
                            <i class="fa-solid fa-list me-2 text-muted"></i>Kelola kegiatan
                        </a>
                    </li>
                </ul>
            </div>
            <?php endif; ?>

            <?php if ($isJadwalUtama): ?>
            <div class="dropdown">
                <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle<?= $filterActive ? ' active' : '' ?>"
                        data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                    <i class="fa-solid fa-filter me-1"></i><span class="d-none d-sm-inline">Filter</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end jadwal-filter-menu p-3 shadow">
                    <form method="get" class="jadwal-filter-form">
                        <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
                        <?php if (($jadwalDensity ?? 'comfort') === 'full'): ?><input type="hidden" name="density" value="full"><?php endif; ?>
                        <?php if ($isJadwalUtamaTab): ?>
                            <input type="hidden" name="view_kat" value="<?= htmlspecialchars($viewKat) ?>">
                        <?php else: ?>
                        <div class="mb-2">
                            <label class="form-label small mb-0">Kategori</label>
                            <select name="filter_kat" class="form-select form-select-sm">
                                <option value="">Semua</option>
                                <option value="TAALIM" <?= $filterKat === 'TAALIM' ? 'selected' : '' ?>>Ta'lim</option>
                                <option value="JAMAAH" <?= $filterKat === 'JAMAAH' ? 'selected' : '' ?>>Jama'ah</option>
                                <option value="EXTRA" <?= $filterKat === 'EXTRA' ? 'selected' : '' ?>>Extra</option>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="mb-2">
                            <label class="form-label small mb-0">Kegiatan</label>
                            <select name="kegiatan_id" class="form-select form-select-sm">
                                <option value="0">Semua kegiatan</option>
                                <?php foreach ($kegiatanListAktif as $kgOpt): ?>
                                    <option value="<?= (int) $kgOpt['id'] ?>" <?= $filterKegiatanId === (int) $kgOpt['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $kgOpt['nama_kegiatan']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if (!($jadwalPembimbingScope ?? false) && $pembimbingList !== []): ?>
                        <div class="mb-2">
                            <label class="form-label small mb-0">Pembimbing</label>
                            <select name="filter_pembimbing_id" class="form-select form-select-sm">
                                <option value="0">Semua pembimbing</option>
                                <?php foreach ($pembimbingList as $pbOpt):
                                    $pbId = (int) ($pbOpt['id'] ?? 0);
                                    if ($pbId <= 0) {
                                        continue;
                                    }
                                    $pbLabel = (string) ($pbOpt['nama_pembimbing'] ?? '');
                                    $nip = trim((string) ($pbOpt['nip'] ?? ''));
                                    if ($nip !== '') {
                                        $pbLabel .= ' · ' . $nip;
                                    }
                                ?>
                                    <option value="<?= $pbId ?>" <?= $filterPembimbingId === $pbId ? 'selected' : '' ?>><?= htmlspecialchars($pbLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="mb-2">
                            <label class="form-label small mb-0">Tingkatan</label>
                            <select name="filter_tingkatan" class="form-select form-select-sm">
                                <option value="">Semua tingkatan</option>
                                <?php foreach ($tingkatanList as $tkOpt): ?>
                                    <?php if ((string) $tkOpt === 'Semua Tingkatan') { continue; } ?>
                                    <option value="<?= htmlspecialchars((string) $tkOpt) ?>" <?= $filterTingkatan === (string) $tkOpt ? 'selected' : '' ?>><?= htmlspecialchars((string) $tkOpt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small mb-0">Hari</label>
                            <select name="filter_hari" class="form-select form-select-sm">
                                <option value="0">Semua hari</option>
                                <?php foreach ($hari as $hk => $hn): ?>
                                    <?php if ((int) $hk === 0) { continue; } ?>
                                    <option value="<?= (int) $hk ?>" <?= $filterHari === (int) $hk ? 'selected' : '' ?>><?= htmlspecialchars((string) $hn) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm flex-fill">Terapkan</button>
                            <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs($activeTab, []))) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
                        </div>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <div class="dropdown">
                <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fa-solid fa-ellipsis-vertical me-1"></i><span class="d-none d-sm-inline">Aksi</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <?php if (!$jadwalPembimbingScope): ?>
                        <li><a class="dropdown-item" href="<?= htmlspecialchars(app_href('/jadwal/import.php')) ?>"><i class="fa-solid fa-file-import me-2 text-muted"></i>Import Excel</a></li>
                    <?php endif; ?>
                    <?php if (function_exists('user_can_lihat_audit_operasional') && user_can_lihat_audit_operasional()): ?>
                        <li><a class="dropdown-item" href="<?= htmlspecialchars(app_url('pembayaran/riwayat_audit.php?modul=jadwal_kegiatan')) ?>"><i class="fa-solid fa-clipboard-list me-2 text-muted"></i>Log audit</a></li>
                    <?php endif; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs('jamaah'))) ?>"><i class="fa-solid fa-mosque me-2 text-muted"></i>Atur waktu Jama'ah</a></li>
                    <li><a class="dropdown-item" href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs('jamaah_munawib'))) ?>"><i class="fa-solid fa-user-check me-2 text-muted"></i>Munawib Jama'ah</a></li>
                    <li><a class="dropdown-item" href="<?= htmlspecialchars(app_href('/presensi/petugas.php')) ?>"><i class="fa-solid fa-users-gear me-2 text-muted"></i>Petugas &amp; Perangkat</a></li>
                    <li><a class="dropdown-item" href="<?= htmlspecialchars(app_href('/jadwal/kegiatan.php')) ?>"><i class="fa-solid fa-bookmark me-2 text-muted"></i>Kegiatan Ta'lim / Jama'ah</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <?php if (($jadwalDensity ?? 'comfort') === 'full'): ?>
                        <li><a class="dropdown-item" href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs($activeTab, ['density' => 'comfort']))) ?>"><i class="fa-solid fa-compress me-2 text-muted"></i>Tampilan praktis</a></li>
                    <?php else: ?>
                        <li><a class="dropdown-item" href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs($activeTab, ['density' => 'full']))) ?>"><i class="fa-solid fa-table me-2 text-muted"></i>Tampilan lengkap</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>

    <?php if ($isJadwalUtama && $isJadwalUtamaTab): ?>
    <div class="jadwal-toolbar__sub jadwal-toolbar__sub--kat mt-2">
        <span class="small text-muted jadwal-toolbar__sub-label">Tampilan</span>
        <div class="jadwal-kat-segment" role="group" aria-label="Kategori jadwal">
            <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs($activeTab, ['view_kat' => 'taalim']))) ?>"
               class="jadwal-kat-segment__btn jadwal-kat-segment__btn--taalim<?= $viewKat === 'taalim' ? ' is-active' : '' ?>">
                <i class="fa-solid fa-book-open me-1" aria-hidden="true"></i>Ta'lim
            </a>
            <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs($activeTab, ['view_kat' => 'jamaah']))) ?>"
               class="jadwal-kat-segment__btn jadwal-kat-segment__btn--jamaah<?= $viewKat === 'jamaah' ? ' is-active' : '' ?>">
                <i class="fa-solid fa-mosque me-1" aria-hidden="true"></i>Jama'ah
            </a>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($isJadwalUtama && $filterActive): ?>
    <div class="jadwal-toolbar__chips d-flex flex-wrap align-items-center gap-1 mt-2 pt-2 border-top">
        <span class="small text-muted me-1">Filter aktif:</span>
        <?php if ($filterKatLabel !== '' && !$isJadwalUtamaTab): ?>
            <span class="badge rounded-pill text-bg-primary"><?= htmlspecialchars($filterKatLabel) ?></span>
        <?php endif; ?>
        <?php if ($filterKegiatanNama !== ''): ?>
            <span class="badge rounded-pill text-bg-info"><?= htmlspecialchars($filterKegiatanNama) ?></span>
        <?php endif; ?>
        <?php if ($filterPembimbingNama !== ''): ?>
            <span class="badge rounded-pill text-bg-success"><?= htmlspecialchars($filterPembimbingNama) ?></span>
        <?php endif; ?>
        <?php if ($filterTingkatan !== '' && $filterTingkatan !== 'Semua Tingkatan'): ?>
            <span class="badge rounded-pill text-bg-secondary"><?= htmlspecialchars($filterTingkatan) ?></span>
        <?php endif; ?>
        <?php if ($filterHari >= 1 && $filterHari <= 7): ?>
            <span class="badge rounded-pill text-bg-light border text-dark"><?= htmlspecialchars($hari[$filterHari] ?? ('Hari ' . $filterHari)) ?></span>
        <?php endif; ?>
        <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs($activeTab, []))) ?>" class="btn btn-link btn-sm py-0 text-decoration-none">Reset</a>
    </div>
    <?php endif; ?>

    <?php if ($isJadwalUtama && $activeTab === 'daftar' && $viewKat === 'taalim'): ?>
    <div class="jadwal-toolbar__sub jadwal-toolbar__sub--grup d-flex flex-wrap align-items-center gap-1 mt-2">
        <span class="small text-muted jadwal-toolbar__sub-label">Kelompok</span>
        <?php
        $grupQs = static function (string $g) use ($jadwalTabQs, $activeTab): string {
            return $jadwalTabQs($activeTab, ['grup' => $g]);
        };
        ?>
        <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $grupQs('kegiatan'))) ?>"
           class="btn btn-sm <?= $tampilanGrup === 'kegiatan' ? 'btn-primary' : 'btn-outline-secondary' ?>">Kegiatan</a>
        <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $grupQs('pembimbing'))) ?>"
           class="btn btn-sm <?= $tampilanGrup === 'pembimbing' ? 'btn-primary' : 'btn-outline-secondary' ?>">Pembimbing</a>
        <a href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $grupQs('tingkatan'))) ?>"
           class="btn btn-sm <?= $tampilanGrup === 'tingkatan' ? 'btn-primary' : 'btn-outline-secondary' ?>">Tingkatan</a>
    </div>
    <?php endif; ?>
</div>
