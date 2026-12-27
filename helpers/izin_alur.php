<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/izin_mode_pantau.php';
require_once __DIR__ . '/perizinan_jenis.php';

function izin_alur_ensure(PDO $pdo): void
{
    require_once __DIR__ . '/perizinan_syari_kategori.php';
    perizinan_syari_kategori_ensure_schema($pdo);
    izin_mode_pantau_ensure($pdo);
    require_once __DIR__ . '/izin_bidang.php';
    izin_bidang_ensure($pdo);
}

/** @return array{id:int,nama:string,role:string} */
function izin_alur_user_sekarang(): array
{
    return [
        'id' => (int) ($_SESSION['user']['id'] ?? 0),
        'nama' => trim((string) ($_SESSION['user']['nama'] ?? $_SESSION['user']['username'] ?? 'Petugas')),
        'role' => strtolower(trim((string) ($_SESSION['user']['role'] ?? ''))),
    ];
}

function izin_alur_hitung_hari(string $tanggalMulai, string $tanggalSelesai): int
{
    $ts1 = strtotime($tanggalMulai);
    $ts2 = strtotime($tanggalSelesai);
    if ($ts1 === false || $ts2 === false || $ts2 < $ts1) {
        return 1;
    }

    return (int) round(($ts2 - $ts1) / 86400) + 1;
}

function izin_alur_keluarga_meninggal(PDO $pdo, string $kategori): bool
{
    $kategori = strtolower(trim($kategori));
    if ($kategori === 'musibah_saudara' || $kategori === izin_darurat_keluarga_meninggal_kode()) {
        return true;
    }
    $daftar = strtolower(trim((string) app_setting($pdo, 'izin_daftar_darurat', '')));
    if ($daftar === '' || $kategori === '') {
        return false;
    }
    $kode = array_map('trim', explode(',', $daftar));

    return in_array($kategori, $kode, true);
}

function izin_alur_perlu_sie_kesehatan(string $kategori, int $hari): bool
{
    return strtolower(trim($kategori)) === 'berobat_santri' || $hari > 1;
}

/**
 * Penolakan otomatis hanya jalan bila saklar hidup dan pasangan ambang
 * keluar/pulang untuk jenis itu siap (max > 0, hari >= 1).
 * Tidak memakai izin_syarat_alpa_jumlah / izin_syarat_alpa_hari.
 */
function izin_alur_tolak_otomatis_siap(PDO $pdo, string $jenisIzin = ''): bool
{
    if (!tolak_otomatis_alpa_aktif($pdo)) {
        return false;
    }
    require_once __DIR__ . '/perizinan_approval.php';
    $jenis = strtoupper(trim($jenisIzin));
    if ($jenis === '' || $jenis === 'SAKIT') {
        return false;
    }
    $cfg = perizinan_alpa_settings($pdo);
    if (!$cfg['enabled']) {
        return false;
    }
    if (in_array($jenis, ['PULANG', 'TUGAS'], true)) {
        return $cfg['pulang_max'] > 0 && $cfg['pulang_hari'] >= 1;
    }

    return $cfg['keluar_max'] > 0 && $cfg['keluar_hari'] >= 1;
}

/**
 * @return array{lolos:bool,jumlah:int,max:int,hari:int,pesan:string}
 */
function izin_alur_cek_alpa(PDO $pdo, int $santriId, string $jenisIzin): array
{
    require_once __DIR__ . '/perizinan_approval.php';
    $kosong = ['lolos' => true, 'jumlah' => 0, 'max' => 0, 'hari' => 0, 'pesan' => ''];
    if ($santriId <= 0) {
        return $kosong;
    }

    // Satu sumber angka: keluar_* / pulang_* lewat perizinan_alpa_cek_approval (SAKIT = tidak dicek).
    $cek = perizinan_alpa_cek_approval($pdo, $santriId, $jenisIzin);
    $subject = !empty($cek['subject']);
    $lolos = !$subject || !empty($cek['allowed']);

    return [
        'lolos' => $lolos,
        'jumlah' => (int) ($cek['alpa_count'] ?? 0),
        'max' => (int) ($cek['max'] ?? 0),
        'hari' => (int) ($cek['hari'] ?? 0),
        'pesan' => (string) ($cek['message'] ?? ''),
    ];
}

function izin_alur_teks_syarat(bool $lolos): string
{
    return $lolos ? 'lolos' : 'tidak lolos';
}

function izin_alur_sql_saring_pengasuh(): string
{
    return " AND (i.tahap_izin IS NULL OR i.tahap_izin = 'pengasuh')"
        . " AND (i.jalur_izin IS NULL OR i.jalur_izin <> 'keluar')";
}

function izin_alur_sql_kolom_pengasuh(): string
{
    return 'i.jalur_izin, i.hari_diajukan, i.melewati_syarat_alpa, i.izin_khusus,'
        . ' i.petugas_nama, i.petugas_saran_hari, i.petugas_catatan, i.alasan_penanda, i.tahap_izin,';
}

/**
 * @return array{tahap:string,ditolak:bool,message:string}
 */
function izin_alur_pulang_setelah_ajukan(
    PDO $pdo,
    int $izinId,
    int $santriId,
    string $kategori,
    string $tanggalMulai,
    string $tanggalSelesai
): array {
    izin_alur_ensure($pdo);
    $hari = max(1, izin_alur_hitung_hari($tanggalMulai, $tanggalSelesai));
    $darurat = izin_alur_keluarga_meninggal($pdo, $kategori);
    $berobat = strtolower(trim($kategori)) === 'berobat_santri';
    $kesehatan = $berobat || $hari > 1;
    $khusus = $kesehatan ? 1 : 0;
    $alpa = izin_alur_cek_alpa($pdo, $santriId, perizinan_jenis_syari_kode());
    $melewati = $alpa['lolos'] ? 0 : 1;

    if (!$darurat && !$berobat && !$alpa['lolos'] && izin_alur_tolak_otomatis_siap($pdo, perizinan_jenis_syari_kode())) {
        $alasan = $alpa['pesan'] !== '' ? $alpa['pesan'] : 'Tidak lolos syarat alpa.';
        izin_alur_tolak($pdo, $izinId, $alasan, $melewati);
        izin_alur_kabari_wali_ditolak($pdo, $santriId, $alasan);

        return [
            'tahap' => 'selesai',
            'ditolak' => true,
            'message' => 'Permohonan ditolak karena tidak lolos syarat alpa. Pemberitahuan beserta alasannya dikirim ke wali.',
        ];
    }

    $tahap = $darurat ? 'pengasuh' : 'petugas';

    $pdo->prepare('
        UPDATE perizinan
           SET jalur_izin = "pulang",
               tahap_izin = :tahap,
               hari_diajukan = :hari,
               izin_khusus = :khusus,
               melewati_syarat_alpa = :melewati,
               alasan_penanda = :penanda
         WHERE id = :id
    ')->execute([
        'tahap' => $tahap,
        'hari' => $hari,
        'khusus' => $khusus,
        'melewati' => $melewati,
        'penanda' => $melewati === 1 ? ($alpa['pesan'] !== '' ? mb_substr($alpa['pesan'], 0, 255) : 'Tidak lolos syarat alpa') : null,
        'id' => $izinId,
    ]);

    if ($tahap === 'pengasuh') {
        $pesan = 'Jalur darurat: permohonan langsung menunggu keputusan Pengasuh.';
    } elseif ($khusus === 1) {
        $pesan = 'Permohonan lebih dari satu hari menjadi izin khusus. Setelah saringan petugas, Koordinator Kesehatan yang menangani.';
    } else {
        $pesan = 'Permohonan menunggu saringan petugas, lalu Koordinator Ketertiban. Petugas tidak dapat melewati syarat alpa.';
    }

    require_once __DIR__ . '/izin_tahap_notif.php';
    izin_tahap_setelah_masuk($pdo, $izinId);

    return ['tahap' => $tahap, 'ditolak' => false, 'message' => $pesan];
}

function izin_alur_tolak(PDO $pdo, int $izinId, string $alasan, int $melewati = 1): void
{
    izin_alur_ensure($pdo);
    $alasan = trim($alasan);
    if ($alasan === '') {
        $alasan = 'Ditolak';
    }
    if (mb_strlen($alasan) > 255) {
        $alasan = mb_substr($alasan, 0, 255);
    }
    $pdo->prepare('
        UPDATE perizinan
           SET approval_status = "DITOLAK",
               rejected_reason = :alasan,
               alasan_penanda = :penanda,
               status_izin = "KEMBALI",
               waktu_kembali = NOW(),
               tahap_izin = "selesai",
               melewati_syarat_alpa = :melewati
         WHERE id = :id
           AND approval_status = "PENDING"
    ')->execute([
        'alasan' => $alasan,
        'penanda' => $alasan,
        'melewati' => $melewati ? 1 : 0,
        'id' => $izinId,
    ]);
}

function izin_alur_kabari_wali_ditolak(PDO $pdo, int $santriId, string $alasan): void
{
    if ($santriId <= 0) {
        return;
    }
    require_once __DIR__ . '/santri_wa.php';
    require_once __DIR__ . '/wa_otomatis.php';
    $nomor = santri_resolve_no_wa_wali($pdo, $santriId);
    if ($nomor === '') {
        return;
    }
    $format = trim((string) app_setting($pdo, 'izin_format_pesan_wali', ''));
    $pesan = $format !== ''
        ? str_replace(['{alasan}', '{reason}'], $alasan, $format)
        : "Permohonan izin ditolak.\nAlasan: " . $alasan;
    try {
        wa_otomatis_send_once($pdo, $nomor, $pesan);
    } catch (Throwable $e) {
        error_log('[izin_alur] kabar wali: ' . $e->getMessage());
    }
}

function izin_alur_hari_dalam_jadwal_belanja(PDO $pdo, string $tanggal): bool
{
    $raw = strtolower(trim((string) app_setting($pdo, 'izin_jadwal_belanja', '')));
    if ($raw === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        return false;
    }
    $map = [
        'sunday' => 'minggu',
        'monday' => 'senin',
        'tuesday' => 'selasa',
        'wednesday' => 'rabu',
        'thursday' => 'kamis',
        'friday' => 'jumat',
        'saturday' => 'sabtu',
    ];
    $nama = $map[strtolower(date('l', strtotime($tanggal)))] ?? '';
    if ($nama === '') {
        return false;
    }
    $mentah = preg_replace('/[^a-z,]+/', ' ', $raw) ?? $raw;
    $potong = preg_split('/[\s,]+/', trim($mentah)) ?: [];

    return in_array($nama, $potong, true);
}

function izin_alur_boleh_alasan_khusus(): bool
{
    $role = izin_alur_user_sekarang()['role'];

    return in_array($role, ['petugas_absensi', 'admin'], true) || (function_exists('is_super_admin') && is_super_admin());
}

/**
 * @param list<int> $santriIds
 * @return array{ok:bool,message:string,izin_ids?:list<int>}
 */
function izin_alur_ajukan_keluar(PDO $pdo, array $santriIds, array $post, int $userId): array
{
    require_once __DIR__ . '/perizinan_approval.php';
    perizinan_approval_ensure_schema($pdo);
    izin_alur_ensure($pdo);
    require_once __DIR__ . '/santri_operasional.php';
    $jenis = strtolower(trim((string) ($post['keluar_jenis'] ?? '')));
    $jenisMap = [
        'tugas_kelas' => 'Tugas kelas',
        'tugas_pondok' => 'Tugas pondok',
        'keperluan_pribadi' => 'Keperluan pribadi',
    ];
    if (!isset($jenisMap[$jenis])) {
        return ['ok' => false, 'message' => 'Pilih jenis izin keluar: tugas kelas, tugas pondok, atau keperluan pribadi.'];
    }
    $pj = trim((string) ($post['penanggung_jawab'] ?? ''));
    if ($pj === '') {
        return ['ok' => false, 'message' => 'Penanggung jawab wajib diisi. Contoh: pengurus yang mengawal santri keluar asrama.'];
    }
    if (mb_strlen($pj) > 120) {
        $pj = mb_substr($pj, 0, 120);
    }
    $santriIds = array_values(array_unique(array_filter(array_map('intval', $santriIds), static fn(int $id): bool => $id > 0)));
    if ($santriIds === []) {
        return ['ok' => false, 'message' => 'Pilih santri yang diajukan.'];
    }
    $alasanKhusus = trim((string) ($post['alasan_khusus'] ?? ''));
    $tglMulai = trim((string) ($post['tanggal_mulai'] ?? date('Y-m-d')));
    $tglSelesai = trim((string) ($post['tanggal_selesai'] ?? $tglMulai));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglMulai) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglSelesai)) {
        return ['ok' => false, 'message' => 'Tanggal izin tidak valid.'];
    }
    if ($jenis === 'keperluan_pribadi') {
        if (count($santriIds) < 2) {
            return ['ok' => false, 'message' => 'Keperluan pribadi harus berombongan (minimal 2 santri) dan dikawal 1 pengurus.'];
        }
        $diJadwal = izin_alur_hari_dalam_jadwal_belanja($pdo, $tglMulai);
        if (!$diJadwal) {
            if (!izin_alur_boleh_alasan_khusus()) {
                return ['ok' => false, 'message' => 'Di luar jadwal belanja, keperluan pribadi hanya dapat diajukan petugas dengan alasan khusus.'];
            }
            if (mb_strlen($alasanKhusus) < 10) {
                return ['ok' => false, 'message' => 'Di luar jadwal, alasan khusus wajib diisi (minimal 10 karakter).'];
            }
        }
    }
    $alasan = trim((string) ($post['alasan'] ?? ''));
    if ($alasan === '') {
        $alasan = $jenisMap[$jenis];
    }
    $tujuan = trim((string) ($post['tujuan'] ?? ''));
    if ($tujuan === '') {
        return ['ok' => false, 'message' => 'Tujuan keluar asrama wajib diisi.'];
    }
    $jamMulai = trim((string) ($post['jam_mulai'] ?? '08:00'));
    $jamSelesai = trim((string) ($post['jam_selesai'] ?? '16:00'));
    $hari = max(1, izin_alur_hitung_hari($tglMulai, $tglSelesai));
    $grup = count($santriIds) > 1 ? bin2hex(random_bytes(8)) : '';
    $pengasuh = trim((string) app_setting($pdo, 'nama_pengasuh', 'Pengasuh Pondok'));
    $grace = (int) app_setting($pdo, 'grace_period_menit', '15');
    $aktif = santri_sql_aktif_only('s');
    $cek = $pdo->prepare('SELECT 1 FROM santri s WHERE s.id = :id AND ' . $aktif . ' LIMIT 1');
    foreach ($santriIds as $sid) {
        $cek->execute(['id' => $sid]);
        if (!$cek->fetchColumn()) {
            return ['ok' => false, 'message' => 'Ada santri yang tidak aktif. Periksa kembali pilihan santri.'];
        }
    }

    $ids = [];
    $ditolak = 0;
    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare('
            INSERT INTO perizinan (
                santri_id, jenis_izin, tanggal_mulai, tanggal_selesai, jam_mulai, jam_selesai,
                alasan, tujuan, pemberi_izin, penandatangan_pengasuh, status_izin, approval_status, grace_menit, pengajuan_sumber
            ) VALUES (
                :sid, "KELUAR", :t1, :t2, :j1, :j2,
                :alasan, :tujuan, :pj, :pengasuh, "IZIN", "PENDING", :grace, "admin"
            )
        ');
        foreach ($santriIds as $sid) {
            $ins->execute([
                'sid' => $sid,
                't1' => $tglMulai,
                't2' => $tglSelesai,
                'j1' => $jamMulai,
                'j2' => $jamSelesai,
                'alasan' => $alasan,
                'tujuan' => $tujuan,
                'pj' => $pj,
                'pengasuh' => $pengasuh,
                'grace' => $grace,
            ]);
            $izinId = (int) $pdo->lastInsertId();
            $alpa = izin_alur_cek_alpa($pdo, $sid, 'KELUAR');
            $melewati = $alpa['lolos'] ? 0 : 1;
            $tolak = !$alpa['lolos'] && izin_alur_tolak_otomatis_siap($pdo, 'KELUAR');
            $pdo->prepare('
                UPDATE perizinan
                   SET jalur_izin = "keluar",
                       keluar_jenis = :jenis,
                       keluar_grup = :grup,
                       penanggung_jawab_izin = :pj,
                       tahap_izin = :tahap,
                       hari_diajukan = :hari,
                       melewati_syarat_alpa = :melewati,
                       alasan_penanda = :penanda,
                       alasan_khusus = :khusus
                 WHERE id = :id
            ')->execute([
                'jenis' => $jenis,
                'grup' => $grup !== '' ? $grup : null,
                'pj' => $pj,
                'tahap' => $tolak ? 'selesai' : 'petugas',
                'hari' => $hari,
                'melewati' => $melewati,
                'penanda' => $melewati === 1 ? mb_substr($alpa['pesan'] !== '' ? $alpa['pesan'] : 'Tidak lolos syarat alpa', 0, 255) : null,
                'khusus' => $alasanKhusus !== '' ? mb_substr($alasanKhusus, 0, 500) : null,
                'id' => $izinId,
            ]);
            if ($tolak) {
                $alasanTolak = $alpa['pesan'] !== '' ? $alpa['pesan'] : 'Tidak lolos syarat alpa.';
                izin_alur_tolak($pdo, $izinId, $alasanTolak, 1);
                izin_alur_kabari_wali_ditolak($pdo, $sid, $alasanTolak);
                $ditolak++;
            }
            $ids[] = $izinId;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return ['ok' => false, 'message' => 'Gagal menyimpan izin keluar: ' . $e->getMessage()];
    }

    require_once __DIR__ . '/izin_tahap_notif.php';
    foreach ($ids as $izinBaruId) {
        $stTahap = $pdo->prepare('SELECT tahap_izin, approval_status FROM perizinan WHERE id = :id LIMIT 1');
        $stTahap->execute(['id' => (int) $izinBaruId]);
        $rowTahap = $stTahap->fetch(PDO::FETCH_ASSOC) ?: [];
        if (strtoupper((string) ($rowTahap['approval_status'] ?? '')) === 'PENDING') {
            izin_tahap_setelah_masuk($pdo, (int) $izinBaruId);
        }
    }

    $menunggu = count($ids) - $ditolak;
    $pesan = $menunggu > 0
        ? $menunggu . ' izin keluar menunggu saringan petugas. Pengasuh hanya menerima ringkasan, tidak menyetujui satu per satu.'
        : 'Semua pengajuan ditolak karena tidak lolos syarat alpa. Wali sudah diberi tahu alasannya.';
    if ($ditolak > 0 && $menunggu > 0) {
        $pesan .= ' ' . $ditolak . ' santri ditolak otomatis karena tidak lolos syarat alpa.';
    }

    return ['ok' => true, 'message' => $pesan, 'izin_ids' => $ids];
}

/**
 * @return list<array<string, mixed>>
 */
function izin_alur_saringan_list(PDO $pdo, int $limit = 80): array
{
    izin_alur_ensure($pdo);
    if (!table_exists($pdo, 'perizinan') || !table_exists($pdo, 'santri')) {
        return [];
    }
    require_once __DIR__ . '/santri_operasional.php';
    $aktif = santri_sql_aktif_only('s');
    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $limit = max(1, min(200, $limit));
    $st = $pdo->query('
        SELECT i.id, i.santri_id, i.jenis_izin, i.syari_kategori, i.jalur_izin, i.keluar_jenis, i.keluar_grup,
               i.penanggung_jawab_izin, i.hari_diajukan, i.izin_khusus, i.melewati_syarat_alpa, i.alasan_penanda,
               i.alasan_khusus, i.tanggal_mulai, i.tanggal_selesai, i.jam_mulai, i.jam_selesai, i.alasan, i.tujuan,
               s.' . $nameCol . ' AS nama_santri, s.nis, s.tingkatan
        FROM perizinan i
        INNER JOIN santri s ON s.id = i.santri_id AND ' . $aktif . '
        WHERE i.approval_status = "PENDING"
          AND i.tahap_izin = "petugas"
        ORDER BY COALESCE(i.keluar_grup, i.id) DESC, i.id DESC
        LIMIT ' . $limit);

    return $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function izin_alur_boleh_teruskan(array $row): bool
{
    $lolos = (int) ($row['melewati_syarat_alpa'] ?? 0) !== 1;
    if ($lolos) {
        return true;
    }
    if ((string) ($row['jalur_izin'] ?? '') !== 'pulang') {
        return false;
    }

    return strtolower(trim((string) ($row['syari_kategori'] ?? ''))) === 'berobat_santri';
}

/**
 * @return array{ok:bool,message:string}
 */
function izin_alur_petugas_teruskan(PDO $pdo, int $izinId, int $saranHari, string $catatan): array
{
    izin_alur_ensure($pdo);
    $user = izin_alur_user_sekarang();
    if ($izinId <= 0 || $user['id'] <= 0) {
        return ['ok' => false, 'message' => 'Data tidak valid.'];
    }
    $st = $pdo->prepare('
        SELECT id, santri_id, jenis_izin, syari_kategori, jalur_izin, izin_khusus, melewati_syarat_alpa,
               tanggal_mulai, tanggal_selesai, jam_mulai, jam_selesai, alasan, tujuan, approval_status, tahap_izin
        FROM perizinan
        WHERE id = :id
        LIMIT 1
    ');
    $st->execute(['id' => $izinId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row) || strtoupper((string) ($row['approval_status'] ?? '')) !== 'PENDING') {
        return ['ok' => false, 'message' => 'Permohonan tidak menunggu saringan.'];
    }
    if ((string) ($row['tahap_izin'] ?? '') !== 'petugas') {
        return ['ok' => false, 'message' => 'Permohonan ini tidak ada di saringan petugas.'];
    }
    require_once __DIR__ . '/user_kerabat_santri.php';
    if (user_kerabat_santri_terkait($pdo, (int) $user['id'], (int) ($row['santri_id'] ?? 0))) {
        return ['ok' => false, 'message' => user_kerabat_pesan_kunci()];
    }
    if ((string) ($row['jalur_izin'] ?? '') === 'keluar') {
        return izin_alur_petugas_loloskan_keluar($pdo, $row, $catatan);
    }
    if (!izin_alur_boleh_teruskan($row)) {
        return ['ok' => false, 'message' => 'Petugas tidak dapat melewati syarat alpa. Tolak permohonan ini.'];
    }
    $khusus = (int) ($row['izin_khusus'] ?? 0) === 1;
    if ($khusus && ($saranHari < 1 || $saranHari > 30)) {
        return ['ok' => false, 'message' => 'Izin khusus wajib berisi rekomendasi hari dari Koordinator/A\'wan Kesehatan (1–30).'];
    }
    if ($saranHari < 1) {
        $saranHari = max(1, (int) izin_alur_hitung_hari((string) $row['tanggal_mulai'], (string) $row['tanggal_selesai']));
    }
    $catatan = mb_substr(trim($catatan), 0, 500);
    $pdo->prepare('
        UPDATE perizinan
           SET petugas_user_id = :uid,
               petugas_nama = :nama,
               petugas_saran_hari = :hari,
               petugas_catatan = :catatan
         WHERE id = :id
           AND approval_status = "PENDING"
    ')->execute([
        'uid' => $user['id'],
        'nama' => mb_substr($user['nama'], 0, 120),
        'hari' => $saranHari,
        'catatan' => $catatan !== '' ? $catatan : null,
        'id' => $izinId,
    ]);
    if ($khusus) {
        try {
            $pdo->prepare('
                INSERT INTO rekomendasi_kesehatan (
                    perizinan_id, perlu_berobat_keluar, saran_hari, petugas_user_id, petugas_nama, status_rekomendasi, catatan
                ) VALUES (
                    :id, :berobat, :hari, :uid, :nama, "DISETUJUI", :catatan
                )
                ON DUPLICATE KEY UPDATE
                    saran_hari = VALUES(saran_hari),
                    petugas_user_id = VALUES(petugas_user_id),
                    petugas_nama = VALUES(petugas_nama),
                    status_rekomendasi = "DISETUJUI",
                    catatan = VALUES(catatan),
                    updated_at = NOW()
            ')->execute([
                'id' => $izinId,
                'berobat' => strtolower((string) ($row['syari_kategori'] ?? '')) === 'berobat_santri' ? 1 : 0,
                'hari' => $saranHari,
                'uid' => $user['id'],
                'nama' => mb_substr($user['nama'], 0, 120),
                'catatan' => $catatan,
            ]);
        } catch (Throwable $e) {
            error_log('[izin_alur] rekomendasi: ' . $e->getMessage());
        }
    }

    require_once __DIR__ . '/izin_bidang.php';
    $jenis = (string) ($row['jenis_izin'] ?? perizinan_jenis_syari_kode());
    $kategori = (string) ($row['syari_kategori'] ?? '');
    $darurat = izin_alur_keluarga_meninggal($pdo, $kategori);
    $antrian = izin_bidang_antrikan($pdo, $izinId, $jenis, $darurat, (string) ($row['keluar_jenis'] ?? ''));

    require_once __DIR__ . '/santri_operasional.php';
    require_once __DIR__ . '/push_events.php';
    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $info = $pdo->prepare('SELECT ' . $nameCol . ' AS nama_santri, nis FROM santri WHERE id = :id LIMIT 1');
    $info->execute(['id' => (int) ($row['santri_id'] ?? 0)]);
    $santri = $info->fetch(PDO::FETCH_ASSOC) ?: [];
    try {
        perizinan_push_setelah_pengajuan(
            $pdo,
            (string) ($santri['nama_santri'] ?? '-'),
            (string) ($santri['nis'] ?? ''),
            $jenis,
            (string) ($row['tanggal_mulai'] ?? ''),
            (string) ($row['tanggal_selesai'] ?? ''),
            [
                'izin_id' => $izinId,
                'alasan' => (string) ($row['alasan'] ?? ''),
                'tujuan' => (string) ($row['tujuan'] ?? ''),
            ],
            'wali'
        );
    } catch (Throwable $e) {
        error_log('[izin_alur] kabar bidang: ' . $e->getMessage());
    }

    return ['ok' => true, 'message' => 'Saringan petugas selesai. ' . $antrian['message']];
}

/**
 * @param array<string, mixed> $row
 * @return array{ok:bool,message:string}
 */
function izin_alur_petugas_loloskan_keluar(PDO $pdo, array $row, string $catatan): array
{
    require_once __DIR__ . '/perizinan_approval.php';
    $user = izin_alur_user_sekarang();
    $grup = trim((string) ($row['keluar_grup'] ?? ''));
    $ids = [(int) ($row['id'] ?? 0)];
    require_once __DIR__ . '/user_kerabat_santri.php';
    if ($grup !== '') {
        $st = $pdo->prepare('
            SELECT id, santri_id, melewati_syarat_alpa
            FROM perizinan
            WHERE keluar_grup = :grup AND approval_status = "PENDING" AND tahap_izin = "petugas"
        ');
        $st->execute(['grup' => $grup]);
        $ids = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $anggota) {
            if ((int) ($anggota['melewati_syarat_alpa'] ?? 0) === 1) {
                return ['ok' => false, 'message' => 'Ada anggota rombongan yang tidak lolos syarat alpa. Petugas tidak dapat melewatinya.'];
            }
            if (user_kerabat_santri_terkait($pdo, (int) $user['id'], (int) ($anggota['santri_id'] ?? 0))) {
                return ['ok' => false, 'message' => user_kerabat_pesan_kunci()];
            }
            $ids[] = (int) ($anggota['id'] ?? 0);
        }
    } elseif ((int) ($row['melewati_syarat_alpa'] ?? 0) === 1) {
        return ['ok' => false, 'message' => 'Petugas tidak dapat melewati syarat alpa. Tolak permohonan ini.'];
    }

    $catatan = mb_substr(trim($catatan), 0, 500);
    $jumlah = 0;
    require_once __DIR__ . '/izin_bidang.php';
    foreach ($ids as $izinId) {
        if ($izinId <= 0) {
            continue;
        }
        $pdo->prepare('
            UPDATE perizinan
               SET petugas_user_id = :uid, petugas_nama = :nama, petugas_catatan = :catatan
             WHERE id = :id
        ')->execute([
            'uid' => $user['id'],
            'nama' => mb_substr($user['nama'], 0, 120),
            'catatan' => $catatan !== '' ? $catatan : null,
            'id' => $izinId,
        ]);
        $info = perizinan_fetch_izin_dengan_santri($pdo, $izinId);
        $jenis = (string) ($info['jenis_izin'] ?? 'KELUAR');
        $keluarJenis = (string) ($info['keluar_jenis'] ?? $row['keluar_jenis'] ?? '');
        izin_bidang_antrikan($pdo, $izinId, $jenis, false, $keluarJenis);
        $jumlah++;
    }

    return [
        'ok' => true,
        'message' => $jumlah . ' izin keluar lolos saringan petugas dan menunggu Koordinator Ketertiban'
            . ' Eskalasi berikutnya: Kepala Bidang, Ketua Yayasan, lalu Pengasuh.',
    ];
}

/**
 * @return array{ok:bool,message:string}
 */
function izin_alur_petugas_tolak(PDO $pdo, int $izinId, string $alasan): array
{
    izin_alur_ensure($pdo);
    $user = izin_alur_user_sekarang();
    if ($izinId <= 0) {
        return ['ok' => false, 'message' => 'Data tidak valid.'];
    }
    $st = $pdo->prepare('SELECT id, santri_id, melewati_syarat_alpa, approval_status, tahap_izin FROM perizinan WHERE id = :id LIMIT 1');
    $st->execute(['id' => $izinId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row) || (string) ($row['tahap_izin'] ?? '') !== 'petugas') {
        return ['ok' => false, 'message' => 'Permohonan tidak ada di saringan petugas.'];
    }
    require_once __DIR__ . '/user_kerabat_santri.php';
    if (user_kerabat_santri_terkait($pdo, (int) $user['id'], (int) ($row['santri_id'] ?? 0))) {
        return ['ok' => false, 'message' => user_kerabat_pesan_kunci()];
    }
    $alasan = trim($alasan);
    if ($alasan === '') {
        $alasan = (int) ($row['melewati_syarat_alpa'] ?? 0) === 1
            ? 'Ditolak petugas karena tidak lolos syarat alpa.'
            : 'Ditolak petugas.';
    }
    $pdo->prepare('
        UPDATE perizinan
           SET petugas_user_id = :uid, petugas_nama = :nama
         WHERE id = :id
    ')->execute([
        'uid' => $user['id'],
        'nama' => mb_substr($user['nama'], 0, 120),
        'id' => $izinId,
    ]);
    izin_alur_tolak($pdo, $izinId, $alasan, (int) ($row['melewati_syarat_alpa'] ?? 0) === 1 ? 1 : 0);
    izin_alur_kabari_wali_ditolak($pdo, (int) ($row['santri_id'] ?? 0), $alasan);

    return ['ok' => true, 'message' => 'Permohonan ditolak. Wali menerima alasannya.'];
}

/**
 * @return list<array<string, mixed>>
 */
function izin_alur_ringkasan_keluar(PDO $pdo, int $hari = 7): array
{
    izin_alur_ensure($pdo);
    if (!table_exists($pdo, 'perizinan') || !table_exists($pdo, 'santri')) {
        return [];
    }
    require_once __DIR__ . '/santri_operasional.php';
    $nameCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $hari = max(1, min(30, $hari));
    $st = $pdo->query('
        SELECT i.id, i.keluar_jenis, i.penanggung_jawab_izin, i.hari_diajukan, i.melewati_syarat_alpa,
               i.tanggal_mulai, i.tujuan, i.petugas_nama, s.' . $nameCol . ' AS nama_santri
        FROM perizinan i
        INNER JOIN santri s ON s.id = i.santri_id
        WHERE i.jalur_izin = "keluar"
          AND i.approval_status = "DISETUJUI"
          AND i.tanggal_mulai >= DATE_SUB(CURDATE(), INTERVAL ' . $hari . ' DAY)
        ORDER BY i.tanggal_mulai DESC, i.id DESC
        LIMIT 30
    ');

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * @return list<array<string, mixed>>
 */
function izin_alur_laporan_petugas(PDO $pdo): array
{
    izin_alur_ensure($pdo);
    if (!table_exists($pdo, 'perizinan')) {
        return [];
    }
    $st = $pdo->query('
        SELECT petugas_user_id,
               MAX(petugas_nama) AS petugas_nama,
               COUNT(*) AS jumlah_diajukan,
               SUM(CASE WHEN melewati_syarat_alpa = 1 THEN 1 ELSE 0 END) AS jumlah_melewati,
               ROUND(AVG(COALESCE(hari_disetujui, hari_diajukan, 1)), 1) AS rata_hari
        FROM perizinan
        WHERE petugas_user_id IS NOT NULL
          AND petugas_user_id > 0
        GROUP BY petugas_user_id
        ORDER BY jumlah_diajukan DESC, petugas_user_id ASC
    ');

    return $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

/** @param array<string, mixed> $row */
function izin_alur_jadwal_potong_hari(array $row, int $hari): array
{
    $hari = max(1, min(3, $hari));
    $mulai = trim((string) ($row['tanggal_mulai'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $mulai)) {
        $mulai = date('Y-m-d');
    }
    $selesai = date('Y-m-d', strtotime($mulai . ' +' . ($hari - 1) . ' days'));

    return [
        'tanggal_mulai' => $mulai,
        'tanggal_selesai' => $selesai,
        'jam_mulai' => substr((string) ($row['jam_mulai'] ?? '08:00'), 0, 5) ?: '08:00',
        'jam_selesai' => substr((string) ($row['jam_selesai'] ?? '16:00'), 0, 5) ?: '16:00',
        'durasi_jam' => (float) ($row['durasi_jam'] ?? 0),
    ];
}

function izin_alur_catat_hari_disetujui(PDO $pdo, int $izinId, int $hari): void
{
    if ($izinId <= 0 || $hari <= 0) {
        return;
    }
    izin_alur_ensure($pdo);
    try {
        $pdo->prepare('UPDATE perizinan SET hari_disetujui = :hari, tahap_izin = "selesai" WHERE id = :id')
            ->execute(['hari' => $hari, 'id' => $izinId]);
    } catch (Throwable $e) {
        error_log('[izin_alur] hari disetujui: ' . $e->getMessage());
    }
}

function izin_alur_label_keluar(string $kode): string
{
    return match ($kode) {
        'tugas_kelas' => 'Tugas kelas',
        'tugas_pondok' => 'Tugas pondok',
        'keperluan_pribadi' => 'Keperluan pribadi',
        default => $kode !== '' ? $kode : 'Keluar asrama',
    };
}
