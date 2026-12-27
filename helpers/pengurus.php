<?php

declare(strict_types=1);

/**
 * Master data pengurus pondok (NIP PGR-YYYY-XXX) dan tautan opsional ke users.
 */

function pengurus_sumber_opsi(): array
{
    return [
        'SANTRI' => 'Santri',
        'PEMBIMBING' => 'Pembimbing',
        'ALUMNI' => 'Alumni',
        'WALI_SANTRI' => 'Wali santri',
        'LUAR' => 'Luar',
    ];
}

function pengurus_tabel_siap(PDO $pdo): bool
{
    pengurus_ensure_schema($pdo);
    try {
        $st = $pdo->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengurus' LIMIT 1");

        return (bool) ($st && $st->fetchColumn());
    } catch (Throwable $e) {
        return false;
    }
}

function pengurus_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS pengurus (
            id INT NOT NULL AUTO_INCREMENT,
            nip_pengurus VARCHAR(20) NOT NULL,
            nama_lengkap VARCHAR(120) NOT NULL,
            no_hp VARCHAR(30) NULL DEFAULT NULL,
            jabatan VARCHAR(80) NULL DEFAULT NULL,
            bidang VARCHAR(80) NULL DEFAULT NULL,
            status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
            sumber_asal ENUM('SANTRI','PEMBIMBING','ALUMNI','WALI_SANTRI','LUAR') NOT NULL DEFAULT 'LUAR',
            nis_terkait VARCHAR(32) NULL DEFAULT NULL,
            id_pembimbing INT NULL DEFAULT NULL,
            id_wali_santri INT NULL DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_pengurus_nip (nip_pengurus),
            KEY idx_pengurus_status (status),
            KEY idx_pengurus_sumber (sumber_asal),
            KEY idx_pengurus_nis (nis_terkait),
            KEY idx_pengurus_pembimbing (id_pembimbing),
            KEY idx_pengurus_wali (id_wali_santri)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if (table_exists($pdo, 'users') && !column_exists($pdo, 'users', 'pengurus_id')) {
        $pdo->exec('ALTER TABLE users ADD COLUMN pengurus_id INT NULL DEFAULT NULL');
        if (function_exists('pondok_schema_columns_forget')) {
            pondok_schema_columns_forget($pdo, 'users');
        }
    }
}

function pengurus_nip_berikutnya(PDO $pdo): string
{
    $tahun = date('Y');
    $prefix = 'PGR-' . $tahun . '-';
    $st = $pdo->prepare('SELECT nip_pengurus FROM pengurus WHERE nip_pengurus LIKE :p ORDER BY nip_pengurus DESC LIMIT 1');
    $st->execute(['p' => $prefix . '%']);
    $last = (string) ($st->fetchColumn() ?: '');
    $seq = 1;
    if (preg_match('/^PGR-' . preg_quote($tahun, '/') . '-(\d+)$/', $last, $m)) {
        $seq = ((int) $m[1]) + 1;
    }

    return $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
}

/**
 * @return list<array<string,mixed>>
 */
function pengurus_daftar(PDO $pdo, string $cari = '', string $status = '', string $sumber = ''): array
{
    if (!pengurus_tabel_siap($pdo)) {
        return [];
    }
    $sql = '
        SELECT p.*, u.id AS user_id, u.username AS user_username, u.nama AS user_nama
        FROM pengurus p
        LEFT JOIN users u ON u.pengurus_id = p.id
        WHERE 1=1
    ';
    $params = [];
    if ($status === 'aktif' || $status === 'nonaktif') {
        $sql .= ' AND p.status = :status';
        $params['status'] = $status;
    }
    if (isset(pengurus_sumber_opsi()[$sumber])) {
        $sql .= ' AND p.sumber_asal = :sumber';
        $params['sumber'] = $sumber;
    }
    if ($cari !== '') {
        $sql .= ' AND (
            p.nip_pengurus LIKE :q OR p.nama_lengkap LIKE :q2 OR COALESCE(p.no_hp, \'\') LIKE :q3
            OR COALESCE(p.jabatan, \'\') LIKE :q4 OR COALESCE(p.bidang, \'\') LIKE :q5
            OR COALESCE(p.nis_terkait, \'\') LIKE :q6 OR COALESCE(u.username, \'\') LIKE :q7
        )';
        $like = '%' . $cari . '%';
        $params['q'] = $like;
        $params['q2'] = $like;
        $params['q3'] = $like;
        $params['q4'] = $like;
        $params['q5'] = $like;
        $params['q6'] = $like;
        $params['q7'] = $like;
    }
    $sql .= ' ORDER BY p.status ASC, p.nama_lengkap ASC, p.id ASC';
    $st = $pdo->prepare($sql);
    $st->execute($params);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function pengurus_ambil(PDO $pdo, int $id): ?array
{
    if ($id <= 0 || !pengurus_tabel_siap($pdo)) {
        return null;
    }
    $st = $pdo->prepare('
        SELECT p.*, u.id AS user_id, u.username AS user_username
        FROM pengurus p
        LEFT JOIN users u ON u.pengurus_id = p.id
        WHERE p.id = :id
        LIMIT 1
    ');
    $st->execute(['id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

function pengurus_nip_untuk_user(PDO $pdo, int $pengurusId): string
{
    if ($pengurusId <= 0 || !pengurus_tabel_siap($pdo)) {
        return '';
    }
    $st = $pdo->prepare('SELECT nip_pengurus FROM pengurus WHERE id = :id LIMIT 1');
    $st->execute(['id' => $pengurusId]);

    return trim((string) ($st->fetchColumn() ?: ''));
}

/**
 * @return array<int, string> pengurus_id => nip
 */
function pengurus_nip_map(PDO $pdo): array
{
    if (!pengurus_tabel_siap($pdo)) {
        return [];
    }
    $map = [];
    foreach ($pdo->query('SELECT id, nip_pengurus FROM pengurus') ?: [] as $row) {
        $map[(int) ($row['id'] ?? 0)] = (string) ($row['nip_pengurus'] ?? '');
    }

    return $map;
}

/**
 * @return list<array{id:int,nis:string,nama:string,no_hp:string}>
 */
function pengurus_opsi_santri(PDO $pdo, bool $alumni = false): array
{
    if (!table_exists($pdo, 'santri')) {
        return [];
    }
    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $hpCol = column_exists($pdo, 'santri', 'no_wa_wali') ? 'no_wa_wali' : "''";
    if ($alumni) {
        $where = "UPPER(TRIM(COALESCE(status_santri, 'AKTIF'))) IN ('NONAKTIF','NON_AKTIF','KHIDMAH')";
    } else {
        $where = "UPPER(TRIM(COALESCE(status_santri, 'AKTIF'))) = 'AKTIF' AND COALESCE(is_aktif, 1) = 1";
        if (!column_exists($pdo, 'santri', 'status_santri')) {
            $where = 'COALESCE(is_aktif, 1) = 1';
        }
    }
    $rows = $pdo->query('SELECT id, nis, ' . $nameCol . ' AS nama, ' . $hpCol . ' AS no_hp FROM santri WHERE ' . $where . ' ORDER BY ' . $nameCol . ' ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'id' => (int) ($row['id'] ?? 0),
            'nis' => (string) ($row['nis'] ?? ''),
            'nama' => (string) ($row['nama'] ?? ''),
            'no_hp' => trim((string) ($row['no_hp'] ?? '')),
        ];
    }

    return $out;
}

/**
 * @return list<array{id:int,nis:string,nama:string,no_hp:string}>
 */
function pengurus_opsi_alumni(PDO $pdo): array
{
    $out = [];
    $seen = [];
    if (table_exists($pdo, 'akademik_alumni')) {
        $rows = $pdo->query('SELECT id, nis, nama FROM akademik_alumni ORDER BY nama ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $nis = trim((string) ($row['nis'] ?? ''));
            $key = strtolower($nis !== '' ? $nis : ('alumni-' . (int) ($row['id'] ?? 0)));
            $seen[$key] = true;
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'nis' => $nis,
                'nama' => (string) ($row['nama'] ?? ''),
                'no_hp' => '',
            ];
        }
    }
    foreach (pengurus_opsi_santri($pdo, true) as $row) {
        $nis = trim((string) ($row['nis'] ?? ''));
        $key = strtolower($nis !== '' ? $nis : ('santri-' . (int) ($row['id'] ?? 0)));
        if (isset($seen[$key])) {
            continue;
        }
        $out[] = $row;
    }

    return $out;
}

/**
 * @return list<array{id:int,nip:string,nama:string,no_hp:string}>
 */
function pengurus_opsi_pembimbing(PDO $pdo): array
{
    if (!table_exists($pdo, 'pembimbing')) {
        return [];
    }
    $rows = $pdo->query('SELECT id, nip, nama_pembimbing, no_wa FROM pembimbing ORDER BY nama_pembimbing ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'id' => (int) ($row['id'] ?? 0),
            'nip' => (string) ($row['nip'] ?? ''),
            'nama' => (string) ($row['nama_pembimbing'] ?? ''),
            'no_hp' => trim((string) ($row['no_wa'] ?? '')),
        ];
    }

    return $out;
}

/**
 * @return list<array{id:int,nama:string,no_hp:string,nomor_id:string}>
 */
function pengurus_opsi_wali(PDO $pdo): array
{
    if (!table_exists($pdo, 'wali_santri')) {
        return [];
    }
    $rows = $pdo->query('SELECT id, nama, no_wa, nomor_id FROM wali_santri ORDER BY nama ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'id' => (int) ($row['id'] ?? 0),
            'nama' => (string) ($row['nama'] ?? ''),
            'no_hp' => trim((string) ($row['no_wa'] ?? '')),
            'nomor_id' => (string) ($row['nomor_id'] ?? ''),
        ];
    }

    return $out;
}

/**
 * @return list<array{id:int,nama:string,username:string,pengurus_id:int}>
 */
function pengurus_opsi_user(PDO $pdo, int $kecualiPengurusId = 0): array
{
    if (!table_exists($pdo, 'users') || !column_exists($pdo, 'users', 'pengurus_id')) {
        return [];
    }
    $sql = "SELECT id, nama, username, COALESCE(pengurus_id, 0) AS pengurus_id FROM users WHERE COALESCE(role, '') <> 'pembimbing' ORDER BY nama ASC";
    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $row) {
        $pid = (int) ($row['pengurus_id'] ?? 0);
        if ($pid > 0 && $pid !== $kecualiPengurusId) {
            continue;
        }
        $out[] = [
            'id' => (int) ($row['id'] ?? 0),
            'nama' => (string) ($row['nama'] ?? ''),
            'username' => (string) ($row['username'] ?? ''),
            'pengurus_id' => $pid,
        ];
    }

    return $out;
}

/**
 * @param array<string,mixed> $input
 * @return array{ok:bool,message:string,id:int,nip:string}
 */
function pengurus_simpan(PDO $pdo, array $input, int $id = 0): array
{
    if (!pengurus_tabel_siap($pdo)) {
        return ['ok' => false, 'message' => 'Tabel pengurus belum siap.', 'id' => 0, 'nip' => ''];
    }

    $sumber = strtoupper(trim((string) ($input['sumber_asal'] ?? 'LUAR')));
    if (!isset(pengurus_sumber_opsi()[$sumber])) {
        $sumber = 'LUAR';
    }
    $nama = trim((string) ($input['nama_lengkap'] ?? ''));
    $noHp = trim((string) ($input['no_hp'] ?? ''));
    $jabatan = trim((string) ($input['jabatan'] ?? ''));
    $bidang = trim((string) ($input['bidang'] ?? ''));
    $status = strtolower(trim((string) ($input['status'] ?? 'aktif'))) === 'nonaktif' ? 'nonaktif' : 'aktif';
    $nis = trim((string) ($input['nis_terkait'] ?? ''));
    $idPembimbing = (int) ($input['id_pembimbing'] ?? 0);
    $idWali = (int) ($input['id_wali_santri'] ?? 0);
    $userId = (int) ($input['user_id'] ?? 0);
    $santriIdPilih = (int) ($input['santri_id'] ?? 0);

    if ($sumber === 'SANTRI') {
        $santri = pengurus_cari_santri($pdo, $santriIdPilih, $nis, false);
        if ($santri === null) {
            return ['ok' => false, 'message' => 'Pilih santri aktif terlebih dahulu.', 'id' => 0, 'nip' => ''];
        }
        $nama = $nama !== '' ? $nama : (string) $santri['nama'];
        $nis = (string) $santri['nis'];
        if ($noHp === '') {
            $noHp = (string) $santri['no_hp'];
        }
        $idPembimbing = 0;
        $idWali = 0;
        $santriIdPilih = (int) $santri['id'];
    } elseif ($sumber === 'PEMBIMBING') {
        $pb = pengurus_cari_pembimbing($pdo, $idPembimbing);
        if ($pb === null) {
            return ['ok' => false, 'message' => 'Pilih pembimbing terlebih dahulu.', 'id' => 0, 'nip' => ''];
        }
        $nama = $nama !== '' ? $nama : (string) $pb['nama'];
        if ($noHp === '') {
            $noHp = (string) $pb['no_hp'];
        }
        $nis = '';
        $idWali = 0;
        $santriIdPilih = 0;
    } elseif ($sumber === 'ALUMNI') {
        $alumni = pengurus_cari_alumni($pdo, $nis, $nama);
        if ($alumni === null) {
            if ($nis === '' || $nama === '') {
                return ['ok' => false, 'message' => 'Pilih alumni atau isi nama dan NIS alumni.', 'id' => 0, 'nip' => ''];
            }
            $alumni = ['nama' => $nama, 'nis' => $nis, 'no_hp' => $noHp, 'santri_id' => 0];
        }
        $nama = $nama !== '' ? $nama : (string) $alumni['nama'];
        $nis = (string) $alumni['nis'];
        if ($noHp === '') {
            $noHp = (string) $alumni['no_hp'];
        }
        $idPembimbing = 0;
        $idWali = 0;
        $santriIdPilih = (int) ($alumni['santri_id'] ?? 0);
    } elseif ($sumber === 'WALI_SANTRI') {
        $wali = pengurus_cari_wali($pdo, $idWali);
        if ($wali === null) {
            return ['ok' => false, 'message' => 'Pilih wali santri terlebih dahulu.', 'id' => 0, 'nip' => ''];
        }
        $nama = $nama !== '' ? $nama : (string) $wali['nama'];
        if ($noHp === '') {
            $noHp = (string) $wali['no_hp'];
        }
        $nis = '';
        $idPembimbing = 0;
        $santriIdPilih = 0;
    } else {
        $nis = '';
        $idPembimbing = 0;
        $idWali = 0;
        $santriIdPilih = 0;
    }

    if ($nama === '') {
        return ['ok' => false, 'message' => 'Nama lengkap wajib diisi.', 'id' => 0, 'nip' => ''];
    }

    $nama = mb_substr($nama, 0, 120);
    $noHp = $noHp !== '' ? mb_substr($noHp, 0, 30) : null;
    $jabatan = $jabatan !== '' ? mb_substr($jabatan, 0, 80) : null;
    $bidang = $bidang !== '' ? mb_substr($bidang, 0, 80) : null;
    $nis = $nis !== '' ? mb_substr($nis, 0, 32) : null;
    $idPembimbingDb = $idPembimbing > 0 ? $idPembimbing : null;
    $idWaliDb = $idWali > 0 ? $idWali : null;

    try {
        $pdo->beginTransaction();
        if ($id > 0) {
            $lama = pengurus_ambil($pdo, $id);
            if ($lama === null) {
                $pdo->rollBack();

                return ['ok' => false, 'message' => 'Data pengurus tidak ditemukan.', 'id' => 0, 'nip' => ''];
            }
            $nip = (string) ($lama['nip_pengurus'] ?? '');
            $upd = $pdo->prepare('
                UPDATE pengurus
                SET nama_lengkap = :nama, no_hp = :hp, jabatan = :jabatan, bidang = :bidang,
                    status = :status, sumber_asal = :sumber, nis_terkait = :nis,
                    id_pembimbing = :pb, id_wali_santri = :wali
                WHERE id = :id
            ');
            $upd->execute([
                'nama' => $nama,
                'hp' => $noHp,
                'jabatan' => $jabatan,
                'bidang' => $bidang,
                'status' => $status,
                'sumber' => $sumber,
                'nis' => $nis,
                'pb' => $idPembimbingDb,
                'wali' => $idWaliDb,
                'id' => $id,
            ]);
        } else {
            $nip = pengurus_nip_berikutnya($pdo);
            $ins = $pdo->prepare('
                INSERT INTO pengurus (nip_pengurus, nama_lengkap, no_hp, jabatan, bidang, status, sumber_asal, nis_terkait, id_pembimbing, id_wali_santri)
                VALUES (:nip, :nama, :hp, :jabatan, :bidang, :status, :sumber, :nis, :pb, :wali)
            ');
            $ins->execute([
                'nip' => $nip,
                'nama' => $nama,
                'hp' => $noHp,
                'jabatan' => $jabatan,
                'bidang' => $bidang,
                'status' => $status,
                'sumber' => $sumber,
                'nis' => $nis,
                'pb' => $idPembimbingDb,
                'wali' => $idWaliDb,
            ]);
            $id = (int) $pdo->lastInsertId();
        }

        pengurus_tautkan_user($pdo, $id, $userId, $santriIdPilih);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return ['ok' => false, 'message' => 'Gagal menyimpan data pengurus.', 'id' => 0, 'nip' => ''];
    }

    return ['ok' => true, 'message' => 'Data pengurus tersimpan. NIP: ' . $nip, 'id' => $id, 'nip' => $nip];
}

function pengurus_set_status(PDO $pdo, int $id, string $status): array
{
    if ($id <= 0 || !pengurus_tabel_siap($pdo)) {
        return ['ok' => false, 'message' => 'Data pengurus tidak valid.'];
    }
    $status = $status === 'nonaktif' ? 'nonaktif' : 'aktif';
    $st = $pdo->prepare('UPDATE pengurus SET status = :st WHERE id = :id');
    $st->execute(['st' => $status, 'id' => $id]);

    return ['ok' => true, 'message' => $status === 'aktif' ? 'Pengurus diaktifkan.' : 'Pengurus dinonaktifkan.'];
}

function pengurus_tautkan_user(PDO $pdo, int $pengurusId, int $userId, int $santriId = 0): void
{
    if ($pengurusId <= 0 || !column_exists($pdo, 'users', 'pengurus_id')) {
        return;
    }
    $pdo->prepare('UPDATE users SET pengurus_id = NULL WHERE pengurus_id = :pid')->execute(['pid' => $pengurusId]);
    if ($userId <= 0) {
        return;
    }
    $cek = $pdo->prepare('SELECT id, COALESCE(pengurus_id, 0) AS pengurus_id FROM users WHERE id = :id LIMIT 1');
    $cek->execute(['id' => $userId]);
    $row = $cek->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return;
    }
    $sudah = (int) ($row['pengurus_id'] ?? 0);
    if ($sudah > 0 && $sudah !== $pengurusId) {
        return;
    }
    $pdo->prepare('UPDATE users SET pengurus_id = :pid WHERE id = :id')->execute(['pid' => $pengurusId, 'id' => $userId]);
    if ($santriId > 0 && column_exists($pdo, 'users', 'santri_id')) {
        $pdo->prepare('UPDATE users SET santri_id = :sid WHERE id = :id AND (santri_id IS NULL OR santri_id = 0)')
            ->execute(['sid' => $santriId, 'id' => $userId]);
    }
}

/**
 * @return array{id:int,nis:string,nama:string,no_hp:string}|null
 */
function pengurus_cari_santri(PDO $pdo, int $santriId, string $nis, bool $alumni): ?array
{
    foreach (pengurus_opsi_santri($pdo, $alumni) as $row) {
        if ($santriId > 0 && (int) $row['id'] === $santriId) {
            return $row;
        }
        if ($nis !== '' && strcasecmp((string) $row['nis'], $nis) === 0) {
            return $row;
        }
    }

    return null;
}

/**
 * @return array{id:int,nip:string,nama:string,no_hp:string}|null
 */
function pengurus_cari_pembimbing(PDO $pdo, int $id): ?array
{
    foreach (pengurus_opsi_pembimbing($pdo) as $row) {
        if ((int) $row['id'] === $id) {
            return $row;
        }
    }

    return null;
}

/**
 * @return array{id:int,nis:string,nama:string,no_hp:string,santri_id:int}|null
 */
function pengurus_cari_alumni(PDO $pdo, string $nis, string $nama): ?array
{
    $nis = trim($nis);
    $nama = trim($nama);
    foreach (pengurus_opsi_alumni($pdo) as $row) {
        if ($nis !== '' && strcasecmp((string) $row['nis'], $nis) === 0) {
            $santri = pengurus_cari_santri($pdo, 0, (string) $row['nis'], true);

            return [
                'id' => (int) $row['id'],
                'nis' => (string) $row['nis'],
                'nama' => (string) $row['nama'],
                'no_hp' => (string) $row['no_hp'],
                'santri_id' => $santri !== null ? (int) $santri['id'] : 0,
            ];
        }
    }
    if ($nama !== '') {
        foreach (pengurus_opsi_alumni($pdo) as $row) {
            if (strcasecmp((string) $row['nama'], $nama) === 0) {
                $santri = pengurus_cari_santri($pdo, 0, (string) $row['nis'], true);

                return [
                    'id' => (int) $row['id'],
                    'nis' => (string) $row['nis'],
                    'nama' => (string) $row['nama'],
                    'no_hp' => (string) $row['no_hp'],
                    'santri_id' => $santri !== null ? (int) $santri['id'] : 0,
                ];
            }
        }
    }

    return null;
}

/**
 * @return array{id:int,nama:string,no_hp:string,nomor_id:string}|null
 */
function pengurus_cari_wali(PDO $pdo, int $id): ?array
{
    foreach (pengurus_opsi_wali($pdo) as $row) {
        if ((int) $row['id'] === $id) {
            return $row;
        }
    }

    return null;
}
