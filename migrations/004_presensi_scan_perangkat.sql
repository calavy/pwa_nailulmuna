-- Whitelist perangkat scan absensi.
-- Aman dijalankan ulang. Saklar default mati: scan tetap diterima tanpa token.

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sudah_presensi_dev := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'presensi'
      AND COLUMN_NAME = 'scan_perangkat_id'
);
SET @sql_presensi_dev := IF(
    @sudah_presensi_dev = 0,
    'ALTER TABLE presensi ADD COLUMN scan_perangkat_id INT NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_presensi_dev FROM @sql_presensi_dev;
EXECUTE stmt_presensi_dev;
DEALLOCATE PREPARE stmt_presensi_dev;

SET @sudah_khusus_dev := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'presensi_kegiatan_khusus'
      AND COLUMN_NAME = 'scan_perangkat_id'
);
SET @sql_khusus_dev := IF(
    @sudah_khusus_dev = 0
    AND EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'presensi_kegiatan_khusus'
    ),
    'ALTER TABLE presensi_kegiatan_khusus ADD COLUMN scan_perangkat_id INT NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_khusus_dev FROM @sql_khusus_dev;
EXECUTE stmt_khusus_dev;
DEALLOCATE PREPARE stmt_khusus_dev;

INSERT INTO app_settings (setting_key, setting_value)
SELECT 'presensi_scan_perangkat_wajib', '0'
WHERE NOT EXISTS (
    SELECT 1 FROM app_settings WHERE setting_key = 'presensi_scan_perangkat_wajib'
);
