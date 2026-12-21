<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/operasional_audit.php';
require_once __DIR__ . '/../helpers/presensi_admin.php';
require_once __DIR__ . '/../helpers/jadwal_ui.php';
require_once __DIR__ . '/../helpers/jadwal_pembimbing.php';
require_once __DIR__ . '/../helpers/jadwal_form_handlers.php';
require_once __DIR__ . '/../helpers/jadwal_jamaah.php';
require_once __DIR__ . '/../helpers/jadwal_jamaah_pembimbing.php';
require_once __DIR__ . '/../helpers/munawib.php';
require_once __DIR__ . '/../helpers/entity_list_sort.php';
require_once __DIR__ . '/../helpers/kegiatan_kategori.php';
require_once __DIR__ . '/../helpers/google_calendar_sync.php';

jadwal_require_module_access();
$gcalJadwalOpenPublic = google_calendar_open_url_public($pdo);
$gcalJadwalOpenInternal = google_calendar_open_url_internal($pdo);
$gcalJadwalShowLinks = google_calendar_has_open_links($pdo);
$auditUserId = (int) ($_SESSION['user']['id'] ?? 0);
$jadwalPembimbingScope = jadwal_is_pembimbing_scope();
$pembimbingScopeId = $jadwalPembimbingScope ? jadwal_current_pembimbing_id($pdo) : 0;

if (!table_exists($pdo, 'kegiatan') || !table_exists($pdo, 'jadwal_kegiatan')) {
    set_flash('error', 'Tabel jadwal belum ada. Jalankan schema_presensi.sql terlebih dahulu.');
    header('Location: ' . app_href('/dashboard.php'));
    exit;
}
if (!column_exists($pdo, 'jadwal_kegiatan', 'pembimbing_id')) {
    $pdo->exec('ALTER TABLE jadwal_kegiatan ADD COLUMN pembimbing_id INT NULL');
}
if (!column_exists($pdo, 'jadwal_kegiatan', 'tempat')) {
    ensure_jadwal_kegiatan_tempat($pdo);
}
if (table_exists($pdo, 'kegiatan') && !column_exists($pdo, 'kegiatan', 'kategori_kegiatan')) {
    ensure_kegiatan_kategori_column($pdo);
}
jadwal_jamaah_munawib_ensure_schema($pdo);

/**
 * Hapus satu slot jadwal + audit + presensi terkait.
 *
 * @return array{ok:bool, presensi:int}
 */
function jadwal_hapus_satu(PDO $pdo, int $id, int $auditUserId): array
{
    if ($id <= 0) {
        return ['ok' => false, 'presensi' => 0];
    }
    $before = jadwal_kegiatan_audit_fetch($pdo, $id);
    if ($before === null) {
        return ['ok' => false, 'presensi' => 0];
    }
    $hapusPresensi = presensi_hapus_untuk_jadwal($pdo, $id);
    $pdo->prepare('DELETE FROM jadwal_kegiatan WHERE id = :id')->execute(['id' => $id]);
    operasional_audit_log(
        $pdo,
        OPERASIONAL_AUDIT_MODUL_JADWAL,
        'DELETE',
        $id,
        $before,
        null,
        $auditUserId,
        'Penghapusan jadwal #' . $id . ($hapusPresensi > 0 ? ' (+ ' . $hapusPresensi . ' presensi)' : '')
    );

    return ['ok' => true, 'presensi' => $hapusPresensi];
}

if (jadwal_handle_post($pdo, $auditUserId, $jadwalPembimbingScope, $pembimbingScopeId)) {
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'hapus_jadwal') {
    $id = (int) ($_POST['id'] ?? 0);
    if ($jadwalPembimbingScope && !jadwal_slot_owned_by_pembimbing($pdo, $id, $pembimbingScopeId)) {
        set_flash('error', 'Anda hanya dapat menghapus jadwal milik sendiri.');
        header('Location: ' . app_href('/jadwal/index.php'));
        exit;
    }
    require_once __DIR__ . '/../helpers/google_calendar_sync.php';
    google_calendar_delete_entity($pdo, 'jadwal_slot', $id);
    $result = jadwal_hapus_satu($pdo, $id, $auditUserId);
    if ($result['ok']) {
        $msg = 'Jadwal berhasil dihapus.';
        if ($result['presensi'] > 0) {
            $msg .= ' Presensi terkait: ' . $result['presensi'] . ' baris ikut dihapus.';
        }
        set_flash('success', $msg);
    } else {
        set_flash('error', 'ID jadwal tidak valid.');
    }
    header('Location: ' . app_href('/jadwal/index.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'hapus_jadwal_massal') {
    $rawIds = $_POST['ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = [];
    }
    $ids = [];
    foreach ($rawIds as $raw) {
        $id = (int) $raw;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    $ids = array_values($ids);

    if ($ids === []) {
        set_flash('error', 'Centang minimal satu jadwal yang akan dihapus.');
        header('Location: ' . app_href('/jadwal/index.php'));
        exit;
    }

    $terhapus = 0;
    $presensiTotal = 0;
    $gagal = 0;
    require_once __DIR__ . '/../helpers/google_calendar_sync.php';
    foreach ($ids as $id) {
        if ($jadwalPembimbingScope && !jadwal_slot_owned_by_pembimbing($pdo, $id, $pembimbingScopeId)) {
            $gagal++;
            continue;
        }
        google_calendar_delete_entity($pdo, 'jadwal_slot', $id);
        $result = jadwal_hapus_satu($pdo, $id, $auditUserId);
        if ($result['ok']) {
            $terhapus++;
            $presensiTotal += $result['presensi'];
        } else {
            $gagal++;
        }
    }

    if ($terhapus > 0) {
        $msg = $terhapus . ' jadwal berhasil dihapus.';
        if ($presensiTotal > 0) {
            $msg .= ' Presensi terkait: ' . $presensiTotal . ' baris ikut dihapus.';
        }
        if ($gagal > 0) {
            $msg .= ' (' . $gagal . ' tidak ditemukan.)';
        }
        set_flash('success', $msg);
    } else {
        set_flash('error', 'Tidak ada jadwal yang berhasil dihapus.');
    }
    header('Location: ' . app_href('/jadwal/index.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'atur_petugas_jadwal') {
    if (!column_exists($pdo, 'jadwal_kegiatan', 'petugas_user_id')) {
        set_flash('error', 'Kolom petugas tetap belum ada. Jalankan migrasi 002.');
        header('Location: ' . app_href('/jadwal/index.php?tab=daftar'));
        exit;
    }
    require_once __DIR__ . '/../helpers/sesi_presensi.php';
    $cekPetugas = sesi_presensi_petugas_id_sah($pdo, (int) ($_POST['petugas_user_id'] ?? 0));
    if (!$cekPetugas['ok']) {
        set_flash('error', (string) ($cekPetugas['pesan'] ?? 'Petugas tetap tidak valid.'));
        header('Location: ' . app_href('/jadwal/index.php?tab=daftar'));
        exit;
    }
    $rawIds = $_POST['ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = [];
    }
    $ids = [];
    foreach ($rawIds as $raw) {
        $sid = (int) $raw;
        if ($sid > 0) {
            $ids[$sid] = $sid;
        }
    }
    $ids = array_values($ids);
    if ($ids === []) {
        set_flash('error', 'Slot jadwal tidak ditemukan.');
        header('Location: ' . app_href('/jadwal/index.php?tab=daftar'));
        exit;
    }
    $berubah = 0;
    $stmtPetugas = $pdo->prepare('UPDATE jadwal_kegiatan SET petugas_user_id = :petugas WHERE id = :id');
    foreach ($ids as $sid) {
        if ($jadwalPembimbingScope && !jadwal_slot_owned_by_pembimbing($pdo, $sid, $pembimbingScopeId)) {
            continue;
        }
        $stmtPetugas->execute([
            'petugas' => $cekPetugas['id'],
            'id' => $sid,
        ]);
        $berubah++;
    }
    set_flash($berubah > 0 ? 'success' : 'error', $berubah > 0 ? 'Petugas tetap disimpan.' : 'Tidak ada slot yang diubah.');
    header('Location: ' . app_href('/jadwal/index.php?tab=daftar'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'atur_pembuka_jadwal') {
    require_once __DIR__ . '/../helpers/sesi_presensi.php';
    ensure_jadwal_pembuka_santri_column($pdo);
    if (!column_exists($pdo, 'jadwal_kegiatan', 'pembuka_santri_id')) {
        set_flash('error', 'Kolom santri pembuka belum tersedia.');
        header('Location: ' . app_href('/jadwal/index.php?tab=daftar&view_kat=jamaah'));
        exit;
    }
    $cekPembuka = sesi_presensi_pembuka_santri_id_sah($pdo, (int) ($_POST['pembuka_santri_id'] ?? 0));
    if (!$cekPembuka['ok']) {
        set_flash('error', (string) ($cekPembuka['pesan'] ?? 'Santri pembuka tidak valid.'));
        header('Location: ' . app_href('/jadwal/index.php?tab=daftar&view_kat=jamaah'));
        exit;
    }
    $rawIds = $_POST['ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = [];
    }
    $ids = [];
    foreach ($rawIds as $raw) {
        $sid = (int) $raw;
        if ($sid > 0) {
            $ids[$sid] = $sid;
        }
    }
    $ids = array_values($ids);
    if ($ids === []) {
        set_flash('error', 'Slot jadwal tidak ditemukan.');
        header('Location: ' . app_href('/jadwal/index.php?tab=daftar&view_kat=jamaah'));
        exit;
    }
    $berubah = 0;
    $stmtPembuka = $pdo->prepare('UPDATE jadwal_kegiatan SET pembuka_santri_id = :pembuka WHERE id = :id');
    foreach ($ids as $sid) {
        if ($jadwalPembimbingScope && !jadwal_slot_owned_by_pembimbing($pdo, $sid, $pembimbingScopeId)) {
            continue;
        }
        $stmtPembuka->execute([
            'pembuka' => $cekPembuka['id'],
            'id' => $sid,
        ]);
        $berubah++;
    }
    set_flash($berubah > 0 ? 'success' : 'error', $berubah > 0 ? 'Santri pembuka Jama\'ah disimpan.' : 'Tidak ada slot yang diubah.');
    header('Location: ' . app_href('/jadwal/index.php?tab=daftar&view_kat=jamaah'));
    exit;
}

if (isset($_GET['grup'])) {
    $g = strtolower(trim((string) $_GET['grup']));
    if (in_array($g, ['kegiatan', 'tingkatan', 'pembimbing'], true)) {
        jadwal_simpan_tampilan_grup($pdo, $g);
    }
    $redir = '/jadwal/index.php';
    if (strtolower(trim((string) ($_GET['density'] ?? ''))) === 'full') {
        $redir .= '?density=full';
    } elseif (($_GET['view'] ?? '') === 'ringkas') {
        $redir .= '?density=comfort';
    }
    header('Location: ' . app_href($redir));
    exit;
}

$tingkatanList = table_exists($pdo, 'tingkatan')
    ? $pdo->query('SELECT nama_tingkatan FROM tingkatan ORDER BY nama_tingkatan ASC')->fetchAll(PDO::FETCH_COLUMN)
    : [];
array_unshift($tingkatanList, 'Semua Tingkatan');
$tingkatanSortIndex = [];
foreach ($tingkatanList as $idx => $namaTg) {
    if ($namaTg === 'Semua Tingkatan') {
        continue;
    }
    $tingkatanSortIndex[(string) $namaTg] = (int) $idx;
}
$kegiatanRows = $pdo->query('SELECT id, nama_kegiatan, COALESCE(kategori_kegiatan, "TAALIM") AS kategori_kegiatan, COALESCE(is_active, 1) AS is_active FROM kegiatan ORDER BY nama_kegiatan ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$kegiatanListAktif = $pdo->query('SELECT id, nama_kegiatan, COALESCE(kategori_kegiatan, "TAALIM") AS kategori_kegiatan FROM kegiatan WHERE COALESCE(is_active, 1) = 1 ORDER BY nama_kegiatan ASC')->fetchAll();
$pembimbingList = (!$jadwalPembimbingScope && table_exists($pdo, 'pembimbing'))
    ? $pdo->query('SELECT id, nama_pembimbing, nip FROM pembimbing ORDER BY ' . pembimbing_list_order_sql(''))->fetchAll()
    : [];
$panelOpen = trim((string) ($_GET['panel'] ?? ''));
if (!in_array($panelOpen, ['kegiatan', 'jadwal'], true)) {
    $panelOpen = '';
}
$preselectKegiatanId = (int) ($_GET['kegiatan_id'] ?? 0);
$jadwalPunyaPetugas = column_exists($pdo, 'jadwal_kegiatan', 'petugas_user_id');
$petugasPresensiList = [];
if ($jadwalPunyaPetugas) {
    require_once __DIR__ . '/../helpers/sesi_presensi.php';
    $petugasPresensiList = sesi_presensi_daftar_petugas($pdo);
}
require_once __DIR__ . '/../helpers/sesi_presensi.php';
ensure_jadwal_pembuka_santri_column($pdo);
$jadwalPunyaPembuka = column_exists($pdo, 'jadwal_kegiatan', 'pembuka_santri_id');
$santriPembukaList = [];
if ($jadwalPunyaPembuka && table_exists($pdo, 'santri')) {
    $santriPembukaList = $pdo->query('
        SELECT id, COALESCE(nama_santri, nama) AS nama, nis
        FROM santri
        WHERE COALESCE(is_aktif, 1) = 1 AND UPPER(COALESCE(status_santri, "AKTIF")) = "AKTIF"
        ORDER BY nama ASC
        LIMIT 500
    ')->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
$sqlPetugas = $jadwalPunyaPetugas
    ? ', j.petugas_user_id, COALESCE(u.nama, "") AS petugas_nama'
    : '';
$sqlPetugasJoin = $jadwalPunyaPetugas ? ' LEFT JOIN users u ON u.id = j.petugas_user_id' : '';
$sqlPembuka = $jadwalPunyaPembuka
    ? ', j.pembuka_santri_id, COALESCE(sp.nama_santri, sp.nama, "") AS pembuka_santri_nama'
    : '';
$sqlPembukaJoin = $jadwalPunyaPembuka ? ' LEFT JOIN santri sp ON sp.id = j.pembuka_santri_id' : '';
$jadwalListSql = "SELECT j.id, j.kegiatan_id, j.pembimbing_id, j.tingkatan, j.hari_ke, j.jam_mulai, j.jam_selesai, j.tempat, k.nama_kegiatan, COALESCE(k.kategori_kegiatan, 'TAALIM') AS kategori_kegiatan, COALESCE(p.nama_pembimbing, '-') AS nama_pembimbing{$sqlPetugas}{$sqlPembuka} FROM jadwal_kegiatan j INNER JOIN kegiatan k ON k.id = j.kegiatan_id LEFT JOIN pembimbing p ON p.id = j.pembimbing_id{$sqlPetugasJoin}{$sqlPembukaJoin}";
if ($jadwalPembimbingScope && $pembimbingScopeId > 0) {
    $stJadwal = $pdo->prepare($jadwalListSql . ' WHERE j.pembimbing_id = :pb ORDER BY k.nama_kegiatan ASC, j.hari_ke ASC, j.jam_mulai ASC, j.tingkatan ASC');
    $stJadwal->execute(['pb' => $pembimbingScopeId]);
    $jadwalList = $stJadwal->fetchAll();
} else {
    $jadwalList = $pdo->query($jadwalListSql . ' ORDER BY k.nama_kegiatan ASC, j.hari_ke ASC, j.jam_mulai ASC, j.tingkatan ASC')->fetchAll();
}

foreach ($jadwalList as &$jadwalRow) {
    if (strtoupper((string) ($jadwalRow['kategori_kegiatan'] ?? 'TAALIM')) !== 'JAMAAH') {
        continue;
    }
    $displayHk = (int) ($jadwalRow['hari_ke'] ?? 0);
    if ($displayHk < 1 || $displayHk > 7) {
        $displayHk = (int) date('N');
    }
    $namaMw = jadwal_jamaah_munawib_nama_untuk_slot($pdo, (string) ($jadwalRow['tingkatan'] ?? ''), $displayHk);
    if ($namaMw !== '') {
        $jadwalRow['nama_pembimbing'] = $namaMw;
        $jadwalRow['munawib_harian'] = true;
    }
}
unset($jadwalRow);

$activeTab = strtolower(trim((string) ($_GET['tab'] ?? 'minggu')));
if ($activeTab === 'jamaah_pembimbing') {
    $activeTab = 'jamaah_munawib';
}
if ($activeTab === 'petugas_jamaah' || $activeTab === 'petugas') {
    header('Location: ' . app_href('/presensi/petugas.php'));
    exit;
}
if (!in_array($activeTab, ['minggu', 'daftar', 'tabel', 'jamaah', 'jamaah_munawib'], true)) {
    $activeTab = 'minggu';
}
$isJadwalUtamaTab = in_array($activeTab, ['minggu', 'daftar', 'tabel'], true);
$viewKatRaw = strtolower(trim((string) ($_GET['view_kat'] ?? '')));
$viewKat = in_array($viewKatRaw, ['taalim', 'jamaah'], true) ? $viewKatRaw : 'taalim';

$filterTingkatan = trim((string) ($_GET['filter_tingkatan'] ?? ''));
$filterHari = (int) ($_GET['filter_hari'] ?? 0);
$filterPembimbingId = (int) ($_GET['filter_pembimbing_id'] ?? 0);
if ($isJadwalUtamaTab) {
    $filterKat = $viewKat === 'jamaah' ? 'JAMAAH' : 'TAALIM';
} else {
    $filterKat = strtoupper(trim((string) ($_GET['filter_kat'] ?? '')));
    if (!in_array($filterKat, kegiatan_kategori_list(), true)) {
        $filterKat = '';
    }
}
$filterKegiatanId = (int) ($_GET['kegiatan_id'] ?? 0);
if ($filterKat !== '') {
    $jadwalList = array_values(array_filter($jadwalList, static function (array $row) use ($filterKat): bool {
        return strtoupper((string) ($row['kategori_kegiatan'] ?? 'TAALIM')) === $filterKat;
    }));
}
if ($filterKegiatanId > 0) {
    $jadwalList = array_values(array_filter($jadwalList, static function (array $row) use ($filterKegiatanId): bool {
        return (int) ($row['kegiatan_id'] ?? 0) === $filterKegiatanId;
    }));
}
if ($filterTingkatan !== '' && $filterTingkatan !== 'Semua Tingkatan') {
    $jadwalList = array_values(array_filter($jadwalList, static function (array $row) use ($filterTingkatan): bool {
        return strcasecmp(trim((string) ($row['tingkatan'] ?? '')), $filterTingkatan) === 0;
    }));
}
if ($filterHari >= 1 && $filterHari <= 7) {
    $jadwalList = array_values(array_filter($jadwalList, static function (array $row) use ($filterHari): bool {
        return (int) ($row['hari_ke'] ?? 0) === $filterHari;
    }));
}
if (!$jadwalPembimbingScope && $filterPembimbingId > 0) {
    $jadwalList = array_values(array_filter($jadwalList, static function (array $row) use ($filterPembimbingId): bool {
        return (int) ($row['pembimbing_id'] ?? 0) === $filterPembimbingId;
    }));
}
$totalKegiatan = count($kegiatanRows);
$totalJadwal = count($jadwalList);
$tingkatanTerjadwal = count(array_unique(array_map(static fn (array $r): string => (string) ($r['tingkatan'] ?? '-'), $jadwalList)));

$hari = [0 => 'Setiap Hari', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

$jamaahEditorRows = jadwal_jamaah_daftar_editor($pdo);
$jamaahMunawibMap = jadwal_jamaah_munawib_map($pdo);
$munawibList = (!$jadwalPembimbingScope && table_exists($pdo, 'munawib'))
    ? munawib_list_aktif($pdo)
    : [];

$tampilanGrup = jadwal_tampilan_grup($pdo);
$tampilanGrupDaftar = $tampilanGrup;
if ($activeTab === 'daftar' && $viewKat === 'taalim' && !isset($_GET['grup']) && $tampilanGrupDaftar === 'kegiatan') {
    $tampilanGrupDaftar = 'tingkatan';
}
$jadwalGrouped = [];
if ($activeTab === 'daftar') {
    if ($viewKat === 'jamaah') {
        $tampilanGrupDaftar = 'kegiatan';
        $jadwalGrouped = jadwal_kelompokkan_per_kegiatan($jadwalList);
        jadwal_urutkan_grup_hari_jam($jadwalGrouped);
        ksort($jadwalGrouped, SORT_NATURAL | SORT_FLAG_CASE);
    } elseif ($tampilanGrupDaftar === 'pembimbing') {
        $jadwalGrouped = jadwal_kelompokkan_per_pembimbing($jadwalList);
        jadwal_urutkan_grup_hari_jam($jadwalGrouped);
        ksort($jadwalGrouped, SORT_NATURAL | SORT_FLAG_CASE);
    } elseif ($tampilanGrupDaftar === 'tingkatan') {
        $jadwalGrouped = jadwal_kelompokkan_per_tingkatan($jadwalList);
        jadwal_urutkan_grup_hari($jadwalGrouped);
        $tingkatanSortIndexDaftar = array_flip(array_values($tingkatanList));
        uksort($jadwalGrouped, static function (string $a, string $b) use ($tingkatanSortIndexDaftar): int {
            $ia = $tingkatanSortIndexDaftar[$a] ?? PHP_INT_MAX;
            $ib = $tingkatanSortIndexDaftar[$b] ?? PHP_INT_MAX;
            if ($ia !== $ib) {
                return $ia <=> $ib;
            }

            return strcmp($a, $b);
        });
    } else {
        $jadwalGrouped = jadwal_kelompokkan_per_kegiatan($jadwalList);
        jadwal_urutkan_grup_hari_jam($jadwalGrouped);
        ksort($jadwalGrouped, SORT_NATURAL | SORT_FLAG_CASE);
    }
}

$jadwalDensityRaw = strtolower(trim((string) ($_GET['density'] ?? '')));
if ($jadwalDensityRaw === 'full') {
    $jadwalDensity = 'full';
} elseif (($_GET['view'] ?? '') === 'ringkas') {
    $jadwalDensity = 'comfort';
    jadwal_simpan_tampilan_grup($pdo, 'kegiatan');
} else {
    $jadwalDensity = 'comfort';
}

$pageTitle = 'Jadwal Kegiatan';
$bodyClass = 'jadwal-page jadwal-page--focus jadwal-page--' . ($jadwalDensity === 'full' ? 'full' : 'comfort')
    . ' jadwal-page--kat-' . ($isJadwalUtamaTab ? $viewKat : 'all');
$pageScripts = [app_asset_href('/assets/js/jadwal-ui.js')];
$showJadwalAksi = !$jadwalPembimbingScope;
$kegiatanListEdit = array_map(
    static fn (array $row): array => [
        'id' => (int) ($row['id'] ?? 0),
        'nama_kegiatan' => (string) ($row['nama_kegiatan'] ?? ''),
        'kategori_kegiatan' => (string) ($row['kategori_kegiatan'] ?? 'TAALIM'),
    ],
    $kegiatanRows
);
$jadwalTabQs = static function (string $tab, array $extra = []) use ($jadwalDensity, $filterTingkatan, $filterHari, $filterKat, $filterKegiatanId, $filterPembimbingId, $jadwalPembimbingScope, $viewKat): string {
    $extraCopy = $extra;
    $hariOverride = null;
    if (array_key_exists('filter_hari', $extraCopy)) {
        $hariOverride = (int) $extraCopy['filter_hari'];
        unset($extraCopy['filter_hari']);
    }
    $densityOverride = null;
    if (array_key_exists('density', $extraCopy)) {
        $densityOverride = strtolower(trim((string) $extraCopy['density']));
        unset($extraCopy['density']);
    }
    $viewKatOverride = null;
    if (array_key_exists('view_kat', $extraCopy)) {
        $viewKatOverride = strtolower(trim((string) $extraCopy['view_kat']));
        unset($extraCopy['view_kat']);
    }
    $q = array_merge(['tab' => $tab], $extraCopy);
    if ($densityOverride === 'full' || ($densityOverride === null && $jadwalDensity === 'full')) {
        $q['density'] = 'full';
    }
    if (in_array($tab, ['minggu', 'daftar', 'tabel'], true)) {
        $vk = in_array($viewKatOverride, ['taalim', 'jamaah'], true) ? $viewKatOverride : $viewKat;
        $q['view_kat'] = $vk;
    } elseif ($filterKat !== '') {
        $q['filter_kat'] = $filterKat;
    }
    if ($filterKegiatanId > 0) {
        $q['kegiatan_id'] = (string) $filterKegiatanId;
    }
    if (!$jadwalPembimbingScope && $filterPembimbingId > 0) {
        $q['filter_pembimbing_id'] = (string) $filterPembimbingId;
    }
    if ($filterTingkatan !== '' && $filterTingkatan !== 'Semua Tingkatan') {
        $q['filter_tingkatan'] = $filterTingkatan;
    }
    $useHari = $hariOverride !== null ? $hariOverride : $filterHari;
    if ($useHari >= 1 && $useHari <= 7) {
        $q['filter_hari'] = (string) $useHari;
    }

    return '?' . http_build_query($q);
};
$jadwalDuplicateGroups = jadwal_find_duplicate_nama_tingkatan($pdo);
require_once __DIR__ . '/../includes/header.php';
$err = get_flash('error');
$ok = get_flash('success');
?>

<?php if ($err): ?><div class="alert alert-danger py-2 small"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="alert alert-success py-2 small"><?= htmlspecialchars($ok) ?></div><?php endif; ?>

<?php require __DIR__ . '/../includes/partials/jadwal_duplicate_warning.php'; ?>

<?php require __DIR__ . '/../includes/partials/jadwal_toolbar.php'; ?>

<?php if ($gcalJadwalShowLinks): ?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="small text-muted mb-0">
            <i class="fa-brands fa-google me-1"></i> Jadwal tersinkron dengan Google Calendar ·
            <a href="<?= htmlspecialchars(app_href('/settings/google_calendar.php')) ?>">Pengaturan</a>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars($gcalJadwalOpenPublic) ?>" target="_blank" rel="noopener noreferrer">
                <i class="fa-solid fa-up-right-from-square me-1"></i> Buka kalender publik
            </a>
            <?php if (trim((string) google_calendar_settings($pdo)['internal_id']) !== ''): ?>
            <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars($gcalJadwalOpenInternal) ?>" target="_blank" rel="noopener noreferrer">
                Buka internal
            </a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/partials/jadwal_inline_panels.php'; ?>

<div class="card shadow-sm mb-4 border-0 jadwal-view-card">
    <div class="card-body pt-2">
        <?php if ($activeTab === 'jamaah'): ?>
            <?php require __DIR__ . '/../includes/partials/jadwal_jamaah_waktu.php'; ?>
        <?php elseif ($activeTab === 'jamaah_munawib'): ?>
            <?php require __DIR__ . '/../includes/partials/jadwal_jamaah_pembimbing.php'; ?>
        <?php elseif ($activeTab === 'minggu'): ?>
            <?php require __DIR__ . '/../includes/partials/jadwal_legend.php'; ?>
            <?php require __DIR__ . '/../includes/partials/jadwal_minggu_grid.php'; ?>
        <?php elseif ($activeTab === 'daftar'): ?>
            <?php require __DIR__ . '/../includes/partials/jadwal_legend.php'; ?>
            <?php if ($filterHari >= 1 && $filterHari <= 7): ?>
            <div class="alert alert-light border py-2 px-3 small mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span class="mb-0">Menampilkan jadwal <strong><?= htmlspecialchars($hari[$filterHari] ?? ('Hari ' . $filterHari)) ?></strong></span>
                <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(app_href('/jadwal/index.php' . $jadwalTabQs('daftar', ['filter_hari' => 0]))) ?>">Tampilkan semua hari</a>
            </div>
            <?php endif; ?>
            <p class="text-muted small mb-3 d-none d-lg-block">
                Satu baris = satu slot waktu (hari &amp; tingkatan digabung).
                <?php if ($viewKat === 'jamaah'): ?>
                    Dikelompokkan per kegiatan.
                <?php else: ?>
                    Dikelompokkan per <?= $tampilanGrupDaftar === 'pembimbing' ? 'pembimbing' : ($tampilanGrupDaftar === 'tingkatan' ? 'tingkatan' : 'kegiatan') ?>.
                <?php endif; ?>
            </p>
            <?php
            $tampilanGrup = $tampilanGrupDaftar;
            require __DIR__ . '/../includes/partials/jadwal_daftar_grup.php';
            $tampilanGrup = jadwal_tampilan_grup($pdo);
            ?>
        <?php else: ?>
            <?php require __DIR__ . '/../includes/partials/jadwal_matrix_kegiatan.php'; ?>
        <?php endif; ?>
    </div>
</div>

<button type="button" class="jadwal-fab d-lg-none jadwal-panel-toggle" data-panel="jadwal" aria-label="Tambah jadwal">
    <i class="fa-solid fa-plus" aria-hidden="true"></i>
</button>

<?php if ($showJadwalAksi): ?>
    <form method="post" id="form-jadwal-delete-one" class="d-none">
        <input type="hidden" name="action" value="hapus_jadwal_massal">
    </form>
    <?php
    $kegiatanList = $kegiatanListEdit;
    require __DIR__ . '/../includes/partials/jadwal_detail_modal.php';
    require __DIR__ . '/../includes/partials/jadwal_quick_edit_modal.php';
    ?>
<?php endif; ?>

<div id="jadwal-context-menu" class="jadwal-context-menu d-none" role="menu">
    <button type="button" class="jadwal-context-menu__item" data-action="edit"><i class="fa-solid fa-pen me-2"></i>Edit</button>
    <a href="#" class="jadwal-context-menu__item jadwal-context-menu__link" data-action="full"><i class="fa-solid fa-up-right-from-square me-2"></i>Form lengkap</a>
    <button type="button" class="jadwal-context-menu__item text-danger" data-action="delete"><i class="fa-solid fa-trash me-2"></i>Hapus</button>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
