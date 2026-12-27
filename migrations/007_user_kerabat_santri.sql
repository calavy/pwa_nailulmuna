-- Relasi kerabat petugas-santri, status akun, dan tautan NIS opsional.
-- Idempotent untuk MariaDB/MySQL yang mendukung IF NOT EXISTS.

ALTER TABLE users ADD COLUMN IF NOT EXISTS is_aktif TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE users ADD COLUMN IF NOT EXISTS santri_id INT NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS user_kerabat_santri (
    id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    santri_id INT NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_user_kerabat_santri (user_id, santri_id),
    KEY idx_user_kerabat_santri_santri (santri_id),
    CONSTRAINT fk_user_kerabat_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_kerabat_santri FOREIGN KEY (santri_id) REFERENCES santri(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
