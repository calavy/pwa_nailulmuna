-- Izin sakit wali: kolom rekomendasi kesehatan dan saklar izin_sakit_wali.
-- Aman dijalankan ulang. Tidak mengubah perilaku izin sampai saklar dihidupkan
-- dan helper/halaman memanggilnya.

CREATE TABLE IF NOT EXISTS rekomendasi_kesehatan (
    id INT NOT NULL AUTO_INCREMENT,
    perizinan_id INT NOT NULL,
    sudah_ditangani_pondok TINYINT(1) NULL DEFAULT NULL,
    perlu_kontrol TINYINT(1) NULL DEFAULT NULL,
    perlu_berobat_keluar TINYINT(1) NULL DEFAULT NULL,
    saran_hari SMALLINT NULL DEFAULT NULL,
    petugas_user_id INT NULL DEFAULT NULL,
    petugas_nama VARCHAR(120) NOT NULL DEFAULT '',
    status_rekomendasi ENUM('MENUNGGU','DISETUJUI') NOT NULL DEFAULT 'MENUNGGU',
    catatan VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rekomendasi_kesehatan_perizinan (perizinan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET @sudah_macam := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rekomendasi_kesehatan'
      AND COLUMN_NAME = 'macam'
);
SET @sql_macam := IF(
    @sudah_macam = 0,
    'ALTER TABLE rekomendasi_kesehatan ADD COLUMN macam ENUM(''berobat'',''rehat'') NULL DEFAULT NULL AFTER saran_hari',
    'SELECT 1'
);
PREPARE stmt_macam FROM @sql_macam;
EXECUTE stmt_macam;
DEALLOCATE PREPARE stmt_macam;

SET @sudah_hari_sementara := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rekomendasi_kesehatan'
      AND COLUMN_NAME = 'hari_sementara'
);
SET @sql_hari_sementara := IF(
    @sudah_hari_sementara = 0,
    'ALTER TABLE rekomendasi_kesehatan ADD COLUMN hari_sementara SMALLINT NULL DEFAULT NULL AFTER macam',
    'SELECT 1'
);
PREPARE stmt_hari_sementara FROM @sql_hari_sementara;
EXECUTE stmt_hari_sementara;
DEALLOCATE PREPARE stmt_hari_sementara;

SET @sudah_kontrol := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rekomendasi_kesehatan'
      AND COLUMN_NAME = 'kontrol_berikutnya'
);
SET @sql_kontrol := IF(
    @sudah_kontrol = 0,
    'ALTER TABLE rekomendasi_kesehatan ADD COLUMN kontrol_berikutnya DATE NULL DEFAULT NULL AFTER hari_sementara',
    'SELECT 1'
);
PREPARE stmt_kontrol FROM @sql_kontrol;
EXECUTE stmt_kontrol;
DEALLOCATE PREPARE stmt_kontrol;

SET @sudah_berkas_nama := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rekomendasi_kesehatan'
      AND COLUMN_NAME = 'berkas_nama'
);
SET @sql_berkas_nama := IF(
    @sudah_berkas_nama = 0,
    'ALTER TABLE rekomendasi_kesehatan ADD COLUMN berkas_nama VARCHAR(255) NOT NULL DEFAULT '''' AFTER kontrol_berikutnya',
    'SELECT 1'
);
PREPARE stmt_berkas_nama FROM @sql_berkas_nama;
EXECUTE stmt_berkas_nama;
DEALLOCATE PREPARE stmt_berkas_nama;

SET @sudah_berkas_simpanan := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rekomendasi_kesehatan'
      AND COLUMN_NAME = 'berkas_simpanan'
);
SET @sql_berkas_simpanan := IF(
    @sudah_berkas_simpanan = 0,
    'ALTER TABLE rekomendasi_kesehatan ADD COLUMN berkas_simpanan VARCHAR(255) NOT NULL DEFAULT '''' AFTER berkas_nama',
    'SELECT 1'
);
PREPARE stmt_berkas_simpanan FROM @sql_berkas_simpanan;
EXECUTE stmt_berkas_simpanan;
DEALLOCATE PREPARE stmt_berkas_simpanan;

SET @sudah_berkas_mime := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rekomendasi_kesehatan'
      AND COLUMN_NAME = 'berkas_mime'
);
SET @sql_berkas_mime := IF(
    @sudah_berkas_mime = 0,
    'ALTER TABLE rekomendasi_kesehatan ADD COLUMN berkas_mime VARCHAR(100) NOT NULL DEFAULT '''' AFTER berkas_simpanan',
    'SELECT 1'
);
PREPARE stmt_berkas_mime FROM @sql_berkas_mime;
EXECUTE stmt_berkas_mime;
DEALLOCATE PREPARE stmt_berkas_mime;

SET @sudah_berkas_ukuran := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rekomendasi_kesehatan'
      AND COLUMN_NAME = 'berkas_ukuran'
);
SET @sql_berkas_ukuran := IF(
    @sudah_berkas_ukuran = 0,
    'ALTER TABLE rekomendasi_kesehatan ADD COLUMN berkas_ukuran INT NOT NULL DEFAULT 0 AFTER berkas_mime',
    'SELECT 1'
);
PREPARE stmt_berkas_ukuran FROM @sql_berkas_ukuran;
EXECUTE stmt_berkas_ukuran;
DEALLOCATE PREPARE stmt_berkas_ukuran;

SET @sudah_penanda_alpa := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'rekomendasi_kesehatan'
      AND COLUMN_NAME = 'penanda_alpa'
);
SET @sql_penanda_alpa := IF(
    @sudah_penanda_alpa = 0,
    'ALTER TABLE rekomendasi_kesehatan ADD COLUMN penanda_alpa VARCHAR(120) NOT NULL DEFAULT '''' AFTER berkas_ukuran',
    'SELECT 1'
);
PREPARE stmt_penanda_alpa FROM @sql_penanda_alpa;
EXECUTE stmt_penanda_alpa;
DEALLOCATE PREPARE stmt_penanda_alpa;

INSERT INTO app_settings (setting_key, setting_value)
SELECT 'izin_sakit_wali', '0'
WHERE NOT EXISTS (
    SELECT 1 FROM app_settings WHERE setting_key = 'izin_sakit_wali'
);
