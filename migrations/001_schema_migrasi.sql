-- Pencatat migrasi bernomor. Satu berkas dijalankan sekali lewat scripts/jalankan_migrasi.php.

CREATE TABLE IF NOT EXISTS schema_migrasi (
    nomor INT NOT NULL,
    nama VARCHAR(190) NOT NULL,
    dijalankan_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (nomor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
