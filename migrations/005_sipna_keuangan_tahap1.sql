-- SIPNa Tahap 1: 9 pos, saldo 3 bucket, mutasi dual-entry.
-- Idempotent. Saklar keuangan_sipna_tahap1 default mati (0).

CREATE TABLE IF NOT EXISTS keuangan_sipna_pos (
    kode VARCHAR(40) NOT NULL,
    nama VARCHAR(120) NOT NULL,
    urutan SMALLINT NOT NULL DEFAULT 0,
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    alias_lama VARCHAR(80) NOT NULL DEFAULT '',
    PRIMARY KEY (kode),
    KEY idx_sipna_pos_aktif_urutan (aktif, urutan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS keuangan_pos_saldo (
    id INT NOT NULL AUTO_INCREMENT,
    pos_kode VARCHAR(40) NOT NULL,
    bucket ENUM('TUNAI','REKENING','DIPINJAMKAN') NOT NULL,
    saldo DECIMAL(14,2) NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_pos_bucket (pos_kode, bucket),
    KEY idx_pos_saldo_pos (pos_kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO keuangan_sipna_pos (kode, nama, urutan, aktif, alias_lama) VALUES
    ('sipna_saku', 'Titipan cashless/saku', 1, 1, 'saku'),
    ('sipna_makan', 'Titipan masak/makan', 2, 1, 'makan'),
    ('sipna_lks', 'LKS', 3, 1, 'lks'),
    ('sipna_operasional', 'Kas Operasional', 4, 1, ''),
    ('sipna_pembangunan', 'Pembangunan', 5, 1, 'bangunan'),
    ('sipna_seragam', 'Seragam', 6, 1, 'seragam'),
    ('sipna_almari', 'Almari/Dipan', 7, 1, 'rak_lemari'),
    ('sipna_his', 'HIS', 8, 1, 'his'),
    ('sipna_syirkah', 'Cicilan Syirkah', 9, 1, '')
ON DUPLICATE KEY UPDATE
    nama = VALUES(nama),
    urutan = VALUES(urutan),
    aktif = VALUES(aktif),
    alias_lama = VALUES(alias_lama);

INSERT INTO keuangan_pos_saldo (pos_kode, bucket, saldo)
SELECT p.kode, b.bucket, 0
FROM keuangan_sipna_pos p
CROSS JOIN (
    SELECT 'TUNAI' AS bucket
    UNION ALL SELECT 'REKENING'
    UNION ALL SELECT 'DIPINJAMKAN'
) b
WHERE p.aktif = 1
ON DUPLICATE KEY UPDATE pos_kode = pos_kode;

INSERT INTO app_settings (setting_key, setting_value)
SELECT 'keuangan_sipna_tahap1', '0'
WHERE NOT EXISTS (
    SELECT 1 FROM app_settings WHERE setting_key = 'keuangan_sipna_tahap1'
);
