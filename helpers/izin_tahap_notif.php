<?php

declare(strict_types=1);

/**
 * Pengalihan izin jika semua penyetuju tahap adalah kerabat,
 * plus notifikasi WA ke pengurus yang berwenang pada tahap itu.
 */

require_once __DIR__ . '/izin_bidang.php';
require_once __DIR__ . '/user_kerabat_santri.php';

/**
 * @return list<array{id:int,nama:string,username:string,role:string,is_super_admin:int,no_wa:string,pengurus_id:int}>
 */
function izin_tahap_user_aktif(PDO $pdo): array
{
    if (!table_exists($pdo, 'users')) {
        return [];
    }
    $aktif = column_exists($pdo, 'users', 'is_aktif') ? 'COALESCE(is_aktif, 1) = 1' : '1=1';
    $wa = column_exists($pdo, 'users', 'no_wa') ? 'no_wa' : "'' AS no_wa";
    $pid = column_exists($pdo, 'users', 'pengurus_id') ? 'COALESCE(pengurus_id, 0) AS pengurus_id' : '0 AS pengurus_id';
    $rows = $pdo->query("
        SELECT id, nama, username, role, COALESCE(is_super_admin, 0) AS is_super_admin, {$wa}, {$pid}
        FROM users
        WHERE {$aktif}
          AND COALESCE(role, '') NOT IN ('pembimbing', 'petugas_koperasi')
        ORDER BY id ASC
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'id' => (int) ($row['id'] ?? 0),
            'nama' => (string) ($row['nama'] ?? ''),
            'username' => (string) ($row['username'] ?? ''),
            'role' => strtolower(trim((string) ($row['role'] ?? ''))),
            'is_super_admin' => (int) ($row['is_super_admin'] ?? 0),
            'no_wa' => trim((string) ($row['no_wa'] ?? '')),
            'pengurus_id' => (int) ($row['pengurus_id'] ?? 0),
        ];
    }

    return $out;
}

/**
 * @return list<string>
 */
function izin_tahap_user_permission_keys(PDO $pdo, array $user): array
{
    $uid = (int) ($user['id'] ?? 0);
    if ($uid <= 0 || !table_exists($pdo, 'user_access_permissions')) {
        return [];
    }
    if (!function_exists('user_acl_is_explicitly_configured') || !function_exists('user_permission_default_keys_for_role')) {
        require_once __DIR__ . '/user_permissions.php';
    }
    $role = (string) ($user['role'] ?? '');
    $explicit = function_exists('user_acl_is_explicitly_configured') && user_acl_is_explicitly_configured($pdo, $uid);
    if ($role === 'admin' && !$explicit) {
        return ['*'];
    }
    $st = $pdo->prepare('SELECT permission_key FROM user_access_permissions WHERE user_id = :uid');
    $st->execute(['uid' => $uid]);
    $keys = array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    if ($keys === [] && !$explicit && function_exists('user_permission_default_keys_for_role')) {
        $keys = user_permission_default_keys_for_role($role);
    }

    return $keys;
}

function izin_tahap_user_super(array $user): bool
{
    return (int) ($user['is_super_admin'] ?? 0) === 1 || (string) ($user['username'] ?? '') === 'admin';
}

function izin_tahap_user_boleh(PDO $pdo, array $user, string $tahap): bool
{
    if (izin_tahap_user_super($user)) {
        return true;
    }
    $role = (string) ($user['role'] ?? '');
    $keys = izin_tahap_user_permission_keys($pdo, $user);
    $punya = static function (string $key) use ($keys): bool {
        return in_array('*', $keys, true) || in_array($key, $keys, true);
    };

    if ($tahap === 'petugas') {
        if (!in_array($role, ['admin', 'pengurus', 'petugas_absensi'], true)) {
            return false;
        }

        return $punya('perizinan');
    }
    if ($tahap === 'pengasuh') {
        return in_array($role, ['admin', 'pengasuh', 'kiai'], true);
    }
    foreach (izin_bidang_permission_untuk_tahap($tahap) as $key) {
        if ($punya($key)) {
            return true;
        }
    }

    return false;
}

/**
 * @return list<array<string,mixed>>
 */
function izin_tahap_penyetuju(PDO $pdo, string $tahap, int $santriId, bool $lewatiKerabat = true): array
{
    $out = [];
    foreach (izin_tahap_user_aktif($pdo) as $user) {
        if (!izin_tahap_user_boleh($pdo, $user, $tahap)) {
            continue;
        }
        if ($lewatiKerabat && $santriId > 0 && user_kerabat_santri_terkait($pdo, (int) $user['id'], $santriId)) {
            continue;
        }
        $out[] = $user;
    }

    return $out;
}

function izin_tahap_nomor_user(PDO $pdo, array $user): string
{
    $no = trim((string) ($user['no_wa'] ?? ''));
    if ($no !== '') {
        return $no;
    }
    $pid = (int) ($user['pengurus_id'] ?? 0);
    if ($pid <= 0 || !table_exists($pdo, 'pengurus')) {
        return '';
    }
    $st = $pdo->prepare('SELECT no_hp FROM pengurus WHERE id = :id LIMIT 1');
    $st->execute(['id' => $pid]);

    return trim((string) ($st->fetchColumn() ?: ''));
}

function izin_tahap_tautan(string $tahap): string
{
    require_once __DIR__ . '/app_path.php';
    $path = match ($tahap) {
        'petugas' => '/perizinan/saringan.php',
        'pengasuh' => '/pengasuh/perizinan.php',
        default => '/perizinan/antrian_bidang.php',
    };

    return rtrim(app_public_url(), '/') . $path;
}

/**
 * @return array<string,mixed>|null
 */
function izin_tahap_ambil(PDO $pdo, int $izinId): ?array
{
    if ($izinId <= 0 || !table_exists($pdo, 'perizinan')) {
        return null;
    }
    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $st = $pdo->prepare('
        SELECT i.id, i.santri_id, i.jenis_izin, i.approval_status, i.tahap_izin, i.jalur_izin,
               i.tanggal_mulai, i.tanggal_selesai, i.perpanjangan_pending_tgl,
               s.' . $nameCol . ' AS nama_santri, s.nis
        FROM perizinan i
        INNER JOIN santri s ON s.id = i.santri_id
        WHERE i.id = :id
        LIMIT 1
    ');
    $st->execute(['id' => $izinId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

function izin_bidang_alihkan_jika_kerabat(PDO $pdo, int $izinId): string
{
    $row = izin_tahap_ambil($pdo, $izinId);
    if ($row === null) {
        return '';
    }
    $status = strtoupper((string) ($row['approval_status'] ?? ''));
    $pendingPerpanjang = trim((string) ($row['perpanjangan_pending_tgl'] ?? '')) !== '';
    if ($status !== 'PENDING' && !($status === 'DISETUJUI' && $pendingPerpanjang)) {
        return (string) ($row['tahap_izin'] ?? '');
    }
    $tahap = trim((string) ($row['tahap_izin'] ?? ''));
    $santriId = (int) ($row['santri_id'] ?? 0);
    if ($tahap === '' || $tahap === 'selesai' || $santriId <= 0) {
        return $tahap;
    }

    $aman = 0;
    while ($aman < 5) {
        $aman++;
        if (in_array($tahap, ['awan_kesehatan', 'awan_ketertiban'], true)) {
            $tahap = 'kabid_asrama';
            izin_bidang_set_tahap($pdo, $izinId, $tahap, true);
            continue;
        }
        if (izin_tahap_penyetuju($pdo, $tahap, $santriId, true) !== []) {
            return $tahap;
        }
        if ($tahap === 'pengasuh') {
            return $tahap;
        }
        $tujuan = match ($tahap) {
            'kabid_asrama', 'kabid_tugas' => 'ketua_yayasan',
            'ketua_yayasan' => 'pengasuh',
            default => 'kabid_asrama',
        };
        izin_bidang_set_tahap($pdo, $izinId, $tujuan, $tujuan === 'kabid_asrama');
        if (column_exists($pdo, 'perizinan', 'izin_eskalasi_ke')) {
            $pdo->prepare('UPDATE perizinan SET izin_eskalasi_ke = :ke WHERE id = :id')
                ->execute(['ke' => $tujuan, 'id' => $izinId]);
        }
        $tahap = $tujuan;
    }

    return $tahap;
}

/**
 * @return array{sent:int,skipped:bool,reason:string,tahap:string}
 */
function izin_tahap_kirim_wa(PDO $pdo, int $izinId): array
{
    $row = izin_tahap_ambil($pdo, $izinId);
    if ($row === null) {
        return ['sent' => 0, 'skipped' => true, 'reason' => 'no_izin', 'tahap' => ''];
    }
    $tahap = trim((string) ($row['tahap_izin'] ?? ''));
    if ($tahap === '' || $tahap === 'selesai') {
        return ['sent' => 0, 'skipped' => true, 'reason' => 'no_tahap', 'tahap' => $tahap];
    }
    require_once __DIR__ . '/wa_otomatis.php';
    require_once __DIR__ . '/wa_templates.php';
    if (!wa_otomatis_should_run($pdo, 'izin')) {
        return ['sent' => 0, 'skipped' => true, 'reason' => 'disabled', 'tahap' => $tahap];
    }
    if (wa_otomatis_gateway_error($pdo) !== null) {
        return ['sent' => 0, 'skipped' => true, 'reason' => 'gateway', 'tahap' => $tahap];
    }

    $phones = [];
    foreach (izin_tahap_penyetuju($pdo, $tahap, (int) ($row['santri_id'] ?? 0), true) as $user) {
        $no = izin_tahap_nomor_user($pdo, $user);
        if ($no === '') {
            continue;
        }
        foreach (wa_otomatis_parse_targets($no) as $phone) {
            if ($phone !== '') {
                $phones[$phone] = $phone;
            }
        }
    }
    if ($phones === []) {
        return ['sent' => 0, 'skipped' => true, 'reason' => 'no_phone', 'tahap' => $tahap];
    }

    $jenis = (string) ($row['jenis_izin'] ?? '');
    $pesan = wa_template_render($pdo, 'izin_menunggu_tahap', [
        'nama_santri' => (string) ($row['nama_santri'] ?? '-'),
        'nis' => (string) ($row['nis'] ?? ''),
        'jenis_izin' => $jenis,
        'tahap' => izin_bidang_label_tahap($tahap),
        'tanggal_mulai' => (string) ($row['tanggal_mulai'] ?? ''),
        'tanggal_selesai' => (string) ($row['tanggal_selesai'] ?? ''),
        'tautan' => izin_tahap_tautan($tahap),
        'nama_ponpes' => function_exists('app_brand_nama_ponpes') ? app_brand_nama_ponpes($pdo) : 'Pondok Pesantren',
    ]);
    $bulk = wa_otomatis_send_bulk($pdo, implode(',', array_values($phones)), $pesan, [
        'kind' => 'izin',
        'dedup_key' => 'izin_tahap:' . $izinId . ':' . $tahap,
        'dedup_key_once' => true,
    ]);

    return [
        'sent' => (int) ($bulk['sent'] ?? 0),
        'skipped' => ((int) ($bulk['sent'] ?? 0)) <= 0,
        'reason' => (string) ($bulk['reason'] ?? $bulk['error'] ?? ''),
        'tahap' => $tahap,
    ];
}

function izin_tahap_setelah_masuk(PDO $pdo, int $izinId): void
{
    if ($izinId <= 0) {
        return;
    }
    try {
        izin_bidang_alihkan_jika_kerabat($pdo, $izinId);
        izin_tahap_kirim_wa($pdo, $izinId);
    } catch (Throwable $e) {
        error_log('[izin_tahap] izin_id=' . $izinId . ' ' . $e->getMessage());
    }
}

function izin_tahap_proses_antrian(PDO $pdo, int $limit = 80): void
{
    izin_bidang_ensure($pdo);
    if (!table_exists($pdo, 'perizinan') || !column_exists($pdo, 'perizinan', 'tahap_izin')) {
        return;
    }
    $limit = max(1, min(200, $limit));
    $rows = $pdo->query('
        SELECT id FROM perizinan
        WHERE (
            approval_status = "PENDING"
            OR (approval_status = "DISETUJUI" AND perpanjangan_pending_tgl IS NOT NULL)
        )
          AND tahap_izin IS NOT NULL
          AND tahap_izin <> "selesai"
        ORDER BY id DESC
        LIMIT ' . $limit . '
    ')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    foreach ($rows as $id) {
        izin_tahap_setelah_masuk($pdo, (int) $id);
    }
}
