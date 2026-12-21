<?php

declare(strict_types=1);

/**
 * Whitelist perangkat scan absensi (Multi Scan / scan.php / antrian offline).
 * Saklar presensi_scan_perangkat_wajib default mati.
 */

function presensi_scan_perangkat_ensure_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS presensi_scan_undang (
            id INT NOT NULL AUTO_INCREMENT,
            kode VARCHAR(40) NOT NULL,
            label VARCHAR(160) NOT NULL DEFAULT '',
            created_by INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME NOT NULL,
            status ENUM('aktif','dipakai','batal','habis') NOT NULL DEFAULT 'aktif',
            dipakai_at DATETIME NULL DEFAULT NULL,
            perangkat_id INT NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uk_presensi_scan_undang_kode (kode),
            KEY idx_presensi_scan_undang_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS presensi_scan_perangkat (
            id INT NOT NULL AUTO_INCREMENT,
            token_hash CHAR(64) NOT NULL,
            label VARCHAR(160) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            status ENUM('aktif','dicabut') NOT NULL DEFAULT 'aktif',
            terakhir_pakai_at DATETIME NULL DEFAULT NULL,
            dicabut_at DATETIME NULL DEFAULT NULL,
            dicabut_oleh INT NULL DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_presensi_scan_perangkat_hash (token_hash),
            KEY idx_presensi_scan_perangkat_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if (table_exists($pdo, 'presensi') && !column_exists($pdo, 'presensi', 'scan_perangkat_id')) {
        $pdo->exec('ALTER TABLE presensi ADD COLUMN scan_perangkat_id INT NULL DEFAULT NULL');
    }
    if (table_exists($pdo, 'presensi_kegiatan_khusus')
        && !column_exists($pdo, 'presensi_kegiatan_khusus', 'scan_perangkat_id')) {
        $pdo->exec('ALTER TABLE presensi_kegiatan_khusus ADD COLUMN scan_perangkat_id INT NULL DEFAULT NULL');
    }

    if (trim((string) app_setting($pdo, 'presensi_scan_perangkat_wajib', '')) === '') {
        save_setting($pdo, 'presensi_scan_perangkat_wajib', '0');
    }
}

function presensi_scan_perangkat_wajib(PDO $pdo): bool
{
    return trim((string) app_setting($pdo, 'presensi_scan_perangkat_wajib', '0')) === '1';
}

function presensi_scan_perangkat_set_wajib(PDO $pdo, bool $hidup): void
{
    save_setting($pdo, 'presensi_scan_perangkat_wajib', $hidup ? '1' : '0');
}

function presensi_scan_perangkat_hash(string $tokenPlain): string
{
    return hash('sha256', $tokenPlain);
}

function presensi_scan_perangkat_buat_token_plain(): string
{
    return bin2hex(random_bytes(32));
}

function presensi_scan_perangkat_buat_kode_undang(): string
{
    $alfabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < 12; $i++) {
        $out .= $alfabet[random_int(0, strlen($alfabet) - 1)];
    }

    return substr($out, 0, 4) . '-' . substr($out, 4, 4) . '-' . substr($out, 8, 4);
}

/**
 * Ambil kode undangan dari teks QR (URL daftar_perangkat.php?kode=… atau kode XXXX-XXXX-XXXX).
 * Kosong jika bukan undangan perangkat.
 */
function presensi_scan_undang_parse_kode_dari_teks(string $teks): string
{
    $teks = trim($teks);
    if ($teks === '') {
        return '';
    }

    if (preg_match('/daftar_perangkat\.php/i', $teks)
        || preg_match('/[?&]kode=/i', $teks)
        || preg_match('#^https?://#i', $teks)
    ) {
        $q = [];
        $parts = parse_url($teks);
        if (is_array($parts) && !empty($parts['query'])) {
            parse_str((string) $parts['query'], $q);
        }
        if ($q === [] && preg_match('/[?&]kode=([^&\s#]+)/i', $teks, $m)) {
            $q['kode'] = rawurldecode((string) $m[1]);
        }
        $dariUrl = strtoupper(trim((string) ($q['kode'] ?? '')));
        if ($dariUrl !== '' && preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $dariUrl)) {
            return $dariUrl;
        }
        // URL undangan harus punya kode valid; jangan fallback ke plain scan.
        if (preg_match('/daftar_perangkat\.php/i', $teks)) {
            return '';
        }
    }

    $plain = strtoupper(preg_replace('/\s+/', '', $teks) ?? '');
    if (preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $plain)) {
        return $plain;
    }

    return '';
}

/**
 * Hitung kedaluwarsa undangan dari angka + satuan (jam / hari / bulan).
 *
 * @return array{ok:bool,pesan:string,expires_at?:string,label?:string}
 */
function presensi_scan_undang_hitung_expires(int $nilai, string $satuan = 'jam'): array
{
    $satuan = strtolower(trim($satuan));
    if (!in_array($satuan, ['jam', 'hari', 'bulan'], true)) {
        $satuan = 'jam';
    }
    $nilai = max(1, $nilai);
    if ($satuan === 'jam') {
        $nilai = min(720, $nilai); // max 30 hari dalam jam
        $expiresTs = time() + ($nilai * 3600);
        $label = $nilai . ' jam';
    } elseif ($satuan === 'hari') {
        $nilai = min(365, $nilai);
        $expiresTs = time() + ($nilai * 86400);
        $label = $nilai . ' hari';
    } else {
        $nilai = min(24, $nilai); // max 24 bulan
        $expiresTs = strtotime('+' . $nilai . ' month');
        if ($expiresTs === false) {
            return ['ok' => false, 'pesan' => 'Durasi bulan tidak valid.'];
        }
        $label = $nilai . ' bulan';
    }

    return [
        'ok' => true,
        'pesan' => '',
        'expires_at' => date('Y-m-d H:i:s', $expiresTs),
        'label' => $label,
    ];
}

/**
 * @param int $berlakuJumlah angka durasi (jam/hari/bulan sesuai $berlakuSatuan)
 * @param string $berlakuSatuan jam|hari|bulan
 * @return array{ok:bool,pesan:string,id?:int,kode?:string,url?:string,expires_at?:string}
 */
function presensi_scan_undang_buat(
    PDO $pdo,
    string $label,
    int $createdBy,
    int $berlakuJumlah = 24,
    string $berlakuSatuan = 'jam'
): array {
    presensi_scan_perangkat_ensure_schema($pdo);
    $label = mb_substr(trim($label), 0, 160);
    if ($label === '') {
        return ['ok' => false, 'pesan' => 'Label perangkat wajib diisi.'];
    }
    $expHitung = presensi_scan_undang_hitung_expires($berlakuJumlah, $berlakuSatuan);
    if (empty($expHitung['ok']) || empty($expHitung['expires_at'])) {
        return ['ok' => false, 'pesan' => (string) ($expHitung['pesan'] ?? 'Durasi undangan tidak valid.')];
    }
    $expires = (string) $expHitung['expires_at'];
    $kode = '';
    for ($i = 0; $i < 8; $i++) {
        $calon = presensi_scan_perangkat_buat_kode_undang();
        $cek = $pdo->prepare('SELECT id FROM presensi_scan_undang WHERE kode = :k LIMIT 1');
        $cek->execute(['k' => $calon]);
        if (!$cek->fetchColumn()) {
            $kode = $calon;
            break;
        }
    }
    if ($kode === '') {
        return ['ok' => false, 'pesan' => 'Gagal membuat kode undangan.'];
    }
    $st = $pdo->prepare('
        INSERT INTO presensi_scan_undang (kode, label, created_by, expires_at, status)
        VALUES (:kode, :label, :by, :exp, \'aktif\')
    ');
    $st->execute([
        'kode' => $kode,
        'label' => $label,
        'by' => max(0, $createdBy),
        'exp' => $expires,
    ]);
    $id = (int) $pdo->lastInsertId();
    if (!function_exists('app_url')) {
        require_once __DIR__ . '/app_path.php';
    }
    $url = app_url('presensi/daftar_perangkat.php?kode=' . rawurlencode($kode));

    return [
        'ok' => true,
        'pesan' => 'Undangan dibuat (berlaku ' . (string) ($expHitung['label'] ?? '') . '). Buka di HP yang akan dipakai scan.',
        'id' => $id,
        'kode' => $kode,
        'url' => $url,
        'expires_at' => $expires,
    ];
}

/**
 * @return array{ok:bool,pesan:string}
 */
function presensi_scan_undang_batal(PDO $pdo, int $undangId): array
{
    presensi_scan_perangkat_ensure_schema($pdo);
    if ($undangId <= 0) {
        return ['ok' => false, 'pesan' => 'Undangan tidak valid.'];
    }
    $st = $pdo->prepare('
        UPDATE presensi_scan_undang
        SET status = \'batal\'
        WHERE id = :id AND status = \'aktif\'
    ');
    $st->execute(['id' => $undangId]);
    if ($st->rowCount() < 1) {
        return ['ok' => false, 'pesan' => 'Undangan tidak ditemukan atau sudah tidak aktif.'];
    }

    return ['ok' => true, 'pesan' => 'Undangan dibatalkan.'];
}

/**
 * @return array{ok:bool,pesan:string,token?:string,label?:string,perangkat_id?:int}
 */
function presensi_scan_undang_redeem(PDO $pdo, string $kode, string $userAgent = ''): array
{
    presensi_scan_perangkat_ensure_schema($pdo);
    $kode = strtoupper(trim($kode));
    if ($kode === '') {
        return ['ok' => false, 'pesan' => 'Kode undangan kosong.'];
    }
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM presensi_scan_undang WHERE kode = :k LIMIT 1 FOR UPDATE');
        $st->execute(['k' => $kode]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            $pdo->rollBack();

            return ['ok' => false, 'pesan' => 'Kode undangan tidak ditemukan.'];
        }
        $status = (string) ($row['status'] ?? '');
        if ($status !== 'aktif') {
            $pdo->rollBack();

            return ['ok' => false, 'pesan' => 'Kode undangan sudah tidak bisa dipakai.'];
        }
        $exp = strtotime((string) ($row['expires_at'] ?? ''));
        if ($exp !== false && $exp < time()) {
            $pdo->prepare('UPDATE presensi_scan_undang SET status = \'habis\' WHERE id = :id')
                ->execute(['id' => (int) $row['id']]);
            $pdo->commit();

            return ['ok' => false, 'pesan' => 'Kode undangan sudah kedaluwarsa.'];
        }

        $tokenPlain = presensi_scan_perangkat_buat_token_plain();
        $hash = presensi_scan_perangkat_hash($tokenPlain);
        $ua = mb_substr(trim($userAgent), 0, 255);
        $label = trim((string) ($row['label'] ?? '')) ?: 'Perangkat scan';
        $ins = $pdo->prepare('
            INSERT INTO presensi_scan_perangkat (token_hash, label, user_agent, status)
            VALUES (:hash, :label, :ua, \'aktif\')
        ');
        $ins->execute([
            'hash' => $hash,
            'label' => $label,
            'ua' => $ua,
        ]);
        $perangkatId = (int) $pdo->lastInsertId();
        $upd = $pdo->prepare('
            UPDATE presensi_scan_undang
            SET status = \'dipakai\', dipakai_at = NOW(), perangkat_id = :pid
            WHERE id = :id
        ');
        $upd->execute(['pid' => $perangkatId, 'id' => (int) $row['id']]);
        $pdo->commit();

        return [
            'ok' => true,
            'pesan' => 'HP ini terdaftar sebagai perangkat scan.',
            'token' => $tokenPlain,
            'label' => $label,
            'perangkat_id' => $perangkatId,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return ['ok' => false, 'pesan' => 'Gagal mendaftarkan perangkat.'];
    }
}

/**
 * @return array{ok:bool,pesan:string}
 */
function presensi_scan_perangkat_cabut(PDO $pdo, int $perangkatId, int $olehUserId): array
{
    presensi_scan_perangkat_ensure_schema($pdo);
    if ($perangkatId <= 0) {
        return ['ok' => false, 'pesan' => 'Perangkat tidak valid.'];
    }
    $st = $pdo->prepare('
        UPDATE presensi_scan_perangkat
        SET status = \'dicabut\', dicabut_at = NOW(), dicabut_oleh = :oleh
        WHERE id = :id AND status = \'aktif\'
    ');
    $st->execute(['id' => $perangkatId, 'oleh' => max(0, $olehUserId)]);
    if ($st->rowCount() < 1) {
        return ['ok' => false, 'pesan' => 'Perangkat tidak ditemukan atau sudah dicabut.'];
    }

    return ['ok' => true, 'pesan' => 'Perangkat dicabut. Scan dari HP itu akan ditolak.'];
}

/**
 * @return array{id:int,label:string}|null
 */
function presensi_scan_perangkat_cari_aktif(PDO $pdo, string $tokenPlain): ?array
{
    $tokenPlain = trim($tokenPlain);
    if ($tokenPlain === '' || strlen($tokenPlain) < 32) {
        return null;
    }
    if (!table_exists($pdo, 'presensi_scan_perangkat')) {
        return null;
    }
    $hash = presensi_scan_perangkat_hash($tokenPlain);
    $st = $pdo->prepare('
        SELECT id, label
        FROM presensi_scan_perangkat
        WHERE token_hash = :h AND status = \'aktif\'
        LIMIT 1
    ');
    $st->execute(['h' => $hash]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return null;
    }

    return [
        'id' => (int) ($row['id'] ?? 0),
        'label' => (string) ($row['label'] ?? ''),
    ];
}

function presensi_scan_perangkat_tandai_pakai(PDO $pdo, int $perangkatId): void
{
    if ($perangkatId <= 0 || !table_exists($pdo, 'presensi_scan_perangkat')) {
        return;
    }
    $st = $pdo->prepare('UPDATE presensi_scan_perangkat SET terakhir_pakai_at = NOW() WHERE id = :id AND status = \'aktif\'');
    $st->execute(['id' => $perangkatId]);
}

/**
 * Resolusi token dari POST. Jika saklar wajib dan token tidak aktif → tolak.
 *
 * @return array{diizinkan:bool,alasan:string,perangkat_id:int,label:string}
 */
function presensi_scan_perangkat_resolve_request(PDO $pdo, ?array $post = null): array
{
    $post = $post ?? $_POST;
    $token = trim((string) ($post['device_token'] ?? $post['scan_device_token'] ?? ''));
    $wajib = presensi_scan_perangkat_wajib($pdo);
    $found = $token !== '' ? presensi_scan_perangkat_cari_aktif($pdo, $token) : null;

    if ($found !== null && ($found['id'] ?? 0) > 0) {
        return [
            'diizinkan' => true,
            'alasan' => '',
            'perangkat_id' => (int) $found['id'],
            'label' => (string) ($found['label'] ?? ''),
        ];
    }

    if ($wajib) {
        return [
            'diizinkan' => false,
            'alasan' => 'HP ini belum terdaftar sebagai perangkat scan. Minta admin kirim tautan undangan.',
            'perangkat_id' => 0,
            'label' => '',
        ];
    }

    return [
        'diizinkan' => true,
        'alasan' => '',
        'perangkat_id' => 0,
        'label' => '',
    ];
}

/**
 * @return list<array<string,mixed>>
 */
function presensi_scan_perangkat_daftar(PDO $pdo, string $status = 'aktif'): array
{
    if (!table_exists($pdo, 'presensi_scan_perangkat')) {
        return [];
    }
    $st = $pdo->prepare('
        SELECT id, label, user_agent, status, terakhir_pakai_at, dicabut_at, created_at
        FROM presensi_scan_perangkat
        WHERE status = :st
        ORDER BY id DESC
        LIMIT 200
    ');
    $st->execute(['st' => $status]);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * @return list<array<string,mixed>>
 */
function presensi_scan_undang_daftar_aktif(PDO $pdo): array
{
    if (!table_exists($pdo, 'presensi_scan_undang')) {
        return [];
    }
    $st = $pdo->query("
        SELECT id, kode, label, expires_at, created_at
        FROM presensi_scan_undang
        WHERE status = 'aktif'
        ORDER BY id DESC
        LIMIT 100
    ");

    return $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}
