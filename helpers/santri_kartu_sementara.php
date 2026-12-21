<?php

declare(strict_types=1);

require_once __DIR__ . '/santri_operasional.php';

function santri_kartu_sementara_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (!table_exists($pdo, 'santri')) {
        return;
    }
    try {
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS santri_kartu_sementara (
                id INT AUTO_INCREMENT PRIMARY KEY,
                santri_id INT NOT NULL,
                kode_qr VARCHAR(64) NOT NULL,
                is_aktif TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                created_by INT NULL,
                revoked_at DATETIME NULL,
                revoked_by INT NULL,
                catatan VARCHAR(255) NULL,
                berlaku_hingga DATETIME NULL,
                UNIQUE KEY uk_santri_kartu_tmp_kode (kode_qr),
                INDEX idx_santri_kartu_tmp_santri (santri_id, is_aktif)
            )
        ');
    } catch (PDOException $e) {
        /* abaikan jika sudah ada dengan skema berbeda */
    }
    if (table_exists($pdo, 'santri_kartu_sementara') && !column_exists($pdo, 'santri_kartu_sementara', 'berlaku_hingga')) {
        try {
            $pdo->exec('ALTER TABLE santri_kartu_sementara ADD COLUMN berlaku_hingga DATETIME NULL AFTER catatan');
        } catch (PDOException $e) {
            /* kolom mungkin sudah ditambahkan paralel */
        }
    }
}

/**
 * Resolver terpusat: QR utama, NIS, ST-{id}, atau kartu sementara aktif.
 *
 * @return array<string, mixed>|null baris santri (+ kunci _kartu_sementara jika dari QR temp)
 */
function santri_resolve_by_scan_code(PDO $pdo, string $code, bool $includeInactive = false): ?array
{
    $code = trim($code);
    if ($code === '') {
        return null;
    }

    require_once __DIR__ . '/santri_kartu.php';
    santri_kartu_sementara_ensure_schema($pdo);

    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $aktifSql = (!$includeInactive && column_exists($pdo, 'santri', 'is_aktif')) ? ' AND COALESCE(s.is_aktif, 1) = 1' : '';

    $st = $pdo->prepare('
        SELECT s.*
        FROM santri s
        WHERE (s.qr = :c OR s.nis = :c)' . $aktifSql . '
        LIMIT 1
    ');
    $st->execute(['c' => $code]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (is_array($row)) {
        return $row;
    }

    if (preg_match('/^ST-(\d+)$/i', $code, $m)) {
        $stId = $pdo->prepare('SELECT * FROM santri s WHERE s.id = :id' . $aktifSql . ' LIMIT 1');
        $stId->execute(['id' => (int) $m[1]]);
        $row = $stId->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return $row;
        }
    }

    if (table_exists($pdo, 'santri_kartu_sementara')) {
        $stTmp = $pdo->prepare('
            SELECT s.*, t.id AS _kartu_tmp_id, t.kode_qr AS _kartu_tmp_kode
            FROM santri_kartu_sementara t
            INNER JOIN santri s ON s.id = t.santri_id
            WHERE t.kode_qr = :c AND t.is_aktif = 1' . str_replace('s.', 's.', $aktifSql) . '
            LIMIT 1
        ');
        $stTmp->execute(['c' => $code]);
        $row = $stTmp->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            $row['_kartu_sementara'] = true;

            return $row;
        }
    }

    return null;
}

function santri_kartu_sementara_generate_kode(PDO $pdo): string
{
    for ($i = 0; $i < 12; $i++) {
        $kode = 'STT-' . strtoupper(bin2hex(random_bytes(4)));
        $st = $pdo->prepare('SELECT 1 FROM santri_kartu_sementara WHERE kode_qr = :k LIMIT 1');
        $st->execute(['k' => $kode]);
        if (!$st->fetchColumn()) {
            $chk = $pdo->prepare('SELECT 1 FROM santri WHERE qr = :k OR nis = :k LIMIT 1');
            $chk->execute(['k' => $kode]);
            if (!$chk->fetchColumn()) {
                return $kode;
            }
        }
    }

    return 'STT-' . strtoupper(uniqid('', false));
}

/** Nonaktifkan semua kartu sementara aktif santri. */
function santri_kartu_sementara_revoke_all(PDO $pdo, int $santriId, int $userId): int
{
    santri_kartu_sementara_ensure_schema($pdo);
    $st = $pdo->prepare('
        UPDATE santri_kartu_sementara
        SET is_aktif = 0, revoked_at = NOW(), revoked_by = :uid
        WHERE santri_id = :sid AND is_aktif = 1
    ');
    $st->execute(['sid' => $santriId, 'uid' => $userId]);

    return $st->rowCount();
}

/**
 * @return array{ok:bool,message:string,id?:int,kode_qr?:string}
 */
function santri_kartu_sementara_issue(PDO $pdo, int $santriId, int $userId, string $catatan = '', ?string $berlakuHingga = null): array
{
    santri_kartu_sementara_ensure_schema($pdo);
    if ($santriId <= 0) {
        return ['ok' => false, 'message' => 'Santri tidak valid.'];
    }
    $chk = $pdo->prepare('SELECT id FROM santri WHERE id = :id LIMIT 1');
    $chk->execute(['id' => $santriId]);
    if (!$chk->fetchColumn()) {
        return ['ok' => false, 'message' => 'Santri tidak ditemukan.'];
    }

    $berlakuHingga = santri_kartu_sementara_normalize_berlaku($berlakuHingga);
    santri_kartu_sementara_revoke_all($pdo, $santriId, $userId);
    $kode = santri_kartu_sementara_generate_kode($pdo);
    $st = $pdo->prepare('
        INSERT INTO santri_kartu_sementara (santri_id, kode_qr, is_aktif, created_by, catatan, berlaku_hingga)
        VALUES (:sid, :kode, 1, :uid, :cat, :berlaku)
    ');
    $st->execute([
        'sid' => $santriId,
        'kode' => $kode,
        'uid' => $userId > 0 ? $userId : null,
        'cat' => $catatan !== '' ? $catatan : null,
        'berlaku' => $berlakuHingga,
    ]);

    return [
        'ok' => true,
        'message' => 'Kartu sementara diterbitkan. QR: ' . $kode,
        'id' => (int) $pdo->lastInsertId(),
        'kode_qr' => $kode,
    ];
}

function santri_kartu_sementara_normalize_berlaku(?string $berlakuHingga): ?string
{
    $raw = trim((string) $berlakuHingga);
    if ($raw === '') {
        return null;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        return $raw . ' 23:59:59';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $raw)) {
        $ts = strtotime(str_replace('T', ' ', $raw));

        return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
    }

    return null;
}

/**
 * Perbarui catatan / masa berlaku kartu sementara (aktif).
 *
 * @return array{ok:bool,message:string}
 */
function santri_kartu_sementara_update(PDO $pdo, int $tmpId, string $catatan = '', ?string $berlakuHingga = null): array
{
    santri_kartu_sementara_ensure_schema($pdo);
    if ($tmpId <= 0) {
        return ['ok' => false, 'message' => 'Kartu sementara tidak valid.'];
    }
    $berlakuHingga = santri_kartu_sementara_normalize_berlaku($berlakuHingga);
    $st = $pdo->prepare('
        UPDATE santri_kartu_sementara
        SET catatan = :cat, berlaku_hingga = :berlaku
        WHERE id = :id AND is_aktif = 1
    ');
    $st->execute([
        'cat' => $catatan !== '' ? $catatan : null,
        'berlaku' => $berlakuHingga,
        'id' => $tmpId,
    ]);

    return $st->rowCount() > 0
        ? ['ok' => true, 'message' => 'Masa berlaku / catatan kartu sementara diperbarui.']
        : ['ok' => false, 'message' => 'Kartu sementara tidak ditemukan atau sudah nonaktif.'];
}

/**
 * @return array{ok:bool,message:string}
 */
function santri_kartu_sementara_revoke_one(PDO $pdo, int $tmpId, int $userId): array
{
    santri_kartu_sementara_ensure_schema($pdo);
    $st = $pdo->prepare('
        UPDATE santri_kartu_sementara
        SET is_aktif = 0, revoked_at = NOW(), revoked_by = :uid
        WHERE id = :id AND is_aktif = 1
    ');
    $st->execute(['id' => $tmpId, 'uid' => $userId]);

    return $st->rowCount() > 0
        ? ['ok' => true, 'message' => 'Kartu sementara dinonaktifkan.']
        : ['ok' => false, 'message' => 'Kartu sementara tidak ditemukan atau sudah nonaktif.'];
}

/** @return list<array<string, mixed>> */
function santri_kartu_sementara_list(PDO $pdo, int $santriId, int $limit = 10): array
{
    santri_kartu_sementara_ensure_schema($pdo);
    $berlakuSelect = column_exists($pdo, 'santri_kartu_sementara', 'berlaku_hingga')
        ? ', berlaku_hingga'
        : ', NULL AS berlaku_hingga';
    $st = $pdo->prepare('
        SELECT id, kode_qr, is_aktif, created_at, revoked_at, catatan' . $berlakuSelect . '
        FROM santri_kartu_sementara
        WHERE santri_id = :sid
        ORDER BY id DESC
        LIMIT ' . max(1, min(50, $limit))
    );
    $st->execute(['sid' => $santriId]);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/** @return array<string, mixed>|null */
function santri_kartu_sementara_get_active(PDO $pdo, int $santriId): ?array
{
    santri_kartu_sementara_ensure_schema($pdo);
    $st = $pdo->prepare('
        SELECT * FROM santri_kartu_sementara
        WHERE santri_id = :sid AND is_aktif = 1
        ORDER BY id DESC
        LIMIT 1
    ');
    $st->execute(['sid' => $santriId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

function santri_kartu_sementara_is_expired(?string $berlakuHingga): bool
{
    $berlakuHingga = trim((string) $berlakuHingga);
    if ($berlakuHingga === '') {
        return false;
    }
    $ts = strtotime($berlakuHingga);

    return $ts !== false && $ts < time();
}

function santri_kartu_sementara_is_near_expiry(?string $berlakuHingga, int $days = 3): bool
{
    $berlakuHingga = trim((string) $berlakuHingga);
    if ($berlakuHingga === '') {
        return false;
    }
    $ts = strtotime($berlakuHingga);
    if ($ts === false) {
        return false;
    }
    $now = time();
    if ($ts < $now) {
        return false;
    }

    return $ts <= ($now + max(1, $days) * 86400);
}

/**
 * Ringkasan monitoring kartu sementara aktif.
 *
 * @return array{total:int,putra:int,putri:int,kadaluarsa:int,mendekati:int}
 */
function santri_kartu_sementara_monitor_summary(PDO $pdo): array
{
    santri_kartu_sementara_ensure_schema($pdo);
    $out = ['total' => 0, 'putra' => 0, 'putri' => 0, 'kadaluarsa' => 0, 'mendekati' => 0];
    if (!table_exists($pdo, 'santri_kartu_sementara')) {
        return $out;
    }
    $hasBerlaku = column_exists($pdo, 'santri_kartu_sementara', 'berlaku_hingga');
    $sql = '
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN UPPER(TRIM(COALESCE(s.jenis_kelamin, \'\'))) IN (\'L\', \'LAKI-LAKI\', \'LAKI\', \'PUTRA\') THEN 1 ELSE 0 END) AS putra,
            SUM(CASE WHEN UPPER(TRIM(COALESCE(s.jenis_kelamin, \'\'))) IN (\'P\', \'PEREMPUAN\', \'PUTRI\', \'WANITA\') THEN 1 ELSE 0 END) AS putri
            ' . ($hasBerlaku ? ',
            SUM(CASE WHEN t.berlaku_hingga IS NOT NULL AND t.berlaku_hingga < NOW() THEN 1 ELSE 0 END) AS kadaluarsa,
            SUM(CASE WHEN t.berlaku_hingga IS NOT NULL AND t.berlaku_hingga >= NOW() AND t.berlaku_hingga <= DATE_ADD(NOW(), INTERVAL 3 DAY) THEN 1 ELSE 0 END) AS mendekati
            ' : ', 0 AS kadaluarsa, 0 AS mendekati') . '
        FROM santri_kartu_sementara t
        INNER JOIN santri s ON s.id = t.santri_id
        WHERE t.is_aktif = 1
    ';
    $row = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: [];
    $out['total'] = (int) ($row['total'] ?? 0);
    $out['putra'] = (int) ($row['putra'] ?? 0);
    $out['putri'] = (int) ($row['putri'] ?? 0);
    $out['kadaluarsa'] = (int) ($row['kadaluarsa'] ?? 0);
    $out['mendekati'] = (int) ($row['mendekati'] ?? 0);

    return $out;
}

/**
 * Daftar monitoring kartu sementara (join santri).
 *
 * @param array{status?:string,jk?:string,q?:string,limit?:int,offset?:int} $filters
 * @return list<array<string, mixed>>
 */
function santri_kartu_sementara_monitor_list(PDO $pdo, array $filters = []): array
{
    santri_kartu_sementara_ensure_schema($pdo);
    if (!table_exists($pdo, 'santri_kartu_sementara')) {
        return [];
    }
    $status = strtolower(trim((string) ($filters['status'] ?? 'aktif')));
    if (!in_array($status, ['aktif', 'nonaktif', 'semua'], true)) {
        $status = 'aktif';
    }
    $jk = strtoupper(trim((string) ($filters['jk'] ?? '')));
    $q = trim((string) ($filters['q'] ?? ''));
    $limit = max(1, min(200, (int) ($filters['limit'] ?? 100)));
    $offset = max(0, (int) ($filters['offset'] ?? 0));

    $where = ['1=1'];
    $params = [];
    if ($status === 'aktif') {
        $where[] = 't.is_aktif = 1';
    } elseif ($status === 'nonaktif') {
        $where[] = 't.is_aktif = 0';
    }
    if ($jk === 'L' || $jk === 'PUTRA') {
        $where[] = "UPPER(TRIM(COALESCE(s.jenis_kelamin, ''))) IN ('L', 'LAKI-LAKI', 'LAKI', 'PUTRA')";
    } elseif ($jk === 'P' || $jk === 'PUTRI') {
        $where[] = "UPPER(TRIM(COALESCE(s.jenis_kelamin, ''))) IN ('P', 'PEREMPUAN', 'PUTRI', 'WANITA')";
    }
    if ($q !== '') {
        $where[] = '(LOWER(s.nama_santri) LIKE :q OR LOWER(COALESCE(s.nis, \'\')) LIKE :q OR LOWER(t.kode_qr) LIKE :q)';
        $params['q'] = '%' . mb_strtolower($q) . '%';
    }

    $extraKamar = column_exists($pdo, 'santri', 'nama_kamar') ? ', s.nama_kamar' : ', NULL AS nama_kamar';
    $extraRanjang = column_exists($pdo, 'santri', 'no_ranjang') ? ', s.no_ranjang' : ', NULL AS no_ranjang';
    $berlakuSelect = column_exists($pdo, 'santri_kartu_sementara', 'berlaku_hingga')
        ? ', t.berlaku_hingga'
        : ', NULL AS berlaku_hingga';

    $sql = '
        SELECT
            t.id AS tmp_id,
            t.kode_qr,
            t.is_aktif,
            t.created_at,
            t.revoked_at,
            t.catatan
            ' . $berlakuSelect . ',
            s.id AS santri_id,
            s.nama_santri,
            s.nis,
            s.jenis_kelamin,
            s.tingkatan
            ' . $extraKamar . $extraRanjang . '
        FROM santri_kartu_sementara t
        INNER JOIN santri s ON s.id = t.santri_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY t.is_aktif DESC, t.id DESC
        LIMIT ' . $limit . ' OFFSET ' . $offset . '
    ';
    $st = $pdo->prepare($sql);
    $st->execute($params);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
