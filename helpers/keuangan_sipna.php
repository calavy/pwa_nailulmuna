<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/keuangan_tanggal_validasi.php';

/** @return list<array{kode:string,nama:string,urutan:int,alias_lama:string}> */
function keuangan_sipna_pos_seed(): array
{
    return [
        ['kode' => 'sipna_saku', 'nama' => 'Titipan cashless/saku', 'urutan' => 1, 'alias_lama' => 'saku'],
        ['kode' => 'sipna_makan', 'nama' => 'Titipan masak/makan', 'urutan' => 2, 'alias_lama' => 'makan'],
        ['kode' => 'sipna_lks', 'nama' => 'LKS', 'urutan' => 3, 'alias_lama' => 'lks'],
        ['kode' => 'sipna_operasional', 'nama' => 'Kas Operasional', 'urutan' => 4, 'alias_lama' => ''],
        ['kode' => 'sipna_pembangunan', 'nama' => 'Pembangunan', 'urutan' => 5, 'alias_lama' => 'bangunan'],
        ['kode' => 'sipna_seragam', 'nama' => 'Seragam', 'urutan' => 6, 'alias_lama' => 'seragam'],
        ['kode' => 'sipna_almari', 'nama' => 'Almari/Dipan', 'urutan' => 7, 'alias_lama' => 'rak_lemari'],
        ['kode' => 'sipna_his', 'nama' => 'HIS', 'urutan' => 8, 'alias_lama' => 'his'],
        ['kode' => 'sipna_syirkah', 'nama' => 'Cicilan Syirkah', 'urutan' => 9, 'alias_lama' => ''],
    ];
}

/** @return list<string> */
function keuangan_sipna_buckets(): array
{
    return ['TUNAI', 'REKENING', 'DIPINJAMKAN'];
}

function keuangan_sipna_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (!function_exists('table_exists')) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS keuangan_sipna_pos (
            kode VARCHAR(40) NOT NULL,
            nama VARCHAR(120) NOT NULL,
            urutan SMALLINT NOT NULL DEFAULT 0,
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            alias_lama VARCHAR(80) NOT NULL DEFAULT '',
            PRIMARY KEY (kode),
            KEY idx_sipna_pos_aktif_urutan (aktif, urutan)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS keuangan_pos_saldo (
            id INT NOT NULL AUTO_INCREMENT,
            pos_kode VARCHAR(40) NOT NULL,
            bucket ENUM('TUNAI','REKENING','DIPINJAMKAN') NOT NULL,
            saldo DECIMAL(14,2) NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_pos_bucket (pos_kode, bucket),
            KEY idx_pos_saldo_pos (pos_kode)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS keuangan_mutasi (
            id INT NOT NULL AUTO_INCREMENT,
            tanggal DATE NOT NULL,
            no_bukti VARCHAR(80) NOT NULL,
            keterangan VARCHAR(255) NOT NULL DEFAULT '',
            jenis ENUM('PEMASUKAN','PENGELUARAN','PINJAMAN','PENGEMBALIAN','PINDAH_BUCKET') NOT NULL,
            tanggal_rencana_kembali DATE NULL DEFAULT NULL,
            created_by INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_mutasi_tanggal (tanggal),
            KEY idx_mutasi_jenis (jenis),
            KEY idx_mutasi_bukti (no_bukti)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    if (table_exists($pdo, 'keuangan_mutasi') && !column_exists($pdo, 'keuangan_mutasi', 'ref_mutasi_id')) {
        try {
            $pdo->exec('ALTER TABLE keuangan_mutasi ADD COLUMN ref_mutasi_id INT NULL DEFAULT NULL AFTER tanggal_rencana_kembali');
            $pdo->exec('ALTER TABLE keuangan_mutasi ADD KEY idx_mutasi_ref (ref_mutasi_id)');
        } catch (Throwable $e) {
            // Kolom mungkin sudah ada di race/skema lama.
        }
        if (function_exists('pondok_schema_columns_forget')) {
            pondok_schema_columns_forget($pdo, 'keuangan_mutasi');
        }
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS keuangan_mutasi_baris (
            id INT NOT NULL AUTO_INCREMENT,
            mutasi_id INT NOT NULL,
            pos_kode VARCHAR(40) NOT NULL,
            bucket ENUM('TUNAI','REKENING','DIPINJAMKAN') NOT NULL,
            arah ENUM('MASUK','KELUAR') NOT NULL,
            nominal DECIMAL(14,2) NOT NULL,
            PRIMARY KEY (id),
            KEY idx_mutasi_baris_mutasi (mutasi_id),
            KEY idx_mutasi_baris_pos (pos_kode, bucket)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $insPos = $pdo->prepare('
        INSERT INTO keuangan_sipna_pos (kode, nama, urutan, aktif, alias_lama)
        VALUES (:kode, :nama, :urutan, 1, :alias)
        ON DUPLICATE KEY UPDATE
            nama = VALUES(nama),
            urutan = VALUES(urutan),
            aktif = VALUES(aktif),
            alias_lama = VALUES(alias_lama)
    ');
    $insSaldo = $pdo->prepare('
        INSERT INTO keuangan_pos_saldo (pos_kode, bucket, saldo)
        VALUES (:pos, :bucket, 0)
        ON DUPLICATE KEY UPDATE pos_kode = pos_kode
    ');
    foreach (keuangan_sipna_pos_seed() as $row) {
        $insPos->execute([
            'kode' => $row['kode'],
            'nama' => $row['nama'],
            'urutan' => $row['urutan'],
            'alias' => $row['alias_lama'],
        ]);
        foreach (keuangan_sipna_buckets() as $bucket) {
            $insSaldo->execute(['pos' => $row['kode'], 'bucket' => $bucket]);
        }
    }

    if (trim((string) app_setting($pdo, 'keuangan_sipna_tahap1', '')) === '') {
        save_setting($pdo, 'keuangan_sipna_tahap1', '0');
    }
}

function keuangan_sipna_tahap1_hidup(PDO $pdo): bool
{
    keuangan_sipna_ensure_schema($pdo);

    return trim((string) app_setting($pdo, 'keuangan_sipna_tahap1', '0')) === '1';
}

function keuangan_sipna_set_tahap1(PDO $pdo, bool $hidup): void
{
    keuangan_sipna_ensure_schema($pdo);
    // Pengaman: saklar hanya boleh hidup di ruang latihan / DB pwa_latihan.
    if ($hidup) {
        $mode = function_exists('pondok_app_mode') ? pondok_app_mode() : '';
        $db = '';
        try {
            $db = strtolower((string) $pdo->query('SELECT DATABASE()')->fetchColumn());
        } catch (Throwable $e) {
            $db = '';
        }
        if ($mode !== 'latihan' && $db !== 'pwa_latihan') {
            save_setting($pdo, 'keuangan_sipna_tahap1', '0');
            if (function_exists('app_settings_cache_reset')) {
                app_settings_cache_reset($pdo);
            }

            return;
        }
    }
    save_setting($pdo, 'keuangan_sipna_tahap1', $hidup ? '1' : '0');
    if (function_exists('app_settings_cache_reset')) {
        app_settings_cache_reset($pdo);
    }
}

/**
 * @return list<array{kode:string,nama:string,urutan:int,alias_lama:string}>
 */
function keuangan_sipna_pos_aktif(PDO $pdo): array
{
    keuangan_sipna_ensure_schema($pdo);
    if (!table_exists($pdo, 'keuangan_sipna_pos')) {
        return keuangan_sipna_pos_seed();
    }
    $st = $pdo->query('
        SELECT kode, nama, urutan, alias_lama
        FROM keuangan_sipna_pos
        WHERE aktif = 1
        ORDER BY urutan ASC, nama ASC
    ');
    $rows = [];
    foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
        $rows[] = [
            'kode' => (string) ($r['kode'] ?? ''),
            'nama' => (string) ($r['nama'] ?? ''),
            'urutan' => (int) ($r['urutan'] ?? 0),
            'alias_lama' => (string) ($r['alias_lama'] ?? ''),
        ];
    }

    return $rows !== [] ? $rows : keuangan_sipna_pos_seed();
}

/** @return array<string, string> kode => nama */
function keuangan_sipna_pos_label_map(PDO $pdo): array
{
    $map = [];
    foreach (keuangan_sipna_pos_aktif($pdo) as $p) {
        $map[$p['kode']] = $p['nama'];
    }

    return $map;
}

function keuangan_sipna_pos_valid(PDO $pdo, string $kode): bool
{
    $kode = trim($kode);
    if ($kode === '') {
        return false;
    }
    foreach (keuangan_sipna_pos_aktif($pdo) as $p) {
        if ($p['kode'] === $kode) {
            return true;
        }
    }

    return false;
}

function keuangan_sipna_bucket_valid(string $bucket): bool
{
    return in_array(strtoupper(trim($bucket)), keuangan_sipna_buckets(), true);
}

/**
 * @return list<array{
 *   kode:string,nama:string,urutan:int,
 *   tunai:int,rekening:int,dipinjamkan:int,total:int
 * }>
 */
function keuangan_sipna_saldo_per_pos(PDO $pdo): array
{
    keuangan_sipna_ensure_schema($pdo);
    $byPos = [];
    if (table_exists($pdo, 'keuangan_pos_saldo')) {
        $st = $pdo->query('SELECT pos_kode, bucket, saldo FROM keuangan_pos_saldo');
        foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
            $kode = (string) ($r['pos_kode'] ?? '');
            $bucket = strtoupper((string) ($r['bucket'] ?? ''));
            if ($kode === '' || $bucket === '') {
                continue;
            }
            if (!isset($byPos[$kode])) {
                $byPos[$kode] = ['TUNAI' => 0, 'REKENING' => 0, 'DIPINJAMKAN' => 0];
            }
            $byPos[$kode][$bucket] = (int) round((float) ($r['saldo'] ?? 0));
        }
    }

    $out = [];
    foreach (keuangan_sipna_pos_aktif($pdo) as $p) {
        $kode = $p['kode'];
        $tunai = (int) ($byPos[$kode]['TUNAI'] ?? 0);
        $rek = (int) ($byPos[$kode]['REKENING'] ?? 0);
        $pinjam = (int) ($byPos[$kode]['DIPINJAMKAN'] ?? 0);
        $kasTersedia = $tunai + $rek;
        $out[] = [
            'kode' => $kode,
            'nama' => $p['nama'],
            'urutan' => $p['urutan'],
            'tunai' => $tunai,
            'rekening' => $rek,
            'dipinjamkan' => $pinjam,
            'kas_tersedia' => $kasTersedia,
            'total_hak' => $kasTersedia + $pinjam,
            'total' => $kasTersedia + $pinjam,
        ];
    }

    return $out;
}

function keuangan_sipna_saldo_bucket(PDO $pdo, string $posKode, string $bucket): int
{
    keuangan_sipna_ensure_schema($pdo);
    if (!table_exists($pdo, 'keuangan_pos_saldo')) {
        return 0;
    }
    $st = $pdo->prepare('
        SELECT saldo FROM keuangan_pos_saldo
        WHERE pos_kode = :pos AND bucket = :bucket
        LIMIT 1
    ');
    $st->execute(['pos' => $posKode, 'bucket' => strtoupper($bucket)]);
    $v = $st->fetchColumn();

    return $v === false ? 0 : (int) round((float) $v);
}

/**
 * Validasi field wajib SIPNa.
 *
 * @return array{ok:bool,message:string,ymd:?string,nominal:int,no_bukti:string,pos:string,bucket:string}
 */
function keuangan_sipna_validasi_wajib(PDO $pdo, array $input, bool $butuhPos = true, bool $butuhBucket = true): array
{
    $pos = trim((string) ($input['pos_kode'] ?? $input['pos'] ?? ''));
    $bucket = strtoupper(trim((string) ($input['bucket'] ?? 'TUNAI')));
    $tanggalRaw = trim((string) ($input['tanggal'] ?? ''));
    $noBukti = trim((string) ($input['no_bukti'] ?? ''));
    $nominalRaw = (string) ($input['nominal'] ?? '0');
    $nominal = (int) preg_replace('/[^\d]/', '', $nominalRaw);
    if ($nominal <= 0 && isset($input['nominal'])) {
        $nominal = (int) round((float) str_replace([',', ' '], ['.', ''], $nominalRaw));
    }

    if ($butuhPos && ($pos === '' || !keuangan_sipna_pos_valid($pdo, $pos))) {
        return ['ok' => false, 'message' => 'Pos wajib dipilih (9 pos SIPNa).', 'ymd' => null, 'nominal' => 0, 'no_bukti' => '', 'pos' => '', 'bucket' => ''];
    }
    if ($butuhBucket && !keuangan_sipna_bucket_valid($bucket)) {
        return ['ok' => false, 'message' => 'Bucket harus TUNAI, REKENING, atau DIPINJAMKAN.', 'ymd' => null, 'nominal' => 0, 'no_bukti' => '', 'pos' => $pos, 'bucket' => ''];
    }
    $tgl = keuangan_tanggal_validasi_input($pdo, $tanggalRaw);
    if (!$tgl['ok']) {
        return ['ok' => false, 'message' => $tgl['message'], 'ymd' => null, 'nominal' => 0, 'no_bukti' => '', 'pos' => $pos, 'bucket' => $bucket];
    }
    if ($nominal <= 0) {
        return ['ok' => false, 'message' => 'Nominal wajib lebih dari nol.', 'ymd' => $tgl['ymd'], 'nominal' => 0, 'no_bukti' => '', 'pos' => $pos, 'bucket' => $bucket];
    }
    if ($noBukti === '') {
        return ['ok' => false, 'message' => 'Nomor bukti wajib diisi.', 'ymd' => $tgl['ymd'], 'nominal' => $nominal, 'no_bukti' => '', 'pos' => $pos, 'bucket' => $bucket];
    }

    return [
        'ok' => true,
        'message' => '',
        'ymd' => $tgl['ymd'],
        'nominal' => $nominal,
        'no_bukti' => mb_substr($noBukti, 0, 80),
        'pos' => $pos,
        'bucket' => $bucket,
    ];
}

/**
 * @param list<array{pos_kode:string,bucket:string,arah:string,nominal:int}> $baris
 * @return array{ok:bool,message:string,mutasi_id:int}
 */
function keuangan_sipna_catat_mutasi(
    PDO $pdo,
    string $tanggal,
    string $noBukti,
    string $keterangan,
    string $jenis,
    array $baris,
    int $createdBy,
    ?string $tanggalRencanaKembali = null
): array {
    keuangan_sipna_ensure_schema($pdo);
    $jenis = strtoupper(trim($jenis));
    $allowed = ['PEMASUKAN', 'PENGELUARAN', 'PINJAMAN', 'PENGEMBALIAN', 'PINDAH_BUCKET'];
    if (!in_array($jenis, $allowed, true)) {
        return ['ok' => false, 'message' => 'Jenis mutasi tidak dikenali.', 'mutasi_id' => 0];
    }
    if (count($baris) < 1) {
        return ['ok' => false, 'message' => 'Baris mutasi kosong.', 'mutasi_id' => 0];
    }
    if (in_array($jenis, ['PINJAMAN', 'PENGEMBALIAN', 'PINDAH_BUCKET'], true) && count($baris) < 2) {
        return ['ok' => false, 'message' => 'Mutasi dual-entry membutuhkan dua sisi.', 'mutasi_id' => 0];
    }

    $sumMasuk = 0;
    $sumKeluar = 0;
    foreach ($baris as $b) {
        $pos = trim((string) ($b['pos_kode'] ?? ''));
        $bucket = strtoupper(trim((string) ($b['bucket'] ?? '')));
        $arah = strtoupper(trim((string) ($b['arah'] ?? '')));
        $nom = (int) ($b['nominal'] ?? 0);
        if (!keuangan_sipna_pos_valid($pdo, $pos) || !keuangan_sipna_bucket_valid($bucket)) {
            return ['ok' => false, 'message' => 'Pos/bucket baris tidak valid.', 'mutasi_id' => 0];
        }
        if (!in_array($arah, ['MASUK', 'KELUAR'], true) || $nom <= 0) {
            return ['ok' => false, 'message' => 'Arah/nominal baris tidak valid.', 'mutasi_id' => 0];
        }
        if ($arah === 'MASUK') {
            $sumMasuk += $nom;
        } else {
            $sumKeluar += $nom;
        }
    }
    if (in_array($jenis, ['PINJAMAN', 'PENGEMBALIAN', 'PINDAH_BUCKET'], true) && $sumMasuk !== $sumKeluar) {
        return ['ok' => false, 'message' => 'Dual-entry harus seimbang (masuk = keluar).', 'mutasi_id' => 0];
    }

    try {
        $pdo->beginTransaction();

        foreach ($baris as $b) {
            if (strtoupper((string) $b['arah']) !== 'KELUAR') {
                continue;
            }
            $saldo = keuangan_sipna_saldo_bucket($pdo, (string) $b['pos_kode'], (string) $b['bucket']);
            if ($saldo < (int) $b['nominal']) {
                $pdo->rollBack();

                return [
                    'ok' => false,
                    'message' => 'Saldo ' . $b['pos_kode'] . '/' . $b['bucket'] . ' tidak cukup.',
                    'mutasi_id' => 0,
                ];
            }
        }

        $ins = $pdo->prepare('
            INSERT INTO keuangan_mutasi
                (tanggal, no_bukti, keterangan, jenis, tanggal_rencana_kembali, created_by)
            VALUES
                (:tanggal, :bukti, :ket, :jenis, :rencana, :by)
        ');
        $ins->execute([
            'tanggal' => $tanggal,
            'bukti' => mb_substr(trim($noBukti), 0, 80),
            'ket' => mb_substr(trim($keterangan), 0, 255),
            'jenis' => $jenis,
            'rencana' => $tanggalRencanaKembali,
            'by' => $createdBy,
        ]);
        $mutasiId = (int) $pdo->lastInsertId();

        $insBaris = $pdo->prepare('
            INSERT INTO keuangan_mutasi_baris (mutasi_id, pos_kode, bucket, arah, nominal)
            VALUES (:mid, :pos, :bucket, :arah, :nom)
        ');
        $upd = $pdo->prepare('
            UPDATE keuangan_pos_saldo
            SET saldo = saldo + :delta
            WHERE pos_kode = :pos AND bucket = :bucket
        ');

        foreach ($baris as $b) {
            $pos = (string) $b['pos_kode'];
            $bucket = strtoupper((string) $b['bucket']);
            $arah = strtoupper((string) $b['arah']);
            $nom = (int) $b['nominal'];
            $insBaris->execute([
                'mid' => $mutasiId,
                'pos' => $pos,
                'bucket' => $bucket,
                'arah' => $arah,
                'nom' => $nom,
            ]);
            $delta = $arah === 'MASUK' ? $nom : -$nom;
            $upd->execute(['delta' => $delta, 'pos' => $pos, 'bucket' => $bucket]);
            if ($upd->rowCount() === 0) {
                $pdo->prepare('
                    INSERT INTO keuangan_pos_saldo (pos_kode, bucket, saldo)
                    VALUES (:pos, :bucket, :saldo)
                ')->execute(['pos' => $pos, 'bucket' => $bucket, 'saldo' => max(0, $delta)]);
            }
        }

        $pdo->commit();

        return ['ok' => true, 'message' => 'Mutasi tersimpan.', 'mutasi_id' => $mutasiId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[keuangan_sipna_catat_mutasi] ' . $e->getMessage());

        return ['ok' => false, 'message' => 'Gagal menyimpan mutasi.', 'mutasi_id' => 0];
    }
}

/**
 * @return array{ok:bool,message:string,mutasi_id:int}
 */
function keuangan_sipna_simpan_pemasukan(PDO $pdo, array $post, int $userId): array
{
    $v = keuangan_sipna_validasi_wajib($pdo, $post);
    if (!$v['ok']) {
        return ['ok' => false, 'message' => $v['message'], 'mutasi_id' => 0];
    }
    $ket = trim((string) ($post['keterangan'] ?? 'Pemasukan'));

    return keuangan_sipna_catat_mutasi(
        $pdo,
        (string) $v['ymd'],
        $v['no_bukti'],
        $ket,
        'PEMASUKAN',
        [['pos_kode' => $v['pos'], 'bucket' => $v['bucket'], 'arah' => 'MASUK', 'nominal' => $v['nominal']]],
        $userId
    );
}

/**
 * @return array{ok:bool,message:string,mutasi_id:int}
 */
function keuangan_sipna_simpan_pengeluaran(PDO $pdo, array $post, int $userId): array
{
    $v = keuangan_sipna_validasi_wajib($pdo, $post);
    if (!$v['ok']) {
        return ['ok' => false, 'message' => $v['message'], 'mutasi_id' => 0];
    }
    $ket = trim((string) ($post['keterangan'] ?? 'Pengeluaran'));

    return keuangan_sipna_catat_mutasi(
        $pdo,
        (string) $v['ymd'],
        $v['no_bukti'],
        $ket,
        'PENGELUARAN',
        [['pos_kode' => $v['pos'], 'bucket' => $v['bucket'], 'arah' => 'KELUAR', 'nominal' => $v['nominal']]],
        $userId
    );
}

/**
 * Pinjaman antar-pos (satu transaksi): dual-entry kas + piutang DIPINJAMKAN di pemberi.
 * Baris: KELUAR pemberi/bucketSumber, MASUK penerima/bucketTujuan, MASUK pemberi/DIPINJAMKAN.
 *
 * @return array{ok:bool,message:string,mutasi_id:int}
 */
function keuangan_sipna_simpan_pinjaman(PDO $pdo, array $post, int $userId): array
{
    keuangan_sipna_ensure_schema($pdo);

    $posDari = trim((string) ($post['pos_dari'] ?? $post['pos_pemberi'] ?? ''));
    $posKe = trim((string) ($post['pos_ke'] ?? $post['pos_penerima'] ?? ''));
    $bucketDari = strtoupper(trim((string) ($post['bucket_dari'] ?? 'TUNAI')));
    $bucketKe = strtoupper(trim((string) ($post['bucket_ke'] ?? 'TUNAI')));
    if ($bucketDari === 'DIPINJAMKAN' || $bucketKe === 'DIPINJAMKAN') {
        return ['ok' => false, 'message' => 'Bucket pinjaman harus TUNAI atau REKENING.', 'mutasi_id' => 0];
    }
    if (!keuangan_sipna_pos_valid($pdo, $posDari) || !keuangan_sipna_pos_valid($pdo, $posKe)) {
        return ['ok' => false, 'message' => 'Pos pemberi dan penerima wajib dipilih.', 'mutasi_id' => 0];
    }
    if ($posDari === $posKe) {
        return ['ok' => false, 'message' => 'Pos pemberi dan penerima harus berbeda.', 'mutasi_id' => 0];
    }
    if (!keuangan_sipna_bucket_valid($bucketDari) || !keuangan_sipna_bucket_valid($bucketKe)) {
        return ['ok' => false, 'message' => 'Bucket tidak valid.', 'mutasi_id' => 0];
    }

    $v = keuangan_sipna_validasi_wajib($pdo, array_merge($post, [
        'pos_kode' => $posDari,
        'bucket' => $bucketDari,
    ]), true, true);
    if (!$v['ok']) {
        return ['ok' => false, 'message' => $v['message'], 'mutasi_id' => 0];
    }

    $rencanaRaw = trim((string) ($post['tanggal_rencana_kembali'] ?? ''));
    $rencana = null;
    if ($rencanaRaw !== '') {
        $rn = keuangan_tanggal_normalize_ymd($rencanaRaw);
        if ($rn === null) {
            return ['ok' => false, 'message' => 'Tanggal rencana kembali tidak valid.', 'mutasi_id' => 0];
        }
        if ($rn < (string) $v['ymd']) {
            return ['ok' => false, 'message' => 'Tanggal rencana kembali tidak boleh sebelum tanggal pinjaman.', 'mutasi_id' => 0];
        }
        $rencana = $rn;
    }

    $ket = trim((string) ($post['keterangan'] ?? 'Pinjaman antar-pos'));
    $nom = $v['nominal'];
    if (keuangan_sipna_saldo_bucket($pdo, $posDari, $bucketDari) < $nom) {
        return ['ok' => false, 'message' => 'Saldo pos pemberi tidak cukup.', 'mutasi_id' => 0];
    }

    try {
        $pdo->beginTransaction();

        $ins = $pdo->prepare('
            INSERT INTO keuangan_mutasi
                (tanggal, no_bukti, keterangan, jenis, tanggal_rencana_kembali, created_by)
            VALUES
                (:tanggal, :bukti, :ket, \'PINJAMAN\', :rencana, :by)
        ');
        $ins->execute([
            'tanggal' => $v['ymd'],
            'bukti' => $v['no_bukti'],
            'ket' => mb_substr($ket, 0, 255),
            'rencana' => $rencana,
            'by' => $userId,
        ]);
        $mutasiId = (int) $pdo->lastInsertId();

        $insBaris = $pdo->prepare('
            INSERT INTO keuangan_mutasi_baris (mutasi_id, pos_kode, bucket, arah, nominal)
            VALUES (:mid, :pos, :bucket, :arah, :nom)
        ');
        $upd = $pdo->prepare('
            UPDATE keuangan_pos_saldo
            SET saldo = saldo + :delta
            WHERE pos_kode = :pos AND bucket = :bucket
        ');

        $baris = [
            ['pos' => $posDari, 'bucket' => $bucketDari, 'arah' => 'KELUAR', 'delta' => -$nom],
            ['pos' => $posKe, 'bucket' => $bucketKe, 'arah' => 'MASUK', 'delta' => $nom],
            ['pos' => $posDari, 'bucket' => 'DIPINJAMKAN', 'arah' => 'MASUK', 'delta' => $nom],
        ];
        foreach ($baris as $b) {
            $insBaris->execute([
                'mid' => $mutasiId,
                'pos' => $b['pos'],
                'bucket' => $b['bucket'],
                'arah' => $b['arah'],
                'nom' => $nom,
            ]);
            $upd->execute(['delta' => $b['delta'], 'pos' => $b['pos'], 'bucket' => $b['bucket']]);
            if ($upd->rowCount() === 0) {
                $pdo->prepare('
                    INSERT INTO keuangan_pos_saldo (pos_kode, bucket, saldo)
                    VALUES (:pos, :bucket, :saldo)
                ')->execute(['pos' => $b['pos'], 'bucket' => $b['bucket'], 'saldo' => max(0, $b['delta'])]);
            }
        }

        $pdo->commit();

        return ['ok' => true, 'message' => 'Pinjaman antar-pos tersimpan.', 'mutasi_id' => $mutasiId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[keuangan_sipna_simpan_pinjaman] ' . $e->getMessage());

        return ['ok' => false, 'message' => 'Gagal menyimpan pinjaman.', 'mutasi_id' => 0];
    }
}

/**
 * Detail satu pinjaman dari baris mutasinya.
 *
 * @return array{ok:bool,pos_dari:string,bucket_dari:string,pos_ke:string,bucket_ke:string,nominal:int,message:string}
 */
function keuangan_sipna_parse_pinjaman_baris(PDO $pdo, int $mutasiId): array
{
    $kosong = [
        'ok' => false,
        'pos_dari' => '',
        'bucket_dari' => '',
        'pos_ke' => '',
        'bucket_ke' => '',
        'nominal' => 0,
        'message' => 'Pinjaman tidak ditemukan.',
    ];
    if ($mutasiId <= 0 || !table_exists($pdo, 'keuangan_mutasi_baris')) {
        return $kosong;
    }
    $st = $pdo->prepare('
        SELECT pos_kode, bucket, arah, nominal
        FROM keuangan_mutasi_baris
        WHERE mutasi_id = :id
        ORDER BY id ASC
    ');
    $st->execute(['id' => $mutasiId]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $posDari = '';
    $bucketDari = '';
    $posKe = '';
    $bucketKe = '';
    $nominal = 0;
    foreach ($rows as $r) {
        $arah = strtoupper((string) ($r['arah'] ?? ''));
        $bucket = strtoupper((string) ($r['bucket'] ?? ''));
        $pos = (string) ($r['pos_kode'] ?? '');
        $nom = (int) round((float) ($r['nominal'] ?? 0));
        if ($arah === 'KELUAR' && $bucket !== 'DIPINJAMKAN' && $posDari === '') {
            $posDari = $pos;
            $bucketDari = $bucket;
            $nominal = $nom;
        } elseif ($arah === 'MASUK' && $bucket !== 'DIPINJAMKAN' && $posKe === '') {
            $posKe = $pos;
            $bucketKe = $bucket;
            if ($nominal <= 0) {
                $nominal = $nom;
            }
        }
    }
    if ($posDari === '' || $posKe === '' || $nominal <= 0) {
        return $kosong;
    }

    return [
        'ok' => true,
        'pos_dari' => $posDari,
        'bucket_dari' => $bucketDari,
        'pos_ke' => $posKe,
        'bucket_ke' => $bucketKe,
        'nominal' => $nominal,
        'message' => '',
    ];
}

/**
 * Jumlah yang sudah dikembalikan untuk satu pinjaman (berdasarkan ref_mutasi_id).
 */
function keuangan_sipna_pinjaman_sudah_kembali(PDO $pdo, int $pinjamanMutasiId): int
{
    if ($pinjamanMutasiId <= 0 || !table_exists($pdo, 'keuangan_mutasi')) {
        return 0;
    }
    if (!column_exists($pdo, 'keuangan_mutasi', 'ref_mutasi_id')) {
        return 0;
    }
    $st = $pdo->prepare('
        SELECT m.id
        FROM keuangan_mutasi m
        WHERE m.jenis = \'PENGEMBALIAN\' AND m.ref_mutasi_id = :ref
    ');
    $st->execute(['ref' => $pinjamanMutasiId]);
    $total = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $mid = (int) ($row['id'] ?? 0);
        if ($mid <= 0) {
            continue;
        }
        $stB = $pdo->prepare('
            SELECT nominal FROM keuangan_mutasi_baris
            WHERE mutasi_id = :id AND arah = \'KELUAR\' AND bucket <> \'DIPINJAMKAN\'
            ORDER BY id ASC
            LIMIT 1
        ');
        $stB->execute(['id' => $mid]);
        $total += (int) round((float) ($stB->fetchColumn() ?: 0));
    }

    return $total;
}

/**
 * Daftar pinjaman antar-pos yang masih punya sisa (belum lunas penuh).
 *
 * @return list<array<string,mixed>>
 */
function keuangan_sipna_pinjaman_outstanding(PDO $pdo): array
{
    keuangan_sipna_ensure_schema($pdo);
    if (!table_exists($pdo, 'keuangan_mutasi')) {
        return [];
    }
    $st = $pdo->query('
        SELECT id, tanggal, no_bukti, keterangan, tanggal_rencana_kembali, created_at
        FROM keuangan_mutasi
        WHERE jenis = \'PINJAMAN\'
        ORDER BY id DESC
        LIMIT 200
    ');
    $namaPos = [];
    foreach (keuangan_sipna_pos_aktif($pdo) as $p) {
        $namaPos[$p['kode']] = $p['nama'];
    }
    $out = [];
    foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $m) {
        $mid = (int) ($m['id'] ?? 0);
        $parsed = keuangan_sipna_parse_pinjaman_baris($pdo, $mid);
        if (empty($parsed['ok'])) {
            continue;
        }
        $pokok = (int) $parsed['nominal'];
        $kembali = keuangan_sipna_pinjaman_sudah_kembali($pdo, $mid);
        $sisa = $pokok - $kembali;
        if ($sisa <= 0) {
            continue;
        }
        $out[] = [
            'mutasi_id' => $mid,
            'tanggal' => (string) ($m['tanggal'] ?? ''),
            'no_bukti' => (string) ($m['no_bukti'] ?? ''),
            'keterangan' => (string) ($m['keterangan'] ?? ''),
            'tanggal_rencana_kembali' => $m['tanggal_rencana_kembali'] ?? null,
            'pos_dari' => $parsed['pos_dari'],
            'pos_dari_nama' => $namaPos[$parsed['pos_dari']] ?? $parsed['pos_dari'],
            'bucket_dari' => $parsed['bucket_dari'],
            'pos_ke' => $parsed['pos_ke'],
            'pos_ke_nama' => $namaPos[$parsed['pos_ke']] ?? $parsed['pos_ke'],
            'bucket_ke' => $parsed['bucket_ke'],
            'nominal' => $pokok,
            'sudah_kembali' => $kembali,
            'sisa' => $sisa,
        ];
    }

    return $out;
}

/**
 * Pengembalian pinjaman antar-pos (penuh atau cicilan).
 * Baris: KELUAR penerima/bucketKas, MASUK pemberi/bucketTujuan, KELUAR pemberi/DIPINJAMKAN.
 *
 * @return array{ok:bool,message:string,mutasi_id:int}
 */
function keuangan_sipna_simpan_pengembalian(PDO $pdo, array $post, int $userId): array
{
    keuangan_sipna_ensure_schema($pdo);
    $pinjamanId = (int) ($post['pinjaman_mutasi_id'] ?? $post['ref_mutasi_id'] ?? 0);
    if ($pinjamanId <= 0) {
        return ['ok' => false, 'message' => 'Pinjaman yang dilunasi wajib dipilih.', 'mutasi_id' => 0];
    }
    $stPinjam = $pdo->prepare('SELECT id, jenis FROM keuangan_mutasi WHERE id = :id LIMIT 1');
    $stPinjam->execute(['id' => $pinjamanId]);
    $rowPinjam = $stPinjam->fetch(PDO::FETCH_ASSOC);
    if (!is_array($rowPinjam) || strtoupper((string) ($rowPinjam['jenis'] ?? '')) !== 'PINJAMAN') {
        return ['ok' => false, 'message' => 'Data pinjaman tidak valid.', 'mutasi_id' => 0];
    }
    $parsed = keuangan_sipna_parse_pinjaman_baris($pdo, $pinjamanId);
    if (empty($parsed['ok'])) {
        return ['ok' => false, 'message' => $parsed['message'], 'mutasi_id' => 0];
    }
    $sisa = (int) $parsed['nominal'] - keuangan_sipna_pinjaman_sudah_kembali($pdo, $pinjamanId);
    if ($sisa <= 0) {
        return ['ok' => false, 'message' => 'Pinjaman ini sudah lunas.', 'mutasi_id' => 0];
    }

    $bucketPenerima = strtoupper(trim((string) ($post['bucket_dari'] ?? $post['bucket_penerima'] ?? $parsed['bucket_ke'])));
    $bucketPemberi = strtoupper(trim((string) ($post['bucket_ke'] ?? $post['bucket_pemberi'] ?? $parsed['bucket_dari'])));
    if (!in_array($bucketPenerima, ['TUNAI', 'REKENING'], true) || !in_array($bucketPemberi, ['TUNAI', 'REKENING'], true)) {
        return ['ok' => false, 'message' => 'Bucket pengembalian harus TUNAI atau REKENING.', 'mutasi_id' => 0];
    }

    $v = keuangan_sipna_validasi_wajib($pdo, array_merge($post, [
        'pos_kode' => $parsed['pos_ke'],
        'bucket' => $bucketPenerima,
    ]), true, true);
    if (!$v['ok']) {
        return ['ok' => false, 'message' => $v['message'], 'mutasi_id' => 0];
    }
    $nom = (int) $v['nominal'];
    if ($nom > $sisa) {
        return ['ok' => false, 'message' => 'Nominal melebihi sisa pinjaman (' . $sisa . ').', 'mutasi_id' => 0];
    }
    if (keuangan_sipna_saldo_bucket($pdo, $parsed['pos_ke'], $bucketPenerima) < $nom) {
        return ['ok' => false, 'message' => 'Kas pos penerima tidak cukup untuk mengembalikan.', 'mutasi_id' => 0];
    }
    if (keuangan_sipna_saldo_bucket($pdo, $parsed['pos_dari'], 'DIPINJAMKAN') < $nom) {
        return ['ok' => false, 'message' => 'Saldo piutang DIPINJAMKAN pos pemberi tidak cukup.', 'mutasi_id' => 0];
    }

    $ket = trim((string) ($post['keterangan'] ?? ''));
    if ($ket === '') {
        $ket = 'Pengembalian pinjaman #' . $pinjamanId;
    }

    try {
        $pdo->beginTransaction();
        $hasRef = column_exists($pdo, 'keuangan_mutasi', 'ref_mutasi_id');
        if ($hasRef) {
            $ins = $pdo->prepare('
                INSERT INTO keuangan_mutasi
                    (tanggal, no_bukti, keterangan, jenis, tanggal_rencana_kembali, ref_mutasi_id, created_by)
                VALUES
                    (:tanggal, :bukti, :ket, \'PENGEMBALIAN\', NULL, :ref, :by)
            ');
            $ins->execute([
                'tanggal' => $v['ymd'],
                'bukti' => $v['no_bukti'],
                'ket' => mb_substr($ket, 0, 255),
                'ref' => $pinjamanId,
                'by' => $userId,
            ]);
        } else {
            $ins = $pdo->prepare('
                INSERT INTO keuangan_mutasi
                    (tanggal, no_bukti, keterangan, jenis, tanggal_rencana_kembali, created_by)
                VALUES
                    (:tanggal, :bukti, :ket, \'PENGEMBALIAN\', NULL, :by)
            ');
            $ins->execute([
                'tanggal' => $v['ymd'],
                'bukti' => $v['no_bukti'],
                'ket' => mb_substr($ket, 0, 255),
                'by' => $userId,
            ]);
        }
        $mutasiId = (int) $pdo->lastInsertId();

        $insBaris = $pdo->prepare('
            INSERT INTO keuangan_mutasi_baris (mutasi_id, pos_kode, bucket, arah, nominal)
            VALUES (:mid, :pos, :bucket, :arah, :nom)
        ');
        $upd = $pdo->prepare('
            UPDATE keuangan_pos_saldo
            SET saldo = saldo + :delta
            WHERE pos_kode = :pos AND bucket = :bucket
        ');

        $baris = [
            ['pos' => $parsed['pos_ke'], 'bucket' => $bucketPenerima, 'arah' => 'KELUAR', 'delta' => -$nom],
            ['pos' => $parsed['pos_dari'], 'bucket' => $bucketPemberi, 'arah' => 'MASUK', 'delta' => $nom],
            ['pos' => $parsed['pos_dari'], 'bucket' => 'DIPINJAMKAN', 'arah' => 'KELUAR', 'delta' => -$nom],
        ];
        foreach ($baris as $b) {
            $insBaris->execute([
                'mid' => $mutasiId,
                'pos' => $b['pos'],
                'bucket' => $b['bucket'],
                'arah' => $b['arah'],
                'nom' => $nom,
            ]);
            $upd->execute(['delta' => $b['delta'], 'pos' => $b['pos'], 'bucket' => $b['bucket']]);
            if ($upd->rowCount() === 0) {
                $pdo->prepare('
                    INSERT INTO keuangan_pos_saldo (pos_kode, bucket, saldo)
                    VALUES (:pos, :bucket, :saldo)
                ')->execute(['pos' => $b['pos'], 'bucket' => $b['bucket'], 'saldo' => max(0, $b['delta'])]);
            }
        }

        $pdo->commit();
        $sisaAkhir = $sisa - $nom;
        $pesan = $sisaAkhir <= 0
            ? 'Pinjaman dilunasi penuh.'
            : 'Pengembalian tersimpan. Sisa pinjaman: ' . $sisaAkhir . '.';

        return ['ok' => true, 'message' => $pesan, 'mutasi_id' => $mutasiId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[keuangan_sipna_simpan_pengembalian] ' . $e->getMessage());

        return ['ok' => false, 'message' => 'Gagal menyimpan pengembalian.', 'mutasi_id' => 0];
    }
}

/**
 * Pindah bucket internal dalam satu pos (TUNAI↔REKENING).
 *
 * @return array{ok:bool,message:string,mutasi_id:int}
 */
function keuangan_sipna_simpan_pindah_bucket(PDO $pdo, array $post, int $userId): array
{
    $pos = trim((string) ($post['pos_kode'] ?? $post['pos'] ?? ''));
    $bucketDari = strtoupper(trim((string) ($post['bucket_dari'] ?? '')));
    $bucketKe = strtoupper(trim((string) ($post['bucket_ke'] ?? '')));
    if (!in_array($bucketDari, ['TUNAI', 'REKENING'], true) || !in_array($bucketKe, ['TUNAI', 'REKENING'], true)) {
        return ['ok' => false, 'message' => 'Pindah bucket hanya TUNAI ↔ REKENING.', 'mutasi_id' => 0];
    }
    if ($bucketDari === $bucketKe) {
        return ['ok' => false, 'message' => 'Bucket sumber dan tujuan harus berbeda.', 'mutasi_id' => 0];
    }
    $v = keuangan_sipna_validasi_wajib($pdo, array_merge($post, [
        'pos_kode' => $pos,
        'bucket' => $bucketDari,
    ]), true, true);
    if (!$v['ok']) {
        return ['ok' => false, 'message' => $v['message'], 'mutasi_id' => 0];
    }
    $ket = trim((string) ($post['keterangan'] ?? ''));
    if ($ket === '') {
        $ket = $bucketDari === 'TUNAI'
            ? 'Setor tunai ke rekening'
            : 'Tarik tunai dari rekening';
    }

    return keuangan_sipna_catat_mutasi(
        $pdo,
        (string) $v['ymd'],
        $v['no_bukti'],
        $ket,
        'PINDAH_BUCKET',
        [
            ['pos_kode' => $v['pos'], 'bucket' => $bucketDari, 'arah' => 'KELUAR', 'nominal' => $v['nominal']],
            ['pos_kode' => $v['pos'], 'bucket' => $bucketKe, 'arah' => 'MASUK', 'nominal' => $v['nominal']],
        ],
        $userId
    );
}

function keuangan_sipna_label_bucket(string $bucket): string
{
    return match (strtoupper(trim($bucket))) {
        'TUNAI' => 'Tunai',
        'REKENING' => 'Rekening',
        'DIPINJAMKAN' => 'Dipinjamkan',
        default => strtoupper(trim($bucket)),
    };
}

function keuangan_sipna_label_arah(string $arah): string
{
    return strtoupper(trim($arah)) === 'MASUK' ? 'Masuk' : 'Keluar';
}

/**
 * Format baris mutasi untuk tampilan manusiawi, mis. "Masuk Pembangunan (Tunai) 500.000".
 *
 * @param array{pos_kode?:string,bucket?:string,arah?:string,nominal?:float|int|string} $baris
 * @param array<string,string> $namaPos
 */
function keuangan_sipna_format_baris_ringkas(array $baris, array $namaPos): string
{
    $kode = (string) ($baris['pos_kode'] ?? '');
    $nama = $namaPos[$kode] ?? $kode;
    $bucket = keuangan_sipna_label_bucket((string) ($baris['bucket'] ?? ''));
    $arah = keuangan_sipna_label_arah((string) ($baris['arah'] ?? ''));
    $nom = (int) round((float) ($baris['nominal'] ?? 0));
    $nomLabel = function_exists('keuangan_format_rupiah')
        ? keuangan_format_rupiah($nom)
        : number_format($nom, 0, ',', '.');

    return $arah . ' ' . $nama . ' (' . $bucket . ') ' . $nomLabel;
}

/**
 * @return list<array<string,mixed>>
 */
function keuangan_sipna_mutasi_terbaru(PDO $pdo, int $limit = 30): array
{
    keuangan_sipna_ensure_schema($pdo);
    if (!table_exists($pdo, 'keuangan_mutasi')) {
        return [];
    }
    $limit = max(1, min(100, $limit));
    $st = $pdo->query('
        SELECT m.id, m.tanggal, m.no_bukti, m.keterangan, m.jenis, m.tanggal_rencana_kembali, m.created_at
        FROM keuangan_mutasi m
        ORDER BY m.id DESC
        LIMIT ' . $limit
    );
    $rows = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    if ($rows === []) {
        return [];
    }

    $namaPos = [];
    foreach (keuangan_sipna_pos_aktif($pdo) as $p) {
        $namaPos[(string) $p['kode']] = (string) $p['nama'];
    }

    $ids = [];
    foreach ($rows as $r) {
        $id = (int) ($r['id'] ?? 0);
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    $barisByMutasi = [];
    if ($ids !== [] && table_exists($pdo, 'keuangan_mutasi_baris')) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stB = $pdo->prepare('
            SELECT mutasi_id, pos_kode, bucket, arah, nominal
            FROM keuangan_mutasi_baris
            WHERE mutasi_id IN (' . $ph . ')
            ORDER BY id ASC
        ');
        $stB->execute($ids);
        foreach ($stB->fetchAll(PDO::FETCH_ASSOC) ?: [] as $b) {
            $mid = (int) ($b['mutasi_id'] ?? 0);
            if ($mid <= 0) {
                continue;
            }
            $barisByMutasi[$mid][] = $b;
        }
    }

    foreach ($rows as &$r) {
        $mid = (int) ($r['id'] ?? 0);
        $parts = [];
        foreach ($barisByMutasi[$mid] ?? [] as $b) {
            $parts[] = keuangan_sipna_format_baris_ringkas($b, $namaPos);
        }
        $r['ringkas'] = implode(' · ', $parts);
    }
    unset($r);

    return $rows;
}

/**
 * Riwayat mutasi (per baris) khusus satu pos — untuk panel detail saldo.
 *
 * @return list<array{
 *   mutasi_id:int,tanggal:string,jenis:string,no_bukti:string,keterangan:string,
 *   bucket:string,bucket_label:string,arah:string,arah_label:string,nominal:int
 * }>
 */
function keuangan_sipna_mutasi_untuk_pos(PDO $pdo, string $posKode, int $limit = 40): array
{
    keuangan_sipna_ensure_schema($pdo);
    $posKode = trim($posKode);
    if ($posKode === '' || !table_exists($pdo, 'keuangan_mutasi') || !table_exists($pdo, 'keuangan_mutasi_baris')) {
        return [];
    }
    $limit = max(1, min(100, $limit));
    $st = $pdo->prepare('
        SELECT
            m.id AS mutasi_id,
            m.tanggal,
            m.jenis,
            m.no_bukti,
            m.keterangan,
            b.bucket,
            b.arah,
            b.nominal
        FROM keuangan_mutasi_baris b
        INNER JOIN keuangan_mutasi m ON m.id = b.mutasi_id
        WHERE b.pos_kode = :pos
        ORDER BY m.id DESC, b.id ASC
        LIMIT ' . $limit
    );
    $st->execute(['pos' => $posKode]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $bucket = strtoupper((string) ($r['bucket'] ?? ''));
        $arah = strtoupper((string) ($r['arah'] ?? ''));
        $out[] = [
            'mutasi_id' => (int) ($r['mutasi_id'] ?? 0),
            'tanggal' => (string) ($r['tanggal'] ?? ''),
            'jenis' => (string) ($r['jenis'] ?? ''),
            'no_bukti' => (string) ($r['no_bukti'] ?? ''),
            'keterangan' => (string) ($r['keterangan'] ?? ''),
            'bucket' => $bucket,
            'bucket_label' => keuangan_sipna_label_bucket($bucket),
            'arah' => $arah,
            'arah_label' => keuangan_sipna_label_arah($arah),
            'nominal' => (int) round((float) ($r['nominal'] ?? 0)),
        ];
    }

    return $out;
}

/**
 * Pinjaman outstanding yang melibatkan pos (pemberi atau penerima).
 *
 * @return list<array<string,mixed>>
 */
function keuangan_sipna_pinjaman_untuk_pos(PDO $pdo, string $posKode): array
{
    $posKode = trim($posKode);
    if ($posKode === '') {
        return [];
    }
    $out = [];
    foreach (keuangan_sipna_pinjaman_outstanding($pdo) as $o) {
        if ((string) ($o['pos_dari'] ?? '') === $posKode || (string) ($o['pos_ke'] ?? '') === $posKode) {
            $peran = (string) ($o['pos_dari'] ?? '') === $posKode ? 'pemberi' : 'penerima';
            $o['peran'] = $peran;
            $out[] = $o;
        }
    }

    return $out;
}

/**
 * Utang pos = sisa pinjaman aktif di mana pos ini penerima.
 */
function keuangan_sipna_utang_pos(PDO $pdo, string $posKode): int
{
    $total = 0;
    foreach (keuangan_sipna_pinjaman_untuk_pos($pdo, $posKode) as $o) {
        if (($o['peran'] ?? '') === 'penerima') {
            $total += (int) ($o['sisa'] ?? 0);
        }
    }

    return $total;
}
