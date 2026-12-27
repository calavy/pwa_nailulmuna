<?php

declare(strict_types=1);

/**
 * Register administrasi surat.
 * SIPNa hanya menyimpan metadata dan tautan Google Drive.
 * Nomor lembaga: {seq3}/PKP YASPINA/{ROM}/{TAHUN} — mis. 059/PKP YASPINA/XII/2026
 *
 * Kolom drive_file_id, template_key, webhook_* disiapkan untuk auto-copy
 * template Google Doc lewat webhook/Apps Script; belum dipakai pada tahap ini.
 */

function surat_register_kode_lembaga(): string
{
    return 'PKP YASPINA';
}

/** @return array<string, string> */
function surat_register_jenis_list(): array
{
    return [
        'surat_tugas' => 'Surat Tugas',
        'undangan' => 'Undangan',
        'izin' => 'Izin',
        'sp' => 'SP',
        'notulen' => 'Notulen',
        'surat_keluar' => 'Surat Keluar',
        'lainnya' => 'Lainnya',
    ];
}

/** @return array<string, string> */
function surat_register_status_list(): array
{
    return [
        'draf' => 'Draf',
        'paraf' => 'Paraf',
        'teken' => 'Teken',
        'kirim' => 'Kirim',
        'arsip' => 'Arsip',
    ];
}

function surat_register_status_badge_class(string $status): string
{
    return match ($status) {
        'draf' => 'text-bg-secondary',
        'paraf' => 'text-bg-info',
        'teken' => 'text-bg-primary',
        'kirim' => 'text-bg-success',
        'arsip' => 'text-bg-dark',
        default => 'text-bg-light',
    };
}

function surat_register_user_can_write(): bool
{
    if (!function_exists('is_super_admin')) {
        require_once __DIR__ . '/../includes/auth.php';
    }
    if (function_exists('is_super_admin') && is_super_admin()) {
        return true;
    }
    if (!function_exists('user_is_kiai_monitor')) {
        require_once __DIR__ . '/user_permissions.php';
    }
    if (function_exists('user_is_kiai_monitor') && user_is_kiai_monitor()) {
        return false;
    }
    $role = strtolower((string) ($_SESSION['user']['role'] ?? ''));

    return in_array($role, ['admin', 'pengurus'], true);
}

function ensure_surat_register_schema(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS surat_register_seq (
            tahun INT NOT NULL,
            seq_terakhir INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (tahun)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ');
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS surat_register (
            id INT NOT NULL AUTO_INCREMENT,
            nomor_surat VARCHAR(180) NOT NULL,
            seq INT NOT NULL,
            tahun INT NOT NULL,
            bulan TINYINT NOT NULL,
            jenis_surat VARCHAR(40) NOT NULL,
            perihal VARCHAR(255) NOT NULL,
            tujuan VARCHAR(255) NULL DEFAULT NULL,
            tanggal_surat DATE NOT NULL,
            status ENUM(\'draf\',\'paraf\',\'teken\',\'kirim\',\'arsip\') NOT NULL DEFAULT \'draf\',
            drive_url VARCHAR(500) NULL DEFAULT NULL,
            catatan TEXT NULL,
            sumber VARCHAR(40) NULL DEFAULT NULL,
            sumber_ref VARCHAR(160) NULL DEFAULT NULL,
            nomor_sumber VARCHAR(180) NULL DEFAULT NULL,
            drive_file_id VARCHAR(128) NULL DEFAULT NULL COMMENT \'ID file Google Drive, diisi otomatis dari drive_url bila bisa dibaca\',
            template_key VARCHAR(80) NULL DEFAULT NULL COMMENT \'Kunci template Google Doc untuk auto-copy nanti\',
            webhook_status VARCHAR(40) NULL DEFAULT NULL COMMENT \'pending|copied|error — diisi webhook nanti\',
            webhook_payload TEXT NULL COMMENT \'JSON permintaan/balasan Apps Script\',
            webhook_at DATETIME NULL DEFAULT NULL,
            created_by INT NULL DEFAULT NULL,
            updated_by INT NULL DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_surat_register_nomor (nomor_surat),
            UNIQUE KEY uk_surat_register_tahun_seq (tahun, seq),
            UNIQUE KEY uk_surat_register_sumber (sumber, sumber_ref),
            KEY idx_surat_register_tanggal (tanggal_surat),
            KEY idx_surat_register_jenis (jenis_surat),
            KEY idx_surat_register_status (status),
            KEY idx_surat_register_tahun (tahun)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ');
}

function surat_register_format_nomor(int $seq, int $bulan, int $tahun): string
{
    if (!function_exists('surat_nomor_bulan_romawi')) {
        require_once __DIR__ . '/surat_nomor.php';
    }
    $seqP = str_pad((string) max(1, $seq), 3, '0', STR_PAD_LEFT);

    return $seqP . '/' . surat_register_kode_lembaga() . '/' . surat_nomor_bulan_romawi($bulan) . '/' . $tahun;
}

/**
 * @return array{ok:bool,url:?string,file_id:?string,error:?string}
 */
function surat_register_validasi_drive_url(string $url): array
{
    $url = trim($url);
    if ($url === '') {
        return ['ok' => true, 'url' => null, 'file_id' => null, 'error' => null];
    }
    if (!str_starts_with(strtolower($url), 'https://')) {
        return ['ok' => false, 'url' => null, 'file_id' => null, 'error' => 'Tautan harus diawali https://'];
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return ['ok' => false, 'url' => null, 'file_id' => null, 'error' => 'Tautan tidak valid.'];
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host']) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
        return ['ok' => false, 'url' => null, 'file_id' => null, 'error' => 'Tautan https:// tidak valid.'];
    }
    if (strlen($url) > 500) {
        return ['ok' => false, 'url' => null, 'file_id' => null, 'error' => 'Tautan terlalu panjang.'];
    }

    return [
        'ok' => true,
        'url' => $url,
        'file_id' => surat_register_drive_file_id($url),
        'error' => null,
    ];
}

function surat_register_drive_file_id(string $url): ?string
{
    if (preg_match('#/(?:file|document|spreadsheets|presentation)/d/([a-zA-Z0-9_-]+)#', $url, $m)) {
        return $m[1];
    }
    if (preg_match('#/folders/([a-zA-Z0-9_-]+)#', $url, $m)) {
        return $m[1];
    }
    if (preg_match('#[?&]id=([a-zA-Z0-9_-]+)#', $url, $m)) {
        return $m[1];
    }

    return null;
}

/**
 * @return array{seq:int,nomor:string,tahun:int,bulan:int}
 */
function surat_register_alokasi_nomor(PDO $pdo, int $tahun, int $bulan): array
{
    // CREATE TABLE memicu implicit commit di MySQL, jadi jangan dipanggil di dalam transaksi.
    if (!$pdo->inTransaction()) {
        ensure_surat_register_schema($pdo);
    }
    $tahun = max(2000, min(2100, $tahun));
    $bulan = max(1, min(12, $bulan));
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare('INSERT INTO surat_register_seq (tahun, seq_terakhir) VALUES (:t, 0)
            ON DUPLICATE KEY UPDATE seq_terakhir = seq_terakhir')->execute(['t' => $tahun]);
        $lk = $pdo->prepare('SELECT seq_terakhir FROM surat_register_seq WHERE tahun = :t FOR UPDATE');
        $lk->execute(['t' => $tahun]);
        $next = (int) ($lk->fetchColumn() ?: 0) + 1;
        $pdo->prepare('UPDATE surat_register_seq SET seq_terakhir = :n WHERE tahun = :t')->execute([
            'n' => $next,
            't' => $tahun,
        ]);
        if ($ownTx) {
            $pdo->commit();
        }

        return [
            'seq' => $next,
            'nomor' => surat_register_format_nomor($next, $bulan, $tahun),
            'tahun' => $tahun,
            'bulan' => $bulan,
        ];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * @return array{seq:int,bulan:int,tahun:int}|null
 */
function surat_register_parse_nomor(string $nomor): ?array
{
    $nomor = trim($nomor);
    if (!preg_match('/^(\d{1,6})\/PKP YASPINA\/([IVX]+)\/(\d{4})$/', $nomor, $m)) {
        return null;
    }
    $romawi = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6, 'VII' => 7, 'VIII' => 8, 'IX' => 9, 'X' => 10, 'XI' => 11, 'XII' => 12];
    $bulan = $romawi[$m[2]] ?? 0;
    if ($bulan < 1) {
        return null;
    }

    return [
        'seq' => (int) $m[1],
        'bulan' => $bulan,
        'tahun' => (int) $m[3],
    ];
}

function surat_register_nomor_terpakai(PDO $pdo, string $nomor, ?int $kecualiId = null): bool
{
    $sql = 'SELECT id FROM surat_register WHERE nomor_surat = :n';
    $params = ['n' => $nomor];
    if ($kecualiId !== null && $kecualiId > 0) {
        $sql .= ' AND id <> :id';
        $params['id'] = $kecualiId;
    }
    $sql .= ' LIMIT 1';
    $st = $pdo->prepare($sql);
    $st->execute($params);

    return (bool) $st->fetchColumn();
}

function surat_register_seq_terpakai(PDO $pdo, int $tahun, int $seq, ?int $kecualiId = null): bool
{
    $sql = 'SELECT id FROM surat_register WHERE tahun = :t AND seq = :s';
    $params = ['t' => $tahun, 's' => $seq];
    if ($kecualiId !== null && $kecualiId > 0) {
        $sql .= ' AND id <> :id';
        $params['id'] = $kecualiId;
    }
    $sql .= ' LIMIT 1';
    $st = $pdo->prepare($sql);
    $st->execute($params);

    return (bool) $st->fetchColumn();
}

function surat_register_naikkan_seq_jika_perlu(PDO $pdo, int $tahun, int $seq): void
{
    if ($seq <= 0) {
        return;
    }
    $pdo->prepare('INSERT INTO surat_register_seq (tahun, seq_terakhir) VALUES (:t, 0)
        ON DUPLICATE KEY UPDATE seq_terakhir = seq_terakhir')->execute(['t' => $tahun]);
    $lk = $pdo->prepare('SELECT seq_terakhir FROM surat_register_seq WHERE tahun = :t FOR UPDATE');
    $lk->execute(['t' => $tahun]);
    $cur = (int) ($lk->fetchColumn() ?: 0);
    if ($seq > $cur) {
        $pdo->prepare('UPDATE surat_register_seq SET seq_terakhir = :n WHERE tahun = :t')->execute([
            'n' => $seq,
            't' => $tahun,
        ]);
    }
}

function surat_register_current_user_id(): ?int
{
    $uid = (int) ($_SESSION['user']['id'] ?? 0);

    return $uid > 0 ? $uid : null;
}

/**
 * @param array<string, mixed> $data
 * @return array{ok:bool,id:int,error:?string}
 */
function surat_register_simpan_manual(PDO $pdo, array $data, ?int $id = null): array
{
    ensure_surat_register_schema($pdo);
    $jenis = trim((string) ($data['jenis_surat'] ?? ''));
    $perihal = trim((string) ($data['perihal'] ?? ''));
    $tujuan = trim((string) ($data['tujuan'] ?? ''));
    $tanggal = trim((string) ($data['tanggal_surat'] ?? ''));
    $status = trim((string) ($data['status'] ?? 'draf'));
    $catatan = trim((string) ($data['catatan'] ?? ''));
    $drive = surat_register_validasi_drive_url((string) ($data['drive_url'] ?? ''));

    if (!isset(surat_register_jenis_list()[$jenis])) {
        return ['ok' => false, 'id' => 0, 'error' => 'Jenis surat tidak valid.'];
    }
    if ($perihal === '') {
        return ['ok' => false, 'id' => 0, 'error' => 'Perihal wajib diisi.'];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        return ['ok' => false, 'id' => 0, 'error' => 'Tanggal surat tidak valid.'];
    }
    if (!isset(surat_register_status_list()[$status])) {
        return ['ok' => false, 'id' => 0, 'error' => 'Status tidak valid.'];
    }
    if (!$drive['ok']) {
        return ['ok' => false, 'id' => 0, 'error' => (string) $drive['error']];
    }

    $uid = surat_register_current_user_id();
    $tujuanDb = $tujuan !== '' ? $tujuan : null;
    $catatanDb = $catatan !== '' ? $catatan : null;

    if ($id !== null && $id > 0) {
        $st = $pdo->prepare('SELECT id FROM surat_register WHERE id = :id LIMIT 1');
        $st->execute(['id' => $id]);
        if (!$st->fetchColumn()) {
            return ['ok' => false, 'id' => 0, 'error' => 'Data register tidak ditemukan.'];
        }
        $pdo->prepare('
            UPDATE surat_register
            SET jenis_surat = :j, perihal = :p, tujuan = :t, tanggal_surat = :tgl,
                status = :s, drive_url = :u, drive_file_id = :fid, catatan = :c, updated_by = :uid
            WHERE id = :id
        ')->execute([
            'j' => $jenis,
            'p' => $perihal,
            't' => $tujuanDb,
            'tgl' => $tanggal,
            's' => $status,
            'u' => $drive['url'],
            'fid' => $drive['file_id'],
            'c' => $catatanDb,
            'uid' => $uid,
            'id' => $id,
        ]);

        return ['ok' => true, 'id' => $id, 'error' => null];
    }

    $tahun = (int) substr($tanggal, 0, 4);
    $bulan = (int) substr($tanggal, 5, 2);
    $pakaiManual = !empty($data['nomor_manual']);
    $nomorKetik = trim((string) ($data['nomor_surat'] ?? ''));

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        if ($pakaiManual) {
            if ($nomorKetik === '') {
                throw new RuntimeException('Nomor manual wajib diisi.');
            }
            if (strlen($nomorKetik) > 180) {
                throw new RuntimeException('Nomor surat terlalu panjang.');
            }
            if (surat_register_nomor_terpakai($pdo, $nomorKetik)) {
                throw new RuntimeException('Nomor surat sudah dipakai.');
            }
            $parsed = surat_register_parse_nomor($nomorKetik);
            if ($parsed !== null) {
                $tahun = $parsed['tahun'];
                $bulan = $parsed['bulan'];
                $seq = $parsed['seq'];
                if ($seq <= 0 || surat_register_seq_terpakai($pdo, $tahun, $seq)) {
                    throw new RuntimeException('Urutan nomor surat sudah dipakai pada tahun itu.');
                }
                surat_register_naikkan_seq_jika_perlu($pdo, $tahun, $seq);
                $nomorPakai = $nomorKetik;
            } else {
                $alokasi = surat_register_alokasi_nomor($pdo, $tahun, $bulan);
                $seq = $alokasi['seq'];
                $nomorPakai = $nomorKetik;
            }
        } else {
            $alokasi = surat_register_alokasi_nomor($pdo, $tahun, $bulan);
            $seq = $alokasi['seq'];
            $tahun = $alokasi['tahun'];
            $bulan = $alokasi['bulan'];
            $nomorPakai = $alokasi['nomor'];
        }

        $pdo->prepare('
            INSERT INTO surat_register (
                nomor_surat, seq, tahun, bulan, jenis_surat, perihal, tujuan, tanggal_surat,
                status, drive_url, catatan, sumber, sumber_ref, nomor_sumber,
                drive_file_id, created_by, updated_by
            ) VALUES (
                :nomor, :seq, :tahun, :bulan, :jenis, :perihal, :tujuan, :tgl,
                :status, :url, :catatan, :sumber, NULL, NULL,
                :fid, :uid, :uid2
            )
        ')->execute([
            'nomor' => $nomorPakai,
            'seq' => $seq,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'jenis' => $jenis,
            'perihal' => $perihal,
            'tujuan' => $tujuanDb,
            'tgl' => $tanggal,
            'status' => $status,
            'url' => $drive['url'],
            'catatan' => $catatanDb,
            'sumber' => 'manual',
            'fid' => $drive['file_id'],
            'uid' => $uid,
            'uid2' => $uid,
        ]);
        $newId = (int) $pdo->lastInsertId();
        if ($newId > 0) {
            $pdo->prepare('UPDATE surat_register SET sumber_ref = :r WHERE id = :id')->execute([
                'r' => 'manual:' . $newId,
                'id' => $newId,
            ]);
        }
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->commit();
        }

        return ['ok' => true, 'id' => $newId, 'error' => null];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msg = $e->getMessage();
        if ($e instanceof RuntimeException) {
            return ['ok' => false, 'id' => 0, 'error' => $msg];
        }
        $low = strtolower($msg);
        if (str_contains($low, 'duplicate') || str_contains($low, '1062')) {
            return ['ok' => false, 'id' => 0, 'error' => 'Nomor surat sudah dipakai.'];
        }
        throw $e;
    }
}

function surat_register_ubah_status(PDO $pdo, int $id, string $status): array
{
    ensure_surat_register_schema($pdo);
    if ($id <= 0 || !isset(surat_register_status_list()[$status])) {
        return ['ok' => false, 'error' => 'Status tidak valid.'];
    }
    $st = $pdo->prepare('UPDATE surat_register SET status = :s, updated_by = :uid WHERE id = :id');
    $st->execute([
        's' => $status,
        'uid' => surat_register_current_user_id(),
        'id' => $id,
    ]);
    if ($st->rowCount() < 1) {
        $cek = $pdo->prepare('SELECT id FROM surat_register WHERE id = :id LIMIT 1');
        $cek->execute(['id' => $id]);
        if (!$cek->fetchColumn()) {
            return ['ok' => false, 'error' => 'Data register tidak ditemukan.'];
        }
    }

    return ['ok' => true, 'error' => null];
}

/** @return array<string, mixed>|null */
function surat_register_by_id(PDO $pdo, int $id): ?array
{
    ensure_surat_register_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM surat_register WHERE id = :id LIMIT 1');
    $st->execute(['id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

/**
 * @param array{tahun?:int,jenis?:string,status?:string,q?:string} $filter
 * @return list<array<string, mixed>>
 */
function surat_register_daftar(PDO $pdo, array $filter): array
{
    ensure_surat_register_schema($pdo);
    $sql = 'SELECT * FROM surat_register WHERE 1=1';
    $params = [];
    $tahun = (int) ($filter['tahun'] ?? 0);
    if ($tahun >= 2000 && $tahun <= 2100) {
        $sql .= ' AND tahun = :tahun';
        $params['tahun'] = $tahun;
    }
    $jenis = trim((string) ($filter['jenis'] ?? ''));
    if ($jenis !== '' && isset(surat_register_jenis_list()[$jenis])) {
        $sql .= ' AND jenis_surat = :jenis';
        $params['jenis'] = $jenis;
    }
    $status = trim((string) ($filter['status'] ?? ''));
    if ($status !== '' && isset(surat_register_status_list()[$status])) {
        $sql .= ' AND status = :status';
        $params['status'] = $status;
    }
    $q = trim((string) ($filter['q'] ?? ''));
    if ($q !== '') {
        $sql .= ' AND (nomor_surat LIKE :q OR perihal LIKE :q2 OR tujuan LIKE :q3 OR nomor_sumber LIKE :q4)';
        $like = '%' . $q . '%';
        $params['q'] = $like;
        $params['q2'] = $like;
        $params['q3'] = $like;
        $params['q4'] = $like;
    }
    $sql .= ' ORDER BY tahun DESC, seq DESC, id DESC';
    $st = $pdo->prepare($sql);
    $st->execute($params);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function surat_register_sumber_dari_jenis_cetak(string $jenisKode): string
{
    return match ($jenisKode) {
        'izin_keluar', 'izin_tugas', 'izin_sakit', 'izin_pulang' => 'perizinan',
        'izin_tetap' => 'izin_tetap',
        'sp1', 'sp2' => 'sp',
        'surat_keluar', 'surat_tanggungan' => 'surat_keluar',
        default => 'cetak',
    };
}

/**
 * @return array{jenis_surat:string,perihal:string,tujuan:?string,tanggal_surat:string}
 */
function surat_register_meta_dari_cetak(PDO $pdo, string $jenisKode, string $refKey): array
{
    $tanggal = date('Y-m-d');
    $jenisSurat = 'lainnya';
    $perihal = 'Surat ' . $jenisKode;
    $tujuan = null;
    $namaCol = (function_exists('column_exists') && table_exists($pdo, 'santri') && column_exists($pdo, 'santri', 'nama_santri'))
        ? 'nama_santri'
        : 'nama';

    if (in_array($jenisKode, ['izin_keluar', 'izin_tugas', 'izin_sakit', 'izin_pulang'], true)
        && preg_match('/^izin:(\d+)$/', $refKey, $m)
        && table_exists($pdo, 'perizinan')
    ) {
        $st = $pdo->prepare('
            SELECT i.jenis_izin, i.tanggal_mulai, i.tujuan, i.alasan, s.' . $namaCol . ' AS nama_santri, s.nis
            FROM perizinan i
            INNER JOIN santri s ON s.id = i.santri_id
            WHERE i.id = :id
            LIMIT 1
        ');
        $st->execute(['id' => (int) $m[1]]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            $jenisIzin = strtoupper((string) ($row['jenis_izin'] ?? 'KELUAR'));
            $jenisSurat = in_array($jenisIzin, ['TUGAS', 'PULANG'], true) ? 'surat_tugas' : 'izin';
            $nama = trim((string) ($row['nama_santri'] ?? ''));
            $perihal = 'Surat izin ' . strtolower($jenisIzin) . ($nama !== '' ? ' — ' . $nama : '');
            $tujuanRaw = trim((string) ($row['tujuan'] ?? ''));
            $tujuan = $tujuanRaw !== '' ? $tujuanRaw : ($nama !== '' ? $nama : null);
            $tgl = trim((string) ($row['tanggal_mulai'] ?? ''));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
                $tanggal = $tgl;
            }
        }
    } elseif ($jenisKode === 'izin_tetap' && table_exists($pdo, 'santri_izin_tetap')) {
        $row = null;
        if (preg_match('/^izin_tetap:(\d+)$/', $refKey, $m)) {
            $st = $pdo->prepare('
                SELECT i.jenis, i.judul, i.tanggal_mulai, i.penanggung_jawab, s.' . $namaCol . ' AS nama_santri
                FROM santri_izin_tetap i
                INNER JOIN santri s ON s.id = i.santri_id
                WHERE i.id = :id
                LIMIT 1
            ');
            $st->execute(['id' => (int) $m[1]]);
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        } elseif (preg_match('/^izin_tetap_kelompok:(.+)$/', $refKey, $m)) {
            $token = (string) $m[1];
            if (ctype_digit($token) && column_exists($pdo, 'santri_izin_tetap', 'kelompok_id')) {
                $st = $pdo->prepare('
                    SELECT i.jenis, i.judul, i.tanggal_mulai, i.penanggung_jawab, s.' . $namaCol . ' AS nama_santri
                    FROM santri_izin_tetap i
                    INNER JOIN santri s ON s.id = i.santri_id
                    WHERE i.kelompok_id = :k
                    ORDER BY i.id ASC
                    LIMIT 1
                ');
                $st->execute(['k' => (int) $token]);
                $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            } else {
                $firstId = (int) explode('-', $token)[0];
                if ($firstId > 0) {
                    $st = $pdo->prepare('
                        SELECT i.jenis, i.judul, i.tanggal_mulai, i.penanggung_jawab, s.' . $namaCol . ' AS nama_santri
                        FROM santri_izin_tetap i
                        INNER JOIN santri s ON s.id = i.santri_id
                        WHERE i.id = :id
                        LIMIT 1
                    ');
                    $st->execute(['id' => $firstId]);
                    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                }
            }
        }
        if (is_array($row)) {
            $jenisTetap = strtoupper((string) ($row['jenis'] ?? 'HIDMAH'));
            $jenisSurat = $jenisTetap === 'TUGAS' ? 'surat_tugas' : 'izin';
            $nama = trim((string) ($row['nama_santri'] ?? ''));
            $judul = trim((string) ($row['judul'] ?? 'Izin tetap'));
            $perihal = $judul . ($nama !== '' ? ' — ' . $nama : '');
            $pj = trim((string) ($row['penanggung_jawab'] ?? ''));
            $tujuan = $pj !== '' ? $pj : ($nama !== '' ? $nama : null);
            $tgl = trim((string) ($row['tanggal_mulai'] ?? ''));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
                $tanggal = $tgl;
            }
        }
    } elseif (in_array($jenisKode, ['sp1', 'sp2'], true)
        && preg_match('/^(sp[12]):(\d+):(\d{4}):(\d{1,2})$/', $refKey, $m)
        && table_exists($pdo, 'santri')
    ) {
        $st = $pdo->prepare('SELECT nis, ' . $namaCol . ' AS nama_santri FROM santri WHERE id = :id LIMIT 1');
        $st->execute(['id' => (int) $m[2]]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $nama = is_array($row) ? trim((string) ($row['nama_santri'] ?? '')) : '';
        $jenisSurat = 'sp';
        $level = strtoupper($m[1]);
        $perihal = 'Surat peringatan ' . $level . ($nama !== '' ? ' — ' . $nama : '');
        $tujuan = $nama !== '' ? $nama : null;
        $year = (int) $m[3];
        $month = max(1, min(12, (int) $m[4]));
        $tanggal = sprintf('%04d-%02d-%02d', $year, $month, (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $month))));
    } elseif (in_array($jenisKode, ['surat_keluar', 'surat_tanggungan'], true)
        && preg_match('/^santri-(?:keluar|tanggungan):(\d+)$/', $refKey, $m)
        && table_exists($pdo, 'santri')
    ) {
        $st = $pdo->prepare('SELECT nis, ' . $namaCol . ' AS nama_santri, tanggal_keluar FROM santri WHERE id = :id LIMIT 1');
        $st->execute(['id' => (int) $m[1]]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $nama = is_array($row) ? trim((string) ($row['nama_santri'] ?? '')) : '';
        $jenisSurat = 'surat_keluar';
        $label = $jenisKode === 'surat_tanggungan' ? 'Surat tanggungan' : 'Surat keluar';
        $perihal = $label . ($nama !== '' ? ' — ' . $nama : '');
        $tujuan = $nama !== '' ? $nama : null;
        $tgl = is_array($row) ? trim((string) ($row['tanggal_keluar'] ?? '')) : '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
            $tanggal = $tgl;
        }
    }

    if (strlen($perihal) > 255) {
        $perihal = substr($perihal, 0, 255);
    }
    if (is_string($tujuan) && strlen($tujuan) > 255) {
        $tujuan = substr($tujuan, 0, 255);
    }

    return [
        'jenis_surat' => $jenisSurat,
        'perihal' => $perihal,
        'tujuan' => $tujuan,
        'tanggal_surat' => $tanggal,
    ];
}

function surat_register_sync_dari_cetak(
    PDO $pdo,
    string $jenisKode,
    string $refKey,
    string $nomorSumber,
    ?int $tahun = null,
    ?int $bulan = null
): void {
    $jenisKode = trim($jenisKode);
    $refKey = trim($refKey);
    $nomorSumber = trim($nomorSumber);
    if ($jenisKode === '' || $refKey === '' || $nomorSumber === '') {
        return;
    }
    if (!$pdo->inTransaction()) {
        ensure_surat_register_schema($pdo);
    }
    $sumber = surat_register_sumber_dari_jenis_cetak($jenisKode);
    $st = $pdo->prepare('SELECT id FROM surat_register WHERE sumber = :s AND sumber_ref = :r LIMIT 1');
    $st->execute(['s' => $sumber, 'r' => $refKey]);
    if ($st->fetchColumn()) {
        return;
    }

    $meta = surat_register_meta_dari_cetak($pdo, $jenisKode, $refKey);
    $tanggal = $meta['tanggal_surat'];
    $tahunPakai = $tahun ?? (int) substr($tanggal, 0, 4);
    $bulanPakai = $bulan ?? (int) substr($tanggal, 5, 2);
    if ($tahunPakai < 2000) {
        $tahunPakai = (int) date('Y');
    }
    if ($bulanPakai < 1 || $bulanPakai > 12) {
        $bulanPakai = (int) date('n');
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $cek = $pdo->prepare('SELECT id FROM surat_register WHERE sumber = :s AND sumber_ref = :r LIMIT 1 FOR UPDATE');
        $cek->execute(['s' => $sumber, 'r' => $refKey]);
        if ($cek->fetchColumn()) {
            if ($ownTx) {
                $pdo->commit();
            }

            return;
        }
        $nomor = surat_register_alokasi_nomor($pdo, $tahunPakai, $bulanPakai);
        $pdo->prepare('
            INSERT INTO surat_register (
                nomor_surat, seq, tahun, bulan, jenis_surat, perihal, tujuan, tanggal_surat,
                status, drive_url, catatan, sumber, sumber_ref, nomor_sumber, created_by, updated_by
            ) VALUES (
                :nomor, :seq, :tahun, :bulan, :jenis, :perihal, :tujuan, :tgl,
                :status, NULL, NULL, :sumber, :ref, :nomor_sumber, :uid, :uid2
            )
        ')->execute([
            'nomor' => $nomor['nomor'],
            'seq' => $nomor['seq'],
            'tahun' => $nomor['tahun'],
            'bulan' => $nomor['bulan'],
            'jenis' => $meta['jenis_surat'],
            'perihal' => $meta['perihal'],
            'tujuan' => $meta['tujuan'],
            'tgl' => $tanggal,
            'status' => 'kirim',
            'sumber' => $sumber,
            'ref' => $refKey,
            'nomor_sumber' => $nomorSumber,
            'uid' => surat_register_current_user_id(),
            'uid2' => surat_register_current_user_id(),
        ]);
        if ($ownTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msg = strtolower($e->getMessage());
        if (str_contains($msg, 'duplicate') || str_contains($msg, '1062')) {
            return;
        }
        throw $e;
    }
}

function surat_register_backfill(PDO $pdo): void
{
    ensure_surat_register_schema($pdo);
    if (!function_exists('ensure_surat_nomor_schema')) {
        require_once __DIR__ . '/surat_nomor.php';
    }
    ensure_surat_nomor_schema($pdo);

    if (table_exists($pdo, 'surat_nomor_cache')) {
        $rows = $pdo->query('SELECT jenis_kode, ref_key, nomor_surat, created_at FROM surat_nomor_cache')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $created = (string) ($row['created_at'] ?? '');
            $tahun = $created !== '' ? (int) date('Y', strtotime($created)) : (int) date('Y');
            $bulan = $created !== '' ? (int) date('n', strtotime($created)) : (int) date('n');
            try {
                surat_register_sync_dari_cetak(
                    $pdo,
                    (string) ($row['jenis_kode'] ?? ''),
                    (string) ($row['ref_key'] ?? ''),
                    (string) ($row['nomor_surat'] ?? ''),
                    $tahun,
                    $bulan
                );
            } catch (Throwable $e) {
                continue;
            }
        }
    }

    if (table_exists($pdo, 'perizinan') && column_exists($pdo, 'perizinan', 'nomor_surat')) {
        $rows = $pdo->query("
            SELECT id, jenis_izin, nomor_surat
            FROM perizinan
            WHERE nomor_surat IS NOT NULL AND nomor_surat <> ''
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            if (!function_exists('surat_nomor_jenis_from_izin')) {
                require_once __DIR__ . '/surat_nomor.php';
            }
            $jenis = surat_nomor_jenis_from_izin((string) ($row['jenis_izin'] ?? 'KELUAR'));
            try {
                surat_register_sync_dari_cetak($pdo, $jenis, 'izin:' . (int) $row['id'], (string) $row['nomor_surat']);
            } catch (Throwable $e) {
                continue;
            }
        }
    }
}
