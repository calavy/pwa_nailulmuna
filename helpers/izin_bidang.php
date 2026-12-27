<?php

declare(strict_types=1);

/**
 * Alur persetujuan izin berbasis bidang (Kesehatan / Ketertiban / Kabid / Pengasuh).
 * Akun melekat permission key jabatan — bukan nama orang.
 */

require_once __DIR__ . '/app.php';

function izin_bidang_sla_jam_awan(): int
{
    return 6;
}

function izin_bidang_sla_jam_kabid_asrama(): int
{
    return 6;
}

function izin_bidang_sla_jam_ketua_yayasan(): int
{
    return 12;
}

function izin_bidang_sla_jam_pengasuh(): int
{
    return 18;
}

/** @return list<string> */
function izin_bidang_hubungan_opsi(): array
{
    return [
        'ayah',
        'ibu',
        'wali',
        'saudara_kandung',
        'kakek_nenek_kandung',
        'paman_bibi_kandung',
    ];
}

/** @return array<string, string> */
function izin_bidang_hubungan_label(): array
{
    return [
        'ayah' => 'Ayah',
        'ibu' => 'Ibu',
        'wali' => 'Wali',
        'saudara_kandung' => 'Saudara kandung',
        'kakek_nenek_kandung' => 'Kakek-nenek kandung',
        'paman_bibi_kandung' => 'Paman/bibi kandung',
    ];
}

function izin_bidang_hubungan_valid(string $hubungan): bool
{
    return in_array(strtolower(trim($hubungan)), izin_bidang_hubungan_opsi(), true);
}

function izin_bidang_hubungan_normalize(string $hubungan): string
{
    $h = strtolower(trim($hubungan));

    return izin_bidang_hubungan_valid($h) ? $h : '';
}

/** @return list<string> */
function izin_bidang_permission_keys(): array
{
    return [
        'izin_koordinator_kesehatan',
        'izin_awan_kesehatan',
        'izin_koordinator_ketertiban',
        'izin_awan_ketertiban',
        'izin_kabid_asrama',
        'izin_kabid_tugas',
        'izin_ketua_yayasan',
    ];
}

/** @return array<string, string> */
function izin_bidang_tahap_label(): array
{
    return [
        'petugas' => 'Saringan petugas',
        'koordinator_kesehatan' => 'Koordinator Kesehatan',
        'awan_kesehatan' => "A'wan Kesehatan",
        'koordinator_ketertiban' => 'Koordinator Ketertiban',
        'awan_ketertiban' => "A'wan Ketertiban",
        'kabid_asrama' => 'Kepala Bidang',
        'kabid_tugas' => 'Kepala Bidang (izin tugas)',
        'ketua_yayasan' => 'Ketua Yayasan',
        'pengasuh' => 'Pengasuh',
        'selesai' => 'Selesai',
    ];
}

function izin_bidang_label_tahap(string $tahap): string
{
    $map = izin_bidang_tahap_label();

    return $map[$tahap] ?? $tahap;
}

function izin_bidang_ensure(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (!table_exists($pdo, 'perizinan')) {
        return;
    }

    // Perluas tahap_izin agar muat nama tahap bidang.
    if (column_exists($pdo, 'perizinan', 'tahap_izin')) {
        try {
            $pdo->exec('ALTER TABLE perizinan MODIFY COLUMN tahap_izin VARCHAR(40) NULL DEFAULT NULL');
            pondok_schema_columns_forget($pdo, 'perizinan');
        } catch (Throwable $e) {
            /* abaikan jika tidak perlu */
        }
    }

    $tambah = [
        'izin_tahap_masuk_at' => 'ALTER TABLE perizinan ADD COLUMN izin_tahap_masuk_at DATETIME NULL DEFAULT NULL',
        'izin_diajukan_bidang_at' => 'ALTER TABLE perizinan ADD COLUMN izin_diajukan_bidang_at DATETIME NULL DEFAULT NULL',
        'izin_eskalasi_ke' => 'ALTER TABLE perizinan ADD COLUMN izin_eskalasi_ke VARCHAR(40) NULL DEFAULT NULL',
        'izin_bidang_catatan' => 'ALTER TABLE perizinan ADD COLUMN izin_bidang_catatan VARCHAR(500) NULL DEFAULT NULL',
        'izin_bidang_user_id' => 'ALTER TABLE perizinan ADD COLUMN izin_bidang_user_id INT NULL DEFAULT NULL',
        'izin_bidang_nama' => 'ALTER TABLE perizinan ADD COLUMN izin_bidang_nama VARCHAR(120) NULL DEFAULT NULL',
        'keluarga_inti_nama' => 'ALTER TABLE perizinan ADD COLUMN keluarga_inti_nama VARCHAR(120) NULL DEFAULT NULL',
        'keluarga_inti_hubungan' => 'ALTER TABLE perizinan ADD COLUMN keluarga_inti_hubungan VARCHAR(40) NULL DEFAULT NULL',
        'keluarga_inti_ulang_1bln' => 'ALTER TABLE perizinan ADD COLUMN keluarga_inti_ulang_1bln TINYINT(1) NOT NULL DEFAULT 0',
        'perpanjangan_ke' => 'ALTER TABLE perizinan ADD COLUMN perpanjangan_ke SMALLINT NOT NULL DEFAULT 0',
        'perpanjangan_pending_tgl' => 'ALTER TABLE perizinan ADD COLUMN perpanjangan_pending_tgl DATE NULL DEFAULT NULL',
        'perpanjangan_pending_alasan' => 'ALTER TABLE perizinan ADD COLUMN perpanjangan_pending_alasan VARCHAR(500) NULL DEFAULT NULL',
    ];
    $changed = false;
    foreach ($tambah as $kolom => $sql) {
        if (column_exists($pdo, 'perizinan', $kolom)) {
            continue;
        }
        try {
            $pdo->exec($sql);
            $changed = true;
            pondok_schema_columns_forget($pdo, 'perizinan');
        } catch (PDOException $e) {
            $pesan = strtolower($e->getMessage());
            if (!str_contains($pesan, 'duplicate column') && !str_contains($pesan, '1060')) {
                throw $e;
            }
            pondok_schema_columns_forget($pdo, 'perizinan');
        }
    }
    if ($changed) {
        pondok_schema_columns_forget($pdo, 'perizinan');
    }
}

/**
 * Bidang untuk jenis izin: kesehatan (SAKIT) atau ketertiban (selain sakit).
 */
function izin_bidang_untuk_jenis(string $jenisIzin): string
{
    return strtoupper(trim($jenisIzin)) === 'SAKIT' ? 'kesehatan' : 'ketertiban';
}

function izin_bidang_perlu_kabid_tugas(string $jenisIzin, string $keluarJenis = ''): bool
{
    $j = strtoupper(trim($jenisIzin));
    if ($j === 'TUGAS') {
        return true;
    }
    $kj = strtolower(trim($keluarJenis));

    return in_array($kj, ['tugas_kelas', 'tugas_pondok'], true);
}

function izin_bidang_tahap_koordinator(string $bidang): string
{
    return $bidang === 'kesehatan' ? 'koordinator_kesehatan' : 'koordinator_ketertiban';
}

function izin_bidang_tahap_awan(string $bidang): string
{
    return $bidang === 'kesehatan' ? 'awan_kesehatan' : 'awan_ketertiban';
}

/**
 * @return list<string>
 */
function izin_bidang_permission_untuk_tahap(string $tahap): array
{
    return match ($tahap) {
        'koordinator_kesehatan' => ['izin_koordinator_kesehatan'],
        'awan_kesehatan' => ['izin_awan_kesehatan', 'izin_koordinator_kesehatan'],
        'koordinator_ketertiban' => ['izin_koordinator_ketertiban'],
        'awan_ketertiban' => ['izin_awan_ketertiban', 'izin_koordinator_ketertiban'],
        'kabid_asrama' => ['izin_kabid_asrama'],
        'kabid_tugas' => ['izin_kabid_tugas', 'izin_kabid_asrama'],
        'ketua_yayasan' => ['izin_ketua_yayasan'],
        'pengasuh' => [],
        default => [],
    };
}

function izin_bidang_user_punya_permission(string $key): bool
{
    if (function_exists('is_super_admin') && is_super_admin()) {
        return true;
    }
    if (!function_exists('user_can_access_permission_key')) {
        return false;
    }

    return user_can_access_permission_key($key);
}

function izin_bidang_user_boleh_tahap(string $tahap): bool
{
    if (function_exists('is_super_admin') && is_super_admin()) {
        return true;
    }
    $role = strtolower(trim((string) ($_SESSION['user']['role'] ?? '')));
    if (in_array($role, ['admin', 'pengasuh', 'kiai'], true) && $tahap === 'pengasuh') {
        return true;
    }
    foreach (izin_bidang_permission_untuk_tahap($tahap) as $key) {
        if (izin_bidang_user_punya_permission($key)) {
            return true;
        }
    }

    return false;
}

/**
 * @return list<string>
 */
function izin_bidang_tahap_yang_boleh_user(): array
{
    $semua = [
        'koordinator_kesehatan',
        'koordinator_ketertiban',
        'kabid_asrama',
        'kabid_tugas',
        'ketua_yayasan',
        'pengasuh',
    ];
    $out = [];
    foreach ($semua as $t) {
        if (izin_bidang_user_boleh_tahap($t)) {
            $out[] = $t;
        }
    }

    return $out;
}

function izin_bidang_set_tahap(PDO $pdo, int $izinId, string $tahap, bool $mulaiJamBidang = false): void
{
    izin_bidang_ensure($pdo);
    $sql = 'UPDATE perizinan SET tahap_izin = :tahap, izin_tahap_masuk_at = NOW()';
    $params = ['tahap' => $tahap, 'id' => $izinId];
    if ($mulaiJamBidang && column_exists($pdo, 'perizinan', 'izin_diajukan_bidang_at')) {
        $sql .= ', izin_diajukan_bidang_at = COALESCE(izin_diajukan_bidang_at, NOW())';
    }
    $sql .= ' WHERE id = :id';
    $pdo->prepare($sql)->execute($params);
}

/**
 * Setelah saringan petugas / input petugas: antre ke koordinator bidang (atau pengasuh jika darurat).
 *
 * @return array{tahap:string,message:string}
 */
function izin_bidang_antrikan(PDO $pdo, int $izinId, string $jenisIzin, bool $darurat = false, string $keluarJenis = ''): array
{
    izin_bidang_ensure($pdo);
    if ($darurat) {
        izin_bidang_set_tahap($pdo, $izinId, 'pengasuh', true);
        require_once __DIR__ . '/izin_tahap_notif.php';
        izin_tahap_setelah_masuk($pdo, $izinId);

        return [
            'tahap' => 'pengasuh',
            'message' => 'Jalur darurat: menunggu keputusan Pengasuh.',
        ];
    }
    $bidang = izin_bidang_untuk_jenis($jenisIzin);
    $tahap = izin_bidang_tahap_koordinator($bidang);
    izin_bidang_set_tahap($pdo, $izinId, $tahap, true);
    require_once __DIR__ . '/izin_tahap_notif.php';
    izin_tahap_setelah_masuk($pdo, $izinId);
    $tahap = (string) (($pdo->query('SELECT tahap_izin FROM perizinan WHERE id = ' . (int) $izinId)->fetchColumn()) ?: $tahap);
    $label = izin_bidang_label_tahap($tahap);
    $extra = izin_bidang_perlu_kabid_tugas($jenisIzin, $keluarJenis)
        ? ' Setelah itu masih membutuhkan persetujuan Kabid untuk izin tugas.'
        : '';

    return [
        'tahap' => $tahap,
        'message' => 'Menunggu ' . $label . '.' . $extra,
    ];
}

/**
 * Dipakai dari perizinan_finalisasi_setelah_input: jangan auto-setujui; antre bidang.
 *
 * @return array{ok:bool,message:string,wa?:array}
 */
function izin_bidang_antrikan_dari_input(PDO $pdo, int $izinId, int $userId): array
{
    izin_bidang_ensure($pdo);
    require_once __DIR__ . '/perizinan_approval.php';
    $row = perizinan_fetch_izin_dengan_santri($pdo, $izinId);
    if ($row === null) {
        return ['ok' => false, 'message' => 'Data izin tidak ditemukan.'];
    }
    if (strtoupper((string) ($row['approval_status'] ?? '')) === 'DISETUJUI') {
        return ['ok' => true, 'message' => 'Izin sudah aktif.', 'wa' => ['pembimbing' => 0, 'grup' => 0, 'pengurus' => 0, 'total' => 0]];
    }
    $jenis = (string) ($row['jenis_izin'] ?? 'KELUAR');
    $keluarJenis = (string) ($row['keluar_jenis'] ?? '');
    $hasil = izin_bidang_antrikan($pdo, $izinId, $jenis, false, $keluarJenis);
    if ($userId > 0 && column_exists($pdo, 'perizinan', 'petugas_user_id')) {
        $nama = trim((string) ($_SESSION['user']['nama'] ?? $_SESSION['user']['username'] ?? 'Petugas'));
        $pdo->prepare('
            UPDATE perizinan
               SET petugas_user_id = COALESCE(petugas_user_id, :uid),
                   petugas_nama = COALESCE(NULLIF(petugas_nama, ""), :nama)
             WHERE id = :id
        ')->execute([
            'uid' => $userId,
            'nama' => mb_substr($nama, 0, 120),
            'id' => $izinId,
        ]);
    }

    return [
        'ok' => true,
        'message' => $hasil['message'] . ' Izin belum aktif sampai disetujui pejabat bidang.',
        'wa' => ['pembimbing' => 0, 'grup' => 0, 'pengurus' => 0, 'total' => 0],
        'izin_id' => $izinId,
        'pending_bidang' => true,
    ];
}

/**
 * @return list<array<string, mixed>>
 */
function izin_bidang_antrian_list(PDO $pdo, ?array $tahapFilter = null, int $limit = 80): array
{
    izin_bidang_ensure($pdo);
    if (!table_exists($pdo, 'perizinan') || !table_exists($pdo, 'santri')) {
        return [];
    }
    require_once __DIR__ . '/santri_operasional.php';
    $aktif = santri_sql_aktif_only('s');
    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $limit = max(1, min(200, $limit));

    if ($tahapFilter === null) {
        $tahapFilter = izin_bidang_tahap_yang_boleh_user();
    }
    $tahapFilter = array_values(array_filter($tahapFilter, static fn($t): bool => is_string($t) && $t !== ''));
    if ($tahapFilter === []) {
        return [];
    }

    $placeholders = [];
    $params = [];
    foreach ($tahapFilter as $i => $t) {
        $key = 't' . $i;
        $placeholders[] = ':' . $key;
        $params[$key] = $t;
    }

    $keluargaCols = '';
    if (column_exists($pdo, 'perizinan', 'keluarga_inti_nama')) {
        $keluargaCols = ', i.keluarga_inti_nama, i.keluarga_inti_hubungan, i.keluarga_inti_ulang_1bln';
    }
    $eskalasiCols = '';
    if (column_exists($pdo, 'perizinan', 'izin_tahap_masuk_at')) {
        $eskalasiCols = ', i.izin_tahap_masuk_at, i.izin_diajukan_bidang_at, i.izin_eskalasi_ke, i.perpanjangan_pending_tgl, i.perpanjangan_pending_alasan, i.perpanjangan_ke';
    }

    $sql = '
        SELECT i.id, i.santri_id, i.jenis_izin, i.syari_kategori, i.jalur_izin, i.keluar_jenis, i.keluar_grup,
               i.penanggung_jawab_izin, i.hari_diajukan, i.izin_khusus, i.melewati_syarat_alpa, i.alasan_penanda,
               i.tanggal_mulai, i.tanggal_selesai, i.jam_mulai, i.jam_selesai, i.alasan, i.tujuan, i.tahap_izin,
               i.petugas_nama, i.petugas_catatan, i.petugas_saran_hari, i.pemberi_izin, i.approval_status,
               s.' . $nameCol . ' AS nama_santri, s.nis, s.tingkatan
               ' . $keluargaCols . $eskalasiCols . '
        FROM perizinan i
        INNER JOIN santri s ON s.id = i.santri_id AND ' . $aktif . '
        WHERE i.tahap_izin IN (' . implode(',', $placeholders) . ')
          AND (
                i.approval_status = "PENDING"
                OR (i.approval_status = "DISETUJUI" AND i.perpanjangan_pending_tgl IS NOT NULL)
              )
        ORDER BY i.id DESC
        LIMIT ' . $limit;
    $st = $pdo->prepare($sql);
    $st->execute($params);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * @return array{ok:bool,message:string}
 */
function izin_bidang_setujui(PDO $pdo, int $izinId, string $catatan = ''): array
{
    izin_bidang_ensure($pdo);
    require_once __DIR__ . '/perizinan_approval.php';
    require_once __DIR__ . '/izin_alur.php';

    $user = izin_alur_user_sekarang();
    if ($izinId <= 0 || $user['id'] <= 0) {
        return ['ok' => false, 'message' => 'Data tidak valid.'];
    }

    $st = $pdo->prepare('SELECT * FROM perizinan WHERE id = :id LIMIT 1');
    $st->execute(['id' => $izinId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return ['ok' => false, 'message' => 'Permohonan tidak ditemukan.'];
    }

    $tahap = (string) ($row['tahap_izin'] ?? '');
    $status = strtoupper((string) ($row['approval_status'] ?? ''));
    $pendingPerpanjang = trim((string) ($row['perpanjangan_pending_tgl'] ?? '')) !== '';
    if ($status !== 'PENDING' && !($status === 'DISETUJUI' && $pendingPerpanjang)) {
        return ['ok' => false, 'message' => 'Permohonan tidak menunggu persetujuan.'];
    }
    if (!izin_bidang_user_boleh_tahap($tahap)) {
        return ['ok' => false, 'message' => 'Anda tidak berwenang menyetujui pada tahap ' . izin_bidang_label_tahap($tahap) . '.'];
    }
    require_once __DIR__ . '/user_kerabat_santri.php';
    if (user_kerabat_santri_terkait($pdo, (int) $user['id'], (int) ($row['santri_id'] ?? 0))) {
        return ['ok' => false, 'message' => user_kerabat_pesan_kunci()];
    }

    $catatan = mb_substr(trim($catatan), 0, 500);
    $jenis = (string) ($row['jenis_izin'] ?? '');
    $keluarJenis = (string) ($row['keluar_jenis'] ?? '');

    // Perpanjangan kedua menunggu pengasuh.
    if ($tahap === 'pengasuh' && $pendingPerpanjang) {
        return izin_bidang_pengasuh_setujui_perpanjangan($pdo, $row, $catatan);
    }

    $pdo->prepare('
        UPDATE perizinan
           SET izin_bidang_user_id = :uid,
               izin_bidang_nama = :nama,
               izin_bidang_catatan = :catatan
         WHERE id = :id
    ')->execute([
        'uid' => $user['id'],
        'nama' => mb_substr($user['nama'], 0, 120),
        'catatan' => $catatan !== '' ? $catatan : null,
        'id' => $izinId,
    ]);

    // Dari koordinator/awan/kabid_asrama: TUGAS masih perlu kabid_tugas (kecuali sudah di tahap kabid_tugas / kabid_asrama menutup).
    $perluKabidTugas = izin_bidang_perlu_kabid_tugas($jenis, $keluarJenis);
    $tahapBidang = [
        'koordinator_kesehatan',
        'koordinator_ketertiban',
    ];
    if ($perluKabidTugas && in_array($tahap, $tahapBidang, true)) {
        izin_bidang_set_tahap($pdo, $izinId, 'kabid_tugas', false);
        require_once __DIR__ . '/izin_tahap_notif.php';
        izin_tahap_setelah_masuk($pdo, $izinId);

        return ['ok' => true, 'message' => 'Disetujui bidang. Menunggu Kabid untuk izin tugas.'];
    }

    // Setujui final.
    $info = perizinan_fetch_izin_dengan_santri($pdo, $izinId);
    if ($info === null) {
        return ['ok' => false, 'message' => 'Data izin tidak ditemukan.'];
    }
    $res = perizinan_setujui_izin_satu($pdo, $info, $user['id'], false, [], false, null, true);
    if (empty($res['ok'])) {
        return ['ok' => false, 'message' => (string) ($res['message'] ?? 'Gagal menyetujui izin.')];
    }
    $pdo->prepare('UPDATE perizinan SET tahap_izin = "selesai" WHERE id = :id')->execute(['id' => $izinId]);
    if ((int) ($row['petugas_saran_hari'] ?? 0) > 0) {
        izin_alur_catat_hari_disetujui($pdo, $izinId, (int) $row['petugas_saran_hari']);
    }

    return ['ok' => true, 'message' => 'Izin disetujui dan aktif.'];
}

/**
 * @param array<string, mixed> $row
 * @return array{ok:bool,message:string}
 */
function izin_bidang_pengasuh_setujui_perpanjangan(PDO $pdo, array $row, string $catatan): array
{
    $izinId = (int) ($row['id'] ?? 0);
    $tgl = trim((string) ($row['perpanjangan_pending_tgl'] ?? ''));
    if ($izinId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
        return ['ok' => false, 'message' => 'Data perpanjangan tidak valid.'];
    }
    $user = izin_alur_user_sekarang();
    $alasanPending = trim((string) ($row['perpanjangan_pending_alasan'] ?? ''));
    $alasanLama = (string) ($row['alasan'] ?? '');
    $catatanGabung = $alasanLama;
    if ($alasanPending !== '') {
        $catatanGabung .= "\n[Perpanjangan ke-2 disetujui pengasuh " . date('d/m/Y H:i') . ']: ' . $alasanPending;
    }
    if ($catatan !== '') {
        $catatanGabung .= "\n[Catatan pengasuh]: " . $catatan;
    }
    $ke = max(2, (int) ($row['perpanjangan_ke'] ?? 1) + 1);
    $pdo->prepare('
        UPDATE perizinan
           SET tanggal_selesai = :tgl,
               alasan = :alasan,
               perpanjangan_ke = :ke,
               perpanjangan_pending_tgl = NULL,
               perpanjangan_pending_alasan = NULL,
               tahap_izin = "selesai",
               approval_status = "DISETUJUI",
               izin_bidang_user_id = :uid,
               izin_bidang_nama = :nama,
               izin_bidang_catatan = :catatan
         WHERE id = :id
    ')->execute([
        'tgl' => $tgl,
        'alasan' => mb_substr($catatanGabung, 0, 2000),
        'ke' => $ke,
        'uid' => $user['id'],
        'nama' => mb_substr($user['nama'], 0, 120),
        'catatan' => $catatan !== '' ? mb_substr($catatan, 0, 500) : null,
        'id' => $izinId,
    ]);

    return ['ok' => true, 'message' => 'Perpanjangan kedua disetujui sampai ' . $tgl . '.'];
}

/**
 * @return array{ok:bool,message:string}
 */
function izin_bidang_tolak(PDO $pdo, int $izinId, string $alasan): array
{
    izin_bidang_ensure($pdo);
    require_once __DIR__ . '/izin_alur.php';

    $user = izin_alur_user_sekarang();
    $st = $pdo->prepare('SELECT id, santri_id, tahap_izin, approval_status, perpanjangan_pending_tgl FROM perizinan WHERE id = :id LIMIT 1');
    $st->execute(['id' => $izinId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return ['ok' => false, 'message' => 'Permohonan tidak menunggu persetujuan.'];
    }
    $status = strtoupper((string) ($row['approval_status'] ?? ''));
    $pendingPerpanjang = trim((string) ($row['perpanjangan_pending_tgl'] ?? '')) !== '';
    if ($status !== 'PENDING' && !($status === 'DISETUJUI' && $pendingPerpanjang)) {
        return ['ok' => false, 'message' => 'Permohonan tidak menunggu persetujuan.'];
    }
    $tahap = (string) ($row['tahap_izin'] ?? '');
    if (!izin_bidang_user_boleh_tahap($tahap)) {
        return ['ok' => false, 'message' => 'Anda tidak berwenang menolak pada tahap ini.'];
    }
    require_once __DIR__ . '/user_kerabat_santri.php';
    if (user_kerabat_santri_terkait($pdo, (int) $user['id'], (int) ($row['santri_id'] ?? 0))) {
        return ['ok' => false, 'message' => user_kerabat_pesan_kunci()];
    }

    // Tolak perpanjangan pending: batalkan pending, izin aktif tetap.
    if ($pendingPerpanjang) {
        $pdo->prepare('
            UPDATE perizinan
               SET perpanjangan_pending_tgl = NULL,
                   perpanjangan_pending_alasan = NULL,
                   tahap_izin = "selesai",
                   izin_bidang_catatan = :catatan
             WHERE id = :id
        ')->execute([
            'catatan' => mb_substr(trim($alasan) !== '' ? trim($alasan) : 'Perpanjangan ditolak pengasuh', 0, 500),
            'id' => $izinId,
        ]);

        return ['ok' => true, 'message' => 'Perpanjangan ditolak. Tanggal izin semula tetap berlaku.'];
    }

    $pdo->prepare('
        UPDATE perizinan
           SET izin_bidang_user_id = :uid, izin_bidang_nama = :nama
         WHERE id = :id
    ')->execute([
        'uid' => $user['id'],
        'nama' => mb_substr($user['nama'], 0, 120),
        'id' => $izinId,
    ]);
    $alasan = trim($alasan);
    if ($alasan === '') {
        $alasan = 'Ditolak ' . izin_bidang_label_tahap($tahap) . '.';
    }
    izin_alur_tolak($pdo, $izinId, $alasan, 0);
    izin_alur_kabari_wali_ditolak($pdo, (int) ($row['santri_id'] ?? 0), $alasan);

    return ['ok' => true, 'message' => 'Permohonan ditolak.'];
}

/**
 * Eskalasi SLA tanpa A'wan:
 * 6 jam koordinator → kepala bidang;
 * 12 jam sejak masuk bidang → ketua yayasan;
 * 18 jam sejak masuk bidang → pengasuh.
 *
 * @return array{awan:int,kabid:int,ketua:int,pengasuh:int}
 */
function izin_bidang_eskalasi_sla(PDO $pdo): array
{
    izin_bidang_ensure($pdo);
    $hasil = ['awan' => 0, 'kabid' => 0, 'ketua' => 0, 'pengasuh' => 0];
    if (!table_exists($pdo, 'perizinan') || !column_exists($pdo, 'perizinan', 'izin_tahap_masuk_at')) {
        return $hasil;
    }

    $pdo->exec('
        UPDATE perizinan
           SET tahap_izin = "kabid_asrama",
               izin_tahap_masuk_at = NOW(),
               izin_eskalasi_ke = "kabid_asrama"
         WHERE approval_status = "PENDING"
           AND tahap_izin IN ("awan_kesehatan", "awan_ketertiban")
    ');

    $naik = static function (PDO $pdo, string $dariSql, string $ke, int $jam, string $jamKolom) : int {
        $st = $pdo->query('
            SELECT id FROM perizinan
            WHERE approval_status = "PENDING"
              AND tahap_izin IN (' . $dariSql . ')
              AND ' . $jamKolom . ' IS NOT NULL
              AND TIMESTAMPDIFF(HOUR, ' . $jamKolom . ', NOW()) >= ' . (int) $jam . '
        ');
        $n = 0;
        foreach ($st ? ($st->fetchAll(PDO::FETCH_COLUMN) ?: []) : [] as $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $pdo->prepare('
                UPDATE perizinan
                   SET tahap_izin = :ke,
                       izin_tahap_masuk_at = NOW(),
                       izin_eskalasi_ke = :ke
                 WHERE id = :id AND approval_status = "PENDING"
            ')->execute(['ke' => $ke, 'id' => $id]);
            $n++;
            require_once __DIR__ . '/izin_tahap_notif.php';
            izin_tahap_setelah_masuk($pdo, $id);
        }

        return $n;
    };

    $hasil['kabid'] = $naik(
        $pdo,
        '"koordinator_kesehatan","koordinator_ketertiban"',
        'kabid_asrama',
        izin_bidang_sla_jam_kabid_asrama(),
        'izin_tahap_masuk_at'
    );
    $hasil['ketua'] = $naik(
        $pdo,
        '"kabid_asrama","kabid_tugas"',
        'ketua_yayasan',
        izin_bidang_sla_jam_ketua_yayasan(),
        'izin_diajukan_bidang_at'
    );
    $hasil['pengasuh'] = $naik(
        $pdo,
        '"ketua_yayasan"',
        'pengasuh',
        izin_bidang_sla_jam_pengasuh(),
        'izin_diajukan_bidang_at'
    );

    return $hasil;
}

/**
 * Cek apakah hubungan sama muncul lagi dalam 30 hari untuk santri yang sama.
 */
function izin_bidang_keluarga_ulang_1bulan(PDO $pdo, int $santriId, string $hubungan, ?int $kecualiIzinId = null): bool
{
    izin_bidang_ensure($pdo);
    $hubungan = izin_bidang_hubungan_normalize($hubungan);
    if ($santriId <= 0 || $hubungan === '' || !column_exists($pdo, 'perizinan', 'keluarga_inti_hubungan')) {
        return false;
    }
    $sql = '
        SELECT 1 FROM perizinan
        WHERE santri_id = :sid
          AND keluarga_inti_hubungan = :hub
          AND COALESCE(created_at, tanggal_mulai) >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ';
    $params = ['sid' => $santriId, 'hub' => $hubungan];
    if ($kecualiIzinId !== null && $kecualiIzinId > 0) {
        $sql .= ' AND id <> :xid';
        $params['xid'] = $kecualiIzinId;
    }
    $sql .= ' LIMIT 1';
    $st = $pdo->prepare($sql);
    $st->execute($params);

    return (bool) $st->fetchColumn();
}

/**
 * Simpan data keluarga inti pada baris izin (diisi petugas saat kejadian).
 *
 * @return array{ok:bool,message:string,ulang:bool}
 */
function izin_bidang_simpan_keluarga_inti(PDO $pdo, int $izinId, int $santriId, string $nama, string $hubungan): array
{
    izin_bidang_ensure($pdo);
    $nama = trim($nama);
    $hubungan = izin_bidang_hubungan_normalize($hubungan);
    if ($izinId <= 0) {
        return ['ok' => false, 'message' => 'Izin tidak valid.', 'ulang' => false];
    }
    if ($nama === '' || $hubungan === '') {
        return ['ok' => false, 'message' => 'Nama dan hubungan keluarga inti wajib diisi.', 'ulang' => false];
    }
    if (mb_strlen($nama) > 120) {
        $nama = mb_substr($nama, 0, 120);
    }
    $ulang = izin_bidang_keluarga_ulang_1bulan($pdo, $santriId, $hubungan, $izinId);
    $pdo->prepare('
        UPDATE perizinan
           SET keluarga_inti_nama = :nama,
               keluarga_inti_hubungan = :hub,
               keluarga_inti_ulang_1bln = :ulang
         WHERE id = :id
    ')->execute([
        'nama' => $nama,
        'hub' => $hubungan,
        'ulang' => $ulang ? 1 : 0,
        'id' => $izinId,
    ]);

    return [
        'ok' => true,
        'message' => $ulang
            ? 'Keluarga inti disimpan. Peringatan: hubungan yang sama sudah muncul dalam 1 bulan.'
            : 'Keluarga inti disimpan.',
        'ulang' => $ulang,
    ];
}

/**
 * Endpoint AJAX/cek: apakah hubungan ulang untuk santri.
 */
function izin_bidang_cek_flag_ulang(PDO $pdo, int $santriId, string $hubungan): bool
{
    return izin_bidang_keluarga_ulang_1bulan($pdo, $santriId, $hubungan, null);
}
