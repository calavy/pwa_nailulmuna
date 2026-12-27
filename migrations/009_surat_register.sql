-- Register administrasi surat: metadata + tautan Google Drive.
-- Berkas tidak disimpan di server SIPNa.
-- Nomor lembaga: 059/PKP YASPINA/XII/2026 (urut per tahun).
-- Kolom webhook_* / drive_file_id / template_key disiapkan untuk Apps Script di kemudian hari.

CREATE TABLE IF NOT EXISTS surat_register_seq (
    tahun INT NOT NULL,
    seq_terakhir INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tahun)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    status ENUM('draf','paraf','teken','kirim','arsip') NOT NULL DEFAULT 'draf',
    drive_url VARCHAR(500) NULL DEFAULT NULL,
    catatan TEXT NULL,
    sumber VARCHAR(40) NULL DEFAULT NULL,
    sumber_ref VARCHAR(160) NULL DEFAULT NULL,
    nomor_sumber VARCHAR(180) NULL DEFAULT NULL,
    -- Cadangan integrasi webhook / Google Apps Script (belum diaktifkan).
    drive_file_id VARCHAR(128) NULL DEFAULT NULL COMMENT 'ID file Google Drive, diisi otomatis dari drive_url bila bisa dibaca',
    template_key VARCHAR(80) NULL DEFAULT NULL COMMENT 'Kunci template Google Doc untuk auto-copy nanti',
    webhook_status VARCHAR(40) NULL DEFAULT NULL COMMENT 'pending|copied|error — diisi webhook nanti',
    webhook_payload TEXT NULL COMMENT 'JSON permintaan/balasan Apps Script',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
