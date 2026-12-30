<?php

declare(strict_types=1);

/** @return list<string> */
function inventaris_barang_kategori_options(): array
{
    return ['Furnitur', 'Elektronik', 'Peralatan', 'Perlengkapan asrama', 'Lainnya'];
}

/** @return array<string, string> */
function inventaris_barang_lokasi_bawaan(): array
{
    return [
        'LAB' => 'Laboratorium / BLK',
        'KTR' => 'Kantor Pengurus',
        'ASR' => 'Asrama / Kamar',
        'KLS' => 'Ruang Kelas',
        'AUL' => 'Aula',
        'NDL' => 'Ndalem',
        'MSJ' => 'Masjid / Mushola',
        'DPR' => 'Dapur / Kantin',
    ];
}

/**
 * @return array<string, array{label:string,footer:string}>
 */
function inventaris_barang_kategori_bawaan(): array
{
    return [
        'PC' => ['label' => 'Komputer / CPU', 'footer' => 'KOMPUTER'],
        'MON' => ['label' => 'Monitor', 'footer' => 'MONITOR'],
        'KBD' => ['label' => 'Keyboard', 'footer' => 'KEYBOARD'],
        'MOU' => ['label' => 'Mouse', 'footer' => 'MOUSE'],
        'PRT' => ['label' => 'Printer', 'footer' => 'PRINTER'],
        'LPT' => ['label' => 'Laptop', 'footer' => 'LAPTOP'],
        'PRY' => ['label' => 'Proyektor', 'footer' => 'PROYEKTOR'],
        'KPS' => ['label' => 'Kipas Angin', 'footer' => 'KIPAS ANGIN'],
        'AC' => ['label' => 'Air Conditioner (AC)', 'footer' => 'AC'],
        'MJA' => ['label' => 'Meja', 'footer' => 'MEJA'],
        'KRS' => ['label' => 'Kursi', 'footer' => 'KURSI'],
        'LMR' => ['label' => 'Lemari / Rak', 'footer' => 'LEMARI'],
        'SND' => ['label' => 'Sound System / Mic', 'footer' => 'SOUND SYSTEM'],
        'NET' => ['label' => 'Router / WiFi / Switch', 'footer' => 'JARINGAN'],
    ];
}

function inventaris_barang_pdo(?PDO $pdo = null): ?PDO
{
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $global = $GLOBALS['pdo'] ?? null;

    return $global instanceof PDO ? $global : null;
}

function inventaris_barang_kode_sheet_cache_reset(): void
{
    unset($GLOBALS['inventaris_kode_sheet_cache']);
}

function inventaris_barang_digit_dari_teks(?string $raw): int
{
    $n = (int) $raw;

    return in_array($n, [2, 3, 4], true) ? $n : 2;
}

/**
 * @return array{lokasi:array<string,string>,kategori:array<string,array{label:string,footer:string}>,digit:int}
 */
function inventaris_barang_kode_sheet_muat(?PDO $pdo = null, bool $segarkan = false): array
{
    if (!$segarkan && isset($GLOBALS['inventaris_kode_sheet_cache']) && is_array($GLOBALS['inventaris_kode_sheet_cache'])) {
        return $GLOBALS['inventaris_kode_sheet_cache'];
    }
    $lokasi = inventaris_barang_lokasi_bawaan();
    $kategori = inventaris_barang_kategori_bawaan();
    $digit = 2;
    $pdo = inventaris_barang_pdo($pdo);
    if ($pdo instanceof PDO && function_exists('app_setting')) {
        $lokasiSimpan = inventaris_barang_lokasi_dari_json((string) app_setting($pdo, 'inventaris_kode_lokasi', ''));
        $kategoriSimpan = inventaris_barang_kategori_dari_json((string) app_setting($pdo, 'inventaris_kode_kategori', ''));
        if ($lokasiSimpan !== []) {
            $lokasi = $lokasiSimpan;
        }
        if ($kategoriSimpan !== []) {
            $kategori = $kategoriSimpan;
        }
        $digit = inventaris_barang_digit_dari_teks(app_setting($pdo, 'inventaris_kode_digit', '2'));
    }
    $cache = ['lokasi' => $lokasi, 'kategori' => $kategori, 'digit' => $digit];
    $GLOBALS['inventaris_kode_sheet_cache'] = $cache;

    return $cache;
}

/** @return array<string, string> */
function inventaris_barang_lokasi_dari_json(string $json): array
{
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach ($decoded as $row) {
        if (!is_array($row)) {
            continue;
        }
        $kode = strtoupper(trim((string) ($row['kode'] ?? '')));
        $nama = trim((string) ($row['nama'] ?? ''));
        if ($kode === '' || $nama === '' || isset($out[$kode])) {
            continue;
        }
        $out[$kode] = $nama;
    }

    return $out;
}

/**
 * @return array<string, array{label:string,footer:string}>
 */
function inventaris_barang_kategori_dari_json(string $json): array
{
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach ($decoded as $row) {
        if (!is_array($row)) {
            continue;
        }
        $kode = strtoupper(trim((string) ($row['kode'] ?? '')));
        $label = trim((string) ($row['label'] ?? ''));
        $footer = strtoupper(trim((string) ($row['footer'] ?? '')));
        if ($kode === '' || $label === '' || isset($out[$kode])) {
            continue;
        }
        if ($footer === '') {
            $footer = strtoupper($label);
        }
        $out[$kode] = ['label' => $label, 'footer' => $footer];
    }

    return $out;
}

/** @return array<string, string> */
function inventaris_barang_lokasi_sheet(?PDO $pdo = null): array
{
    return inventaris_barang_kode_sheet_muat($pdo)['lokasi'];
}

/**
 * @return array<string, array{label:string,footer:string}>
 */
function inventaris_barang_kategori_sheet(?PDO $pdo = null): array
{
    return inventaris_barang_kode_sheet_muat($pdo)['kategori'];
}

function inventaris_barang_digit_urut(?PDO $pdo = null): int
{
    return inventaris_barang_kode_sheet_muat($pdo)['digit'];
}

/**
 * @return array{lokasi:list<string>,kategori:list<string>}
 */
function inventaris_barang_kode_terpakai(PDO $pdo): array
{
    ensure_inventaris_barang_tables($pdo);
    $lokasi = [];
    $kategori = [];
    foreach ($pdo->query("SELECT DISTINCT kode_lokasi FROM inventaris_barang WHERE kode_lokasi IS NOT NULL AND kode_lokasi <> ''")->fetchAll(PDO::FETCH_COLUMN) ?: [] as $kode) {
        $kode = strtoupper(trim((string) $kode));
        if ($kode !== '') {
            $lokasi[$kode] = $kode;
        }
    }
    foreach ($pdo->query("SELECT DISTINCT kode_kategori FROM inventaris_barang WHERE kode_kategori IS NOT NULL AND kode_kategori <> ''")->fetchAll(PDO::FETCH_COLUMN) ?: [] as $kode) {
        $kode = strtoupper(trim((string) $kode));
        if ($kode !== '') {
            $kategori[$kode] = $kode;
        }
    }

    return ['lokasi' => array_values($lokasi), 'kategori' => array_values($kategori)];
}

/**
 * @param list<string> $kode
 * @param list<string> $nama
 * @return array{ok:bool,message:string,data:array<string,string>}
 */
function inventaris_barang_lokasi_dari_form(array $kode, array $nama): array
{
    $out = [];
    $jumlah = max(count($kode), count($nama));
    for ($i = 0; $i < $jumlah; $i++) {
        $kodeBaris = strtoupper(trim((string) ($kode[$i] ?? '')));
        $namaBaris = trim((string) ($nama[$i] ?? ''));
        if ($kodeBaris === '' && $namaBaris === '') {
            continue;
        }
        if (!preg_match('/^[A-Z0-9]{1,8}$/', $kodeBaris)) {
            return ['ok' => false, 'message' => 'Kode lokasi harus 1–8 huruf atau angka.', 'data' => []];
        }
        if ($namaBaris === '' || strlen($namaBaris) > 80) {
            return ['ok' => false, 'message' => 'Nama lokasi ' . $kodeBaris . ' wajib diisi, paling panjang 80 karakter.', 'data' => []];
        }
        if (isset($out[$kodeBaris])) {
            return ['ok' => false, 'message' => 'Kode lokasi ' . $kodeBaris . ' tertulis dua kali.', 'data' => []];
        }
        $out[$kodeBaris] = $namaBaris;
    }
    if ($out === []) {
        return ['ok' => false, 'message' => 'Isi paling sedikit satu kode lokasi.', 'data' => []];
    }
    if (count($out) > 40) {
        return ['ok' => false, 'message' => 'Kode lokasi paling banyak 40 baris.', 'data' => []];
    }

    return ['ok' => true, 'message' => '', 'data' => $out];
}

/**
 * @param list<string> $kode
 * @param list<string> $label
 * @param list<string> $footer
 * @return array{ok:bool,message:string,data:array<string,array{label:string,footer:string}>}
 */
function inventaris_barang_kategori_dari_form(array $kode, array $label, array $footer): array
{
    $out = [];
    $jumlah = max(count($kode), count($label), count($footer));
    for ($i = 0; $i < $jumlah; $i++) {
        $kodeBaris = strtoupper(trim((string) ($kode[$i] ?? '')));
        $labelBaris = trim((string) ($label[$i] ?? ''));
        $footerBaris = strtoupper(trim((string) ($footer[$i] ?? '')));
        if ($kodeBaris === '' && $labelBaris === '' && $footerBaris === '') {
            continue;
        }
        if (!preg_match('/^[A-Z0-9]{1,8}$/', $kodeBaris)) {
            return ['ok' => false, 'message' => 'Kode kategori harus 1–8 huruf atau angka.', 'data' => []];
        }
        if ($labelBaris === '' || strlen($labelBaris) > 80) {
            return ['ok' => false, 'message' => 'Nama kategori ' . $kodeBaris . ' wajib diisi, paling panjang 80 karakter.', 'data' => []];
        }
        if ($footerBaris === '') {
            $footerBaris = strtoupper($labelBaris);
        }
        if (strlen($footerBaris) > 40) {
            return ['ok' => false, 'message' => 'Teks stiker kategori ' . $kodeBaris . ' paling panjang 40 karakter.', 'data' => []];
        }
        if (isset($out[$kodeBaris])) {
            return ['ok' => false, 'message' => 'Kode kategori ' . $kodeBaris . ' tertulis dua kali.', 'data' => []];
        }
        $out[$kodeBaris] = ['label' => $labelBaris, 'footer' => $footerBaris];
    }
    if ($out === []) {
        return ['ok' => false, 'message' => 'Isi paling sedikit satu kode kategori.', 'data' => []];
    }
    if (count($out) > 60) {
        return ['ok' => false, 'message' => 'Kode kategori paling banyak 60 baris.', 'data' => []];
    }

    return ['ok' => true, 'message' => '', 'data' => $out];
}

/**
 * @param array<string, string> $lokasi
 * @param array<string, array{label:string,footer:string}> $kategori
 * @return array{ok:bool,message:string}
 */
function inventaris_barang_kode_sheet_simpan(PDO $pdo, array $lokasi, array $kategori, int $digit): array
{
    $digit = inventaris_barang_digit_dari_teks((string) $digit);
    $terpakai = inventaris_barang_kode_terpakai($pdo);
    $hilangLokasi = array_values(array_diff($terpakai['lokasi'], array_keys($lokasi)));
    $hilangKategori = array_values(array_diff($terpakai['kategori'], array_keys($kategori)));
    if ($hilangLokasi !== [] || $hilangKategori !== []) {
        $daftar = implode(', ', array_merge($hilangLokasi, $hilangKategori));

        return ['ok' => false, 'message' => 'Kode ' . $daftar . ' masih dipakai barang. Nama boleh diubah, kodenya jangan dihapus.'];
    }
    $lokasiJson = [];
    foreach ($lokasi as $kode => $nama) {
        $lokasiJson[] = ['kode' => $kode, 'nama' => $nama];
    }
    $kategoriJson = [];
    foreach ($kategori as $kode => $meta) {
        $kategoriJson[] = ['kode' => $kode, 'label' => $meta['label'], 'footer' => $meta['footer']];
    }
    save_setting($pdo, 'inventaris_kode_lokasi', (string) json_encode($lokasiJson, JSON_UNESCAPED_UNICODE));
    save_setting($pdo, 'inventaris_kode_kategori', (string) json_encode($kategoriJson, JSON_UNESCAPED_UNICODE));
    save_setting($pdo, 'inventaris_kode_digit', (string) $digit);
    inventaris_barang_kode_sheet_cache_reset();

    return ['ok' => true, 'message' => 'Setingan kode sheet disimpan. Pencatatan dan stiker memakai daftar ini.'];
}

function inventaris_barang_footer_aset(string $kodeKategori, string $kategoriLabel = ''): string
{
    $kodeKategori = strtoupper(trim($kodeKategori));
    $sheet = inventaris_barang_kategori_sheet();
    if (isset($sheet[$kodeKategori])) {
        return 'ASET INVENTARIS ' . $sheet[$kodeKategori]['footer'];
    }
    $label = trim($kategoriLabel);
    if ($label === '') {
        return 'ASET INVENTARIS';
    }

    return 'ASET INVENTARIS ' . strtoupper($label);
}

function inventaris_barang_pad_urut(string $seq): string
{
    $seq = strtoupper(trim($seq));
    if ($seq !== '' && preg_match('/^\d+$/', $seq)) {
        return str_pad($seq, inventaris_barang_digit_urut(), '0', STR_PAD_LEFT);
    }

    return $seq;
}

function inventaris_barang_susun_kode(string $lokasi, string $kategori, string $urut): string
{
    $parts = array_values(array_filter([
        strtoupper(trim($lokasi)),
        strtoupper(trim($kategori)),
        inventaris_barang_pad_urut($urut),
    ], static fn(string $part): bool => $part !== ''));

    return implode('-', $parts);
}

/**
 * @return array{lokasi:string,kategori:string,urut:string}|null
 */
function inventaris_barang_parse_kode_sheet(string $kode): ?array
{
    $kode = strtoupper(trim($kode));
    if (!preg_match('/^([A-Z0-9]+)-([A-Z0-9]+)-([A-Z0-9]+)$/', $kode, $m)) {
        return null;
    }
    if (!isset(inventaris_barang_lokasi_sheet()[$m[1]], inventaris_barang_kategori_sheet()[$m[2]])) {
        return null;
    }

    return [
        'lokasi' => $m[1],
        'kategori' => $m[2],
        'urut' => inventaris_barang_pad_urut($m[3]),
    ];
}

/** @return list<string> */
function inventaris_barang_kondisi_options(): array
{
    return ['Baik', 'Rusak ringan', 'Rusak berat', 'Hilang'];
}

/** @return list<string> */
function inventaris_barang_status_options(): array
{
    return ['Lengkap', 'Tidak lengkap'];
}

/** @return list<string> */
function inventaris_barang_status_pakai_options(): array
{
    return ['Tersedia', 'Dipakai', 'Sedang diperbaiki', 'Menunggu suku cadang', 'Dipinjam', 'Disimpan'];
}

function inventaris_barang_pick(string $value, array $options, string $fallback): string
{
    $value = trim($value);

    return in_array($value, $options, true) ? $value : $fallback;
}

function inventaris_barang_clip(string $value, int $max): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max);
    }

    return substr($value, 0, $max);
}

function inventaris_barang_nullable(string $value): ?string
{
    $value = trim($value);

    return $value === '' ? null : $value;
}

function ensure_inventaris_barang_tables(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS inventaris_barang (
            id INT AUTO_INCREMENT PRIMARY KEY,
            kode VARCHAR(64) NOT NULL,
            nama VARCHAR(160) NOT NULL,
            nama_label VARCHAR(160) NULL,
            kategori VARCHAR(40) NOT NULL DEFAULT \'Lainnya\',
            lokasi VARCHAR(160) NULL,
            merk VARCHAR(120) NULL,
            keterangan VARCHAR(500) NULL,
            jumlah INT NOT NULL DEFAULT 1,
            satuan VARCHAR(40) NOT NULL DEFAULT \'unit\',
            kondisi VARCHAR(40) NOT NULL DEFAULT \'Baik\',
            status_kelengkapan VARCHAR(40) NOT NULL DEFAULT \'Lengkap\',
            catatan_kekurangan VARCHAR(500) NULL,
            penanggung_jawab VARCHAR(120) NULL,
            asal_barang VARCHAR(160) NULL,
            status_barang VARCHAR(40) NOT NULL DEFAULT \'Tersedia\',
            tanggal_cek DATE NULL,
            is_aktif TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_inventaris_barang_kode (kode),
            KEY idx_inventaris_barang_nama (nama),
            KEY idx_inventaris_barang_status (status_kelengkapan)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ');
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS inventaris_barang_cek (
            id INT AUTO_INCREMENT PRIMARY KEY,
            barang_id INT NOT NULL,
            kondisi VARCHAR(40) NOT NULL,
            status_kelengkapan VARCHAR(40) NOT NULL,
            catatan VARCHAR(500) NULL,
            user_id INT NULL,
            nama_petugas VARCHAR(120) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_inventaris_cek_barang (barang_id),
            CONSTRAINT fk_inventaris_cek_barang FOREIGN KEY (barang_id) REFERENCES inventaris_barang(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ');
    $pdo->exec('ALTER TABLE inventaris_barang MODIFY kode VARCHAR(64) NOT NULL');
    $pdo->exec('ALTER TABLE inventaris_barang ADD COLUMN IF NOT EXISTS nama_label VARCHAR(160) NULL');
    $pdo->exec('ALTER TABLE inventaris_barang ADD COLUMN IF NOT EXISTS kode_lokasi VARCHAR(16) NULL');
    $pdo->exec('ALTER TABLE inventaris_barang ADD COLUMN IF NOT EXISTS kode_kategori VARCHAR(16) NULL');
    $pdo->exec('ALTER TABLE inventaris_barang ADD COLUMN IF NOT EXISTS nomor_urut VARCHAR(8) NULL');
    $pdo->exec('ALTER TABLE inventaris_barang ADD COLUMN IF NOT EXISTS kode_induk VARCHAR(64) NULL');
    $pdo->exec('ALTER TABLE inventaris_barang ADD COLUMN IF NOT EXISTS asal_barang VARCHAR(160) NULL');
    $pdo->exec('ALTER TABLE inventaris_barang ADD COLUMN IF NOT EXISTS status_barang VARCHAR(40) NOT NULL DEFAULT \'Tersedia\'');
    $pdo->exec('ALTER TABLE inventaris_barang_cek ADD COLUMN IF NOT EXISTS komponen_json TEXT NULL');
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS inventaris_barang_komponen (
            id INT AUTO_INCREMENT PRIMARY KEY,
            barang_id INT NOT NULL,
            nama VARCHAR(160) NOT NULL,
            status VARCHAR(40) NOT NULL DEFAULT \'Lengkap\',
            catatan VARCHAR(255) NULL,
            urutan INT NOT NULL DEFAULT 0,
            KEY idx_inventaris_komponen_barang (barang_id),
            CONSTRAINT fk_inventaris_komponen_barang FOREIGN KEY (barang_id) REFERENCES inventaris_barang(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ');
    $ready = true;
}

/** @return array{kode:string,error:string} */
function inventaris_barang_kode_dari_input(string $raw): array
{
    $raw = strtoupper(trim($raw));
    if ($raw === '') {
        return ['kode' => '', 'error' => ''];
    }
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,63}$/', $raw)) {
        return ['kode' => '', 'error' => 'Kode barang hanya boleh huruf, angka, tanda minus, dan garis bawah.'];
    }

    return ['kode' => $raw, 'error' => ''];
}

function inventaris_barang_kode_dipakai(PDO $pdo, string $kode, int $kecualiId = 0): bool
{
    $st = $pdo->prepare('SELECT id FROM inventaris_barang WHERE kode = :kode AND id <> :id LIMIT 1');
    $st->execute(['kode' => $kode, 'id' => $kecualiId]);

    return $st->fetchColumn() !== false;
}

/**
 * Simpan kode utama stiker ke kolom kode yang sudah ada.
 *
 * @return array{ok:bool,message:string,kode:string}
 */
function inventaris_barang_stiker_kode_simpan(PDO $pdo, int $id, string $raw): array
{
    ensure_inventaris_barang_tables($pdo);
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'Barang tidak ditemukan.', 'kode' => ''];
    }
    $ada = inventaris_barang_find($pdo, $id);
    if ($ada === null) {
        return ['ok' => false, 'message' => 'Barang tidak ditemukan.', 'kode' => ''];
    }
    $cek = inventaris_barang_kode_dari_input($raw);
    if ($cek['error'] !== '') {
        return ['ok' => false, 'message' => $cek['error'], 'kode' => ''];
    }
    if ($cek['kode'] === '') {
        return ['ok' => false, 'message' => 'Kode barang wajib diisi.', 'kode' => ''];
    }
    if (inventaris_barang_kode_dipakai($pdo, $cek['kode'], $id)) {
        return ['ok' => false, 'message' => 'Kode barang sudah dipakai.', 'kode' => ''];
    }
    if ((string) ($ada['kode'] ?? '') === $cek['kode']) {
        return ['ok' => true, 'message' => 'Kode barang disimpan.', 'kode' => $cek['kode']];
    }
    try {
        $pdo->prepare('UPDATE inventaris_barang SET kode = :kode WHERE id = :id')->execute([
            'kode' => $cek['kode'],
            'id' => $id,
        ]);
    } catch (Throwable $e) {
        $dup = str_contains(strtolower($e->getMessage()), 'duplicate');

        return ['ok' => false, 'message' => $dup ? 'Kode barang sudah dipakai.' : 'Gagal menyimpan kode barang.', 'kode' => ''];
    }

    return ['ok' => true, 'message' => 'Kode barang disimpan.', 'kode' => $cek['kode']];
}

function inventaris_barang_generate_kode(PDO $pdo): string
{
    $prefix = 'BRG-' . date('Y') . '-';
    $stmt = $pdo->prepare('SELECT kode FROM inventaris_barang WHERE kode LIKE :pfx ORDER BY id DESC LIMIT 1');
    $stmt->execute(['pfx' => $prefix . '%']);
    $last = (string) ($stmt->fetchColumn() ?: '');
    $seq = 1;
    if ($last !== '' && preg_match('/-(\d+)$/', $last, $m)) {
        $seq = (int) $m[1] + 1;
    }

    return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

function inventaris_barang_nomor_urut_berikutnya(PDO $pdo, string $lokasi, string $kategori): string
{
    $lokasi = strtoupper(trim($lokasi));
    $kategori = strtoupper(trim($kategori));
    if ($lokasi === '' || $kategori === '') {
        return inventaris_barang_pad_urut('1');
    }
    ensure_inventaris_barang_tables($pdo);
    $max = 0;
    $st = $pdo->prepare('SELECT nomor_urut FROM inventaris_barang WHERE kode_lokasi = :lokasi AND kode_kategori = :kategori');
    $st->execute(['lokasi' => $lokasi, 'kategori' => $kategori]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $urut) {
        if (preg_match('/^\d+$/', (string) $urut)) {
            $max = max($max, (int) $urut);
        }
    }
    $like = $pdo->prepare('SELECT kode FROM inventaris_barang WHERE kode LIKE :pfx');
    $like->execute(['pfx' => $lokasi . '-' . $kategori . '-%']);
    $pola = '/^' . preg_quote($lokasi . '-' . $kategori, '/') . '-(\d+)$/';
    foreach ($like->fetchAll(PDO::FETCH_COLUMN) ?: [] as $kode) {
        if (preg_match($pola, (string) $kode, $m)) {
            $max = max($max, (int) $m[1]);
        }
    }

    return inventaris_barang_pad_urut((string) ($max + 1));
}

/** @return array<string, int> */
function inventaris_barang_peta_urut(PDO $pdo): array
{
    ensure_inventaris_barang_tables($pdo);
    $peta = [];
    $st = $pdo->query('SELECT kode, kode_lokasi, kode_kategori, nomor_urut FROM inventaris_barang');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $lokasi = strtoupper(trim((string) ($row['kode_lokasi'] ?? '')));
        $kategori = strtoupper(trim((string) ($row['kode_kategori'] ?? '')));
        $urut = strtoupper(trim((string) ($row['nomor_urut'] ?? '')));
        if ($lokasi === '' || $kategori === '' || $urut === '') {
            $parsed = inventaris_barang_parse_kode_sheet((string) ($row['kode'] ?? ''));
            if ($parsed !== null) {
                $lokasi = $lokasi !== '' ? $lokasi : $parsed['lokasi'];
                $kategori = $kategori !== '' ? $kategori : $parsed['kategori'];
                $urut = $urut !== '' ? $urut : $parsed['urut'];
            }
        }
        if ($lokasi === '' || $kategori === '' || !preg_match('/^\d+$/', $urut)) {
            continue;
        }
        $key = $lokasi . '|' . $kategori;
        $peta[$key] = max($peta[$key] ?? 0, (int) $urut);
    }

    return $peta;
}

/**
 * @param array<string, mixed> $row
 * @return array{lokasi:string,kategori:string,urut:string,induk:string}
 */
function inventaris_barang_sheet_dari_baris(array $row): array
{
    $lokasi = strtoupper(trim((string) ($row['kode_lokasi'] ?? '')));
    $kategori = strtoupper(trim((string) ($row['kode_kategori'] ?? '')));
    $urut = strtoupper(trim((string) ($row['nomor_urut'] ?? '')));
    $induk = strtoupper(trim((string) ($row['kode_induk'] ?? '')));
    if ($lokasi === '' || $kategori === '' || $urut === '') {
        $parsed = inventaris_barang_parse_kode_sheet((string) ($row['kode'] ?? ''));
        if ($parsed !== null) {
            $lokasi = $lokasi !== '' ? $lokasi : $parsed['lokasi'];
            $kategori = $kategori !== '' ? $kategori : $parsed['kategori'];
            $urut = $urut !== '' ? $urut : $parsed['urut'];
        }
    }

    return [
        'lokasi' => isset(inventaris_barang_lokasi_sheet()[$lokasi]) ? $lokasi : '',
        'kategori' => isset(inventaris_barang_kategori_sheet()[$kategori]) ? $kategori : '',
        'urut' => $urut,
        'induk' => $induk,
    ];
}

/** @param array<string, mixed> $row */
function inventaris_barang_lokasi_detail(array $row): string
{
    $lokasi = trim((string) ($row['lokasi'] ?? ''));
    $kode = inventaris_barang_sheet_dari_baris($row)['lokasi'];
    $nama = inventaris_barang_lokasi_sheet()[$kode] ?? '';
    if ($nama === '') {
        return $lokasi;
    }
    if ($lokasi === $nama) {
        return '';
    }
    $prefix = $nama . ' — ';
    if (str_starts_with($lokasi, $prefix)) {
        return trim(substr($lokasi, strlen($prefix)));
    }

    return $lokasi;
}

/**
 * @param array<string, mixed> $post
 * @param array<string, mixed>|null $ada
 * @return array{ok:bool,message:string,mode:string,kode:string,kode_lokasi:?string,kode_kategori:?string,nomor_urut:?string,kode_induk:?string,kategori:?string,lokasi:?string}
 */
function inventaris_barang_sheet_dari_post(array $post, ?array $ada = null): array
{
    $kosong = [
        'ok' => false,
        'message' => '',
        'mode' => '',
        'kode' => '',
        'kode_lokasi' => null,
        'kode_kategori' => null,
        'nomor_urut' => null,
        'kode_induk' => null,
        'kategori' => null,
        'lokasi' => null,
    ];
    $lokasi = strtoupper(trim((string) ($post['kode_lokasi'] ?? '')));
    $kategori = strtoupper(trim((string) ($post['kode_kategori'] ?? '')));
    $urut = inventaris_barang_pad_urut((string) ($post['nomor_urut'] ?? ''));
    $induk = strtoupper(trim((string) ($post['kode_induk'] ?? '')));
    $adaBagian = $lokasi !== '' || $kategori !== '' || $urut !== '' || $induk !== '';

    if (!$adaBagian) {
        if ($ada === null) {
            $kosong['message'] = 'Lengkapi kode lokasi, kategori, dan nomor urut.';

            return $kosong;
        }
        $kosong['ok'] = true;
        $kosong['mode'] = 'legacy';
        $kosong['kode'] = (string) ($ada['kode'] ?? '');
        $kosong['kode_lokasi'] = inventaris_barang_nullable((string) ($ada['kode_lokasi'] ?? ''));
        $kosong['kode_kategori'] = inventaris_barang_nullable((string) ($ada['kode_kategori'] ?? ''));
        $kosong['nomor_urut'] = inventaris_barang_nullable((string) ($ada['nomor_urut'] ?? ''));
        $kosong['kode_induk'] = inventaris_barang_nullable((string) ($ada['kode_induk'] ?? ''));

        return $kosong;
    }

    if (!isset(inventaris_barang_lokasi_sheet()[$lokasi]) || !isset(inventaris_barang_kategori_sheet()[$kategori]) || !preg_match('/^[A-Z0-9]{1,8}$/', $urut)) {
        $kosong['message'] = 'Lengkapi kode lokasi, kategori, dan nomor urut.';

        return $kosong;
    }
    if ($induk !== '') {
        $indukCek = inventaris_barang_kode_dari_input($induk);
        if ($indukCek['error'] !== '') {
            $kosong['message'] = 'Kode induk hanya boleh huruf, angka, tanda minus, dan garis bawah.';

            return $kosong;
        }
        $induk = $indukCek['kode'];
    }
    $kode = inventaris_barang_susun_kode($lokasi, $kategori, $urut);
    $kodeCek = inventaris_barang_kode_dari_input($kode);
    if ($kodeCek['error'] !== '') {
        $kosong['message'] = $kodeCek['error'];

        return $kosong;
    }
    if ($induk !== '' && $induk === $kodeCek['kode']) {
        $kosong['message'] = 'Kode induk tidak boleh sama dengan kode barang.';

        return $kosong;
    }
    $detail = inventaris_barang_clip((string) ($post['lokasi'] ?? ''), 120);
    $namaLokasi = inventaris_barang_lokasi_sheet()[$lokasi];
    $lokasiTeks = $detail !== '' ? inventaris_barang_clip($namaLokasi . ' — ' . $detail, 160) : $namaLokasi;

    return [
        'ok' => true,
        'message' => '',
        'mode' => 'sheet',
        'kode' => $kodeCek['kode'],
        'kode_lokasi' => $lokasi,
        'kode_kategori' => $kategori,
        'nomor_urut' => $urut,
        'kode_induk' => $induk !== '' ? $induk : null,
        'kategori' => inventaris_barang_kategori_sheet()[$kategori]['label'],
        'lokasi' => $lokasiTeks,
    ];
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function inventaris_barang_stiker_payload(array $row): array
{
    $sheet = inventaris_barang_sheet_dari_baris($row);
    $kode = (string) ($row['kode'] ?? '');
    $induk = $sheet['induk'];

    return [
        'id' => (int) ($row['id'] ?? 0),
        'nama' => (string) ($row['nama'] ?? ''),
        'kode' => $kode,
        'kodeLokasi' => $sheet['lokasi'],
        'kodeKategori' => $sheet['kategori'],
        'nomorUrut' => $sheet['urut'],
        'kodeInduk' => $induk,
        'qrText' => $kode,
        'qrSubText' => $induk !== '' ? 'Set Induk: ' . $induk : 'Pindai untuk cek data',
        'qrContent' => inventaris_barang_cek_url($kode),
        'footerText' => inventaris_barang_footer_aset($sheet['kategori'], (string) ($row['kategori'] ?? '')),
        'badgeText' => 'JANGAN DILEPAS',
    ];
}

function inventaris_barang_extract_kode(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    if (preg_match('/[?&]kode=([^&#]+)/', $raw, $m)) {
        $raw = rawurldecode($m[1]);
    }

    return inventaris_barang_kode_dari_input($raw)['kode'];
}

function inventaris_barang_cek_url(string $kode): string
{
    if (!function_exists('app_public_url')) {
        require_once __DIR__ . '/app_path.php';
    }

    return rtrim(app_public_url(), '/') . '/inventaris/cek.php?kode=' . rawurlencode($kode);
}

/**
 * @param array<string, mixed> $post
 * @return array{nama:string,nama_label:?string,kategori:string,lokasi:?string,merk:?string,keterangan:?string,jumlah:int,satuan:string,kondisi:string,status_kelengkapan:string,status_barang:string,catatan_kekurangan:?string,penanggung_jawab:?string,asal_barang:?string,tanggal_cek:?string,is_aktif:int}
 */
function inventaris_barang_normalize_input(array $post): array
{
    $tanggal = trim((string) ($post['tanggal_cek'] ?? ''));
    if ($tanggal !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        $tanggal = '';
    }
    $jumlah = (int) ($post['jumlah'] ?? 1);
    if ($jumlah < 1) {
        $jumlah = 1;
    }
    if ($jumlah > 99999) {
        $jumlah = 99999;
    }
    $satuan = inventaris_barang_clip((string) ($post['satuan'] ?? ''), 40);

    return [
        'nama' => inventaris_barang_clip((string) ($post['nama'] ?? ''), 160),
        'nama_label' => inventaris_barang_nullable(inventaris_barang_clip((string) ($post['nama_label'] ?? ''), 160)),
        'kategori' => inventaris_barang_pick((string) ($post['kategori'] ?? ''), inventaris_barang_kategori_options(), 'Lainnya'),
        'lokasi' => inventaris_barang_nullable(inventaris_barang_clip((string) ($post['lokasi'] ?? ''), 160)),
        'merk' => inventaris_barang_nullable(inventaris_barang_clip((string) ($post['merk'] ?? ''), 120)),
        'keterangan' => inventaris_barang_nullable(inventaris_barang_clip((string) ($post['keterangan'] ?? ''), 500)),
        'jumlah' => $jumlah,
        'satuan' => $satuan !== '' ? $satuan : 'unit',
        'kondisi' => inventaris_barang_pick((string) ($post['kondisi'] ?? ''), inventaris_barang_kondisi_options(), 'Baik'),
        'status_kelengkapan' => inventaris_barang_pick((string) ($post['status_kelengkapan'] ?? ''), inventaris_barang_status_options(), 'Lengkap'),
        'status_barang' => inventaris_barang_pick((string) ($post['status_barang'] ?? ''), inventaris_barang_status_pakai_options(), 'Tersedia'),
        'catatan_kekurangan' => inventaris_barang_nullable(inventaris_barang_clip((string) ($post['catatan_kekurangan'] ?? ''), 500)),
        'penanggung_jawab' => inventaris_barang_nullable(inventaris_barang_clip((string) ($post['penanggung_jawab'] ?? ''), 120)),
        'asal_barang' => inventaris_barang_nullable(inventaris_barang_clip((string) ($post['asal_barang'] ?? ''), 160)),
        'tanggal_cek' => $tanggal !== '' ? $tanggal : null,
        'is_aktif' => (int) ($post['is_aktif'] ?? 0) === 1 ? 1 : 0,
    ];
}

/**
 * @param array<string, mixed> $post
 * @return array{ok:bool,message:string,id:int}
 */
/**
 * @param array<string, mixed> $post
 * @return list<array{nama:string,status:string,catatan:?string}>
 */
function inventaris_barang_parse_komponen(array $post): array
{
    $names = $post['komponen_nama'] ?? [];
    if (!is_array($names)) {
        return [];
    }
    $statuses = is_array($post['komponen_status'] ?? null) ? $post['komponen_status'] : [];
    $notes = is_array($post['komponen_catatan'] ?? null) ? $post['komponen_catatan'] : [];
    $out = [];
    foreach ($names as $i => $nama) {
        $nama = inventaris_barang_clip((string) $nama, 160);
        if ($nama === '') {
            continue;
        }
        $out[] = [
            'nama' => $nama,
            'status' => inventaris_barang_pick((string) ($statuses[$i] ?? ''), inventaris_barang_status_options(), 'Lengkap'),
            'catatan' => inventaris_barang_nullable(inventaris_barang_clip((string) ($notes[$i] ?? ''), 255)),
        ];
    }

    return $out;
}

/**
 * @param list<array{nama:string,status:string,catatan:?string}> $komponen
 */
function inventaris_barang_status_dari_komponen(array $komponen, string $fallback): string
{
    if ($komponen === []) {
        return $fallback;
    }
    foreach ($komponen as $row) {
        if (($row['status'] ?? '') !== 'Lengkap') {
            return 'Tidak lengkap';
        }
    }

    return 'Lengkap';
}

/**
 * @param list<array{nama:string,status:string,catatan:?string}> $komponen
 */
function inventaris_barang_replace_komponen(PDO $pdo, int $barangId, array $komponen): void
{
    $pdo->prepare('DELETE FROM inventaris_barang_komponen WHERE barang_id = :id')->execute(['id' => $barangId]);
    if ($komponen === []) {
        return;
    }
    $ins = $pdo->prepare('
        INSERT INTO inventaris_barang_komponen (barang_id, nama, status, catatan, urutan)
        VALUES (:barang_id, :nama, :status, :catatan, :urutan)
    ');
    foreach ($komponen as $i => $row) {
        $ins->execute([
            'barang_id' => $barangId,
            'nama' => $row['nama'],
            'status' => $row['status'],
            'catatan' => $row['catatan'],
            'urutan' => $i,
        ]);
    }
}

/** @return list<array<string, mixed>> */
function inventaris_barang_komponen_list(PDO $pdo, int $barangId): array
{
    if ($barangId <= 0) {
        return [];
    }
    ensure_inventaris_barang_tables($pdo);
    $st = $pdo->prepare('
        SELECT id, barang_id, nama, status, catatan, urutan
        FROM inventaris_barang_komponen
        WHERE barang_id = :id
        ORDER BY urutan ASC, id ASC
    ');
    $st->execute(['id' => $barangId]);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/** @return list<array{nama:string,status:string,catatan:?string}> */
function inventaris_barang_komponen_snapshot(PDO $pdo, int $barangId): array
{
    $rows = [];
    foreach (inventaris_barang_komponen_list($pdo, $barangId) as $row) {
        $rows[] = [
            'nama' => (string) $row['nama'],
            'status' => (string) $row['status'],
            'catatan' => inventaris_barang_nullable((string) ($row['catatan'] ?? '')),
        ];
    }

    return $rows;
}

function inventaris_barang_save(PDO $pdo, array $post, int $id = 0): array
{
    ensure_inventaris_barang_tables($pdo);
    $data = inventaris_barang_normalize_input($post);
    if ($data['nama'] === '') {
        return ['ok' => false, 'message' => 'Nama barang wajib diisi.', 'id' => 0];
    }
    $ada = $id > 0 ? inventaris_barang_find($pdo, $id) : null;
    if ($id > 0 && $ada === null) {
        return ['ok' => false, 'message' => 'Barang tidak ditemukan.', 'id' => 0];
    }
    $sheet = inventaris_barang_sheet_dari_post($post, $ada);
    if (!$sheet['ok']) {
        return ['ok' => false, 'message' => $sheet['message'], 'id' => 0];
    }
    if ($sheet['mode'] === 'sheet') {
        $data['kategori'] = (string) $sheet['kategori'];
        $data['lokasi'] = $sheet['lokasi'];
    } elseif (is_array($ada)) {
        $data['kategori'] = (string) ($ada['kategori'] ?? $data['kategori']);
    }
    $data['kode_lokasi'] = $sheet['kode_lokasi'];
    $data['kode_kategori'] = $sheet['kode_kategori'];
    $data['nomor_urut'] = $sheet['nomor_urut'];
    $data['kode_induk'] = $sheet['kode_induk'];
    $kode = $sheet['kode'];
    $komponen = inventaris_barang_parse_komponen($post);
    $data['status_kelengkapan'] = inventaris_barang_status_dari_komponen($komponen, $data['status_kelengkapan']);

    if ($id > 0) {
        if (inventaris_barang_kode_dipakai($pdo, $kode, $id)) {
            return ['ok' => false, 'message' => 'Kode barang sudah dipakai.', 'id' => 0];
        }
        try {
            $pdo->beginTransaction();
            $pdo->prepare('
                UPDATE inventaris_barang
                SET kode = :kode, nama = :nama, nama_label = :nama_label, kategori = :kategori, lokasi = :lokasi, merk = :merk, keterangan = :keterangan,
                    jumlah = :jumlah, satuan = :satuan, kondisi = :kondisi, status_kelengkapan = :status_kelengkapan,
                    status_barang = :status_barang, catatan_kekurangan = :catatan_kekurangan, penanggung_jawab = :penanggung_jawab,
                    asal_barang = :asal_barang, tanggal_cek = :tanggal_cek, is_aktif = :is_aktif,
                    kode_lokasi = :kode_lokasi, kode_kategori = :kode_kategori, nomor_urut = :nomor_urut, kode_induk = :kode_induk
                WHERE id = :id
            ')->execute($data + ['kode' => $kode, 'id' => $id]);
            inventaris_barang_replace_komponen($pdo, $id, $komponen);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return ['ok' => false, 'message' => 'Gagal menyimpan barang.', 'id' => 0];
        }

        return ['ok' => true, 'message' => 'Data barang diperbarui.', 'id' => $id];
    }

    if (inventaris_barang_kode_dipakai($pdo, $kode)) {
        return ['ok' => false, 'message' => 'Kode barang sudah dipakai.', 'id' => 0];
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare('
            INSERT INTO inventaris_barang (
                kode, nama, nama_label, kategori, lokasi, merk, keterangan, jumlah, satuan, kondisi,
                status_kelengkapan, status_barang, catatan_kekurangan, penanggung_jawab, asal_barang, tanggal_cek, is_aktif,
                kode_lokasi, kode_kategori, nomor_urut, kode_induk
            ) VALUES (
                :kode, :nama, :nama_label, :kategori, :lokasi, :merk, :keterangan, :jumlah, :satuan, :kondisi,
                :status_kelengkapan, :status_barang, :catatan_kekurangan, :penanggung_jawab, :asal_barang, :tanggal_cek, :is_aktif,
                :kode_lokasi, :kode_kategori, :nomor_urut, :kode_induk
            )
        ')->execute($data + ['kode' => $kode]);
        $newId = (int) $pdo->lastInsertId();
        inventaris_barang_replace_komponen($pdo, $newId, $komponen);
        $pdo->commit();

        return ['ok' => true, 'message' => 'Barang disimpan dengan kode ' . $kode . '. Unduh stiker lalu tempelkan pada barang.', 'id' => $newId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $dup = str_contains(strtolower($e->getMessage()), 'duplicate');

        return ['ok' => false, 'message' => $dup ? 'Kode barang sudah dipakai.' : 'Gagal menyimpan barang.', 'id' => 0];
    }
}

function inventaris_barang_delete(PDO $pdo, int $id): bool
{
    if ($id <= 0) {
        return false;
    }
    ensure_inventaris_barang_tables($pdo);
    $st = $pdo->prepare('DELETE FROM inventaris_barang WHERE id = :id');
    $st->execute(['id' => $id]);

    return $st->rowCount() > 0;
}

/** @return array<string, mixed>|null */
function inventaris_barang_find(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    ensure_inventaris_barang_tables($pdo);
    $st = $pdo->prepare('SELECT * FROM inventaris_barang WHERE id = :id LIMIT 1');
    $st->execute(['id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

/** @return array<string, mixed>|null */
function inventaris_barang_find_by_kode(PDO $pdo, string $kode): ?array
{
    $kode = inventaris_barang_extract_kode($kode);
    if ($kode === '') {
        return null;
    }
    ensure_inventaris_barang_tables($pdo);
    $st = $pdo->prepare('SELECT * FROM inventaris_barang WHERE kode = :kode LIMIT 1');
    $st->execute(['kode' => $kode]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

/**
 * @param list<int> $ids
 * @return list<array<string, mixed>>
 */
function inventaris_barang_by_ids(PDO $pdo, array $ids): array
{
    $clean = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $clean[$id] = $id;
        }
    }
    $clean = array_values($clean);
    if ($clean === []) {
        return [];
    }
    ensure_inventaris_barang_tables($pdo);
    $holders = [];
    $params = [];
    foreach ($clean as $i => $id) {
        $key = 'id' . $i;
        $holders[] = ':' . $key;
        $params[$key] = $id;
    }
    $st = $pdo->prepare('SELECT * FROM inventaris_barang WHERE id IN (' . implode(',', $holders) . ') ORDER BY nama ASC, id ASC');
    $st->execute($params);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * @param array{q?:string,status?:string,status_pakai?:string,kondisi?:string,nonaktif?:string} $filter
 * @return list<array<string, mixed>>
 */
function inventaris_barang_list(PDO $pdo, array $filter = []): array
{
    ensure_inventaris_barang_tables($pdo);
    $where = ['1=1'];
    $params = [];
    $q = trim((string) ($filter['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(b.nama LIKE :q1 OR b.kode LIKE :q2 OR b.lokasi LIKE :q3 OR b.merk LIKE :q4 OR b.asal_barang LIKE :q5 OR b.kode_induk LIKE :q6)';
        $like = '%' . $q . '%';
        $params['q1'] = $like;
        $params['q2'] = $like;
        $params['q3'] = $like;
        $params['q4'] = $like;
        $params['q5'] = $like;
        $params['q6'] = $like;
    }
    $status = trim((string) ($filter['status'] ?? ''));
    if (in_array($status, inventaris_barang_status_options(), true)) {
        $where[] = 'b.status_kelengkapan = :status';
        $params['status'] = $status;
    }
    $kondisi = trim((string) ($filter['kondisi'] ?? ''));
    if (in_array($kondisi, inventaris_barang_kondisi_options(), true)) {
        $where[] = 'b.kondisi = :kondisi';
        $params['kondisi'] = $kondisi;
    }
    $statusPakai = trim((string) ($filter['status_pakai'] ?? ''));
    if (in_array($statusPakai, inventaris_barang_status_pakai_options(), true)) {
        $where[] = 'b.status_barang = :status_pakai';
        $params['status_pakai'] = $statusPakai;
    }
    if ((string) ($filter['nonaktif'] ?? '') !== '1') {
        $where[] = 'b.is_aktif = 1';
    }
    $st = $pdo->prepare('
        SELECT b.*,
            COALESCE(k.total_komponen, 0) AS komponen_total,
            COALESCE(k.lengkap_komponen, 0) AS komponen_lengkap
        FROM inventaris_barang b
        LEFT JOIN (
            SELECT barang_id,
                COUNT(*) AS total_komponen,
                SUM(CASE WHEN status = \'Lengkap\' THEN 1 ELSE 0 END) AS lengkap_komponen
            FROM inventaris_barang_komponen
            GROUP BY barang_id
        ) k ON k.barang_id = b.id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY b.nama ASC, b.id DESC
    ');
    $st->execute($params);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/** @return array{aktif:int,lengkap:int,kurang:int} */
function inventaris_barang_ringkas(PDO $pdo): array
{
    ensure_inventaris_barang_tables($pdo);
    $row = $pdo->query("
        SELECT
            SUM(CASE WHEN is_aktif = 1 THEN 1 ELSE 0 END) AS aktif,
            SUM(CASE WHEN is_aktif = 1 AND status_kelengkapan = 'Lengkap' THEN 1 ELSE 0 END) AS lengkap,
            SUM(CASE WHEN is_aktif = 1 AND status_kelengkapan = 'Tidak lengkap' THEN 1 ELSE 0 END) AS kurang
        FROM inventaris_barang
    ")->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'aktif' => (int) ($row['aktif'] ?? 0),
        'lengkap' => (int) ($row['lengkap'] ?? 0),
        'kurang' => (int) ($row['kurang'] ?? 0),
    ];
}

/**
 * @param array<string, mixed> $post
 * @return array{ok:bool,message:string}
 */
function inventaris_barang_catat_cek(PDO $pdo, int $barangId, array $post, int $userId, string $namaPetugas): array
{
    ensure_inventaris_barang_tables($pdo);
    $barang = inventaris_barang_find($pdo, $barangId);
    if ($barang === null) {
        return ['ok' => false, 'message' => 'Barang tidak ditemukan.'];
    }
    $status = inventaris_barang_pick((string) ($post['status_kelengkapan'] ?? ''), inventaris_barang_status_options(), '');
    if ($status === '') {
        return ['ok' => false, 'message' => 'Status kelengkapan wajib dipilih.'];
    }
    $kondisi = (string) ($barang['kondisi'] ?? 'Baik');
    $namaPetugas = inventaris_barang_clip($namaPetugas, 120);
    $hari = date('Y-m-d');

    $pdo->beginTransaction();
    try {
        $pdo->prepare('
            INSERT INTO inventaris_barang_cek (barang_id, kondisi, status_kelengkapan, catatan, komponen_json, user_id, nama_petugas)
            VALUES (:barang_id, :kondisi, :status_kelengkapan, NULL, NULL, :user_id, :nama_petugas)
        ')->execute([
            'barang_id' => $barangId,
            'kondisi' => $kondisi,
            'status_kelengkapan' => $status,
            'user_id' => $userId > 0 ? $userId : null,
            'nama_petugas' => $namaPetugas !== '' ? $namaPetugas : null,
        ]);
        $pdo->prepare('
            UPDATE inventaris_barang
            SET status_kelengkapan = :status_kelengkapan, tanggal_cek = :tanggal_cek
            WHERE id = :id
        ')->execute([
            'status_kelengkapan' => $status,
            'tanggal_cek' => $hari,
            'id' => $barangId,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return ['ok' => false, 'message' => 'Gagal menyimpan hasil pengecekan.'];
    }

    return ['ok' => true, 'message' => 'Hasil pengecekan tercatat.'];
}

/** @return list<array<string, mixed>> */
function inventaris_barang_riwayat(PDO $pdo, int $barangId, int $limit = 20): array
{
    if ($barangId <= 0) {
        return [];
    }
    ensure_inventaris_barang_tables($pdo);
    $limit = max(1, min(50, $limit));
    $st = $pdo->prepare('
        SELECT id, kondisi, status_kelengkapan, catatan, komponen_json, nama_petugas, created_at
        FROM inventaris_barang_cek
        WHERE barang_id = :id
        ORDER BY id DESC
        LIMIT ' . $limit . '
    ');
    $st->execute(['id' => $barangId]);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function inventaris_barang_boleh_mengelola(): bool
{
    if (!function_exists('is_logged_in') || !is_logged_in()) {
        return false;
    }
    if (function_exists('is_super_admin') && is_super_admin()) {
        return true;
    }

    return function_exists('user_can_access_permission_key')
        && user_can_access_permission_key('inventaris_barang');
}

function inventaris_barang_badge_status(string $status): string
{
    return $status === 'Lengkap' ? 'text-bg-success' : 'text-bg-warning';
}

function inventaris_barang_badge_status_pakai(string $status): string
{
    return match ($status) {
        'Tersedia' => 'text-bg-success',
        'Dipakai' => 'text-bg-primary',
        'Sedang diperbaiki', 'Menunggu suku cadang' => 'text-bg-warning',
        'Dipinjam' => 'text-bg-info',
        default => 'text-bg-secondary',
    };
}

function inventaris_barang_badge_kondisi(string $kondisi): string
{
    return match ($kondisi) {
        'Baik' => 'text-bg-success',
        'Rusak ringan' => 'text-bg-warning',
        'Rusak berat' => 'text-bg-danger',
        'Hilang' => 'text-bg-dark',
        default => 'text-bg-secondary',
    };
}

/** @return list<string> */
function inventaris_barang_import_kolom(): array
{
    return [
        'kode_lokasi', 'kode_kategori', 'nomor_urut', 'kode_induk', 'nama', 'nama_label',
        'lokasi', 'merk', 'asal_barang', 'penanggung_jawab', 'jumlah', 'satuan',
        'status_barang', 'kondisi', 'kelengkapan', 'tanggal_cek', 'catatan_kekurangan',
        'keterangan', 'aktif', 'komponen',
    ];
}

/** @return list<list<string>> */
function inventaris_barang_import_template_baris(): array
{
    return [
        inventaris_barang_import_kolom(),
        [
            'LAB', 'PC', '', '', 'Komputer laboratorium', 'PC Lab',
            'Ruang 1', 'Dell', 'pembelian', '', '1', 'unit',
            'Tersedia', 'Baik', 'Lengkap', '2026-11-28', '', 'Contoh impor', '1',
            'CPU|Lengkap; RAM|Lengkap',
        ],
    ];
}

function inventaris_barang_cocokkan_opsi(string $value, array $options, string $fallback): string
{
    $value = trim($value);
    if ($value === '') {
        return $fallback;
    }
    foreach ($options as $opt) {
        if (strcasecmp($value, (string) $opt) === 0) {
            return (string) $opt;
        }
    }

    return $fallback;
}

function inventaris_barang_angka_impor(string $raw): string
{
    $raw = trim($raw);
    if (preg_match('/^(\d+)\.0+$/', $raw, $cocok)) {
        return $cocok[1];
    }

    return $raw;
}

function inventaris_barang_aktif_impor(string $raw): int
{
    $nilai = strtolower(trim($raw));
    if (in_array($nilai, ['0', 'tidak', 'nonaktif', 'non-aktif', 'non aktif', 'false', 'no'], true)) {
        return 0;
    }

    return 1;
}

/**
 * @return array{ok:bool,tanggal:string}
 */
function inventaris_barang_tanggal_impor(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return ['ok' => true, 'tanggal' => ''];
    }
    if (preg_match('/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/', $raw, $m)) {
        $tahun = (int) $m[1];
        $bulan = (int) $m[2];
        $hari = (int) $m[3];
        if (checkdate($bulan, $hari, $tahun)) {
            return ['ok' => true, 'tanggal' => sprintf('%04d-%02d-%02d', $tahun, $bulan, $hari)];
        }

        return ['ok' => false, 'tanggal' => ''];
    }
    if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $raw, $m)) {
        $hari = (int) $m[1];
        $bulan = (int) $m[2];
        $tahun = (int) $m[3];
        if (checkdate($bulan, $hari, $tahun)) {
            return ['ok' => true, 'tanggal' => sprintf('%04d-%02d-%02d', $tahun, $bulan, $hari)];
        }

        return ['ok' => false, 'tanggal' => ''];
    }
    if (preg_match('/^\d+(\.\d+)?$/', $raw)) {
        $serial = (int) floor((float) $raw);
        if ($serial >= 20000 && $serial <= 80000) {
            $basis = new DateTimeImmutable('1899-12-30');
            $tanggal = $basis->modify('+' . $serial . ' days');

            return ['ok' => true, 'tanggal' => $tanggal->format('Y-m-d')];
        }
    }

    return ['ok' => false, 'tanggal' => ''];
}

/**
 * @return list<array{nama:string,status:string,catatan:?string}>|null
 */
function inventaris_barang_komponen_dari_teks(string $teks): ?array
{
    $out = [];
    foreach (preg_split('/\s*;\s*/', $teks) ?: [] as $bagian) {
        $bagian = trim((string) $bagian);
        if ($bagian === '') {
            continue;
        }
        $pecah = array_map(static fn(string $bagianPecah): string => trim($bagianPecah), explode('|', $bagian));
        $nama = inventaris_barang_clip($pecah[0] ?? '', 160);
        if ($nama === '') {
            continue;
        }
        $catatan = inventaris_barang_clip(implode('|', array_slice($pecah, 2)), 255);
        $out[] = [
            'nama' => $nama,
            'status' => inventaris_barang_cocokkan_opsi($pecah[1] ?? '', inventaris_barang_status_options(), 'Lengkap'),
            'catatan' => inventaris_barang_nullable($catatan),
        ];
    }

    return $out === [] ? null : $out;
}

function inventaris_barang_import_sel(array $row, string $kunci, string $bawaan = ''): string
{
    if (!array_key_exists($kunci, $row)) {
        return $bawaan;
    }

    return trim((string) $row[$kunci]);
}

function inventaris_barang_import_ada_kolom(array $row, string ...$kunci): bool
{
    foreach ($kunci as $nama) {
        if (array_key_exists($nama, $row)) {
            return true;
        }
    }

    return false;
}

/**
 * @param list<array<string, mixed>> $rows
 * @return list<array<string, string>>
 */
function inventaris_barang_import_siapkan(array $rows): array
{
    if (!function_exists('normalize_import_rows')) {
        require_once __DIR__ . '/excel.php';
    }
    $siap = normalize_import_rows($rows);
    $bernomor = [];
    foreach ($siap as $i => $row) {
        if (!is_array($row)) {
            continue;
        }
        $bersih = [];
        foreach ($row as $kunci => $nilai) {
            $bersih[(string) $kunci] = trim((string) $nilai);
        }
        $bersih['_baris'] = (string) ($i + 2);
        $bernomor[] = $bersih;
    }

    return $bernomor;
}

/**
 * @return array{tambah:int,perbarui:int,lewati:int,alasan:list<string>}
 */
function inventaris_barang_import_file(PDO $pdo, string $namaFile, string $tmp): array
{
    if (!function_exists('parse_xlsx_rows')) {
        require_once __DIR__ . '/excel.php';
    }
    $namaFile = strtolower($namaFile);
    if (import_upload_is_xlsx($namaFile, $tmp)) {
        $mentah = parse_xlsx_rows($tmp);
    } elseif (str_ends_with($namaFile, '.csv')) {
        $mentah = inventaris_barang_import_baca_csv($tmp);
    } else {
        throw new RuntimeException('Format harus .xlsx atau .csv.');
    }

    return inventaris_barang_import_baris($pdo, inventaris_barang_import_siapkan($mentah));
}

/**
 * @return list<array<string, string>>
 */
function inventaris_barang_import_baca_csv(string $tmp): array
{
    $handle = fopen($tmp, 'r');
    if ($handle === false) {
        throw new RuntimeException('File CSV tidak bisa dibaca.');
    }
    $header = fgetcsv($handle);
    if (!is_array($header)) {
        fclose($handle);

        return [];
    }
    if (isset($header[0])) {
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]) ?? (string) $header[0];
    }
    $rows = [];
    while (($data = fgetcsv($handle)) !== false) {
        if ($data === [null] || (count($data) === 1 && trim((string) ($data[0] ?? '')) === '')) {
            continue;
        }
        $item = [];
        foreach ($header as $i => $kunci) {
            $item[(string) $kunci] = (string) ($data[$i] ?? '');
        }
        $rows[] = $item;
    }
    fclose($handle);

    return $rows;
}

/**
 * @param list<array<string, string>> $rows
 * @return array{tambah:int,perbarui:int,lewati:int,alasan:list<string>}
 */
function inventaris_barang_import_baris(PDO $pdo, array $rows): array
{
    ensure_inventaris_barang_tables($pdo);
    $tambah = 0;
    $perbarui = 0;
    $lewati = 0;
    $alasan = [];
    $catat = static function (string $pesan) use (&$lewati, &$alasan): void {
        $lewati++;
        if (count($alasan) < 8) {
            $alasan[] = $pesan;
        }
    };

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $nomor = (string) ($row['_baris'] ?? '?');
        $label = 'Baris ' . $nomor;
        $nama = inventaris_barang_import_sel($row, 'nama');
        $kodeLokasi = strtoupper(inventaris_barang_import_sel($row, 'kode_lokasi'));
        $kodeKategori = strtoupper(inventaris_barang_import_sel($row, 'kode_kategori'));
        if ($nama === '') {
            $catat($label . ': nama barang kosong.');
            continue;
        }
        if (!isset(inventaris_barang_lokasi_sheet($pdo)[$kodeLokasi])) {
            $catat($label . ': kode lokasi ' . ($kodeLokasi !== '' ? $kodeLokasi : '(kosong)') . ' tidak dikenal.');
            continue;
        }
        if (!isset(inventaris_barang_kategori_sheet($pdo)[$kodeKategori])) {
            $catat($label . ': kode kategori ' . ($kodeKategori !== '' ? $kodeKategori : '(kosong)') . ' tidak dikenal.');
            continue;
        }

        $urutIsi = inventaris_barang_angka_impor(inventaris_barang_import_sel($row, 'nomor_urut'));
        $urut = $urutIsi === '' ? inventaris_barang_nomor_urut_berikutnya($pdo, $kodeLokasi, $kodeKategori) : inventaris_barang_pad_urut($urutIsi);
        $kode = inventaris_barang_susun_kode($kodeLokasi, $kodeKategori, $urut);
        $ada = inventaris_barang_find_by_kode($pdo, $kode);
        $memperbarui = is_array($ada);

        $jumlahRaw = inventaris_barang_import_ada_kolom($row, 'jumlah')
            ? inventaris_barang_angka_impor(inventaris_barang_import_sel($row, 'jumlah'))
            : ($memperbarui ? (string) ($ada['jumlah'] ?? '1') : '1');
        if ($jumlahRaw === '') {
            $jumlahRaw = '1';
        }
        if (!preg_match('/^\d+(\.0+)?$/', $jumlahRaw)) {
            $catat($label . ': jumlah harus angka.');
            continue;
        }

        $tanggalAda = '';
        if ($memperbarui && preg_match('/^(\d{4}-\d{2}-\d{2})/', (string) ($ada['tanggal_cek'] ?? ''), $cocokTgl)) {
            $tanggalAda = $cocokTgl[1];
        }
        if (inventaris_barang_import_ada_kolom($row, 'tanggal_cek')) {
            $tanggal = inventaris_barang_tanggal_impor(inventaris_barang_import_sel($row, 'tanggal_cek'));
            if (!$tanggal['ok']) {
                $catat($label . ': tanggal cek tidak dikenali.');
                continue;
            }
            $tanggalCek = $tanggal['tanggal'];
        } else {
            $tanggalCek = $tanggalAda;
        }

        $kelengkapanAda = $memperbarui ? (string) ($ada['status_kelengkapan'] ?? 'Lengkap') : '';
        if (array_key_exists('kelengkapan', $row)) {
            $kelengkapan = (string) $row['kelengkapan'];
        } elseif (array_key_exists('status_kelengkapan', $row)) {
            $kelengkapan = (string) $row['status_kelengkapan'];
        } else {
            $kelengkapan = $kelengkapanAda;
        }

        $aktifAda = $memperbarui ? ((int) ($ada['is_aktif'] ?? 1) === 1 ? '1' : '0') : '1';
        if (array_key_exists('aktif', $row)) {
            $aktif = (string) $row['aktif'];
        } elseif (array_key_exists('is_aktif', $row)) {
            $aktif = (string) $row['is_aktif'];
        } else {
            $aktif = $aktifAda;
        }

        $detailLokasi = $memperbarui ? inventaris_barang_lokasi_detail($ada) : '';
        $post = [
            'kode_lokasi' => $kodeLokasi,
            'kode_kategori' => $kodeKategori,
            'nomor_urut' => $urut,
            'kode_induk' => inventaris_barang_import_sel($row, 'kode_induk', $memperbarui ? (string) ($ada['kode_induk'] ?? '') : ''),
            'nama' => $nama,
            'nama_label' => inventaris_barang_import_sel($row, 'nama_label', $memperbarui ? (string) ($ada['nama_label'] ?? '') : ''),
            'lokasi' => inventaris_barang_import_sel($row, 'lokasi', $detailLokasi),
            'merk' => inventaris_barang_import_sel($row, 'merk', $memperbarui ? (string) ($ada['merk'] ?? '') : ''),
            'asal_barang' => inventaris_barang_import_sel($row, 'asal_barang', $memperbarui ? (string) ($ada['asal_barang'] ?? '') : ''),
            'penanggung_jawab' => inventaris_barang_import_sel($row, 'penanggung_jawab', $memperbarui ? (string) ($ada['penanggung_jawab'] ?? '') : ''),
            'jumlah' => (string) (int) $jumlahRaw,
            'satuan' => inventaris_barang_import_sel($row, 'satuan', $memperbarui ? (string) ($ada['satuan'] ?? 'unit') : 'unit'),
            'status_barang' => inventaris_barang_cocokkan_opsi(
                inventaris_barang_import_sel($row, 'status_barang', $memperbarui ? (string) ($ada['status_barang'] ?? '') : ''),
                inventaris_barang_status_pakai_options(),
                'Tersedia'
            ),
            'kondisi' => inventaris_barang_cocokkan_opsi(
                inventaris_barang_import_sel($row, 'kondisi', $memperbarui ? (string) ($ada['kondisi'] ?? '') : ''),
                inventaris_barang_kondisi_options(),
                'Baik'
            ),
            'status_kelengkapan' => inventaris_barang_cocokkan_opsi($kelengkapan, inventaris_barang_status_options(), 'Lengkap'),
            'tanggal_cek' => $tanggalCek,
            'catatan_kekurangan' => inventaris_barang_import_sel($row, 'catatan_kekurangan', $memperbarui ? (string) ($ada['catatan_kekurangan'] ?? '') : ''),
            'keterangan' => inventaris_barang_import_sel($row, 'keterangan', $memperbarui ? (string) ($ada['keterangan'] ?? '') : ''),
            'is_aktif' => (string) inventaris_barang_aktif_impor($aktif),
        ];

        $komponenTeks = inventaris_barang_import_sel($row, 'komponen');
        if ($komponenTeks !== '') {
            $komponen = inventaris_barang_komponen_dari_teks($komponenTeks);
            if ($komponen === null) {
                $catat($label . ': format komponen tidak dikenali.');
                continue;
            }
            foreach ($komponen as $bagian) {
                $post['komponen_nama'][] = $bagian['nama'];
                $post['komponen_status'][] = $bagian['status'];
                $post['komponen_catatan'][] = (string) ($bagian['catatan'] ?? '');
            }
        } elseif ($memperbarui) {
            foreach (inventaris_barang_komponen_list($pdo, (int) $ada['id']) as $bagian) {
                $post['komponen_nama'][] = (string) $bagian['nama'];
                $post['komponen_status'][] = (string) $bagian['status'];
                $post['komponen_catatan'][] = (string) ($bagian['catatan'] ?? '');
            }
        }

        $hasil = inventaris_barang_save($pdo, $post, $memperbarui ? (int) $ada['id'] : 0);
        if (!$hasil['ok']) {
            $catat($label . ': ' . $hasil['message']);
            continue;
        }
        if ($memperbarui) {
            $perbarui++;
        } else {
            $tambah++;
        }
    }

    return [
        'tambah' => $tambah,
        'perbarui' => $perbarui,
        'lewati' => $lewati,
        'alasan' => $alasan,
    ];
}

/**
 * @param array{tambah:int,perbarui:int,lewati:int,alasan:list<string>} $hasil
 * @return array{jenis:string,pesan:string}
 */
function inventaris_barang_import_pesan(array $hasil): array
{
    $tambah = (int) ($hasil['tambah'] ?? 0);
    $perbarui = (int) ($hasil['perbarui'] ?? 0);
    $lewati = (int) ($hasil['lewati'] ?? 0);
    $alasan = is_array($hasil['alasan'] ?? null) ? $hasil['alasan'] : [];
    $rinci = $alasan === [] ? '' : ' ' . implode(' ', $alasan);
    if ($lewati > count($alasan)) {
        $rinci .= ' Dan ' . ($lewati - count($alasan)) . ' baris lain.';
    }
    if ($tambah + $perbarui === 0) {
        $pesan = $lewati === 0
            ? 'Tidak ada baris data. Pastikan file berisi header dan minimal satu barang.'
            : 'Tidak ada barang yang tersimpan.' . $rinci;

        return ['jenis' => 'error', 'pesan' => $pesan];
    }

    $pesan = 'Impor selesai. Ditambah: ' . $tambah . '. Diperbarui: ' . $perbarui . '.';
    if ($lewati > 0) {
        $pesan .= ' Dilewati: ' . $lewati . '.' . $rinci;
    }

    return ['jenis' => 'success', 'pesan' => $pesan];
}

/** @return array{layout:string,orient:string,width:int,height:int,theme:string,boxColor:string,lineColor:string,font:string,orgName:string,orgAddress:string,badgeText:string,logo:string} */
function inventaris_barang_stiker_desain_bawaan(): array
{
    return [
        'layout' => 'classic',
        'orient' => 'landscape',
        'width' => 1200,
        'height' => 480,
        'theme' => 'emerald',
        'boxColor' => '#9cd660',
        'lineColor' => '#9cd660',
        'font' => "'Inter', sans-serif",
        'orgName' => '',
        'orgAddress' => '',
        'badgeText' => 'JANGAN DILEPAS',
        'logo' => '',
    ];
}

/** @return array<string, array{box:string,line:string}> */
function inventaris_barang_stiker_tema(): array
{
    return [
        'emerald' => ['box' => '#9cd660', 'line' => '#9cd660'],
        'teal' => ['box' => '#6ee2eb', 'line' => '#4fd1df'],
        'navy' => ['box' => '#93c5fd', 'line' => '#60a5fa'],
        'maroon' => ['box' => '#fecdd3', 'line' => '#fda4af'],
    ];
}

/** @return list<string> */
function inventaris_barang_stiker_font(): array
{
    return [
        "'Inter', sans-serif",
        "'Montserrat', sans-serif",
        "'Poppins', sans-serif",
        "'Oswald', sans-serif",
        "'Bebas Neue', sans-serif",
        "'Roboto Mono', monospace",
        "'Arial Black', Impact, sans-serif",
    ];
}

function inventaris_barang_stiker_warna(string $raw, string $fallback): string
{
    $raw = strtolower(trim($raw));

    return preg_match('/^#[0-9a-f]{6}$/', $raw) ? $raw : $fallback;
}

/**
 * @param array<string, mixed> $raw
 * @return array{layout:string,orient:string,width:int,height:int,theme:string,boxColor:string,lineColor:string,font:string,orgName:string,orgAddress:string,badgeText:string,logo:string}
 */
function inventaris_barang_stiker_desain_normal(array $raw, string $logo = ''): array
{
    $dasar = inventaris_barang_stiker_desain_bawaan();
    $tema = inventaris_barang_stiker_tema();
    $layout = (string) ($raw['layout'] ?? '');
    if (!in_array($layout, ['classic', 'modern-header', 'clean-light', 'editorial'], true)) {
        $layout = $dasar['layout'];
    }
    $orient = (string) ($raw['orient'] ?? '');
    if (!in_array($orient, ['landscape', 'square', 'portrait'], true)) {
        $orient = $dasar['orient'];
    }
    $theme = (string) ($raw['theme'] ?? '');
    if (!isset($tema[$theme])) {
        $theme = $dasar['theme'];
    }
    $font = (string) ($raw['font'] ?? '');
    if (!in_array($font, inventaris_barang_stiker_font(), true)) {
        $font = $dasar['font'];
    }
    $lebar = (int) ($raw['width'] ?? $dasar['width']);
    $tinggi = (int) ($raw['height'] ?? $dasar['height']);
    $logo = str_replace('\\', '/', trim($logo !== '' ? $logo : (string) ($raw['logo'] ?? '')));
    if ($logo !== '' && !preg_match('#^uploads/inventaris/stiker-logo-[a-z0-9._-]+$#i', $logo)) {
        $logo = '';
    }

    return [
        'layout' => $layout,
        'orient' => $orient,
        'width' => max(300, min(3000, $lebar)),
        'height' => max(300, min(3000, $tinggi)),
        'theme' => $theme,
        'boxColor' => inventaris_barang_stiker_warna((string) ($raw['boxColor'] ?? ''), $tema[$theme]['box']),
        'lineColor' => inventaris_barang_stiker_warna((string) ($raw['lineColor'] ?? ''), $tema[$theme]['line']),
        'font' => $font,
        'orgName' => inventaris_barang_clip((string) ($raw['orgName'] ?? ''), 120),
        'orgAddress' => inventaris_barang_clip((string) ($raw['orgAddress'] ?? ''), 160),
        'badgeText' => inventaris_barang_clip((string) ($raw['badgeText'] ?? $dasar['badgeText']), 40),
        'logo' => $logo,
    ];
}

function inventaris_barang_stiker_desain_kunci(): string
{
    return 'inventaris_stiker_desain';
}

/** @return array{layout:string,orient:string,width:int,height:int,theme:string,boxColor:string,lineColor:string,font:string,orgName:string,orgAddress:string,badgeText:string,logo:string}|null */
function inventaris_barang_stiker_desain_tersimpan(PDO $pdo): ?array
{
    if (!function_exists('app_setting')) {
        require_once __DIR__ . '/app.php';
    }
    $raw = trim((string) app_setting($pdo, inventaris_barang_stiker_desain_kunci(), ''));
    if ($raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }
    $desain = inventaris_barang_stiker_desain_normal($decoded);
    if ($desain['logo'] !== '') {
        $penuh = dirname(__DIR__) . '/' . $desain['logo'];
        if (!is_file($penuh)) {
            $desain['logo'] = '';
        }
    }

    return $desain;
}

/**
 * @param array{layout:string,orient:string,width:int,height:int,theme:string,boxColor:string,lineColor:string,font:string,orgName:string,orgAddress:string,badgeText:string,logo:string} $desain
 * @return array{layout:string,orient:string,width:int,height:int,theme:string,boxColor:string,lineColor:string,font:string,orgName:string,orgAddress:string,badgeText:string,logoUrl:string}
 */
function inventaris_barang_stiker_desain_editor(array $desain): array
{
    if (!function_exists('app_href')) {
        require_once __DIR__ . '/app_path.php';
    }
    $logoUrl = '';
    if ($desain['logo'] !== '' && is_file(dirname(__DIR__) . '/' . $desain['logo'])) {
        $logoUrl = app_href('/' . $desain['logo']);
    }

    return [
        'layout' => $desain['layout'],
        'orient' => $desain['orient'],
        'width' => $desain['width'],
        'height' => $desain['height'],
        'theme' => $desain['theme'],
        'boxColor' => $desain['boxColor'],
        'lineColor' => $desain['lineColor'],
        'font' => $desain['font'],
        'orgName' => $desain['orgName'],
        'orgAddress' => $desain['orgAddress'],
        'badgeText' => $desain['badgeText'],
        'logoUrl' => $logoUrl,
    ];
}

function inventaris_barang_stiker_desain_muat(PDO $pdo): ?array
{
    $desain = inventaris_barang_stiker_desain_tersimpan($pdo);

    return $desain === null ? null : inventaris_barang_stiker_desain_editor($desain);
}

function inventaris_barang_stiker_logo_hapus(string $relativePath): void
{
    $rel = str_replace('\\', '/', trim($relativePath));
    if ($rel === '' || !preg_match('#^uploads/inventaris/stiker-logo-[a-z0-9._-]+$#i', $rel)) {
        return;
    }
    $penuh = dirname(__DIR__) . '/' . $rel;
    if (is_file($penuh)) {
        @unlink($penuh);
    }
}

/**
 * @return array{ok:bool,path:string,message:string}
 */
function inventaris_barang_stiker_logo_dari_data(string $dataUrl): array
{
    $gagal = ['ok' => false, 'path' => '', 'message' => 'Logo tidak dikenali. Gunakan PNG, JPG, atau WEBP.'];
    if (!preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,([A-Za-z0-9+/=\s]+)$#i', trim($dataUrl), $cocok)) {
        return $gagal;
    }
    $b64 = preg_replace('/\s+/', '', $cocok[2]) ?? '';
    $bin = base64_decode($b64, true);
    if ($bin === false || $bin === '') {
        return $gagal;
    }
    if (strlen($bin) > 1572864) {
        return ['ok' => false, 'path' => '', 'message' => 'Logo terlalu besar. Maksimum 1,5 MB.'];
    }
    $info = @getimagesizefromstring($bin);
    if ($info === false) {
        return $gagal;
    }
    $ext = match (strtolower($cocok[1])) {
        'jpeg', 'jpg' => 'jpg',
        'webp' => 'webp',
        'gif' => 'gif',
        default => 'png',
    };
    $dir = dirname(__DIR__) . '/uploads/inventaris';
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        return ['ok' => false, 'path' => '', 'message' => 'Folder logo stiker tidak bisa dibuat.'];
    }
    $nama = 'stiker-logo-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $penuh = $dir . '/' . $nama;
    if (file_put_contents($penuh, $bin) === false) {
        return ['ok' => false, 'path' => '', 'message' => 'Logo stiker gagal disimpan.'];
    }

    return ['ok' => true, 'path' => 'uploads/inventaris/' . $nama, 'message' => ''];
}

/**
 * @param array<string, mixed> $input
 * @return array{ok:bool,message:string,desain:?array}
 */
function inventaris_barang_stiker_desain_simpan(PDO $pdo, array $input): array
{
    if (!function_exists('save_setting')) {
        require_once __DIR__ . '/app.php';
    }
    $lama = inventaris_barang_stiker_desain_tersimpan($pdo);
    $logoLama = is_array($lama) ? $lama['logo'] : '';
    $hapus = (int) ($input['logoHapus'] ?? 0) === 1 || ($input['logoHapus'] ?? false) === true;
    $data = trim((string) ($input['logoData'] ?? ''));
    $logo = $logoLama;
    if ($data !== '') {
        $unggah = inventaris_barang_stiker_logo_dari_data($data);
        if (!$unggah['ok']) {
            return ['ok' => false, 'message' => $unggah['message'], 'desain' => null];
        }
        $logo = $unggah['path'];
        if ($logoLama !== '' && $logoLama !== $logo) {
            inventaris_barang_stiker_logo_hapus($logoLama);
        }
    } elseif ($hapus) {
        inventaris_barang_stiker_logo_hapus($logoLama);
        $logo = '';
    }
    $desain = inventaris_barang_stiker_desain_normal($input, $logo);
    save_setting($pdo, inventaris_barang_stiker_desain_kunci(), (string) json_encode($desain, JSON_UNESCAPED_UNICODE));

    return ['ok' => true, 'message' => 'Desain stiker disimpan.', 'desain' => inventaris_barang_stiker_desain_editor($desain)];
}
