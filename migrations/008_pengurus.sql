-- Master data pengurus pondok dengan NIP, plus tautan opsional ke akun login.
-- Idempotent untuk MariaDB/MySQL yang mendukung IF NOT EXISTS.

CREATE TABLE IF NOT EXISTS pengurus (
    id INT NOT NULL AUTO_INCREMENT,
    nip_pengurus VARCHAR(20) NOT NULL,
    nama_lengkap VARCHAR(120) NOT NULL,
    no_hp VARCHAR(30) NULL DEFAULT NULL,
    jabatan VARCHAR(80) NULL DEFAULT NULL,
    bidang VARCHAR(80) NULL DEFAULT NULL,
    status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
    sumber_asal ENUM('SANTRI','PEMBIMBING','ALUMNI','WALI_SANTRI','LUAR') NOT NULL DEFAULT 'LUAR',
    nis_terkait VARCHAR(32) NULL DEFAULT NULL,
    id_pembimbing INT NULL DEFAULT NULL,
    id_wali_santri INT NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_pengurus_nip (nip_pengurus),
    KEY idx_pengurus_status (status),
    KEY idx_pengurus_sumber (sumber_asal),
    KEY idx_pengurus_nis (nis_terkait),
    KEY idx_pengurus_pembimbing (id_pembimbing),
    KEY idx_pengurus_wali (id_wali_santri)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users ADD COLUMN IF NOT EXISTS pengurus_id INT NULL DEFAULT NULL;
