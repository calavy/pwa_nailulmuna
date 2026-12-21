<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/pengaturan_acl.php';
require_once __DIR__ . '/../helpers/perizinan_approval.php';
require_once __DIR__ . '/../helpers/wa_templates.php';
require_once __DIR__ . '/../helpers/perizinan_syari_kategori.php';
require_once __DIR__ . '/../helpers/izin_tetap_hidmah_kategori.php';

require_roles(['admin', 'pengurus']);
migrate_legacy_permissions_to_pengaturan($pdo);
ensure_pondok_settings_defaults($pdo);
perizinan_approval_ensure_schema($pdo);
perizinan_syari_kategori_ensure_schema($pdo);

$bolehUbahAmbangAlpa = strtolower((string) ($_SESSION['user']['role'] ?? '')) === 'admin'
    || (function_exists('is_super_admin') && is_super_admin());

$fields = [
    'izin_alpa_batas_enabled',
    'izin_alpa_keluar_max',
    'izin_alpa_keluar_hari',
    'izin_alpa_pulang_max',
    'izin_alpa_pulang_hari',
    'izin_alpa_bypass_user_ids',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_perizinan_settings') {
    save_setting($pdo, 'izin_alpa_batas_enabled', isset($_POST['izin_alpa_batas_enabled']) ? '1' : '0');
    if ($bolehUbahAmbangAlpa) {
        $sebelumAmbang = perizinan_alpa_batas_angka_sekarang($pdo);
        $sesudahAmbang = [
            'izin_alpa_keluar_max' => (string) max(0, (int) ($_POST['izin_alpa_keluar_max'] ?? 12)),
            'izin_alpa_keluar_hari' => (string) max(1, (int) ($_POST['izin_alpa_keluar_hari'] ?? 4)),
            'izin_alpa_pulang_max' => (string) max(0, (int) ($_POST['izin_alpa_pulang_max'] ?? 3)),
            'izin_alpa_pulang_hari' => (string) max(1, (int) ($_POST['izin_alpa_pulang_hari'] ?? 4)),
        ];
        foreach ($sesudahAmbang as $kunci => $nilai) {
            save_setting($pdo, $kunci, $nilai);
        }
        $olehNama = trim((string) ($_SESSION['user']['nama'] ?? $_SESSION['user']['username'] ?? 'admin'));
        perizinan_alpa_batas_catat_perubahan($pdo, $sebelumAmbang, $sesudahAmbang, $olehNama);
    }
    $bypassIds = [];
    foreach ((array) ($_POST['izin_alpa_bypass_user_ids'] ?? []) as $uidRaw) {
        $uid = (int) $uidRaw;
        if ($uid > 0) {
            $bypassIds[$uid] = $uid;
        }
    }
    save_setting($pdo, 'izin_alpa_bypass_user_ids', implode(',', array_values($bypassIds)));
    $syaratJumlah = trim((string) ($_POST['izin_syarat_alpa_jumlah'] ?? ''));
    $syaratHari = trim((string) ($_POST['izin_syarat_alpa_hari'] ?? ''));
    $mintaTolakOtomatis = isset($_POST['tolak_otomatis_alpa']);
    $angkaSiap = $syaratJumlah !== '' && $syaratHari !== '' && (int) $syaratJumlah > 0 && (int) $syaratHari > 0;
    $peringatanTolak = '';
    if ($mintaTolakOtomatis && !$angkaSiap) {
        $mintaTolakOtomatis = false;
        $peringatanTolak = ' Penolakan otomatis tetap mati sampai jumlah ALPA dan rentang hari diisi.';
    }
    save_setting($pdo, 'tolak_otomatis_alpa', $mintaTolakOtomatis ? '1' : '0');
    save_setting($pdo, 'izin_syarat_alpa_jumlah', $angkaSiap ? (string) max(1, (int) $syaratJumlah) : '');
    save_setting($pdo, 'izin_syarat_alpa_hari', $angkaSiap ? (string) max(1, (int) $syaratHari) : '');
    save_setting($pdo, 'izin_jadwal_belanja', trim((string) ($_POST['izin_jadwal_belanja'] ?? '')));
    perizinan_syari_kategori_save_from_post($pdo, $_POST);
    izin_tetap_hidmah_kategori_save_from_post($pdo, $_POST);
    $doaSakit = trim((string) ($_POST['wa_tpl_izin_sakit_doa'] ?? ''));
    $doaDefault = (string) (wa_template_definitions()['izin_sakit_doa']['default'] ?? '');
    if ($doaSakit === '' || $doaSakit === $doaDefault) {
        $st = $pdo->prepare('DELETE FROM app_settings WHERE setting_key = :k LIMIT 1');
        $st->execute(['k' => wa_template_setting_key('izin_sakit_doa')]);
    } else {
        save_setting($pdo, wa_template_setting_key('izin_sakit_doa'), $doaSakit);
    }
    if (function_exists('app_settings_cache_reset')) {
        app_settings_cache_reset($pdo);
    }
    set_flash('success', 'Pengaturan perizinan disimpan.' . $peringatanTolak);
    header('Location: ' . app_href('/settings/perizinan.php'));
    exit;
}

$cfg = perizinan_alpa_settings($pdo);
$catatanAmbangAlpa = perizinan_alpa_batas_catatan_terakhir($pdo);
$syariKategoriCfg = perizinan_syari_kategori_settings($pdo);
$hidmahKategoriCfg = izin_tetap_hidmah_kategori_settings($pdo);
$bypassUserIds = perizinan_alpa_bypass_user_ids($pdo);
$bypassAdminCandidates = $pdo->query("
    SELECT id, nama, username, role, COALESCE(is_super_admin, 0) AS is_super_admin
    FROM users
    WHERE role IN ('admin', 'pengurus')
    ORDER BY nama ASC, username ASC
")->fetchAll(PDO::FETCH_ASSOC) ?: [];
$doaSakitTpl = wa_template_get($pdo, 'izin_sakit_doa');
$doaSakitMeta = wa_template_definitions()['izin_sakit_doa'] ?? ['placeholders' => '', 'default' => ''];

$pageTitle = 'Pengaturan alur izin';
$bodyClass = 'settings-module-page';
$settingsNavActive = '/settings/perizinan.php';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1"><a href="<?= htmlspecialchars(settings_pengaturan_hub_url()) ?>">Pengaturan</a></p>
    <h1 class="h4 mb-1">Perizinan santri</h1>
    <p class="text-muted mb-0 small">Syarat ALPA, notifikasi WA ke pembimbing/grup, doa izin sakit, dan pengiriman tunggal untuk izin rombongan.</p>
</div>

<form method="post" class="row g-3">
    <input type="hidden" name="action" value="save_perizinan_settings">

    <div class="col-12">
        <div class="card shadow-sm border-0 border-start border-3 border-secondary">
            <div class="card-body">
                <h2 class="h6 mb-2">Saringan sebelum pengasuh</h2>
                <p class="small text-muted">Penolakan otomatis tetap mati sampai angka syarat diisi. Selama mati, gagal alpa hanya penanda dan petugas tidak dapat meneruskannya.</p>
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small">Batas ALPA</label>
                        <input type="number" min="1" class="form-control form-control-sm" name="izin_syarat_alpa_jumlah" value="<?= htmlspecialchars((string) app_setting($pdo, 'izin_syarat_alpa_jumlah', '')) ?>" placeholder="kosong">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Dalam berapa hari</label>
                        <input type="number" min="1" class="form-control form-control-sm" name="izin_syarat_alpa_hari" value="<?= htmlspecialchars((string) app_setting($pdo, 'izin_syarat_alpa_hari', '')) ?>" placeholder="kosong">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Jadwal belanja (hari)</label>
                        <input type="text" class="form-control form-control-sm" name="izin_jadwal_belanja" value="<?= htmlspecialchars((string) app_setting($pdo, 'izin_jadwal_belanja', '')) ?>" placeholder="sabtu">
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="tolak_otomatis_alpa" value="1" id="tolak-otomatis-alpa" <?= app_setting($pdo, 'tolak_otomatis_alpa', '0') === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="tolak-otomatis-alpa">Tolak otomatis jika tidak lolos, dan kabari wali beserta alasannya</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card shadow-sm border-0 border-start border-3 border-warning">
            <div class="card-body">
                <h2 class="h6 mb-2">Keperluan izin syar'i (portal wali)</h2>
                <p class="small text-muted mb-3">
                    Edit nama keperluan, durasi maksimal (hari), dan centang yang aktif di portal wali.
                    Syarat ALPA untuk izin syar'i mengikuti pengaturan umum <strong>Izin keluar &amp; syar'i</strong> di bawah.
                </p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-2" id="syari-kat-table">
                        <thead class="table-light">
                            <tr>
                                <th style="width:2.5rem">Aktif</th>
                                <th>Keperluan syar'i</th>
                                <th style="min-width:6rem">Durasi<br><span class="fw-normal text-muted">(hari)</span></th>
                                <th style="width:2.5rem"></th>
                            </tr>
                        </thead>
                        <tbody id="syari-kat-tbody">
                        <?php $syariIdx = 0; foreach ($syariKategoriCfg as $kode => $row): ?>
                            <tr data-syari-row>
                                <td>
                                    <input type="hidden" name="syari_item[<?= $syariIdx ?>][kode]" value="<?= htmlspecialchars((string) $kode) ?>">
                                    <input class="form-check-input" type="checkbox" name="syari_item[<?= $syariIdx ?>][enabled]" value="1" id="syari-kat-<?= htmlspecialchars((string) $kode) ?>" <?= !empty($row['enabled']) ? 'checked' : '' ?>>
                                </td>
                                <td>
                                    <input type="text" class="form-control form-control-sm" name="syari_item[<?= $syariIdx ?>][label]" value="<?= htmlspecialchars((string) ($row['label'] ?? $kode)) ?>" maxlength="200" required placeholder="Nama keperluan">
                                </td>
                                <td>
                                    <input type="number" min="1" max="90" class="form-control form-control-sm" name="syari_item[<?= $syariIdx ?>][durasi]" value="<?= (int) ($row['durasi_hari'] ?? 1) ?>">
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-link btn-sm text-danger p-0 syari-kat-remove" title="Hapus baris" aria-label="Hapus"><i class="fa-solid fa-trash-can"></i></button>
                                </td>
                            </tr>
                        <?php $syariIdx++; endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="syari-kat-add"><i class="fa-solid fa-plus me-1"></i> Tambah keperluan</button>
                <p class="small text-muted mb-0 mt-2">
                    Contoh: Walimah durasi 2 hari — tanggal selesai di portal wali dihitung otomatis dari tanggal mulai.
                </p>
                <template id="syari-kat-row-tpl">
                    <tr data-syari-row>
                        <td>
                            <input type="hidden" name="syari_item[__IDX__][kode]" value="">
                            <input class="form-check-input" type="checkbox" name="syari_item[__IDX__][enabled]" value="1" checked>
                        </td>
                        <td>
                            <input type="text" class="form-control form-control-sm" name="syari_item[__IDX__][label]" value="" maxlength="200" required placeholder="Nama keperluan baru">
                        </td>
                        <td>
                            <input type="number" min="1" max="90" class="form-control form-control-sm" name="syari_item[__IDX__][durasi]" value="1">
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-link btn-sm text-danger p-0 syari-kat-remove" title="Hapus baris" aria-label="Hapus"><i class="fa-solid fa-trash-can"></i></button>
                        </td>
                    </tr>
                </template>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card shadow-sm border-0 border-start border-3 border-info">
            <div class="card-body">
                <h2 class="h6 mb-2">Kategori hidmah (izin tetap)</h2>
                <p class="small text-muted mb-3">
                    Pilihan kategori saat mencatat izin tetap hidmah dan dicetak pada surat A4.
                    Default: Pondok, Koperasi, Ndalem — label dapat disesuaikan.
                </p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-2" id="hidmah-kat-table">
                        <thead class="table-light">
                            <tr>
                                <th style="width:2.5rem">Aktif</th>
                                <th>Kategori hidmah</th>
                                <th style="width:2.5rem"></th>
                            </tr>
                        </thead>
                        <tbody id="hidmah-kat-tbody">
                        <?php $hidmahIdx = 0; foreach ($hidmahKategoriCfg as $kode => $row): ?>
                            <tr data-hidmah-row>
                                <td>
                                    <input type="hidden" name="hidmah_kat_item[<?= $hidmahIdx ?>][kode]" value="<?= htmlspecialchars((string) $kode) ?>">
                                    <input class="form-check-input" type="checkbox" name="hidmah_kat_item[<?= $hidmahIdx ?>][enabled]" value="1" id="hidmah-kat-<?= htmlspecialchars((string) $kode) ?>" <?= !empty($row['enabled']) ? 'checked' : '' ?>>
                                </td>
                                <td>
                                    <input type="text" class="form-control form-control-sm" name="hidmah_kat_item[<?= $hidmahIdx ?>][label]" value="<?= htmlspecialchars((string) ($row['label'] ?? $kode)) ?>" maxlength="120" required placeholder="Nama kategori">
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-link btn-sm text-danger p-0 hidmah-kat-remove" title="Hapus baris" aria-label="Hapus"><i class="fa-solid fa-trash-can"></i></button>
                                </td>
                            </tr>
                        <?php $hidmahIdx++; endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="hidmah-kat-add"><i class="fa-solid fa-plus me-1"></i> Tambah kategori</button>
                <template id="hidmah-kat-row-tpl">
                    <tr data-hidmah-row>
                        <td>
                            <input type="hidden" name="hidmah_kat_item[__IDX__][kode]" value="">
                            <input class="form-check-input" type="checkbox" name="hidmah_kat_item[__IDX__][enabled]" value="1" checked>
                        </td>
                        <td>
                            <input type="text" class="form-control form-control-sm" name="hidmah_kat_item[__IDX__][label]" value="" maxlength="120" required placeholder="Nama kategori baru">
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-link btn-sm text-danger p-0 hidmah-kat-remove" title="Hapus baris" aria-label="Hapus"><i class="fa-solid fa-trash-can"></i></button>
                        </td>
                    </tr>
                </template>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <h2 class="h6 mb-2">Syarat ALPA sebelum disetujui</h2>
                <p class="small text-muted mb-3">
                    <strong>Izin syar'i</strong> wajib persetujuan pengasuh (termasuk cek ALPA). Pengasuh dapat centang <strong>Lewati ALPA</strong> bila santri terhalang. Setelah disetujui pengasuh, pengurus hanya mencetak surat.
                    <strong>Izin sakit</strong> tidak terkena batas ALPA.
                    Jika ALPA tidak memenuhi syarat, tombol setujui diblokir kecuali oleh <strong>admin super</strong> atau <strong>admin ditunjuk</strong> di bawah.
                </p>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="izin_alpa_batas_enabled" name="izin_alpa_batas_enabled" value="1" <?= $cfg['enabled'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="izin_alpa_batas_enabled">Aktifkan pembatasan berdasarkan riwayat ALPA</label>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="border rounded-3 p-3 h-100">
                            <div class="fw-semibold mb-2">Izin keluar &amp; syar'i</div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label small mb-0">Blokir jika ALPA ≥</label>
                                    <input type="number" min="0" max="99" class="form-control form-control-sm" name="izin_alpa_keluar_max" value="<?= (int) $cfg['keluar_max'] ?>" <?= $bolehUbahAmbangAlpa ? '' : 'disabled' ?>>
                                    <div class="form-text">0 = tanpa batas</div>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-0">Dalam (hari)</label>
                                    <input type="number" min="1" max="90" class="form-control form-control-sm" name="izin_alpa_keluar_hari" value="<?= (int) $cfg['keluar_hari'] ?>" <?= $bolehUbahAmbangAlpa ? '' : 'disabled' ?>>
                                </div>
                            </div>
                            <p class="small text-muted mb-0 mt-2">
                                Kelompok ini mencakup izin keluar (termasuk tugas kelas, tugas pondok, dan keperluan pribadi),
                                serta izin syar'i — termasuk izin pulang yang diajukan wali.
                            </p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="border rounded-3 p-3 h-100">
                            <div class="fw-semibold mb-2">Izin pulang / tugas</div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label small mb-0">Blokir jika ALPA ≥</label>
                                    <input type="number" min="0" max="99" class="form-control form-control-sm" name="izin_alpa_pulang_max" value="<?= (int) $cfg['pulang_max'] ?>" <?= $bolehUbahAmbangAlpa ? '' : 'disabled' ?>>
                                    <div class="form-text">0 = tanpa batas</div>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-0">Dalam (hari)</label>
                                    <input type="number" min="1" max="90" class="form-control form-control-sm" name="izin_alpa_pulang_hari" value="<?= (int) $cfg['pulang_hari'] ?>" <?= $bolehUbahAmbangAlpa ? '' : 'disabled' ?>>
                                </div>
                            </div>
                            <p class="small text-muted mb-0 mt-2">
                                Hanya untuk jenis <strong>PULANG</strong> dan <strong>TUGAS</strong> (jenis lama).
                                Tugas kelas dan tugas pondok <strong>tidak</strong> termasuk di sini.
                            </p>
                        </div>
                    </div>
                </div>
                <p class="small text-muted mb-0 mt-3">
                    Izin sakit tidak dikenai batas ALPA. Perubahan angka di atas langsung berlaku.
                    <?php if (!$bolehUbahAmbangAlpa): ?> Hanya admin yang dapat mengubah angka ambang.<?php endif; ?>
                </p>
                <?php if ($bolehUbahAmbangAlpa && ($catatanAmbangAlpa['pada'] ?? '') !== ''): ?>
                    <p class="small mb-0 mt-2">
                        Terakhir diubah oleh <?= htmlspecialchars(($catatanAmbangAlpa['oleh'] !== '' ? $catatanAmbangAlpa['oleh'] : 'admin')) ?>
                        pada <?= htmlspecialchars((string) $catatanAmbangAlpa['pada']) ?>:
                        <?= htmlspecialchars((string) ($catatanAmbangAlpa['ringkas'] ?? '')) ?>
                    </p>
                <?php endif; ?>
                <div class="border rounded-3 p-3 mt-3">
                    <div class="fw-semibold mb-2">Admin yang boleh lewati syarat ALPA</div>
                    <p class="small text-muted mb-2">Admin super selalu boleh. Centang pengguna admin/pengurus tambahan yang ditunjuk untuk menyetujui izin meski ALPA tidak memenuhi syarat.</p>
                    <?php if ($bypassAdminCandidates === []): ?>
                        <p class="small text-muted mb-0">Belum ada akun admin/pengurus.</p>
                    <?php else: ?>
                        <div class="row g-2">
                            <?php foreach ($bypassAdminCandidates as $u):
                                $uid = (int) ($u['id'] ?? 0);
                                if ($uid <= 0) {
                                    continue;
                                }
                                $isSuper = (int) ($u['is_super_admin'] ?? 0) === 1;
                            ?>
                                <div class="col-md-6">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="izin_alpa_bypass_user_ids[]" value="<?= $uid ?>" id="bypass-user-<?= $uid ?>" <?= in_array($uid, $bypassUserIds, true) ? 'checked' : '' ?> <?= $isSuper ? 'disabled checked' : '' ?>>
                                        <label class="form-check-label" for="bypass-user-<?= $uid ?>">
                                            <?= htmlspecialchars((string) ($u['nama'] ?? $u['username'] ?? ('#' . $uid))) ?>
                                            <span class="text-muted small">(@<?= htmlspecialchars((string) ($u['username'] ?? '')) ?> · <?= htmlspecialchars((string) ($u['role'] ?? '')) ?>)</span>
                                            <?php if ($isSuper): ?><span class="badge text-bg-danger ms-1">Super</span><?php endif; ?>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card shadow-sm border-0 border-start border-3 border-success">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h6 mb-1">Notifikasi WA izin</h2>
                    <p class="small text-muted mb-0">Pembimbing, grup Fonte, dan gateway dikelola terpusat di halaman WA Otomatis.</p>
                </div>
                <a class="btn btn-outline-success btn-sm" href="<?= htmlspecialchars(app_href('/settings/wa_otomatis.php?tab=izin')) ?>">Buka tab Izin</a>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <h2 class="h6 mb-2">Doa tambahan izin sakit</h2>
                <p class="small text-muted mb-2">
                    Ditambahkan otomatis di akhir pesan WA saat izin <strong>sakit</strong> disetujui (ke pembimbing &amp; grup).
                    Kosongkan untuk menonaktifkan. Template pesan utama di
                    <a href="<?= htmlspecialchars(app_href('/settings/wa_otomatis.php?tab=template')) ?>">Template WA</a>.
                </p>
                <p class="small mb-2"><strong>Placeholder:</strong> <code><?= htmlspecialchars((string) ($doaSakitMeta['placeholders'] ?? '')) ?></code></p>
                <textarea class="form-control font-monospace" name="wa_tpl_izin_sakit_doa" rows="7"><?= htmlspecialchars($doaSakitTpl) ?></textarea>
                <details class="mt-2">
                    <summary class="small text-muted">Reset ke default</summary>
                    <pre class="small bg-light p-2 rounded mt-1 mb-0"><?= htmlspecialchars((string) ($doaSakitMeta['default'] ?? '')) ?></pre>
                </details>
            </div>
        </div>
    </div>

    <div class="col-12">
        <button type="submit" class="btn btn-primary">Simpan pengaturan</button>
    </div>
</form>

<script>
(function () {
    var tbody = document.getElementById('syari-kat-tbody');
    var tpl = document.getElementById('syari-kat-row-tpl');
    var addBtn = document.getElementById('syari-kat-add');
    if (!tbody || !tpl || !addBtn) return;

    function reindexRows() {
        tbody.querySelectorAll('[data-syari-row]').forEach(function (tr, idx) {
            tr.querySelectorAll('[name^="syari_item["]').forEach(function (el) {
                el.name = el.name.replace(/syari_item\[\d+]/, 'syari_item[' + idx + ']');
            });
        });
    }

    function bindRemove(btn) {
        btn.addEventListener('click', function () {
            var rows = tbody.querySelectorAll('[data-syari-row]');
            if (rows.length <= 1) {
                alert('Minimal satu keperluan harus ada.');
                return;
            }
            btn.closest('tr').remove();
            reindexRows();
        });
    }

    tbody.querySelectorAll('.syari-kat-remove').forEach(bindRemove);

    addBtn.addEventListener('click', function () {
        var idx = tbody.querySelectorAll('[data-syari-row]').length;
        var html = tpl.innerHTML.replace(/__IDX__/g, String(idx));
        var wrap = document.createElement('tbody');
        wrap.innerHTML = html.trim();
        var tr = wrap.firstElementChild;
        tbody.appendChild(tr);
        var input = tr.querySelector('input[type="text"]');
        if (input) input.focus();
        tr.querySelectorAll('.syari-kat-remove').forEach(bindRemove);
    });
})();
(function () {
    var tbody = document.getElementById('hidmah-kat-tbody');
    var tpl = document.getElementById('hidmah-kat-row-tpl');
    var addBtn = document.getElementById('hidmah-kat-add');
    if (!tbody || !tpl || !addBtn) return;

    function reindexRows() {
        tbody.querySelectorAll('[data-hidmah-row]').forEach(function (tr, idx) {
            tr.querySelectorAll('[name^="hidmah_kat_item["]').forEach(function (el) {
                el.name = el.name.replace(/hidmah_kat_item\[\d+]/, 'hidmah_kat_item[' + idx + ']');
            });
        });
    }

    function bindRemove(btn) {
        btn.addEventListener('click', function () {
            var rows = tbody.querySelectorAll('[data-hidmah-row]');
            if (rows.length <= 1) {
                alert('Minimal satu kategori hidmah harus ada.');
                return;
            }
            btn.closest('tr').remove();
            reindexRows();
        });
    }

    tbody.querySelectorAll('.hidmah-kat-remove').forEach(bindRemove);

    addBtn.addEventListener('click', function () {
        var idx = tbody.querySelectorAll('[data-hidmah-row]').length;
        var html = tpl.innerHTML.replace(/__IDX__/g, String(idx));
        var wrap = document.createElement('tbody');
        wrap.innerHTML = html.trim();
        var tr = wrap.firstElementChild;
        tbody.appendChild(tr);
        var input = tr.querySelector('input[type="text"]');
        if (input) input.focus();
        tr.querySelectorAll('.hidmah-kat-remove').forEach(bindRemove);
    });
})();
</script>

<?php
require_once __DIR__ . '/includes/settings_nav.php';
require_once __DIR__ . '/../includes/footer.php';
