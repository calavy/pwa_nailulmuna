<?php

declare(strict_types=1);

/**
 * Relasi kerabat petugas ke santri, plus status akun dan tautan NIS opsional.
 */

function user_kerabat_pesan_kunci(): string
{
    return 'Tidak dapat diproses: santri ini tercatat sebagai kerabat Anda. Silakan diproses oleh petugas lain.';
}

function user_kerabat_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (table_exists($pdo, 'users')) {
        if (!column_exists($pdo, 'users', 'is_aktif')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN is_aktif TINYINT(1) NOT NULL DEFAULT 1');
            if (function_exists('pondok_schema_columns_forget')) {
                pondok_schema_columns_forget($pdo, 'users');
            }
        }
        if (!column_exists($pdo, 'users', 'santri_id')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN santri_id INT NULL DEFAULT NULL');
            if (function_exists('pondok_schema_columns_forget')) {
                pondok_schema_columns_forget($pdo, 'users');
            }
        }
    }

    if (!table_exists($pdo, 'santri') || !table_exists($pdo, 'users')) {
        return;
    }

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS user_kerabat_santri (
            id INT NOT NULL AUTO_INCREMENT,
            user_id INT NOT NULL,
            santri_id INT NOT NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_kerabat_santri (user_id, santri_id),
            KEY idx_user_kerabat_santri_santri (santri_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ');
}

function user_kerabat_tabel_siap(PDO $pdo): bool
{
    user_kerabat_ensure_schema($pdo);
    try {
        $st = $pdo->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_kerabat_santri' LIMIT 1");

        return (bool) ($st && $st->fetchColumn());
    } catch (Throwable $e) {
        return false;
    }
}

function user_akun_is_aktif(array $userRow): bool
{
    if (!array_key_exists('is_aktif', $userRow)) {
        return true;
    }

    return (int) $userRow['is_aktif'] === 1;
}

/**
 * @return array<int, list<array{santri_id:int,nis:string,nama_santri:string}>>
 */
function user_kerabat_map_semua(PDO $pdo): array
{
    if (!user_kerabat_tabel_siap($pdo) || !table_exists($pdo, 'santri')) {
        return [];
    }
    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $st = $pdo->query('
        SELECT k.user_id, k.santri_id, s.nis, s.' . $nameCol . ' AS nama_santri
        FROM user_kerabat_santri k
        INNER JOIN santri s ON s.id = k.santri_id
        ORDER BY s.' . $nameCol . ' ASC
    ');
    $map = [];
    foreach ($st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [] as $row) {
        $uid = (int) ($row['user_id'] ?? 0);
        if ($uid <= 0) {
            continue;
        }
        $map[$uid][] = [
            'santri_id' => (int) ($row['santri_id'] ?? 0),
            'nis' => (string) ($row['nis'] ?? ''),
            'nama_santri' => (string) ($row['nama_santri'] ?? ''),
        ];
    }

    return $map;
}

/**
 * @return list<array{santri_id:int,nis:string,nama_santri:string}>
 */
function user_kerabat_list(PDO $pdo, int $userId): array
{
    $map = user_kerabat_map_semua($pdo);

    return $map[$userId] ?? [];
}

function user_kerabat_santri_terkait(PDO $pdo, int $userId, int $santriId): bool
{
    if ($userId <= 0 || $santriId <= 0) {
        return false;
    }
    if (!user_kerabat_tabel_siap($pdo)) {
        return false;
    }
    $st = $pdo->prepare('SELECT 1 FROM user_kerabat_santri WHERE user_id = :uid AND santri_id = :sid LIMIT 1');
    $st->execute(['uid' => $userId, 'sid' => $santriId]);

    return (bool) $st->fetchColumn();
}

/**
 * @return array{ok:bool,message:string}
 */
function user_kerabat_tambah(PDO $pdo, int $userId, int $santriId): array
{
    user_kerabat_ensure_schema($pdo);
    if (!user_kerabat_tabel_siap($pdo) || $userId <= 0 || $santriId <= 0) {
        return ['ok' => false, 'message' => 'User atau santri tidak valid.'];
    }
    $cekUser = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
    $cekUser->execute(['id' => $userId]);
    if (!$cekUser->fetchColumn()) {
        return ['ok' => false, 'message' => 'User tidak ditemukan.'];
    }
    $cekSantri = $pdo->prepare('SELECT id FROM santri WHERE id = :id LIMIT 1');
    $cekSantri->execute(['id' => $santriId]);
    if (!$cekSantri->fetchColumn()) {
        return ['ok' => false, 'message' => 'Santri tidak ditemukan.'];
    }
    $pdo->prepare('INSERT IGNORE INTO user_kerabat_santri (user_id, santri_id) VALUES (:uid, :sid)')
        ->execute(['uid' => $userId, 'sid' => $santriId]);

    return ['ok' => true, 'message' => 'Kerabat santri ditambahkan.'];
}

/**
 * @return array{ok:bool,message:string}
 */
function user_kerabat_hapus(PDO $pdo, int $userId, int $santriId): array
{
    if (!user_kerabat_tabel_siap($pdo) || $userId <= 0 || $santriId <= 0) {
        return ['ok' => false, 'message' => 'Data kerabat tidak valid.'];
    }
    $pdo->prepare('DELETE FROM user_kerabat_santri WHERE user_id = :uid AND santri_id = :sid LIMIT 1')
        ->execute(['uid' => $userId, 'sid' => $santriId]);

    return ['ok' => true, 'message' => 'Kerabat santri dihapus.'];
}

/**
 * @param list<string> $permissionKeys
 * @return list<string>
 */
function user_kerabat_bidang_labels(array $permissionKeys, string $role, string $koperasiNama = ''): array
{
    $map = [
        'izin_koordinator_kesehatan' => 'Koordinator Kesehatan',
        'izin_awan_kesehatan' => "A'wan Kesehatan",
        'izin_koordinator_ketertiban' => 'Koordinator Ketertiban',
        'izin_awan_ketertiban' => "A'wan Ketertiban",
        'izin_kabid_asrama' => 'Kabid Asrama',
        'izin_kabid_tugas' => 'Kabid Tugas',
        'kesehatan' => 'Kesehatan',
        'perizinan' => 'Perizinan',
    ];
    $out = [];
    foreach ($permissionKeys as $key) {
        if (isset($map[$key])) {
            $out[] = $map[$key];
        }
    }
    if ($role === 'petugas_koperasi' && $koperasiNama !== '') {
        $out[] = $koperasiNama;
    }
    if ($role === 'kiai') {
        $out[] = 'Pengasuh';
    }

    return array_values(array_unique($out));
}

/**
 * @return list<array{id:int,nis:string,nama_santri:string}>
 */
function user_kerabat_santri_opsi(PDO $pdo): array
{
    if (!table_exists($pdo, 'santri')) {
        return [];
    }
    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $aktif = column_exists($pdo, 'santri', 'is_aktif') ? ' WHERE COALESCE(is_aktif, 1) = 1' : '';
    $rows = $pdo->query('SELECT id, nis, ' . $nameCol . ' AS nama_santri FROM santri' . $aktif . ' ORDER BY ' . $nameCol . ' ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'id' => (int) ($row['id'] ?? 0),
            'nis' => (string) ($row['nis'] ?? ''),
            'nama_santri' => (string) ($row['nama_santri'] ?? ''),
        ];
    }

    return $out;
}
