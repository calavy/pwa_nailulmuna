<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';
if (!function_exists('table_exists')) {
    require_once dirname(__DIR__) . '/config/database.php';
}

/**
 * Alur izin sakit wali (berobat / rehat) di belakang saklar izin_sakit_wali.
 * Belum dipanggil dari halaman mana pun. Saat saklar mati, fungsi tulis
 * menolak mengubah data sehingga perilaku sakit yang sekarang tetap sama.
 */

function izin_sakit_wali_aktif(PDO $pdo): bool
{
    return trim((string) app_setting($pdo, 'izin_sakit_wali', '0')) === '1';
}

function izin_sakit_siap(PDO $pdo): bool
{
    if (!table_exists($pdo, 'rekomendasi_kesehatan') || !table_exists($pdo, 'app_settings')) {
        return false;
    }

    foreach (['macam', 'hari_sementara', 'kontrol_berikutnya', 'berkas_nama', 'berkas_simpanan', 'berkas_mime', 'berkas_ukuran', 'penanda_alpa'] as $kolom) {
        if (!column_exists($pdo, 'rekomendasi_kesehatan', $kolom)) {
            return false;
        }
    }

    return true;
}

function izin_sakit_boleh_dipakai(PDO $pdo): bool
{
    return izin_sakit_wali_aktif($pdo) && izin_sakit_siap($pdo);
}

function izin_sakit_macam_berobat(): string
{
    return 'berobat';
}

function izin_sakit_macam_rehat(): string
{
    return 'rehat';
}

/** @return list<string> */
function izin_sakit_macam_daftar(): array
{
    return [izin_sakit_macam_berobat(), izin_sakit_macam_rehat()];
}

function izin_sakit_macam_normalize(string $macam): string
{
    $nilai = strtolower(trim($macam));

    return in_array($nilai, izin_sakit_macam_daftar(), true) ? $nilai : '';
}

function izin_sakit_macam_sah(string $macam): bool
{
    return izin_sakit_macam_normalize($macam) !== '';
}

/** Hari bawaan bila rekomendasi dokter tidak menyebut lama rehat. */
function izin_sakit_hari_sementara_bawaan(): int
{
    return 3;
}

/** Rehat lebih dari ambang ini masuk putusan pengasuh. */
function izin_sakit_ambang_pengasuh_hari(): int
{
    return 7;
}

function izin_sakit_teks_penanda_alpa(): string
{
    return 'melewati syarat alpa: sakit';
}

/**
 * Berobat selalu 1 hari. Rehat memakai hari rekomendasi, atau 3 bila kosong.
 */
function izin_sakit_hari_untuk(string $macam, ?int $hariDariRekomendasi): int
{
    if (izin_sakit_macam_normalize($macam) === izin_sakit_macam_berobat()) {
        return 1;
    }
    $hari = (int) ($hariDariRekomendasi ?? 0);

    return $hari > 0 ? $hari : izin_sakit_hari_sementara_bawaan();
}

function izin_sakit_perlu_putusan_pengasuh(string $macam, int $hari): bool
{
    return izin_sakit_macam_normalize($macam) === izin_sakit_macam_rehat()
        && $hari > izin_sakit_ambang_pengasuh_hari();
}

/**
 * Penanda hanya untuk rehat yang gagal syarat alpa. Berobat tidak ditahan alpa
 * dan tidak mendapat penanda.
 */
function izin_sakit_penanda_untuk(string $macam, bool $gagalSyaratAlpa): string
{
    if (izin_sakit_macam_normalize($macam) !== izin_sakit_macam_rehat() || !$gagalSyaratAlpa) {
        return '';
    }

    return izin_sakit_teks_penanda_alpa();
}

/**
 * Tahap setelah sie kesehatan mengesahkan: selesai, atau pengasuh bila rehat > 7.
 *
 * @return 'selesai'|'pengasuh'|''
 */
function izin_sakit_tahap_setelah_sahkan(string $macam, int $hari): string
{
    if (!izin_sakit_macam_sah($macam)) {
        return '';
    }
    if (izin_sakit_perlu_putusan_pengasuh($macam, $hari)) {
        return 'pengasuh';
    }

    return 'selesai';
}

/**
 * Susun isi rekomendasi tanpa menulis database.
 *
 * @return array{
 *   ok:bool,
 *   pesan:string,
 *   macam:string,
 *   hari_sementara:int,
 *   kontrol_berikutnya:?string,
 *   penanda_alpa:string,
 *   perlu_berobat_keluar:int,
 *   perlu_putusan_pengasuh:bool,
 *   tahap_setelah:string,
 *   status_rekomendasi:string
 * }
 */
function izin_sakit_susun_rekomendasi(
    string $macam,
    ?int $hariDariRekomendasi = null,
    bool $gagalSyaratAlpa = false,
    ?string $kontrolBerikutnya = null
): array {
    $kosong = [
        'ok' => false,
        'pesan' => 'Macam rekomendasi tidak sah.',
        'macam' => '',
        'hari_sementara' => 0,
        'kontrol_berikutnya' => null,
        'penanda_alpa' => '',
        'perlu_berobat_keluar' => 0,
        'perlu_putusan_pengasuh' => false,
        'tahap_setelah' => '',
        'status_rekomendasi' => 'MENUNGGU',
    ];
    $macam = izin_sakit_macam_normalize($macam);
    if ($macam === '') {
        return $kosong;
    }

    $hari = izin_sakit_hari_untuk($macam, $hariDariRekomendasi);
    $kontrol = null;
    if ($kontrolBerikutnya !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $kontrolBerikutnya)) {
        $kontrol = $kontrolBerikutnya;
    }
    $penanda = izin_sakit_penanda_untuk($macam, $gagalSyaratAlpa);
    $perluPengasuh = izin_sakit_perlu_putusan_pengasuh($macam, $hari);

    return [
        'ok' => true,
        'pesan' => '',
        'macam' => $macam,
        'hari_sementara' => $hari,
        'kontrol_berikutnya' => $kontrol,
        'penanda_alpa' => $penanda,
        'perlu_berobat_keluar' => $macam === izin_sakit_macam_berobat() ? 1 : 0,
        'perlu_putusan_pengasuh' => $perluPengasuh,
        'tahap_setelah' => izin_sakit_tahap_setelah_sahkan($macam, $hari),
        'status_rekomendasi' => 'DISETUJUI',
    ];
}

/**
 * Tulis rekomendasi hanya bila saklar hidup. Saat saklar mati, tidak mengubah baris.
 *
 * @return array{ok:bool,pesan:string,data?:array<string,mixed>}
 */
function izin_sakit_simpan_rekomendasi(
    PDO $pdo,
    int $perizinanId,
    string $macam,
    int $petugasUserId,
    string $petugasNama,
    ?int $hariDariRekomendasi = null,
    bool $gagalSyaratAlpa = false,
    ?string $kontrolBerikutnya = null,
    string $catatan = ''
): array {
    if ($perizinanId <= 0) {
        return ['ok' => false, 'pesan' => 'Izin tidak sah.'];
    }
    if (!izin_sakit_wali_aktif($pdo)) {
        return ['ok' => false, 'pesan' => 'Saklar izin sakit wali mati. Perilaku sakit lama tidak diubah.'];
    }
    if (!izin_sakit_siap($pdo)) {
        return ['ok' => false, 'pesan' => 'Skema rekomendasi sakit belum siap. Jalankan migrasi 003.'];
    }

    $susun = izin_sakit_susun_rekomendasi($macam, $hariDariRekomendasi, $gagalSyaratAlpa, $kontrolBerikutnya);
    if (!$susun['ok']) {
        return ['ok' => false, 'pesan' => (string) $susun['pesan']];
    }

    $stmt = $pdo->prepare('
        INSERT INTO rekomendasi_kesehatan (
            perizinan_id, perlu_berobat_keluar, saran_hari, macam, hari_sementara,
            kontrol_berikutnya, penanda_alpa, petugas_user_id, petugas_nama,
            status_rekomendasi, catatan, updated_at
        ) VALUES (
            :perizinan_id, :perlu_berobat_keluar, :saran_hari, :macam, :hari_sementara,
            :kontrol_berikutnya, :penanda_alpa, :petugas_user_id, :petugas_nama,
            :status_rekomendasi, :catatan, NOW()
        )
        ON DUPLICATE KEY UPDATE
            perlu_berobat_keluar = VALUES(perlu_berobat_keluar),
            saran_hari = VALUES(saran_hari),
            macam = VALUES(macam),
            hari_sementara = VALUES(hari_sementara),
            kontrol_berikutnya = VALUES(kontrol_berikutnya),
            penanda_alpa = VALUES(penanda_alpa),
            petugas_user_id = VALUES(petugas_user_id),
            petugas_nama = VALUES(petugas_nama),
            status_rekomendasi = VALUES(status_rekomendasi),
            catatan = VALUES(catatan),
            updated_at = NOW()
    ');
    $stmt->execute([
        'perizinan_id' => $perizinanId,
        'perlu_berobat_keluar' => (int) $susun['perlu_berobat_keluar'],
        'saran_hari' => (int) $susun['hari_sementara'],
        'macam' => (string) $susun['macam'],
        'hari_sementara' => (int) $susun['hari_sementara'],
        'kontrol_berikutnya' => $susun['kontrol_berikutnya'],
        'penanda_alpa' => (string) $susun['penanda_alpa'],
        'petugas_user_id' => $petugasUserId > 0 ? $petugasUserId : null,
        'petugas_nama' => trim($petugasNama),
        'status_rekomendasi' => (string) $susun['status_rekomendasi'],
        'catatan' => mb_substr(trim($catatan), 0, 500),
    ]);

    return [
        'ok' => true,
        'pesan' => 'Rekomendasi kesehatan disimpan.',
        'data' => $susun,
    ];
}
