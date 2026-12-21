<?php

/**
 * Pengaturan database dibaca dari file .env (lihat .env.example).
 * Mode latihan (APP_MODE=latihan) hanya memakai nilai .env dan tidak membuka
 * database yang tertulis di config/database.local.php.
 * Tanpa .env, cadangan lokal XAMPP: pwa_nailulmuna / root / sandi kosong,
 * lalu config/database.local.php jika ada.
 */
require_once __DIR__ . '/env.php';
pondok_load_env();

$host = '127.0.0.1';
$port = '3306';
$dbName = 'pwa_nailulmuna';
$dbUser = 'root';
$dbPass = '';

$envHost = getenv('DB_HOST');
if ($envHost !== false && trim((string) $envHost) !== '') {
    $host = trim((string) $envHost);
}
$envPort = getenv('DB_PORT');
if ($envPort !== false && trim((string) $envPort) !== '') {
    $port = trim((string) $envPort);
}
$envName = getenv('DB_NAME');
if ($envName !== false && trim((string) $envName) !== '') {
    $dbName = trim((string) $envName);
}
$envUser = getenv('DB_USER');
if ($envUser !== false && trim((string) $envUser) !== '') {
    $dbUser = trim((string) $envUser);
}
$envPass = getenv('DB_PASS');
if ($envPass !== false) {
    $dbPass = (string) $envPass;
}

$latihanMode = pondok_is_latihan();
$GLOBALS['pondok_env'] = $latihanMode ? 'latihan' : 'local';
if ($latihanMode) {
    $blockedDb = ['pwa_nailulmuna', 'u700125577_pwanailulmuna'];
    if (in_array(strtolower($dbName), $blockedDb, true)) {
        die('Mode latihan menolak membuka database ' . $dbName . '. Isi DB_NAME=pwa_latihan di file .env.');
    }
} else {
    $localFile = __DIR__ . '/database.local.php';
    $hostingFile = __DIR__ . '/database.local.hosting.php';
    $dbProfile = strtolower(trim((string) (getenv('PONDOK_DB_PROFILE') ?: '')));
    if ($dbProfile === 'hosting' && is_file($hostingFile)) {
        $localFile = $hostingFile;
    }
    if (is_file($localFile)) {
        $local = require $localFile;
        if (is_array($local)) {
            if (!empty($local['environment'])) {
                $GLOBALS['pondok_env'] = strtolower(trim((string) $local['environment']));
            }
            if (!empty($local['host'])) {
                $host = (string) $local['host'];
            }
            if (isset($local['port']) && (string) $local['port'] !== '') {
                $port = (string) $local['port'];
            }
            if (!empty($local['dbname'])) {
                $dbName = (string) $local['dbname'];
            }
            if (!empty($local['user'])) {
                $dbUser = (string) $local['user'];
            }
            if (array_key_exists('pass', $local)) {
                $dbPass = (string) $local['pass'];
            }
        }
    }
}

$pondokPdoOptions = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass, $pondokPdoOptions);
    $GLOBALS['pondok_pdo'] = $pdo;
    $GLOBALS['pondok_pdo_dsn_config'] = [
        'dsn' => $dsn,
        'user' => $dbUser,
        'pass' => $dbPass,
        'options' => $pondokPdoOptions,
    ];
    try {
        $pdo->exec("SET time_zone = '+07:00'");
    } catch (PDOException $e) {
    }
} catch (PDOException $exception) {
    die('Koneksi database gagal: ' . $exception->getMessage());
}

/** PDO terpusat — aman dipanggil dari fungsi/layout (require_once tidak mengisi $pdo lokal). */
function pondok_pdo(): PDO
{
    if (isset($GLOBALS['pondok_pdo']) && $GLOBALS['pondok_pdo'] instanceof PDO) {
        return $GLOBALS['pondok_pdo'];
    }
    require_once __DIR__ . '/database.php';
    if (isset($GLOBALS['pondok_pdo']) && $GLOBALS['pondok_pdo'] instanceof PDO) {
        return $GLOBALS['pondok_pdo'];
    }

    throw new RuntimeException('Koneksi database tidak tersedia.');
}

/** Koneksi putus (timeout / MySQL restart) — umum saat sinkron presensi panjang. */
function pondok_pdo_is_gone_away(Throwable $e): bool
{
    $msg = strtolower($e->getMessage());

    return str_contains($msg, 'server has gone away')
        || str_contains($msg, 'lost connection')
        || str_contains($msg, '2006')
        || str_contains($msg, '2013');
}

function pondok_pdo_reconnect(): PDO
{
    $cfg = $GLOBALS['pondok_pdo_dsn_config'] ?? null;
    if (!is_array($cfg)) {
        throw new RuntimeException('Konfigurasi PDO tidak tersedia untuk reconnect.');
    }
    $pdo = new PDO((string) $cfg['dsn'], (string) $cfg['user'], (string) $cfg['pass'], (array) ($cfg['options'] ?? []));
    $GLOBALS['pondok_pdo'] = $pdo;

    return $pdo;
}

/**
 * Jalankan callback dengan PDO aktif; reconnect sekali jika "gone away".
 *
 * @template T
 * @param callable(PDO): T $callback
 * @return T
 */
function pondok_pdo_run_with_retry(callable $callback, ?PDO $pdo = null): mixed
{
    $pdo = pondok_pdo_ping($pdo ?? pondok_pdo());
    try {
        return $callback($pdo);
    } catch (PDOException $e) {
        if (!pondok_pdo_is_gone_away($e)) {
            throw $e;
        }

        return $callback(pondok_pdo_reconnect());
    }
}

/** Ping SELECT 1; reconnect otomatis jika koneksi mati. */
function pondok_pdo_ping(?PDO $pdo = null): PDO
{
    $pdo = $pdo ?? pondok_pdo();
    try {
        $pdo->query('SELECT 1');
    } catch (PDOException $e) {
        if (!pondok_pdo_is_gone_away($e)) {
            throw $e;
        }
        $pdo = pondok_pdo_reconnect();
        $pdo->query('SELECT 1');
    }

    return $pdo;
}

// Samakan jadwal/presensi/tanggal PHP dengan operasional pondok (cron WA memakai Asia/Jakarta).
if (function_exists('date_default_timezone_set')) {
    date_default_timezone_set('Asia/Jakarta');
}

/** Daftar tabel DB — di-cache per request agar navigasi tidak memicu ratusan SHOW TABLES. */
function pondok_schema_tables(PDO $pdo): array
{
    static $cacheByPdo = [];
    $pdoKey = spl_object_id($pdo);
    if (isset($cacheByPdo[$pdoKey])) {
        return $cacheByPdo[$pdoKey];
    }
    $map = [];
    try {
        $rows = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM) ?: [];
        foreach ($rows as $row) {
            $name = strtolower((string) ($row[0] ?? ''));
            if ($name !== '') {
                $map[$name] = true;
            }
        }
    } catch (PDOException $e) {
        $map = [];
    }
    $cacheByPdo[$pdoKey] = $map;

    return $map;
}

function table_exists(PDO $pdo, string $tableName): bool
{
    $tables = pondok_schema_tables($pdo);

    return isset($tables[strtolower($tableName)]);
}

/**
 * Cache kolom per request (shared dengan forget).
 *
 * @return array<string, array<string, bool>>
 */
function &pondok_schema_columns_cache_store(): array
{
    static $cacheByPdoTable = [];

    return $cacheByPdoTable;
}

/** Hapus cache kolom setelah ALTER TABLE agar column_exists akurat. */
function pondok_schema_columns_forget(PDO $pdo, string $tableName = ''): void
{
    $cache = &pondok_schema_columns_cache_store();
    if ($tableName === '') {
        $cache = [];

        return;
    }
    $pdoKey = spl_object_id($pdo) . ':' . strtolower($tableName);
    unset($cache[$pdoKey]);
}

/**
 * @return array<string, bool>
 */
function pondok_schema_columns(PDO $pdo, string $tableName): array
{
    $cacheByPdoTable = &pondok_schema_columns_cache_store();
    $tableKey = strtolower($tableName);
    $pdoKey = spl_object_id($pdo) . ':' . $tableKey;
    if (isset($cacheByPdoTable[$pdoKey])) {
        return $cacheByPdoTable[$pdoKey];
    }
    $map = [];
    if (!table_exists($pdo, $tableName)) {
        $cacheByPdoTable[$pdoKey] = $map;

        return $map;
    }
    try {
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $tableName) ?? $tableName;
        $rows = $pdo->query('SHOW COLUMNS FROM `' . $safeTable . '`')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $col = strtolower((string) ($row['Field'] ?? ''));
            if ($col !== '') {
                $map[$col] = true;
            }
        }
    } catch (PDOException $e) {
        $map = [];
    }
    $cacheByPdoTable[$pdoKey] = $map;

    return $map;
}

function column_exists(PDO $pdo, string $tableName, string $columnName): bool
{
    $columns = pondok_schema_columns($pdo, $tableName);

    return isset($columns[strtolower($columnName)]);
}

function ensure_santri_compat_schema(PDO $pdo): void
{
    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['pondok_santri_compat_v1'])) {
        return;
    }
    static $doneCli = false;
    if (session_status() !== PHP_SESSION_ACTIVE && $doneCli) {
        return;
    }
    if (!table_exists($pdo, 'santri')) {
        $_SESSION['pondok_santri_compat_v1'] = 1;

        return;
    }

    $addColumnSafe = static function (string $sqlIfNotExists, string $sqlFallback) use ($pdo): void {
        try {
            $pdo->exec($sqlIfNotExists);
        } catch (PDOException $e) {
            try {
                $pdo->exec($sqlFallback);
            } catch (PDOException $e2) {
                $msg = strtolower($e2->getMessage());
                if (str_contains($msg, 'duplicate column') || str_contains($msg, '1060')) {
                    return;
                }
                throw $e2;
            }
        }
    };

    $addColumnSafe(
        'ALTER TABLE santri ADD COLUMN IF NOT EXISTS nama_santri VARCHAR(100) NULL',
        'ALTER TABLE santri ADD COLUMN nama_santri VARCHAR(100) NULL'
    );
    $addColumnSafe(
        'ALTER TABLE santri ADD COLUMN IF NOT EXISTS tingkatan VARCHAR(80) NULL',
        'ALTER TABLE santri ADD COLUMN tingkatan VARCHAR(80) NULL'
    );
    $addColumnSafe(
        'ALTER TABLE santri ADD COLUMN IF NOT EXISTS qr VARCHAR(120) NULL',
        'ALTER TABLE santri ADD COLUMN qr VARCHAR(120) NULL'
    );

    if (column_exists($pdo, 'santri', 'nama') && column_exists($pdo, 'santri', 'nama_santri')) {
        $pdo->exec("UPDATE santri SET nama_santri = nama WHERE (nama_santri IS NULL OR nama_santri = '') AND nama IS NOT NULL AND nama <> ''");
    }
    if (column_exists($pdo, 'santri', 'kelas_id') && column_exists($pdo, 'santri', 'tingkatan') && table_exists($pdo, 'kelas')) {
        $pdo->exec("
            UPDATE santri s
            LEFT JOIN kelas k ON k.id = s.kelas_id
            SET s.tingkatan = COALESCE(k.nama_kelas, s.tingkatan)
            WHERE (s.tingkatan IS NULL OR s.tingkatan = '')
        ");
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['pondok_santri_compat_v1'] = 1;
    } else {
        $doneCli = true;
    }
}

// Skema & helper berat: jangan di sini — dipanggil sekali per sesi via app_ensure_schema_deferred() (includes/header).

if (PHP_SAPI !== 'cli') {
    require_once dirname(__DIR__) . '/helpers/app_path.php';
    if (function_exists('app_wali_host_enforce')) {
        app_wali_host_enforce();
    }
}
