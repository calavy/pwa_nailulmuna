-- Sesi presensi: satu baris jadwal pada satu tanggal.
-- Tanpa baris = tidak tercatat, dan penulis ALPA tidak boleh mengisi sesi itu.
-- Saklar presensi_jendela_wajib mulai mati: scan tetap memakai aturan jam sampai saklar dihidupkan.

CREATE TABLE IF NOT EXISTS sesi_presensi (
    id INT NOT NULL AUTO_INCREMENT,
    jadwal_kegiatan_id INT NOT NULL,
    kegiatan_id INT NOT NULL,
    tanggal DATE NOT NULL,
    status ENUM('terbuka','ditutup') NOT NULL DEFAULT 'terbuka',
    dibuka_oleh_user_id INT NOT NULL,
    dibuka_oleh_nama VARCHAR(120) NOT NULL DEFAULT '',
    dibuka_pada DATETIME NOT NULL,
    petugas_jadwal_user_id INT NULL DEFAULT NULL,
    pengganti TINYINT(1) NOT NULL DEFAULT 0,
    alasan_pengganti VARCHAR(255) NOT NULL DEFAULT '',
    ditutup_oleh_user_id INT NULL DEFAULT NULL,
    ditutup_pada DATETIME NULL DEFAULT NULL,
    tutup_otomatis TINYINT(1) NOT NULL DEFAULT 0,
    batas_tutup DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_sesi_jadwal_tanggal (jadwal_kegiatan_id, tanggal),
    KEY idx_sesi_status_batas (status, batas_tutup),
    KEY idx_sesi_tanggal (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sudah_petugas := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'jadwal_kegiatan'
      AND COLUMN_NAME = 'petugas_user_id'
);
SET @sql_petugas := IF(
    @sudah_petugas = 0,
    'ALTER TABLE jadwal_kegiatan ADD COLUMN petugas_user_id INT NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_petugas FROM @sql_petugas;
EXECUTE stmt_petugas;
DEALLOCATE PREPARE stmt_petugas;

INSERT INTO app_settings (setting_key, setting_value)
SELECT 'presensi_jendela_wajib', '0'
WHERE NOT EXISTS (
    SELECT 1 FROM app_settings WHERE setting_key = 'presensi_jendela_wajib'
);
