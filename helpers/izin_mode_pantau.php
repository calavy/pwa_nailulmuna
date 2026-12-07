<?php

declare(strict_types=1);

/**
 * Fondasi mode pantau izin.
 * Saklar tolak_otomatis_alpa mulai mati. Saat mati, gagal syarat alpa
 * hanya boleh menjadi penanda. Fungsi di berkas ini tidak mengubah
 * approval_status dan tidak mengirim pesan.
 */

function izin_mode_pantau_ensure(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (!table_exists($pdo, 'perizinan')) {
        return;
    }

    $tambah = [
        'izin_khusus' => 'ALTER TABLE perizinan ADD COLUMN izin_khusus TINYINT(1) NOT NULL DEFAULT 0',
        'melewati_syarat_alpa' => 'ALTER TABLE perizinan ADD COLUMN melewati_syarat_alpa TINYINT(1) NOT NULL DEFAULT 0',
        'alasan_penanda' => 'ALTER TABLE perizinan ADD COLUMN alasan_penanda VARCHAR(255) NULL DEFAULT NULL',
        'jalur_izin' => 'ALTER TABLE perizinan ADD COLUMN jalur_izin VARCHAR(16) NULL DEFAULT NULL',
        'keluar_jenis' => 'ALTER TABLE perizinan ADD COLUMN keluar_jenis VARCHAR(32) NULL DEFAULT NULL',
        'keluar_grup' => 'ALTER TABLE perizinan ADD COLUMN keluar_grup VARCHAR(40) NULL DEFAULT NULL',
        'penanggung_jawab_izin' => 'ALTER TABLE perizinan ADD COLUMN penanggung_jawab_izin VARCHAR(120) NULL DEFAULT NULL',
        'tahap_izin' => 'ALTER TABLE perizinan ADD COLUMN tahap_izin VARCHAR(16) NULL DEFAULT NULL',
        'petugas_user_id' => 'ALTER TABLE perizinan ADD COLUMN petugas_user_id INT NULL DEFAULT NULL',
        'petugas_nama' => 'ALTER TABLE perizinan ADD COLUMN petugas_nama VARCHAR(120) NULL DEFAULT NULL',
        'petugas_saran_hari' => 'ALTER TABLE perizinan ADD COLUMN petugas_saran_hari SMALLINT NULL DEFAULT NULL',
        'petugas_catatan' => 'ALTER TABLE perizinan ADD COLUMN petugas_catatan VARCHAR(500) NULL DEFAULT NULL',
        'hari_diajukan' => 'ALTER TABLE perizinan ADD COLUMN hari_diajukan SMALLINT NULL DEFAULT NULL',
        'hari_disetujui' => 'ALTER TABLE perizinan ADD COLUMN hari_disetujui SMALLINT NULL DEFAULT NULL',
        'alasan_khusus' => 'ALTER TABLE perizinan ADD COLUMN alasan_khusus VARCHAR(500) NULL DEFAULT NULL',
    ];
    foreach ($tambah as $kolom => $sql) {
        if (column_exists($pdo, 'perizinan', $kolom)) {
            continue;
        }
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            $pesan = strtolower($e->getMessage());
            if (!str_contains($pesan, 'duplicate column') && !str_contains($pesan, '1060')) {
                throw $e;
            }
        }
    }

    if (!table_exists($pdo, 'rekomendasi_kesehatan')) {
        $pdo->exec("
            CREATE TABLE rekomendasi_kesehatan (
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
                UNIQUE KEY uq_rekomendasi_kesehatan_perizinan (perizinan_id),
                CONSTRAINT fk_rekomendasi_kesehatan_perizinan
                    FOREIGN KEY (perizinan_id) REFERENCES perizinan (id)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    if (!table_exists($pdo, 'app_settings')) {
        return;
    }
    $ins = $pdo->prepare('INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (:k, :v)');
    foreach (izin_mode_pantau_default_pengaturan() as $kunci => $nilai) {
        $ins->execute(['k' => $kunci, 'v' => $nilai]);
    }
}

/**
 * Nilai awal. Angka alpa, jadwal, pesan, pengirim, dan daftar darurat
 * sengaja kosong sampai diisi. Saklar mulai mati.
 *
 * @return array<string, string>
 */
function izin_mode_pantau_default_pengaturan(): array
{
    return [
        'tolak_otomatis_alpa' => '0',
        'izin_syarat_alpa_jumlah' => '',
        'izin_syarat_alpa_hari' => '',
        'izin_jadwal_belanja' => '',
        'izin_format_pesan_wali' => '',
        'izin_pengirim_penolakan' => '',
        'izin_daftar_darurat' => '',
    ];
}

function tolak_otomatis_alpa_aktif(PDO $pdo): bool
{
    izin_mode_pantau_ensure($pdo);
    if (!function_exists('app_setting')) {
        return false;
    }

    return app_setting($pdo, 'tolak_otomatis_alpa', '0') === '1';
}

/** Satu keadaan darurat yang dikenali. Daftar di pengaturan tetap kosong. */
function izin_darurat_keluarga_meninggal_kode(): string
{
    return 'keluarga_meninggal';
}

/**
 * Menandai pengajuan yang gagal syarat alpa.
 * Tidak mengubah status persetujuan dan tidak mengirim pesan.
 */
function izin_mode_pantau_tandai_gagal_alpa(PDO $pdo, int $perizinanId, string $alasanPenanda): void
{
    if ($perizinanId <= 0) {
        return;
    }
    izin_mode_pantau_ensure($pdo);
    $alasan = trim($alasanPenanda);
    if (strlen($alasan) > 255) {
        $alasan = substr($alasan, 0, 255);
    }
    try {
        $stmt = $pdo->prepare('UPDATE perizinan SET alasan_penanda = :alasan WHERE id = :id');
        $stmt->execute([
            'alasan' => $alasan === '' ? null : $alasan,
            'id' => $perizinanId,
        ]);
    } catch (PDOException $e) {
        $pesan = strtolower($e->getMessage());
        if (str_contains($pesan, 'unknown column') || str_contains($pesan, '1054')) {
            return;
        }
        throw $e;
    }
}
