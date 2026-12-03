-- Struktur tabel untuk database pwa_latihan.
-- Tidak berisi data santri. Jangan impor berkas ini ke pwa_nailulmuna atau database lain.
-- Impor hanya ke database kosong bernama pwa_latihan.


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akademik_alumni` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nis` varchar(32) NOT NULL,
  `nama` varchar(200) NOT NULL,
  `dusun` varchar(120) DEFAULT NULL,
  `rt_rw` varchar(20) DEFAULT NULL,
  `desa_kelurahan` varchar(120) DEFAULT NULL,
  `kecamatan` varchar(120) DEFAULT NULL,
  `kabupaten` varchar(120) DEFAULT NULL,
  `propinsi` varchar(120) DEFAULT NULL,
  `th_masuk` smallint(5) unsigned DEFAULT NULL,
  `th_keluar` smallint(5) unsigned DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `urutan` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_akademik_alumni_nis` (`nis`),
  KEY `idx_akademik_alumni_nama` (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akademik_hafalan_setoran` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `tanggal_setoran` date NOT NULL,
  `target_hafalan` varchar(255) NOT NULL,
  `juz_halaman` varchar(120) DEFAULT NULL,
  `nilai_skor` tinyint(3) unsigned DEFAULT NULL,
  `predikat` varchar(40) DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ahs_santri` (`santri_id`),
  KEY `idx_ahs_tgl` (`tanggal_setoran`),
  CONSTRAINT `fk_ahs_santri` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akademik_hijri_awal_bulan` (
  `tahun_hijriyah` smallint(5) unsigned NOT NULL,
  `bulan_hijriyah` tinyint(3) unsigned NOT NULL,
  `tanggal_awal_masehi` date NOT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`tahun_hijriyah`,`bulan_hijriyah`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akademik_kalender_hari` (
  `tanggal_masehi` date NOT NULL,
  `hijri_override` varchar(12) DEFAULT NULL,
  `is_libur` tinyint(1) NOT NULL DEFAULT 0,
  `affects_presensi` tinyint(1) NOT NULL DEFAULT 1,
  `affects_setoran` tinyint(1) NOT NULL DEFAULT 1,
  `affects_penilaian` tinyint(1) NOT NULL DEFAULT 1,
  `nama_libur` varchar(160) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`tanggal_masehi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akademik_libur` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date NOT NULL,
  `nama` varchar(200) NOT NULL,
  `catatan` text DEFAULT NULL,
  `affects_presensi` tinyint(1) NOT NULL DEFAULT 1,
  `affects_setoran` tinyint(1) NOT NULL DEFAULT 1,
  `affects_penilaian` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_libur_mulai` (`tanggal_mulai`),
  KEY `idx_libur_selesai` (`tanggal_selesai`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akademik_libur_mingguan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `hari_ke` tinyint(3) unsigned NOT NULL COMMENT '1=Senin … 7=Minggu',
  `nama` varchar(200) NOT NULL,
  `catatan` text DEFAULT NULL,
  `affects_presensi` tinyint(1) NOT NULL DEFAULT 1,
  `affects_setoran` tinyint(1) NOT NULL DEFAULT 1,
  `affects_penilaian` tinyint(1) NOT NULL DEFAULT 1,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_libur_mingguan_hari` (`hari_ke`,`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akademik_rapor` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `judul_periode` varchar(160) NOT NULL,
  `tanggal_terbit` date NOT NULL,
  `narasi` text DEFAULT NULL,
  `predikat_akhlak` varchar(100) DEFAULT NULL,
  `catatan_pondok` text DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ar_santri` (`santri_id`),
  KEY `idx_ar_terbit` (`tanggal_terbit`),
  CONSTRAINT `fk_ar_santri` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akuntansi_aset_tetap` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_inventaris` varchar(50) DEFAULT NULL,
  `nama_aset` varchar(180) NOT NULL,
  `kategori_aset` varchar(120) NOT NULL,
  `lokasi` varchar(150) DEFAULT NULL,
  `tanggal_perolehan` date NOT NULL,
  `harga_perolehan` decimal(14,2) NOT NULL DEFAULT 0.00,
  `nilai_residu` decimal(14,2) NOT NULL DEFAULT 0.00,
  `umur_manfaat_bulan` int(11) NOT NULL DEFAULT 12,
  `akumulasi_penyusutan` decimal(14,2) NOT NULL DEFAULT 0.00,
  `last_penyusutan_periode` varchar(7) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `ref_pengeluaran_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_aset_kategori` (`kategori_aset`),
  KEY `idx_aset_perolehan` (`tanggal_perolehan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akuntansi_chart_of_accounts` (
  `kode_akun` varchar(30) NOT NULL,
  `nama_akun` varchar(150) NOT NULL,
  `kelompok_laporan` varchar(40) NOT NULL DEFAULT 'ASET',
  `sifat_akun` enum('DEBIT','KREDIT') NOT NULL DEFAULT 'DEBIT',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`kode_akun`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akuntansi_jurnal_penyesuaian` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tanggal` date NOT NULL,
  `kode_akun` varchar(30) NOT NULL,
  `nama_akun` varchar(150) NOT NULL,
  `debit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `kredit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `keterangan` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `akuntansi_jurnal_umum` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tanggal` date NOT NULL,
  `kode_akun` varchar(30) NOT NULL,
  `nama_akun` varchar(150) NOT NULL,
  `debit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `kredit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `keterangan` text DEFAULT NULL,
  `ref_type` varchar(40) DEFAULT NULL,
  `ref_id` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_jurnal_tanggal` (`tanggal`),
  KEY `idx_jurnal_ref` (`ref_type`,`ref_id`),
  KEY `idx_jurnal_akun` (`kode_akun`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=1990 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asrama_kamar` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kamar` varchar(120) NOT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_asrama_kamar_nama` (`nama_kamar`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asrama_ranjang` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kamar_id` int(11) NOT NULL,
  `label` varchar(80) NOT NULL,
  `posisi` enum('ATAS','BAWAH') NOT NULL DEFAULT 'ATAS',
  `urutan` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_asrama_ranjang_kamar_label_posisi` (`kamar_id`,`label`,`posisi`),
  CONSTRAINT `fk_asrama_ranjang_kamar` FOREIGN KEY (`kamar_id`) REFERENCES `asrama_kamar` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cashless_accounts` (
  `santri_id` int(11) NOT NULL,
  `pin_hash` varchar(255) DEFAULT NULL,
  `balance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`santri_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cashless_koperasi` (
  `id` tinyint(3) unsigned NOT NULL,
  `kode` varchar(10) NOT NULL,
  `nama` varchar(120) NOT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cashless_koperasi_kode` (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cashless_nominal_qr_map` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_qr` varchar(120) NOT NULL,
  `nominal` int(11) NOT NULL DEFAULT 0,
  `keterangan` varchar(160) DEFAULT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cashless_nominal_qr_kode` (`kode_qr`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cashless_nominal_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `token_code` varchar(80) NOT NULL,
  `nominal` int(11) NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  `is_used` tinyint(1) NOT NULL DEFAULT 0,
  `used_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_code` (`token_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cashless_setor_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `koperasi_id` tinyint(3) unsigned DEFAULT NULL,
  `tanggal` date NOT NULL,
  `total_nominal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `jumlah_transaksi` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cashless_setor_kop_tgl` (`koperasi_id`,`tanggal`),
  KEY `idx_cashless_setor_tgl` (`tanggal`,`koperasi_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cashless_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `koperasi_id` tinyint(3) unsigned DEFAULT NULL,
  `tanggal` datetime NOT NULL DEFAULT current_timestamp(),
  `jenis` enum('TOPUP','DEBIT','PENGELUARAN') NOT NULL,
  `nominal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `keterangan` varchar(255) DEFAULT NULL,
  `client_token` varchar(64) DEFAULT NULL,
  `setor_at` datetime DEFAULT NULL,
  `ref_pembayaran_id` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cashless_tx_client_token` (`client_token`),
  KEY `idx_ctx_santri_tanggal` (`santri_id`,`tanggal`),
  KEY `idx_cashless_tx_koperasi` (`koperasi_id`,`tanggal`),
  KEY `idx_cashless_tx_setor` (`setor_at`,`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ehealth_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `gejala` text NOT NULL,
  `suhu_tubuh` decimal(4,1) DEFAULT NULL,
  `tindakan` text DEFAULT NULL,
  `status_kesehatan` enum('RAWAT_PONDOK','DIRUJUK_RS','ISOLASI','SELESAI') NOT NULL DEFAULT 'RAWAT_PONDOK',
  `notifikasi_wali` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `santri_id` (`santri_id`),
  CONSTRAINT `ehealth_records_ibfk_1` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `fcm_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `token` varchar(512) NOT NULL,
  `audience_type` enum('wali','staff','kiai') NOT NULL,
  `wali_santri_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `device_label` varchar(120) DEFAULT NULL,
  `categories_json` text DEFAULT NULL COMMENT 'JSON array kategori aktif',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_seen_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_fcm_token` (`token`(191)),
  KEY `idx_fcm_wali` (`wali_santri_id`),
  KEY `idx_fcm_user` (`user_id`),
  KEY `idx_fcm_audience` (`audience_type`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `hijri_mappings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nama_bulan` varchar(40) NOT NULL COMMENT 'Contoh: Ramadan, Syawal',
  `tahun_hijriah` smallint(5) unsigned NOT NULL COMMENT 'Contoh: 1447',
  `tanggal_masehi_awal_bulan` date NOT NULL COMMENT 'Tanggal 1 Masehi untuk bulan Hijriyah ini',
  `total_hari` tinyint(3) unsigned NOT NULL DEFAULT 30 COMMENT '29 atau 30 hari',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_hijri_tahun_bulan` (`tahun_hijriah`,`nama_bulan`),
  KEY `idx_hijri_awal_masehi` (`tanggal_masehi_awal_bulan`),
  KEY `idx_hijri_tahun` (`tahun_hijriah`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ikhtibar_jawaban` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sesi_id` int(11) NOT NULL,
  `soal_id` int(11) NOT NULL,
  `jawaban_santri` text DEFAULT NULL,
  `benar` tinyint(1) DEFAULT NULL,
  `nilai_esai` decimal(6,2) DEFAULT NULL,
  `catatan_pembimbing` varchar(500) DEFAULT NULL,
  `nilai_otomatis` decimal(6,2) DEFAULT NULL,
  `detail_kriteria_json` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ikhtibar_jawab` (`sesi_id`,`soal_id`),
  KEY `idx_ikhtibar_jawab_sesi` (`sesi_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ikhtibar_kriteria_penilaian` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `kode` varchar(40) NOT NULL,
  `label` varchar(120) NOT NULL,
  `bobot_persen` decimal(5,2) NOT NULL DEFAULT 25.00,
  `urutan` smallint(6) NOT NULL DEFAULT 0,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ikhtibar_kriteria_kode` (`kode`),
  KEY `idx_ikhtibar_kriteria_aktif` (`is_aktif`,`urutan`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ikhtibar_sesi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tugas_id` int(11) NOT NULL,
  `santri_id` int(11) NOT NULL,
  `urutan_soal_json` text DEFAULT NULL,
  `waktu_mulai` datetime DEFAULT NULL,
  `waktu_selesai` datetime DEFAULT NULL,
  `durasi_menit` int(11) NOT NULL DEFAULT 0,
  `status` enum('menunggu','berjalan','selesai','habis_waktu') NOT NULL DEFAULT 'menunggu',
  `skor_pg` decimal(6,2) DEFAULT NULL,
  `skor_esai` decimal(6,2) DEFAULT NULL,
  `nilai_total` decimal(6,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `draf_pin_hash` varchar(255) DEFAULT NULL,
  `draf_disimpan_at` datetime DEFAULT NULL,
  `urutan_opsi_json` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ikhtibar_sesi` (`tugas_id`,`santri_id`),
  KEY `idx_ikhtibar_sesi_santri` (`santri_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ikhtibar_soal` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tugas_id` int(11) NOT NULL,
  `jenis` enum('PG','ESAI') NOT NULL,
  `nomor` int(11) NOT NULL,
  `teks_soal` text NOT NULL,
  `opsi_a` varchar(500) DEFAULT NULL,
  `opsi_b` varchar(500) DEFAULT NULL,
  `opsi_c` varchar(500) DEFAULT NULL,
  `opsi_d` varchar(500) DEFAULT NULL,
  `opsi_e` varchar(500) DEFAULT NULL,
  `kunci_jawaban` varchar(500) DEFAULT NULL,
  `bobot_nilai` decimal(6,2) NOT NULL DEFAULT 100.00,
  `pg_jumlah_opsi` tinyint(4) DEFAULT 4,
  PRIMARY KEY (`id`),
  KEY `idx_ikhtibar_soal_tugas` (`tugas_id`,`jenis`,`nomor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ikhtibar_tugas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `judul` varchar(200) NOT NULL,
  `tanggal` date NOT NULL,
  `hari_ke` tinyint(4) DEFAULT NULL COMMENT '1=Senin..7=Minggu',
  `durasi_menit` int(11) NOT NULL DEFAULT 60,
  `pakai_token` tinyint(1) NOT NULL DEFAULT 0,
  `token_hash` varchar(255) DEFAULT NULL,
  `token_plain` varchar(20) DEFAULT NULL,
  `status` enum('draft','published','closed') NOT NULL DEFAULT 'draft',
  `jumlah_pg` int(11) NOT NULL DEFAULT 0,
  `jumlah_esai` int(11) NOT NULL DEFAULT 0,
  `filter_tingkatan` varchar(80) DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `sumber` varchar(20) NOT NULL DEFAULT 'IKHTIBAR',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `kegiatan_id` int(11) DEFAULT NULL,
  `jadwal_kegiatan_id` int(11) DEFAULT NULL,
  `mapel_label` varchar(200) DEFAULT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `pkpps_jadwal_id` int(11) DEFAULT NULL,
  `pkpps_tingkatan_id` int(11) DEFAULT NULL,
  `pembimbing_nama` varchar(200) DEFAULT NULL,
  `nilai_dipublikasikan` tinyint(1) NOT NULL DEFAULT 0,
  `nilai_dipublikasikan_at` datetime DEFAULT NULL,
  `nilai_dipublikasikan_by` int(11) DEFAULT NULL,
  `draf_akses_pin_hash` varchar(255) DEFAULT NULL,
  `draf_akses_pin_plain` varchar(20) DEFAULT NULL,
  `kelompok_label` varchar(200) DEFAULT NULL,
  `urutan_kelompok` smallint(6) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_ikhtibar_tugas_tgl` (`tanggal`,`status`),
  KEY `idx_ikhtibar_tugas_user` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventaris_barang` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode` varchar(64) NOT NULL,
  `nama` varchar(160) NOT NULL,
  `nama_label` varchar(160) DEFAULT NULL,
  `kategori` varchar(40) NOT NULL DEFAULT 'Lainnya',
  `lokasi` varchar(160) DEFAULT NULL,
  `merk` varchar(120) DEFAULT NULL,
  `keterangan` varchar(500) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `satuan` varchar(40) NOT NULL DEFAULT 'unit',
  `kondisi` varchar(40) NOT NULL DEFAULT 'Baik',
  `status_kelengkapan` varchar(40) NOT NULL DEFAULT 'Lengkap',
  `catatan_kekurangan` varchar(500) DEFAULT NULL,
  `penanggung_jawab` varchar(120) DEFAULT NULL,
  `asal_barang` varchar(160) DEFAULT NULL,
  `status_barang` varchar(40) NOT NULL DEFAULT 'Tersedia',
  `tanggal_cek` date DEFAULT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `kode_lokasi` varchar(16) DEFAULT NULL,
  `kode_kategori` varchar(16) DEFAULT NULL,
  `nomor_urut` varchar(8) DEFAULT NULL,
  `kode_induk` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventaris_barang_kode` (`kode`),
  KEY `idx_inventaris_barang_nama` (`nama`),
  KEY `idx_inventaris_barang_status` (`status_kelengkapan`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventaris_barang_cek` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `barang_id` int(11) NOT NULL,
  `kondisi` varchar(40) NOT NULL,
  `status_kelengkapan` varchar(40) NOT NULL,
  `catatan` varchar(500) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `nama_petugas` varchar(120) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `komponen_json` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_inventaris_cek_barang` (`barang_id`),
  CONSTRAINT `fk_inventaris_cek_barang` FOREIGN KEY (`barang_id`) REFERENCES `inventaris_barang` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventaris_barang_komponen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `barang_id` int(11) NOT NULL,
  `nama` varchar(160) NOT NULL,
  `status` varchar(40) NOT NULL DEFAULT 'Lengkap',
  `catatan` varchar(255) DEFAULT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_inventaris_komponen_barang` (`barang_id`),
  CONSTRAINT `fk_inventaris_komponen_barang` FOREIGN KEY (`barang_id`) REFERENCES `inventaris_barang` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `jadwal_kegiatan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kegiatan_id` int(11) NOT NULL,
  `tingkatan` varchar(50) NOT NULL,
  `hari_ke` tinyint(4) NOT NULL COMMENT '1=Senin ... 7=Minggu',
  `jam_mulai` time NOT NULL,
  `jam_selesai` time NOT NULL,
  `tempat` varchar(255) DEFAULT NULL,
  `pembimbing_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kegiatan_id` (`kegiatan_id`),
  CONSTRAINT `jadwal_kegiatan_ibfk_1` FOREIGN KEY (`kegiatan_id`) REFERENCES `kegiatan` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kamar` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kamar` varchar(100) NOT NULL,
  `kapasitas` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kegiatan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kegiatan` varchar(120) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `kategori_kegiatan` varchar(20) NOT NULL DEFAULT 'TAALIM',
  `payroll_kriteria` enum('BERAT','SEDANG','RINGAN','KHUSUS') NOT NULL DEFAULT 'RINGAN',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kelas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kelas` varchar(100) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kelas_keuangan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode` varchar(40) NOT NULL,
  `nama_tampilan` varchar(120) NOT NULL,
  `tarif_keuangan_tier` varchar(20) NOT NULL DEFAULT 'wustho',
  `urutan` int(11) NOT NULL DEFAULT 0,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_kelas_keuangan_kode` (`kode`)
) ENGINE=InnoDB AUTO_INCREMENT=121 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kelas_ruangan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_ruangan` varchar(120) NOT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `keterangan` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kelas_ruangan_nama` (`nama_ruangan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_akun` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `jenis_akun` enum('KAS','BANK','E-WALLET') NOT NULL DEFAULT 'KAS',
  `nama_akun` varchar(120) NOT NULL,
  `nama_bank` varchar(120) DEFAULT NULL,
  `no_rekening` varchar(80) DEFAULT NULL,
  `atas_nama` varchar(120) DEFAULT NULL,
  `opening_balance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_alokasi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_komponen` varchar(120) NOT NULL,
  `kategori` varchar(80) NOT NULL,
  `jenis_dana` enum('SYAHRIYAH','AWAL_TAHUN','MAKAN') NOT NULL DEFAULT 'SYAHRIYAH',
  `persen` decimal(6,2) NOT NULL DEFAULT 0.00,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_gaji_pembimbing` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pembimbing_id` int(11) NOT NULL,
  `periode_mode` enum('MASEHI','HIJRIYAH') NOT NULL DEFAULT 'MASEHI',
  `periode_label` varchar(30) NOT NULL,
  `bulan` tinyint(4) NOT NULL,
  `tahun` smallint(6) NOT NULL,
  `total_jam` decimal(8,2) NOT NULL DEFAULT 0.00,
  `tarif_per_jam` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_bayar` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_hak` decimal(12,2) NOT NULL DEFAULT 0.00,
  `sisa_dana_umum` decimal(12,2) NOT NULL DEFAULT 0.00,
  `tanggal_bayar` date NOT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `kitab_breakdown_json` text DEFAULT NULL,
  `pengeluaran_id` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_gaji_pembimbing_periode` (`pembimbing_id`,`periode_mode`,`tahun`,`bulan`),
  KEY `idx_gaji_pembimbing_periode` (`pembimbing_id`,`tahun`,`bulan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_pemasukan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tanggal` date NOT NULL,
  `sumber` varchar(120) NOT NULL,
  `dari_pihak` varchar(150) DEFAULT NULL,
  `metode_bayar` enum('KAS','TRANSFER') NOT NULL DEFAULT 'KAS',
  `akun_id` int(11) DEFAULT NULL,
  `no_bukti` varchar(120) DEFAULT NULL,
  `nominal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `keterangan` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_keu_pemasukan_tanggal` (`tanggal`),
  KEY `idx_keu_pemasukan_akun` (`akun_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_pembayaran` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `jenis_periode` enum('BULANAN','AWAL_TAHUN') NOT NULL DEFAULT 'BULANAN',
  `tahun_ajaran_mulai` int(11) NOT NULL,
  `tahun_ajaran_selesai` int(11) NOT NULL,
  `bulan_tagihan` tinyint(4) DEFAULT NULL,
  `kalender_hijriyah` varchar(7) DEFAULT NULL,
  `tanggal_bayar` date NOT NULL,
  `total_nominal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `keterangan` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `metode_bayar` enum('KAS','TRANSFER','MIDTRANS') NOT NULL DEFAULT 'KAS',
  `akun_id` int(11) DEFAULT NULL,
  `no_referensi` varchar(100) DEFAULT NULL,
  `status_lunas` enum('LUNAS','CICILAN') NOT NULL DEFAULT 'LUNAS',
  PRIMARY KEY (`id`),
  KEY `idx_kp_santri` (`santri_id`),
  KEY `idx_kp_tanggal` (`tanggal_bayar`),
  KEY `idx_keu_bayar_kalender_h` (`kalender_hijriyah`),
  KEY `idx_keu_bayar_tanggal` (`tanggal_bayar`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_pembayaran_audit` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pembayaran_id` int(11) DEFAULT NULL,
  `aksi` enum('UPDATE','DELETE') NOT NULL,
  `data_sebelum` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data_sebelum`)),
  `data_sesudah` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`data_sesudah`)),
  `alasan` text NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_nama` varchar(120) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_kpa_pembayaran` (`pembayaran_id`),
  KEY `idx_kpa_created` (`created_at`),
  KEY `idx_kpa_aksi` (`aksi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_pembayaran_detail` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pembayaran_id` int(11) NOT NULL,
  `pos_slug` varchar(80) NOT NULL,
  `pos_nama` varchar(120) NOT NULL,
  `nominal` decimal(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_kpd_pembayaran` (`pembayaran_id`),
  KEY `idx_keu_detail_pos_slug` (`pos_slug`),
  CONSTRAINT `fk_kpd_pembayaran` FOREIGN KEY (`pembayaran_id`) REFERENCES `keuangan_pembayaran` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_pengeluaran` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tanggal` date NOT NULL,
  `penanggung_jawab` varchar(120) NOT NULL,
  `pos` varchar(120) NOT NULL,
  `alokasi_nama` varchar(120) DEFAULT NULL,
  `metode_keluar` enum('KAS','TRANSFER') NOT NULL DEFAULT 'KAS',
  `akun_id` int(11) DEFAULT NULL,
  `no_bukti` varchar(120) DEFAULT NULL,
  `nominal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `keterangan` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_kpeng_tanggal` (`tanggal`),
  KEY `idx_keu_pengeluaran_tanggal` (`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_santri_opsional` (
  `santri_id` int(10) unsigned NOT NULL,
  `slug` varchar(20) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `nominal` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`santri_id`,`slug`),
  KEY `idx_slug_aktif` (`slug`,`aktif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_santri_syahriyah_potongan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `persen` decimal(5,2) NOT NULL DEFAULT 0.00,
  `keterangan` varchar(255) NOT NULL DEFAULT '',
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_santri_potongan` (`santri_id`),
  KEY `idx_potongan_aktif` (`is_aktif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_syahriyah_potongan_jeda` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `tahun_ajaran_mulai` int(11) NOT NULL,
  `tahun_ajaran_selesai` int(11) NOT NULL,
  `bulan_tagihan` tinyint(4) NOT NULL,
  `keterangan` varchar(255) NOT NULL DEFAULT '',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_jeda_bulan` (`santri_id`,`tahun_ajaran_mulai`,`tahun_ajaran_selesai`,`bulan_tagihan`),
  KEY `idx_jeda_santri` (`santri_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_tagihan_khusus` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `kategori` varchar(40) NOT NULL DEFAULT 'lainnya',
  `judul` varchar(200) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `nominal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `nominal_dibayar` decimal(12,2) NOT NULL DEFAULT 0.00,
  `tanggal_tagihan` date NOT NULL,
  `status` enum('tertunda','lunas','batal') NOT NULL DEFAULT 'tertunda',
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `alokasi_nama` varchar(150) DEFAULT NULL,
  `pengeluaran_id` int(11) DEFAULT NULL,
  `pembayaran_id` int(11) DEFAULT NULL,
  `wa_notified_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tkh_santri` (`santri_id`),
  KEY `idx_tkh_status` (`status`),
  KEY `idx_tkh_tanggal` (`tanggal_tagihan`),
  KEY `idx_tkh_pengeluaran` (`pengeluaran_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_talangan_internal` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pos_pemberi_slug` varchar(80) NOT NULL,
  `pos_pemberi_nama` varchar(150) NOT NULL,
  `pos_penerima_slug` varchar(80) NOT NULL,
  `pos_penerima_nama` varchar(150) NOT NULL,
  `nominal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `alasan` text DEFAULT NULL,
  `status` enum('AKTIF','LUNAS') NOT NULL DEFAULT 'AKTIF',
  `tanggal_pinjam` date NOT NULL,
  `tanggal_lunas` date DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_talangan_status` (`status`),
  KEY `idx_talangan_pemberi` (`pos_pemberi_slug`,`status`),
  KEY `idx_talangan_penerima` (`pos_penerima_slug`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keuangan_tarif_bulanan` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tahun_ajaran_mulai` smallint(5) unsigned NOT NULL,
  `tahun_ajaran_selesai` smallint(5) unsigned NOT NULL,
  `bulan_tagihan` tinyint(3) unsigned NOT NULL,
  `pos_slug` varchar(32) NOT NULL,
  `tier` enum('muadalah','wustho','ulya') NOT NULL,
  `nominal` int(10) unsigned NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tarif_bulan` (`tahun_ajaran_mulai`,`tahun_ajaran_selesai`,`bulan_tagihan`,`pos_slug`,`tier`),
  KEY `idx_ta_bulan` (`tahun_ajaran_mulai`,`tahun_ajaran_selesai`,`bulan_tagihan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_attempt` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL,
  `username_norm` varchar(100) NOT NULL DEFAULT '',
  `attempted_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_login_attempt_ip_time` (`ip`,`attempted_at`),
  KEY `idx_login_attempt_user_time` (`username_norm`,`attempted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `munawib` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(120) NOT NULL,
  `nip` varchar(40) DEFAULT NULL,
  `qr` varchar(120) DEFAULT NULL,
  `no_wa` varchar(30) DEFAULT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_munawib_nip` (`nip`),
  UNIQUE KEY `uk_munawib_qr` (`qr`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `munawib_penugasan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pembimbing_id` int(11) NOT NULL,
  `munawib_id` int(11) NOT NULL,
  `jadwal_kegiatan_id` int(11) DEFAULT NULL,
  `kegiatan_id` int(11) DEFAULT NULL,
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date NOT NULL,
  `alasan` text DEFAULT NULL,
  `status` enum('AKTIF','SELESAI','BATAL') NOT NULL DEFAULT 'AKTIF',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mp_pembimbing` (`pembimbing_id`),
  KEY `idx_mp_munawib` (`munawib_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `operasional_audit_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `modul` varchar(40) NOT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `aksi` enum('CREATE','UPDATE','DELETE') NOT NULL,
  `data_sebelum` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data_sebelum`)),
  `data_sesudah` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`data_sesudah`)),
  `alasan` text NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_nama` varchar(120) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_oal_modul` (`modul`),
  KEY `idx_oal_entity` (`modul`,`entity_id`),
  KEY `idx_oal_created` (`created_at`),
  KEY `idx_oal_aksi` (`aksi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pembayaran` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `tanggal_bayar` date NOT NULL,
  `jumlah` decimal(12,2) NOT NULL DEFAULT 0.00,
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_pembayaran_santri` (`santri_id`),
  CONSTRAINT `fk_pembayaran_santri` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pembayaran_edit_token` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `token_plain` varchar(40) NOT NULL,
  `label` varchar(160) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `expires_at` datetime DEFAULT NULL,
  `redeemed_by` int(11) DEFAULT NULL,
  `redeemed_at` datetime DEFAULT NULL,
  `session_id` varchar(128) DEFAULT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `status` enum('aktif','dipakai','habis','batal') NOT NULL DEFAULT 'aktif',
  `catatan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_plain` (`token_plain`),
  KEY `idx_pet_status` (`status`),
  KEY `idx_pet_session` (`session_id`),
  KEY `idx_pet_redeemed_by` (`redeemed_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pembimbing` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `qr` varchar(120) DEFAULT NULL,
  `nip` varchar(40) NOT NULL,
  `nama_pembimbing` varchar(120) NOT NULL,
  `no_wa` varchar(30) DEFAULT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `gaji_pokok` decimal(12,2) NOT NULL DEFAULT 0.00,
  `tarif_kriteria` enum('BERAT','SEDANG','RINGAN','KHUSUS') NOT NULL DEFAULT 'RINGAN',
  PRIMARY KEY (`id`),
  UNIQUE KEY `nip` (`nip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `perizinan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date NOT NULL,
  `alasan` text NOT NULL,
  `pemberi_izin` varchar(100) NOT NULL,
  `penandatangan_pengasuh` varchar(100) NOT NULL,
  `jenis_izin` enum('SAKIT','KELUAR','TUGAS','PULANG') NOT NULL DEFAULT 'KELUAR',
  `jam_mulai` time DEFAULT NULL,
  `jam_selesai` time DEFAULT NULL,
  `durasi_jam` decimal(5,2) DEFAULT NULL,
  `status_izin` enum('IZIN','KEMBALI') NOT NULL DEFAULT 'IZIN',
  `approval_status` enum('PENDING','DISETUJUI','DITOLAK') NOT NULL DEFAULT 'PENDING',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `rejected_reason` varchar(255) DEFAULT NULL,
  `qr_token` varchar(120) DEFAULT NULL,
  `waktu_keluar` datetime DEFAULT NULL,
  `grace_menit` int(11) NOT NULL DEFAULT 15,
  `poin_pelanggaran` int(11) NOT NULL DEFAULT 0,
  `waktu_kembali` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `nomor_surat` varchar(180) DEFAULT NULL,
  `rombongan_id` int(10) unsigned DEFAULT NULL,
  `rombongan_kembali` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `santri_id` (`santri_id`),
  CONSTRAINT `perizinan_ibfk_1` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `perizinan_pembimbing` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pembimbing_id` int(11) NOT NULL,
  `jenis_izin` enum('SAKIT','KELUAR','TUGAS','PULANG') NOT NULL DEFAULT 'KELUAR',
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date NOT NULL,
  `jam_mulai` time DEFAULT NULL,
  `jam_selesai` time DEFAULT NULL,
  `durasi_jam` decimal(5,2) DEFAULT NULL,
  `alasan` text NOT NULL,
  `status_izin` enum('IZIN','KEMBALI') NOT NULL DEFAULT 'IZIN',
  `waktu_kembali` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `kegiatan_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pembimbing_id` (`pembimbing_id`),
  CONSTRAINT `perizinan_pembimbing_ibfk_1` FOREIGN KEY (`pembimbing_id`) REFERENCES `pembimbing` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `perizinan_rombongan_meta` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `jenis_izin` varchar(20) NOT NULL DEFAULT 'KELUAR',
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date NOT NULL,
  `jam_mulai` time DEFAULT NULL,
  `jam_selesai` time DEFAULT NULL,
  `durasi_jam` decimal(5,2) DEFAULT NULL,
  `alasan` text NOT NULL,
  `pemberi_izin` varchar(100) NOT NULL,
  `penandatangan_pengasuh` varchar(100) NOT NULL,
  `approval_status` enum('PENDING','DISETUJUI','DITOLAK') NOT NULL DEFAULT 'PENDING',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `rejected_reason` varchar(255) DEFAULT NULL,
  `qr_token` varchar(120) DEFAULT NULL,
  `waktu_keluar` datetime DEFAULT NULL,
  `grace_menit` int(11) NOT NULL DEFAULT 15,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pkpps_jadwal` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pkpps_tingkatan_id` int(10) unsigned NOT NULL,
  `kegiatan_id` int(10) unsigned NOT NULL,
  `hari_ke` tinyint(4) NOT NULL DEFAULT 0,
  `jam_mulai` time NOT NULL,
  `jam_selesai` time NOT NULL,
  `pembimbing_id` int(10) unsigned DEFAULT NULL,
  `tempat` varchar(255) DEFAULT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pkpps_jadwal_tingkatan` (`pkpps_tingkatan_id`,`hari_ke`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pkpps_santri` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `santri_id` int(10) unsigned NOT NULL,
  `pkpps_tingkatan_id` int(10) unsigned NOT NULL,
  `tahun_masehi` smallint(5) unsigned DEFAULT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `catatan` varchar(255) NOT NULL DEFAULT '',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pkpps_santri` (`santri_id`),
  KEY `idx_pkpps_tingkatan` (`pkpps_tingkatan_id`,`is_aktif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pkpps_tingkatan` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `urutan` smallint(5) unsigned NOT NULL,
  `kelas_keuangan_id` int(10) unsigned DEFAULT NULL,
  `sub_level` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `nama_tingkatan` varchar(80) NOT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pkpps_tingkatan_urutan` (`urutan`),
  UNIQUE KEY `uniq_pkpps_tingkatan_nama` (`nama_tingkatan`),
  KEY `idx_pkpps_kelas_keu` (`kelas_keuangan_id`,`sub_level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `point_followups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `periode_bulan` tinyint(4) NOT NULL,
  `periode_tahun` smallint(6) NOT NULL,
  `total_poin` int(11) NOT NULL DEFAULT 0,
  `tindakan` varchar(120) NOT NULL,
  `durasi_keterangan` varchar(120) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `status_tindak` enum('BELUM','PROSES','SELESAI') NOT NULL DEFAULT 'BELUM',
  `bukti_tindak` text DEFAULT NULL,
  `handled_by_user_id` int(11) DEFAULT NULL,
  `handled_by_nama` varchar(120) NOT NULL,
  `tanggal_tindak` date NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_followup_periode` (`periode_tahun`,`periode_bulan`),
  KEY `idx_followup_santri` (`santri_id`),
  CONSTRAINT `fk_point_followups_santri` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `point_ledger` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `jenis_perubahan` enum('PLUS','MINUS') NOT NULL DEFAULT 'PLUS',
  `point_delta` int(11) NOT NULL,
  `point_base` int(11) DEFAULT NULL,
  `peringan_id` int(11) DEFAULT NULL,
  `pemberat_id` int(11) DEFAULT NULL,
  `rule_id` int(11) DEFAULT NULL,
  `sumber_data` varchar(40) NOT NULL DEFAULT 'MANUAL',
  `reference_presensi_id` int(11) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_point_source_ref` (`sumber_data`,`reference_presensi_id`),
  KEY `idx_point_santri_tanggal` (`santri_id`,`tanggal`),
  KEY `fk_point_ledger_rule` (`rule_id`),
  CONSTRAINT `fk_point_ledger_rule` FOREIGN KEY (`rule_id`) REFERENCES `point_rules` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_point_ledger_santri` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `point_pemberat` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode` varchar(20) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `efek_persen` int(11) NOT NULL DEFAULT 0,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode` (`kode`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `point_peringan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode` varchar(20) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `efek_persen` int(11) NOT NULL DEFAULT 0,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode` (`kode`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `point_rules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_rule` varchar(40) NOT NULL,
  `kategori` varchar(80) NOT NULL,
  `nama_rule` varchar(150) NOT NULL,
  `bobot_poin` int(11) NOT NULL DEFAULT 0,
  `jenis_rule` enum('PLUS','MINUS') NOT NULL DEFAULT 'PLUS',
  `contoh_pelanggaran` text DEFAULT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode_rule` (`kode_rule`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `point_sanctions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ambang_poin` int(11) NOT NULL,
  `tindakan` text NOT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `presensi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `kegiatan_id` int(11) DEFAULT NULL,
  `jadwal_kegiatan_id` int(11) DEFAULT NULL,
  `tanggal_presensi` date NOT NULL,
  `jam_presensi` time NOT NULL,
  `status_presensi` enum('HADIR','ALPA','IZIN','SAKIT') NOT NULL DEFAULT 'HADIR',
  `kalender_hijriyah` varchar(20) DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_presensi_santri_tgl_keg` (`santri_id`,`tanggal_presensi`,`kegiatan_id`),
  CONSTRAINT `presensi_ibfk_1` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `presensi_munawib` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `munawib_id` int(11) NOT NULL,
  `penugasan_id` int(11) DEFAULT NULL,
  `kegiatan_id` int(11) DEFAULT NULL,
  `tanggal` date NOT NULL,
  `jam` time NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pm_munawib_tgl` (`munawib_id`,`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `presensi_musyawarah` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rapat_id` int(11) NOT NULL,
  `pengurus_id` int(11) NOT NULL,
  `status` enum('HADIR','IZIN','ALPA') NOT NULL DEFAULT 'HADIR',
  `tanggal` date NOT NULL,
  `jam` time DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_presensi_musyawarah` (`rapat_id`,`pengurus_id`),
  KEY `idx_presensi_musyawarah_tanggal` (`tanggal`),
  KEY `fk_presensi_musyawarah_pengurus` (`pengurus_id`),
  CONSTRAINT `fk_presensi_musyawarah_pengurus` FOREIGN KEY (`pengurus_id`) REFERENCES `yayasan_pengurus` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_presensi_musyawarah_rapat` FOREIGN KEY (`rapat_id`) REFERENCES `yayasan_rapat` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `presensi_pembimbing` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pembimbing_id` int(11) NOT NULL,
  `kegiatan_id` int(11) DEFAULT NULL,
  `tanggal` date NOT NULL,
  `jam` time NOT NULL,
  `jenis_scan` enum('DATANG','PULANG') NOT NULL DEFAULT 'DATANG',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `pembimbing_id` (`pembimbing_id`),
  CONSTRAINT `presensi_pembimbing_ibfk_1` FOREIGN KEY (`pembimbing_id`) REFERENCES `pembimbing` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `push_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `audience_type` varchar(20) DEFAULT NULL,
  `target_ref` varchar(80) DEFAULT NULL,
  `category` varchar(50) DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `body` text DEFAULT NULL,
  `data_json` text DEFAULT NULL,
  `tokens_targeted` int(11) NOT NULL DEFAULT 0,
  `tokens_success` int(11) NOT NULL DEFAULT 0,
  `is_success` tinyint(1) NOT NULL DEFAULT 0,
  `response_text` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_push_logs_cat` (`category`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `santri` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nis` varchar(30) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `jenis_kelamin` enum('Laki-laki','Perempuan') NOT NULL,
  `alamat` text DEFAULT NULL,
  `kelas_id` int(11) DEFAULT NULL,
  `kamar_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `no_wa_wali` varchar(30) DEFAULT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `nik` varchar(40) DEFAULT NULL,
  `tempat_lahir_kab` varchar(120) DEFAULT NULL,
  `tanggal_lahir` varchar(20) DEFAULT NULL,
  `bulan_lahir` varchar(20) DEFAULT NULL,
  `tahun_lahir` varchar(10) DEFAULT NULL,
  `jumlah_saudara` varchar(10) DEFAULT NULL,
  `anak_ke` varchar(10) DEFAULT NULL,
  `hobi` varchar(120) DEFAULT NULL,
  `cita_cita` varchar(120) DEFAULT NULL,
  `dusun` varchar(120) DEFAULT NULL,
  `rt_rw` varchar(30) DEFAULT NULL,
  `desa_kelurahan` varchar(120) DEFAULT NULL,
  `kecamatan` varchar(120) DEFAULT NULL,
  `kabupaten` varchar(120) DEFAULT NULL,
  `propinsi` varchar(120) DEFAULT NULL,
  `nama_ayah` varchar(120) DEFAULT NULL,
  `pekerjaan_ayah` varchar(120) DEFAULT NULL,
  `no_kontak_ayah` varchar(30) DEFAULT NULL,
  `nama_ibu` varchar(120) DEFAULT NULL,
  `pekerjaan_ibu` varchar(120) DEFAULT NULL,
  `no_kontak_ibu` varchar(30) DEFAULT NULL,
  `nama_kafil` varchar(120) DEFAULT NULL,
  `status_kafil` varchar(80) DEFAULT NULL,
  `pekerjaan_kafil` varchar(120) DEFAULT NULL,
  `no_kontak_kafil` varchar(30) DEFAULT NULL,
  `pendidikan_diniyyah_terakhir` text DEFAULT NULL,
  `pendidikan_formal_terakhir` text DEFAULT NULL,
  `kitab_yang_pernah_dikaji` text DEFAULT NULL,
  `keluhan_sakit` text DEFAULT NULL,
  `pengobatan` text DEFAULT NULL,
  `tanggal_masuk` date DEFAULT NULL,
  `alasan_mondok` text DEFAULT NULL,
  `atas_keinginan` text DEFAULT NULL,
  `mengapa_nailul` text DEFAULT NULL,
  `wali_portal_pin_hash` varchar(255) DEFAULT NULL,
  `wali_santri_id` int(11) DEFAULT NULL,
  `nama_santri` varchar(100) DEFAULT NULL,
  `tingkatan` varchar(80) DEFAULT NULL,
  `qr` varchar(120) DEFAULT NULL,
  `kategori_kelas` varchar(80) DEFAULT NULL,
  `status_santri` varchar(20) NOT NULL DEFAULT 'AKTIF',
  `alasan_keluar` text DEFAULT NULL,
  `tanggal_keluar` date DEFAULT NULL,
  `nama_kamar` varchar(120) DEFAULT NULL,
  `no_ranjang` varchar(80) DEFAULT NULL,
  `keluar_kategori` varchar(40) DEFAULT NULL,
  `keluar_settled_at` datetime DEFAULT NULL,
  `nomor_surat_keluar` varchar(180) DEFAULT NULL,
  `nomor_surat_tanggungan` varchar(180) DEFAULT NULL,
  `keluar_ringkasan_keuangan` text DEFAULT NULL,
  `santri_portal_pin_hash` varchar(255) DEFAULT NULL,
  `asrama_ranjang_id` int(11) DEFAULT NULL,
  `kelas_ruangan_id` int(11) DEFAULT NULL,
  `foto_profil` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nis` (`nis`),
  KEY `fk_santri_kelas` (`kelas_id`),
  KEY `fk_santri_kamar` (`kamar_id`),
  KEY `idx_santri_wali_santri` (`wali_santri_id`),
  KEY `fk_santri_asrama_ranjang` (`asrama_ranjang_id`),
  CONSTRAINT `fk_santri_asrama_ranjang` FOREIGN KEY (`asrama_ranjang_id`) REFERENCES `asrama_ranjang` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_santri_kamar` FOREIGN KEY (`kamar_id`) REFERENCES `kamar` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_santri_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `santri_penepian_keaktifan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `alasan` varchar(500) NOT NULL,
  `catatan_internal` text DEFAULT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_penepian_santri` (`santri_id`,`is_aktif`),
  KEY `idx_penepian_rentang` (`tanggal_mulai`,`tanggal_selesai`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `santri_riwayat_asrama` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `gedung` varchar(120) NOT NULL DEFAULT 'Asrama',
  `nama_kamar` varchar(120) NOT NULL,
  `no_ranjang` varchar(80) DEFAULT NULL,
  `tahun_ajaran_mulai` smallint(6) DEFAULT NULL,
  `tahun_ajaran_selesai` smallint(6) DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sra_santri` (`santri_id`,`tahun_ajaran_mulai`),
  CONSTRAINT `fk_sra_santri` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `santri_riwayat_domisili` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `jenis_domisili` enum('MENGAJI','KHIDMAH') NOT NULL DEFAULT 'MENGAJI',
  `gedung` varchar(120) NOT NULL DEFAULT 'Asrama',
  `nama_kamar` varchar(120) NOT NULL,
  `no_ranjang` varchar(80) DEFAULT NULL,
  `tahun_ajaran_mulai` smallint(6) DEFAULT NULL,
  `tahun_ajaran_selesai` smallint(6) DEFAULT NULL,
  `tanggal_mulai` date DEFAULT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_srd_santri_jenis` (`santri_id`,`jenis_domisili`,`tahun_ajaran_mulai`),
  CONSTRAINT `fk_srd_santri` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `santri_riwayat_hidmah` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `jenis_peran` enum('HIDMAH','PENGURUS_SANTRI','PEMBANTU_USAHA') NOT NULL DEFAULT 'HIDMAH',
  `nama_hidmah` varchar(200) NOT NULL,
  `tahun_ajaran_mulai` smallint(6) NOT NULL,
  `tahun_ajaran_selesai` smallint(6) DEFAULT NULL,
  `tanggal_mulai` date DEFAULT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_srh_santri` (`santri_id`,`tahun_ajaran_mulai`),
  CONSTRAINT `fk_srh_santri` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `santri_riwayat_tingkatan` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `tahun_ajaran_mulai` smallint(6) NOT NULL,
  `tahun_ajaran_selesai` smallint(6) NOT NULL,
  `tingkatan` varchar(80) NOT NULL,
  `kategori_kelas` varchar(80) DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `wali_kelas` varchar(120) DEFAULT NULL,
  `status_akademik` varchar(30) DEFAULT 'BERJALAN',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_santri_ta` (`santri_id`,`tahun_ajaran_mulai`,`tahun_ajaran_selesai`),
  KEY `idx_srt_santri` (`santri_id`),
  CONSTRAINT `fk_srt_santri` FOREIGN KEY (`santri_id`) REFERENCES `santri` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `santri_tagihan_masuk_riwayat` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `santri_id` int(11) NOT NULL,
  `tahun_ajaran_mulai` int(11) NOT NULL,
  `tahun_ajaran_selesai` int(11) NOT NULL,
  `tanggal_masuk` date NOT NULL,
  `bulan_mulai_tagihan` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `jenis_santri` varchar(10) NOT NULL DEFAULT 'baru',
  `catatan` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_santri_ta_masuk` (`santri_id`,`tahun_ajaran_mulai`),
  KEY `idx_santri` (`santri_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `surat_nomor_cache` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `jenis_kode` varchar(40) NOT NULL,
  `ref_key` varchar(160) NOT NULL,
  `nomor_surat` varchar(180) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_surat_nomor_cache` (`jenis_kode`,`ref_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `surat_nomor_seq` (
  `jenis_kode` varchar(40) NOT NULL,
  `tahun` int(11) NOT NULL,
  `seq_terakhir` int(11) NOT NULL DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`jenis_kode`,`tahun`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tarif_payroll_pembimbing` (
  `kriteria` enum('BERAT','SEDANG','RINGAN','KHUSUS') NOT NULL,
  `nominal_per_jam` decimal(12,2) NOT NULL DEFAULT 0.00,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`kriteria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tingkatan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_tingkatan` varchar(80) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `urutan` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama_tingkatan` (`nama_tingkatan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_access_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `permission_key` varchar(80) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_permission` (`user_id`,`permission_key`),
  CONSTRAINT `fk_user_access_permissions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=55 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `role` enum('admin','pengurus','petugas_absensi','pembimbing','kiai','petugas_koperasi') NOT NULL DEFAULT 'pengurus',
  `is_super_admin` tinyint(1) NOT NULL DEFAULT 0,
  `foto_profil` varchar(255) DEFAULT NULL,
  `jenis_kelamin` enum('Laki-laki','Perempuan') DEFAULT NULL,
  `no_wa` varchar(32) DEFAULT NULL,
  `koperasi_id` tinyint(3) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `wa_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `target_phone` varchar(30) NOT NULL,
  `message` text NOT NULL,
  `response_text` text DEFAULT NULL,
  `is_success` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `wali_santri` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(120) NOT NULL,
  `no_wa` varchar(40) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `nomor_id` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_wali_santri_nomor_id` (`nomor_id`),
  KEY `idx_wali_santri_user` (`user_id`),
  CONSTRAINT `fk_wali_santri_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `yayasan_notulen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rapat_id` int(11) NOT NULL,
  `judul` varchar(200) DEFAULT NULL,
  `isi` longtext DEFAULT NULL,
  `ringkasan` text DEFAULT NULL,
  `keputusan` text DEFAULT NULL,
  `tindak_lanjut` text DEFAULT NULL,
  `hadir` text DEFAULT NULL,
  `diinput_oleh` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_yayasan_notulen_rapat` (`rapat_id`),
  CONSTRAINT `fk_yayasan_notulen_rapat` FOREIGN KEY (`rapat_id`) REFERENCES `yayasan_rapat` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `yayasan_pengurus` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(120) NOT NULL,
  `jabatan` varchar(80) NOT NULL DEFAULT 'Anggota',
  `no_wa` varchar(30) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `qr` varchar(60) DEFAULT NULL,
  `kategori` enum('YAYASAN','LEMBAGA') NOT NULL DEFAULT 'YAYASAN',
  `lembaga_nama` varchar(120) DEFAULT NULL,
  `periode_mulai` date DEFAULT NULL,
  `periode_selesai` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_yayasan_pengurus_qr` (`qr`),
  KEY `idx_yayasan_pengurus_aktif` (`is_aktif`),
  KEY `idx_yayasan_pengurus_urutan` (`urutan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `yayasan_rapat` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nomor_rapat` varchar(40) DEFAULT NULL,
  `judul` varchar(200) NOT NULL,
  `tanggal_rapat` date NOT NULL,
  `waktu_mulai` time DEFAULT NULL,
  `waktu_selesai` time DEFAULT NULL,
  `lokasi` varchar(120) DEFAULT NULL,
  `jenis` enum('RUTIN','INSIDENTAL','MUSYAWARAH','LAIN') NOT NULL DEFAULT 'RUTIN',
  `status` enum('DRAFT','SELESAI') NOT NULL DEFAULT 'DRAFT',
  `agenda_ringkas` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `presensi_scan` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_yayasan_rapat_tanggal` (`tanggal_rapat`),
  KEY `idx_yayasan_rapat_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `yayasan_rapat_undangan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rapat_id` int(11) NOT NULL,
  `jabatan` varchar(80) NOT NULL,
  `kategori` enum('YAYASAN','LEMBAGA','SEMUA') NOT NULL DEFAULT 'YAYASAN',
  `wajib_scan` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rapat_jabatan` (`rapat_id`,`jabatan`,`kategori`),
  KEY `idx_rapat_undangan_rapat` (`rapat_id`),
  CONSTRAINT `fk_rapat_undangan_rapat` FOREIGN KEY (`rapat_id`) REFERENCES `yayasan_rapat` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

