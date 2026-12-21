<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';
if (!function_exists('table_exists')) {
    require_once dirname(__DIR__) . '/config/database.php';
}

/**
 * Sesi presensi per baris jadwal dan tanggal.
 * Sudah dipakai rekap (presensi_apply_status_efektif_rows), pagar ALPA, cron penutup jendela,
 * rekap PKPPS, dan presensi/alpha.php. Semuanya hanya berlaku saat saklar presensi_jendela_wajib hidup.
 * Satu-satunya penulis ALPA di berkas ini adalah sesi_presensi_tulis_alpa_sesi_ditutup (sesi "ditutup").
 * Penutup batas hanya mengubah status sesi.
 */

function sesi_presensi_jendela_wajib(PDO $pdo): bool
{
    return trim((string) app_setting($pdo, 'presensi_jendela_wajib', '0')) === '1';
}

/**
 * Fragmen SQL kondisi ALPA yang sah dihitung (bukan orphan / "tidak tercatat").
 * Saat saklar jendela mati: status_presensi = ALPA biasa.
 * Saat hidup: hanya ALPA yang punya sesi kegiatan berstatus ditutup.
 *
 * @param string $pAlias Alias tabel presensi, atau '' bila kolom tanpa prefix.
 */
function presensi_sql_kondisi_alpa_sah(PDO $pdo, string $pAlias = 'p'): string
{
    $prefix = $pAlias === '' ? '' : rtrim($pAlias, '.') . '.';
    $col = $prefix . 'status_presensi = "ALPA"';
    if (!sesi_presensi_jendela_wajib($pdo) || !table_exists($pdo, 'sesi_presensi')) {
        return $col;
    }

    return '(' . $col . ' AND EXISTS (
        SELECT 1 FROM sesi_presensi s_alpa_sah
        WHERE s_alpa_sah.status = "ditutup"
          AND s_alpa_sah.tanggal = ' . $prefix . 'tanggal_presensi
          AND s_alpa_sah.kegiatan_id = ' . $prefix . 'kegiatan_id
          AND ' . $prefix . 'kegiatan_id IS NOT NULL
    ))';
}

function sesi_presensi_siap(PDO $pdo): bool
{
    return table_exists($pdo, 'sesi_presensi')
        && table_exists($pdo, 'jadwal_kegiatan')
        && column_exists($pdo, 'jadwal_kegiatan', 'petugas_user_id');
}

/**
 * Tambah kolom INT NULL ke jadwal_kegiatan bila belum ada. Idempotent.
 */
function sesi_presensi_ensure_jadwal_int_column(PDO $pdo, string $column): void
{
    if (!table_exists($pdo, 'jadwal_kegiatan') || $column === '') {
        return;
    }
    if (column_exists($pdo, 'jadwal_kegiatan', $column)) {
        return;
    }
    $col = preg_replace('/[^a-z0-9_]/i', '', $column) ?? '';
    if ($col === '' || $col !== $column) {
        return;
    }
    try {
        $pdo->exec('ALTER TABLE jadwal_kegiatan ADD COLUMN IF NOT EXISTS `' . $col . '` INT NULL');
    } catch (PDOException $e) {
        try {
            $pdo->exec('ALTER TABLE jadwal_kegiatan ADD COLUMN `' . $col . '` INT NULL');
        } catch (PDOException $e2) {
            $m2 = $e2->getMessage();
            if (stripos($m2, 'Duplicate column') !== false || strpos($m2, '1060') !== false) {
                if (function_exists('pondok_schema_columns_forget')) {
                    pondok_schema_columns_forget($pdo, 'jadwal_kegiatan');
                }

                return;
            }
            throw $e2;
        }
    }
    if (function_exists('pondok_schema_columns_forget')) {
        pondok_schema_columns_forget($pdo, 'jadwal_kegiatan');
    }
}

/**
 * Kolom Imam/Petugas Scan (santri) pada slot Jama'ah. Idempotent.
 */
function ensure_jadwal_pembuka_santri_column(PDO $pdo): void
{
    sesi_presensi_ensure_jadwal_int_column($pdo, 'pembuka_santri_id');
}

/**
 * Kolom Petugas 1 & Petugas 2 Jamaah (santri, agar QR kartu bisa membuka sesi). Idempotent.
 */
function ensure_jadwal_petugas_jamaah_santri_columns(PDO $pdo): void
{
    ensure_jadwal_pembuka_santri_column($pdo);
    sesi_presensi_ensure_jadwal_int_column($pdo, 'petugas1_santri_id');
    sesi_presensi_ensure_jadwal_int_column($pdo, 'petugas2_santri_id');
}

/**
 * Validasi santri pembuka sesi Jama'ah (Imam / Petugas Scan).
 *
 * @return array{ok:bool,id:?int,pesan:string}
 */
function sesi_presensi_pembuka_santri_id_sah(PDO $pdo, int $santriId): array
{
    if ($santriId <= 0) {
        return ['ok' => true, 'id' => null, 'pesan' => ''];
    }
    if (!table_exists($pdo, 'santri')) {
        return ['ok' => false, 'id' => null, 'pesan' => 'Tabel santri tidak ada.'];
    }
    $stmt = $pdo->prepare('SELECT id FROM santri WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $santriId]);
    if (!(int) $stmt->fetchColumn()) {
        return ['ok' => false, 'id' => null, 'pesan' => 'Santri pembuka tidak ditemukan.'];
    }

    return ['ok' => true, 'id' => $santriId, 'pesan' => ''];
}

function sesi_presensi_boleh_membuka(string $role, bool $superAdmin = false): bool
{
    if ($superAdmin) {
        return true;
    }

    return in_array(strtolower(trim($role)), ['petugas_absensi', 'pengurus', 'admin'], true);
}

/**
 * Petugas tetap pada jadwal: kosong, atau pengguna dengan peran pembuka.
 *
 * @return array{ok:bool,id:?int,pesan:string}
 */
function sesi_presensi_petugas_id_sah(PDO $pdo, int $userId): array
{
    if ($userId <= 0) {
        return ['ok' => true, 'id' => null, 'pesan' => ''];
    }
    if (!table_exists($pdo, 'users')) {
        return ['ok' => false, 'id' => null, 'pesan' => 'Tabel pengguna tidak ada.'];
    }
    $stmt = $pdo->prepare('SELECT id, role FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return ['ok' => false, 'id' => null, 'pesan' => 'Petugas tetap tidak ditemukan.'];
    }
    if (!sesi_presensi_boleh_membuka((string) ($row['role'] ?? ''), false)) {
        return ['ok' => false, 'id' => null, 'pesan' => 'Petugas tetap harus petugas absensi, pengurus, atau admin.'];
    }

    return ['ok' => true, 'id' => $userId, 'pesan' => ''];
}

/**
 * @return list<array{id:int,nama:string,role:string}>
 */
function sesi_presensi_daftar_petugas(PDO $pdo): array
{
    if (!table_exists($pdo, 'users')) {
        return [];
    }
    $rows = $pdo->query('
        SELECT id, nama, role
        FROM users
        WHERE role IN ("petugas_absensi", "pengurus", "admin")
        ORDER BY role ASC, nama ASC
    ')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $out[] = [
            'id' => $id,
            'nama' => trim((string) ($row['nama'] ?? '')),
            'role' => (string) ($row['role'] ?? ''),
        ];
    }

    return $out;
}

/**
 * Saat saklar hidup: kegiatan santri diambil dari sesi terbuka yang cocok dengan tingkatannya.
 * PKPPS dan kegiatan khusus tidak lewat fungsi ini.
 *
 * @return array{kegiatan:?array<string,mixed>,tolak:string}
 */
function sesi_presensi_cari_scan(PDO $pdo, string $tingkatan, string $tanggal, string $jam): array
{
    $kosong = ['kegiatan' => null, 'tolak' => ''];
    if (!sesi_presensi_siap($pdo) || !sesi_presensi_tanggal_sah($tanggal)) {
        return ['kegiatan' => null, 'tolak' => 'Tabel sesi belum ada. Jalankan migrasi 002.'];
    }
    $stmt = $pdo->prepare('
        SELECT k.id, k.nama_kegiatan,
               COALESCE(k.kategori_kegiatan, "TAALIM") AS kategori_kegiatan,
               j.id AS jadwal_kegiatan_id, j.tingkatan, j.jam_mulai, j.jam_selesai, j.tempat,
               s.batas_tutup, s.dibuka_pada
        FROM sesi_presensi s
        INNER JOIN jadwal_kegiatan j ON j.id = s.jadwal_kegiatan_id
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id AND k.is_active = 1
        WHERE s.tanggal = :tanggal
          AND s.status = "terbuka"
          AND (j.tingkatan = :tingkatan OR j.tingkatan = "Semua Tingkatan")
    ');
    $stmt->execute([
        'tanggal' => $tanggal,
        'tingkatan' => $tingkatan,
    ]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($rows === []) {
        return $kosong;
    }
    $saat = strtotime($tanggal . ' ' . substr(trim($jam), 0, 8));
    $dalam = [];
    $lewat = [];
    foreach ($rows as $row) {
        $batas = strtotime((string) ($row['batas_tutup'] ?? ''));
        if ($saat !== false && $batas !== false && $saat > $batas) {
            $lewat[] = $row;
            continue;
        }
        $dalam[] = $row;
    }
    if ($dalam === []) {
        return ['kegiatan' => null, 'tolak' => 'Sesi melewati batas.'];
    }
    usort($dalam, static function (array $a, array $b) use ($tingkatan, $jam): int {
        $tepatA = strcasecmp(trim((string) ($a['tingkatan'] ?? '')), trim($tingkatan)) === 0 ? 0 : 1;
        $tepatB = strcasecmp(trim((string) ($b['tingkatan'] ?? '')), trim($tingkatan)) === 0 ? 0 : 1;
        if ($tepatA !== $tepatB) {
            return $tepatA <=> $tepatB;
        }
        $slotA = sesi_presensi_jam_di_slot($jam, (string) ($a['jam_mulai'] ?? ''), (string) ($a['jam_selesai'] ?? '')) ? 0 : 1;
        $slotB = sesi_presensi_jam_di_slot($jam, (string) ($b['jam_mulai'] ?? ''), (string) ($b['jam_selesai'] ?? '')) ? 0 : 1;
        if ($slotA !== $slotB) {
            return $slotA <=> $slotB;
        }

        return strcmp((string) ($b['dibuka_pada'] ?? ''), (string) ($a['dibuka_pada'] ?? ''));
    });
    $pilih = $dalam[0];

    return [
        'kegiatan' => [
            'id' => (int) ($pilih['id'] ?? 0),
            'nama_kegiatan' => (string) ($pilih['nama_kegiatan'] ?? ''),
            'kategori_kegiatan' => (string) ($pilih['kategori_kegiatan'] ?? 'TAALIM'),
            'jadwal_kegiatan_id' => (int) ($pilih['jadwal_kegiatan_id'] ?? 0),
            'jam_mulai' => (string) ($pilih['jam_mulai'] ?? ''),
            'jam_selesai' => (string) ($pilih['jam_selesai'] ?? ''),
            'tempat' => (string) ($pilih['tempat'] ?? ''),
        ],
        'tolak' => '',
    ];
}

function sesi_presensi_jam_di_slot(string $jam, string $mulai, string $selesai): bool
{
    $jam = substr(trim($jam), 0, 8);
    $mulai = substr(trim($mulai), 0, 8);
    $selesai = substr(trim($selesai), 0, 8);
    if ($jam === '' || $mulai === '' || $selesai === '') {
        return false;
    }
    if ($selesai >= $mulai) {
        return $jam >= $mulai && $jam <= $selesai;
    }

    return $jam >= $mulai || $jam <= $selesai;
}

/** Zona waktu operasional pondok untuk validasi jam jadwal / buka sesi. */
function sesi_presensi_timezone(): DateTimeZone
{
    return new DateTimeZone('Asia/Jakarta');
}

/** Menit tunggu sebelum Bidang Ketertiban boleh buka manual (H+10). */
function sesi_presensi_menit_buka_manual(): int
{
    return 10;
}

/** Pesan penolakan bila sesi dibuka sebelum jam_mulai jadwal. */
function sesi_presensi_pesan_belum_jam_mulai(string $jamMulai = ''): string
{
    $jam = substr(trim($jamMulai), 0, 5);

    return 'Belum waktunya jadwal kegiatan'
        . ($jam !== '' ? ' (mulai ' . $jam . ' WIB)' : '')
        . '.';
}

/**
 * Timestamp mulai jadwal (Asia/Jakarta) atau null jika tidak valid.
 */
function sesi_presensi_mulai_ts(string $tanggal, string $jamMulai): ?int
{
    $tanggal = trim($tanggal);
    $jam = substr(trim($jamMulai), 0, 8);
    if ($tanggal === '' || $jam === '' || !sesi_presensi_tanggal_sah($tanggal)) {
        return null;
    }
    if (strlen($jam) === 5) {
        $jam .= ':00';
    }
    try {
        $dt = new DateTimeImmutable($tanggal . ' ' . $jam, sesi_presensi_timezone());

        return $dt->getTimestamp();
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * True jika waktu sekarang (WIB) masih lebih awal dari tanggal + jam_mulai jadwal.
 */
function sesi_presensi_sebelum_jam_mulai(string $tanggal, string $jamMulai, ?int $nowTs = null): bool
{
    $mulaiTs = sesi_presensi_mulai_ts($tanggal, $jamMulai);
    if ($mulaiTs === null) {
        return false;
    }
    $now = $nowTs ?? (new DateTimeImmutable('now', sesi_presensi_timezone()))->getTimestamp();

    return $now < $mulaiTs;
}

/** Menit sejak jam_mulai jadwal (negatif = belum mulai). */
function sesi_presensi_menit_setelah_mulai(string $tanggal, string $jamMulai, ?int $nowTs = null): int
{
    $mulaiTs = sesi_presensi_mulai_ts($tanggal, $jamMulai);
    if ($mulaiTs === null) {
        return 0;
    }
    $now = $nowTs ?? (new DateTimeImmutable('now', sesi_presensi_timezone()))->getTimestamp();

    return (int) floor(($now - $mulaiTs) / 60);
}

/**
 * Apakah buka manual Ketertiban sudah diizinkan (H+10).
 *
 * @return array{ok:bool,pesan:string,menit:int}
 */
function sesi_presensi_boleh_buka_manual(string $tanggal, string $jamMulai, ?int $nowTs = null): array
{
    if (sesi_presensi_sebelum_jam_mulai($tanggal, $jamMulai, $nowTs)) {
        return [
            'ok' => false,
            'pesan' => sesi_presensi_pesan_belum_jam_mulai($jamMulai),
            'menit' => sesi_presensi_menit_setelah_mulai($tanggal, $jamMulai, $nowTs),
        ];
    }
    $menit = sesi_presensi_menit_setelah_mulai($tanggal, $jamMulai, $nowTs);
    $batas = sesi_presensi_menit_buka_manual();
    if ($menit < $batas) {
        $sisa = $batas - $menit;

        return [
            'ok' => false,
            'pesan' => 'Buka manual Ketertiban baru diizinkan mulai menit ke-' . $batas
                . ' setelah jam mulai (H+' . $batas . '). Tunggu sekitar '
                . $sisa . ' menit lagi.',
            'menit' => $menit,
        ];
    }

    return ['ok' => true, 'pesan' => '', 'menit' => $menit];
}

/** Pastikan kolom mode_buka ada (Normal / Buka Manual). Idempotent. */
function sesi_presensi_ensure_mode_buka_column(PDO $pdo): void
{
    if (!table_exists($pdo, 'sesi_presensi') || column_exists($pdo, 'sesi_presensi', 'mode_buka')) {
        return;
    }
    try {
        $pdo->exec("
            ALTER TABLE sesi_presensi
            ADD COLUMN mode_buka VARCHAR(20) NOT NULL DEFAULT 'Normal'
            AFTER dibuka_pada
        ");
    } catch (PDOException $e) {
        $m = $e->getMessage();
        if (stripos($m, 'Duplicate column') === false && strpos($m, '1060') === false) {
            throw $e;
        }
    }
    if (function_exists('pondok_schema_columns_forget')) {
        pondok_schema_columns_forget($pdo, 'sesi_presensi');
    }
}

/**
 * @return array{ok:bool,pesan:string,sesi:?array<string,mixed>}
 */
function sesi_presensi_buka(
    PDO $pdo,
    int $jadwalKegiatanId,
    string $tanggal,
    int $userId,
    string $userNama,
    string $role,
    bool $superAdmin = false,
    string $alasanPengganti = ''
): array {
    if (!sesi_presensi_siap($pdo)) {
        return sesi_presensi_gagal('Tabel sesi belum ada. Jalankan migrasi 002.');
    }
    sesi_presensi_ensure_mode_buka_column($pdo);
    if ($jadwalKegiatanId <= 0 || $userId <= 0 || !sesi_presensi_tanggal_sah($tanggal)) {
        return sesi_presensi_gagal('Data pembuka sesi tidak lengkap.');
    }

    $jadwal = sesi_presensi_jadwal($pdo, $jadwalKegiatanId);
    if ($jadwal === null) {
        return sesi_presensi_gagal('Jadwal tidak ditemukan.');
    }
    if ((int) ($jadwal['is_active'] ?? 0) !== 1) {
        return sesi_presensi_gagal('Kegiatan tidak aktif.');
    }
    // Buka manual hanya Ketertiban / pengurus / admin, termasuk bila user tercatat petugas jadwal.
    if (!sesi_presensi_boleh_membuka($role, $superAdmin)) {
        return sesi_presensi_gagal('Peran ini tidak boleh membuka jendela presensi (hanya Ketertiban / pengurus / admin).');
    }

    $hariJadwal = (int) ($jadwal['hari_ke'] ?? -1);
    $hariTanggal = (int) (new DateTimeImmutable($tanggal, sesi_presensi_timezone()))->format('N');
    if ($hariJadwal !== 0 && $hariJadwal !== $hariTanggal) {
        return sesi_presensi_gagal('Jadwal ini tidak berjalan pada tanggal tersebut.');
    }

    $jamMulaiJadwal = (string) ($jadwal['jam_mulai'] ?? '');
    // Buka via jendela = cadangan Ketertiban: wajib H+10 + alasan.
    $cekManual = sesi_presensi_boleh_buka_manual($tanggal, $jamMulaiJadwal);
    if (empty($cekManual['ok'])) {
        return sesi_presensi_gagal((string) ($cekManual['pesan'] ?? sesi_presensi_pesan_belum_jam_mulai($jamMulaiJadwal)));
    }

    $ada = sesi_presensi_baris($pdo, $jadwalKegiatanId, $tanggal);
    if ($ada !== null) {
        if ((string) ($ada['status'] ?? '') === 'terbuka') {
            return ['ok' => true, 'pesan' => 'Sesi sudah terbuka.', 'sesi' => $ada];
        }

        return sesi_presensi_gagal('Sesi sudah ditutup.');
    }

    $petugasJadwal = (int) ($jadwal['petugas_user_id'] ?? 0);
    $pengganti = 1; // buka manual Ketertiban selalu tercatat sebagai cadangan
    $alasan = trim($alasanPengganti);
    if (mb_strlen($alasan) < 3) {
        return sesi_presensi_gagal('Buka manual wajib mengisi alasan singkat.');
    }

    $dibukaPada = (new DateTimeImmutable('now', sesi_presensi_timezone()))->format('Y-m-d H:i:s');
    $menit = sesi_presensi_menit_batas($pdo, (string) $jadwal['jam_mulai'], (string) $jadwal['jam_selesai']);
    $batas = date('Y-m-d H:i:s', strtotime($dibukaPada) + ($menit * 60));
    $nama = mb_substr(trim($userNama), 0, 120);
    if ($nama === '') {
        $nama = 'Pengguna #' . $userId;
    }
    $modeBuka = 'Buka Manual';
    $hasMode = column_exists($pdo, 'sesi_presensi', 'mode_buka');

    try {
        if ($hasMode) {
            $stmt = $pdo->prepare('
                INSERT INTO sesi_presensi (
                    jadwal_kegiatan_id, kegiatan_id, tanggal, status,
                    dibuka_oleh_user_id, dibuka_oleh_nama, dibuka_pada, mode_buka,
                    petugas_jadwal_user_id, pengganti, alasan_pengganti, batas_tutup
                ) VALUES (
                    :jadwal, :kegiatan, :tanggal, "terbuka",
                    :user_id, :nama, :dibuka, :mode,
                    :petugas, :pengganti, :alasan, :batas
                )
            ');
            $stmt->execute([
                'jadwal' => $jadwalKegiatanId,
                'kegiatan' => (int) $jadwal['kegiatan_id'],
                'tanggal' => $tanggal,
                'user_id' => $userId,
                'nama' => $nama,
                'dibuka' => $dibukaPada,
                'mode' => $modeBuka,
                'petugas' => $petugasJadwal > 0 ? $petugasJadwal : null,
                'pengganti' => $pengganti,
                'alasan' => mb_substr($alasan, 0, 255),
                'batas' => $batas,
            ]);
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO sesi_presensi (
                    jadwal_kegiatan_id, kegiatan_id, tanggal, status,
                    dibuka_oleh_user_id, dibuka_oleh_nama, dibuka_pada,
                    petugas_jadwal_user_id, pengganti, alasan_pengganti, batas_tutup
                ) VALUES (
                    :jadwal, :kegiatan, :tanggal, "terbuka",
                    :user_id, :nama, :dibuka,
                    :petugas, :pengganti, :alasan, :batas
                )
            ');
            $stmt->execute([
                'jadwal' => $jadwalKegiatanId,
                'kegiatan' => (int) $jadwal['kegiatan_id'],
                'tanggal' => $tanggal,
                'user_id' => $userId,
                'nama' => $nama,
                'dibuka' => $dibukaPada,
                'petugas' => $petugasJadwal > 0 ? $petugasJadwal : null,
                'pengganti' => $pengganti,
                'alasan' => mb_substr($alasan, 0, 255),
                'batas' => $batas,
            ]);
        }
    } catch (PDOException $e) {
        $kode = (string) ($e->errorInfo[1] ?? '');
        if ($kode !== '1062' && !str_contains(strtolower($e->getMessage()), 'duplicate')) {
            throw $e;
        }
        $ada = sesi_presensi_baris($pdo, $jadwalKegiatanId, $tanggal);
        if ($ada !== null && (string) ($ada['status'] ?? '') === 'terbuka') {
            return ['ok' => true, 'pesan' => 'Sesi sudah terbuka.', 'sesi' => $ada];
        }

        return sesi_presensi_gagal('Sesi sudah ditutup.');
    }

    $sesi = sesi_presensi_baris($pdo, $jadwalKegiatanId, $tanggal);

    return [
        'ok' => true,
        'pesan' => 'Jendela dibuka manual (Ketertiban). Pembuka: ' . $nama . ' · ' . substr($dibukaPada, 11, 5) . ' WIB.',
        'sesi' => $sesi,
    ];
}

/**
 * Menutup satu sesi. Tidak menulis baris presensi.
 *
 * @return array{ok:bool,pesan:string,sesi:?array<string,mixed>}
 */
function sesi_presensi_tutup(PDO $pdo, int $sesiId, int $userId): array
{
    if (!sesi_presensi_siap($pdo) || $sesiId <= 0 || $userId <= 0) {
        return sesi_presensi_gagal('Data penutup sesi tidak lengkap.');
    }
    $stmt = $pdo->prepare('SELECT * FROM sesi_presensi WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $sesiId]);
    $sesi = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($sesi)) {
        return sesi_presensi_gagal('Sesi tidak ditemukan.');
    }
    if ((string) ($sesi['status'] ?? '') !== 'terbuka') {
        return sesi_presensi_gagal('Sesi sudah ditutup.');
    }

    $pdo->prepare('
        UPDATE sesi_presensi
        SET status = "ditutup",
            ditutup_oleh_user_id = :user_id,
            ditutup_pada = :saat,
            tutup_otomatis = 0
        WHERE id = :id AND status = "terbuka"
    ')->execute([
        'user_id' => $userId,
        'saat' => date('Y-m-d H:i:s'),
        'id' => $sesiId,
    ]);

    $lagi = $pdo->prepare('SELECT * FROM sesi_presensi WHERE id = :id LIMIT 1');
    $lagi->execute(['id' => $sesiId]);
    $baru = $lagi->fetch(PDO::FETCH_ASSOC);

    return [
        'ok' => true,
        'pesan' => 'Jendela presensi ditutup.',
        'sesi' => is_array($baru) ? $baru : null,
    ];
}

/**
 * Tiap id jadwal tetap satu baris sesi. Pembuka dan pengganti dicatat lewat sesi_presensi_buka().
 *
 * @param list<int> $jadwalIds
 * @return array{ok:bool,berhasil:int,pesan:string}
 */
function sesi_presensi_buka_banyak(
    PDO $pdo,
    array $jadwalIds,
    string $tanggal,
    int $userId,
    string $userNama,
    string $role,
    bool $superAdmin = false,
    string $alasanPengganti = ''
): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $jadwalIds), static fn (int $id): bool => $id > 0)));
    if ($ids === []) {
        return ['ok' => false, 'berhasil' => 0, 'pesan' => 'Tidak ada tingkatan yang dibuka.'];
    }
    $berhasil = 0;
    $galat = [];
    foreach ($ids as $id) {
        $hasil = sesi_presensi_buka($pdo, $id, $tanggal, $userId, $userNama, $role, $superAdmin, $alasanPengganti);
        if (!empty($hasil['ok'])) {
            $berhasil++;
            continue;
        }
        $galat[] = (string) ($hasil['pesan'] ?? 'Gagal membuka sesi.');
    }
    $galat = array_values(array_unique($galat));
    if ($galat !== []) {
        return ['ok' => false, 'berhasil' => $berhasil, 'pesan' => implode(' ', $galat)];
    }

    return ['ok' => true, 'berhasil' => $berhasil, 'pesan' => $berhasil . ' tingkatan dibuka.'];
}

/**
 * @param list<int> $sesiIds
 * @return array{ok:bool,berhasil:int,pesan:string}
 */
function sesi_presensi_tutup_banyak(PDO $pdo, array $sesiIds, int $userId): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $sesiIds), static fn (int $id): bool => $id > 0)));
    if ($ids === []) {
        return ['ok' => false, 'berhasil' => 0, 'pesan' => 'Tidak ada sesi yang ditutup.'];
    }
    $berhasil = 0;
    $galat = [];
    foreach ($ids as $id) {
        $hasil = sesi_presensi_tutup($pdo, $id, $userId);
        if (!empty($hasil['ok'])) {
            $berhasil++;
            continue;
        }
        $galat[] = (string) ($hasil['pesan'] ?? 'Gagal menutup sesi.');
    }
    $galat = array_values(array_unique($galat));
    if ($galat !== []) {
        return ['ok' => false, 'berhasil' => $berhasil, 'pesan' => implode(' ', $galat)];
    }

    return ['ok' => true, 'berhasil' => $berhasil, 'pesan' => $berhasil . ' tingkatan ditutup.'];
}

function sesi_presensi_boleh_mengatur_saklar(string $role, bool $superAdmin = false): bool
{
    if ($superAdmin) {
        return true;
    }

    return strtolower(trim($role)) === 'admin';
}

/**
 * Status sesi per kegiatan dan tingkatan pada satu tanggal.
 * Nilai: tidak_ada, terbuka, ditutup.
 *
 * @return array<string, string>
 */
function sesi_presensi_peta_status(PDO $pdo, string $tanggal): array
{
    $peta = [];
    if (!sesi_presensi_siap($pdo) || !sesi_presensi_tanggal_sah($tanggal) || !table_exists($pdo, 'kegiatan')) {
        return $peta;
    }
    $hari = (int) date('N', strtotime($tanggal) ?: time());
    $stmt = $pdo->prepare('
        SELECT j.kegiatan_id, j.tingkatan, s.status
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id AND k.is_active = 1
        LEFT JOIN sesi_presensi s ON s.jadwal_kegiatan_id = j.id AND s.tanggal = :tanggal
        WHERE j.hari_ke = 0 OR j.hari_ke = :hari
    ');
    $stmt->execute(['tanggal' => $tanggal, 'hari' => $hari]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $kid = (int) ($row['kegiatan_id'] ?? 0);
        if ($kid <= 0) {
            continue;
        }
        $status = strtolower(trim((string) ($row['status'] ?? '')));
        if ($status !== 'terbuka' && $status !== 'ditutup') {
            $status = 'tidak_ada';
        }
        $tk = strtolower(trim((string) ($row['tingkatan'] ?? '')));
        $kunci = strcasecmp($tk, 'semua tingkatan') === 0 ? $kid . '|*' : $kid . '|' . $tk;
        $peta[$kunci] = sesi_presensi_status_lebih_kuat($peta[$kunci] ?? 'tidak_ada', $status);
    }

    return $peta;
}

function sesi_presensi_status_dari_peta(array $peta, int $kegiatanId, string $tingkatan): string
{
    $tepat = $peta[$kegiatanId . '|' . strtolower(trim($tingkatan))] ?? 'tidak_ada';
    $semua = $peta[$kegiatanId . '|*'] ?? 'tidak_ada';

    return sesi_presensi_status_lebih_kuat($tepat, $semua);
}

function sesi_presensi_status_lebih_kuat(string $a, string $b): string
{
    $urut = ['tidak_ada' => 0, 'terbuka' => 1, 'ditutup' => 2];

    return ($urut[$a] ?? 0) >= ($urut[$b] ?? 0) ? $a : $b;
}

/**
 * Satu-satunya penulis ALPA saat saklar hidup: sesi yang sudah ditutup.
 * Tidak menulis apa pun bila saklar mati.
 */
function sesi_presensi_tulis_alpa_sesi_ditutup(PDO $pdo, int $createdBy = 1, ?string $hanyaTanggal = null): int
{
    if (!sesi_presensi_jendela_wajib($pdo) || !sesi_presensi_siap($pdo)) {
        return 0;
    }
    if (!function_exists('sync_daily_presence_for_tingkatan')) {
        require_once __DIR__ . '/app.php';
    }
    $sql = '
        SELECT s.tanggal, j.kegiatan_id, j.tingkatan
        FROM sesi_presensi s
        INNER JOIN jadwal_kegiatan j ON j.id = s.jadwal_kegiatan_id
        WHERE s.status = "ditutup"
    ';
    $params = [];
    if ($hanyaTanggal !== null && sesi_presensi_tanggal_sah($hanyaTanggal)) {
        $sql .= ' AND s.tanggal = :tanggal';
        $params['tanggal'] = $hanyaTanggal;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $jumlah = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $tanggal = (string) ($row['tanggal'] ?? '');
        $kegiatanId = (int) ($row['kegiatan_id'] ?? 0);
        $tingkatan = trim((string) ($row['tingkatan'] ?? ''));
        if ($tanggal === '' || $kegiatanId <= 0 || $tingkatan === '') {
            continue;
        }
        $daftar = [$tingkatan];
        if (strcasecmp($tingkatan, 'Semua Tingkatan') === 0 && table_exists($pdo, 'tingkatan')) {
            $daftar = $pdo->query('SELECT nama_tingkatan FROM tingkatan ORDER BY nama_tingkatan ASC')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        }
        foreach ($daftar as $nama) {
            $nama = trim((string) $nama);
            if ($nama === '' || strcasecmp($nama, 'Semua Tingkatan') === 0) {
                continue;
            }
            sync_daily_presence_for_tingkatan($pdo, $tanggal, $nama, $kegiatanId, $createdBy, true, false);
        }
        $jumlah++;
    }

    return $jumlah;
}

function sesi_presensi_simpan_saklar(PDO $pdo, bool $hidup, int $userId, string $userNama): void
{
    $sebelumnyaHidup = sesi_presensi_jendela_wajib($pdo);
    save_setting($pdo, 'presensi_jendela_wajib', $hidup ? '1' : '0');
    save_setting($pdo, 'presensi_jendela_wajib_diubah_user_id', (string) max(0, $userId));
    save_setting($pdo, 'presensi_jendela_wajib_diubah_oleh', mb_substr(trim($userNama), 0, 120));
    save_setting($pdo, 'presensi_jendela_wajib_diubah_pada', date('Y-m-d H:i:s'));
    if (!$sebelumnyaHidup && $hidup) {
        save_setting($pdo, 'presensi_jendela_berlaku_sejak', date('Y-m-d', strtotime('+1 day')));
    }
}

/** Tanggal mulai pagar. Kosong bila saklar mati: tanggal tersimpan tidak dipakai. */
function sesi_presensi_berlaku_sejak(PDO $pdo): ?string
{
    if (!sesi_presensi_jendela_wajib($pdo)) {
        return null;
    }
    $tanggal = trim((string) app_setting($pdo, 'presensi_jendela_berlaku_sejak', ''));

    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) === 1 ? $tanggal : null;
}

function sesi_presensi_rekap_pakai_jam_jadwal(PDO $pdo, string $tanggal): bool
{
    $sejak = sesi_presensi_berlaku_sejak($pdo);

    return $sejak !== null && sesi_presensi_tanggal_sah($tanggal) && $tanggal < $sejak;
}

/**
 * Cadangan yang sama untuk cron, scan, dan rekap: tutup sesi yang melewati batas.
 * Tidak menulis ALPA.
 */
function sesi_presensi_tutup_yang_lewat_batas(PDO $pdo, ?string $sekarang = null): int
{
    if (!table_exists($pdo, 'sesi_presensi')) {
        return 0;
    }
    $saat = $sekarang !== null && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $sekarang)
        ? $sekarang
        : date('Y-m-d H:i:s');
    $stmt = $pdo->prepare('
        UPDATE sesi_presensi
        SET status = "ditutup",
            tutup_otomatis = 1,
            ditutup_pada = :saat,
            ditutup_oleh_user_id = NULL
        WHERE status = "terbuka"
          AND batas_tutup < :saat
    ');
    $stmt->execute(['saat' => $saat]);

    return $stmt->rowCount();
}

/**
 * @return array<string,mixed>|null
 */
function sesi_presensi_terbuka(PDO $pdo, int $jadwalKegiatanId, string $tanggal): ?array
{
    $baris = sesi_presensi_baris($pdo, $jadwalKegiatanId, $tanggal);
    if ($baris === null || (string) ($baris['status'] ?? '') !== 'terbuka') {
        return null;
    }

    return $baris;
}

/**
 * Pesan tunggu pembuka sesi menurut kategori kegiatan.
 */
function sesi_presensi_pesan_tunggu_pembuka(string $kategori): string
{
    $kat = strtoupper(trim($kategori));
    if ($kat === 'JAMAAH') {
        return 'Sesi belum dibuka. Menunggu Imam, Petugas 1, Petugas 2, atau Munawib harian (scan pertama setelah jam mulai).';
    }

    return 'Sesi belum dibuka. Menunggu Munawib atau Pembimbing kegiatan (petugas absensi biasa tidak membuka Ta\'lim lewat scan).';
}

/**
 * Sumber pembuka otomatis yang sah menurut kategori kegiatan.
 * JAMAAH: Imam, Petugas 1/2 (santri), Munawib, atau petugas tetap (users) cadangan.
 * TA'LIM: hanya Munawib atau Pembimbing.
 */
function sesi_presensi_sumber_boleh_buka_otomatis(string $kategori, string $sumber): bool
{
    $kat = strtoupper(trim($kategori));
    $sumberNorm = strtolower(trim($sumber));
    if ($kat === 'JAMAAH') {
        return in_array($sumberNorm, [
            'pembuka_santri',
            'petugas1_santri',
            'petugas2_santri',
            'munawib',
            'petugas',
        ], true);
    }

    return in_array($sumberNorm, ['pembimbing', 'munawib'], true);
}

function sesi_presensi_pesan_sumber_ditolak(string $kategori, string $sumber): string
{
    $kat = strtoupper(trim($kategori));
    $sumberNorm = strtolower(trim($sumber));
    if ($kat === 'JAMAAH') {
        return 'Kegiatan Jamaah hanya bisa dibuka otomatis oleh Imam, Petugas 1, Petugas 2, atau Munawib yang ditugaskan.';
    }
    if (in_array($sumberNorm, ['petugas', 'pembuka_santri', 'petugas1_santri', 'petugas2_santri'], true)) {
        return 'Kegiatan Ta\'lim hanya bisa dibuka otomatis oleh Munawib atau Pembimbing. Petugas absensi membuka lewat jendela Ketertiban.';
    }

    return 'Pembuka otomatis tidak diizinkan untuk kegiatan ini.';
}

/**
 * Slot Jama'ah aktif yang menunjuk santri ini sebagai Imam / Petugas 1 / Petugas 2.
 * Mengembalikan baris slot + kunci `pembuka_sumber` (pembuka_santri|petugas1_santri|petugas2_santri).
 *
 * @return array<string,mixed>|null
 */
function sesi_presensi_slot_pembuka_jamaah(PDO $pdo, int $santriId, string $tingkatan, string $tanggal, string $jam): ?array
{
    if ($santriId <= 0 || !table_exists($pdo, 'jadwal_kegiatan') || !table_exists($pdo, 'kegiatan')) {
        return null;
    }
    ensure_jadwal_petugas_jamaah_santri_columns($pdo);
    if (!column_exists($pdo, 'jadwal_kegiatan', 'pembuka_santri_id')) {
        return null;
    }
    ensure_kegiatan_kategori_column($pdo);
    $modeLibur = akademik_libur_presensi_mode_aktif_di_tanggal($pdo, $tanggal);
    $kategoriFilter = $modeLibur !== null
        ? akademik_libur_presensi_filter_sql_by_mode($modeLibur, 'COALESCE(k.kategori_kegiatan, "TAALIM")')
        : '';
    $hariKe = (int) date('N', strtotime($tanggal));
    $punyaP1 = column_exists($pdo, 'jadwal_kegiatan', 'petugas1_santri_id');
    $punyaP2 = column_exists($pdo, 'jadwal_kegiatan', 'petugas2_santri_id');
    $colP1 = $punyaP1 ? ', j.petugas1_santri_id' : ', NULL AS petugas1_santri_id';
    $colP2 = $punyaP2 ? ', j.petugas2_santri_id' : ', NULL AS petugas2_santri_id';
    $orParts = ['j.pembuka_santri_id = :sid'];
    if ($punyaP1) {
        $orParts[] = 'j.petugas1_santri_id = :sid';
    }
    if ($punyaP2) {
        $orParts[] = 'j.petugas2_santri_id = :sid';
    }
    $st = $pdo->prepare('
        SELECT k.id, k.nama_kegiatan, COALESCE(k.kategori_kegiatan, "TAALIM") AS kategori_kegiatan,
               j.id AS jadwal_kegiatan_id, j.jam_mulai, j.jam_selesai, j.tempat, j.pembuka_santri_id
               ' . $colP1 . $colP2 . '
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id
        WHERE (' . implode(' OR ', $orParts) . ')
          AND UPPER(COALESCE(k.kategori_kegiatan, "TAALIM")) = "JAMAAH"
          AND (j.tingkatan = :tingkatan OR j.tingkatan = "Semua Tingkatan")
          AND (j.hari_ke = 0 OR j.hari_ke = :hari_ke)
          AND :jam_now BETWEEN j.jam_mulai AND j.jam_selesai
          AND k.is_active = 1
          ' . $kategoriFilter . '
        ORDER BY j.jam_mulai ASC
        LIMIT 1
    ');
    $st->execute([
        'sid' => $santriId,
        'tingkatan' => $tingkatan,
        'hari_ke' => $hariKe,
        'jam_now' => $jam,
    ]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return null;
    }
    // Prioritas: Imam > Petugas 1 > Petugas 2 bila santri sama di beberapa kolom
    if ((int) ($row['pembuka_santri_id'] ?? 0) === $santriId) {
        $row['pembuka_sumber'] = 'pembuka_santri';
    } elseif ($punyaP1 && (int) ($row['petugas1_santri_id'] ?? 0) === $santriId) {
        $row['pembuka_sumber'] = 'petugas1_santri';
    } elseif ($punyaP2 && (int) ($row['petugas2_santri_id'] ?? 0) === $santriId) {
        $row['pembuka_sumber'] = 'petugas2_santri';
    } else {
        $row['pembuka_sumber'] = 'pembuka_santri';
    }

    return $row;
}

/**
 * Slot Jama'ah aktif yang menunjuk user login sebagai petugas tetap (Petugas Absensi/Jamaah).
 *
 * @return array<string,mixed>|null
 */
function sesi_presensi_slot_petugas_jamaah(PDO $pdo, int $userId, string $tingkatan, string $tanggal, string $jam): ?array
{
    if ($userId <= 0 || !table_exists($pdo, 'jadwal_kegiatan') || !table_exists($pdo, 'kegiatan')) {
        return null;
    }
    if (!column_exists($pdo, 'jadwal_kegiatan', 'petugas_user_id')) {
        return null;
    }
    ensure_kegiatan_kategori_column($pdo);
    $modeLibur = akademik_libur_presensi_mode_aktif_di_tanggal($pdo, $tanggal);
    $kategoriFilter = $modeLibur !== null
        ? akademik_libur_presensi_filter_sql_by_mode($modeLibur, 'COALESCE(k.kategori_kegiatan, "TAALIM")')
        : '';
    $hariKe = (int) date('N', strtotime($tanggal));
    $st = $pdo->prepare('
        SELECT k.id, k.nama_kegiatan, COALESCE(k.kategori_kegiatan, "TAALIM") AS kategori_kegiatan,
               j.id AS jadwal_kegiatan_id, j.jam_mulai, j.jam_selesai, j.tempat, j.petugas_user_id
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id
        WHERE j.petugas_user_id = :uid
          AND UPPER(COALESCE(k.kategori_kegiatan, "TAALIM")) = "JAMAAH"
          AND (j.tingkatan = :tingkatan OR j.tingkatan = "Semua Tingkatan")
          AND (j.hari_ke = 0 OR j.hari_ke = :hari_ke)
          AND :jam_now BETWEEN j.jam_mulai AND j.jam_selesai
          AND k.is_active = 1
          ' . $kategoriFilter . '
        ORDER BY j.jam_mulai ASC
        LIMIT 1
    ');
    $st->execute([
        'uid' => $userId,
        'tingkatan' => $tingkatan,
        'hari_ke' => $hariKe,
        'jam_now' => $jam,
    ]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

/**
 * Slot aktif untuk pesan tunggu saat jendela wajib tapi sesi belum terbuka.
 *
 * @return array<string,mixed>|null
 */
function sesi_presensi_slot_menunggu_buka(PDO $pdo, string $tingkatan, string $tanggal, string $jam): ?array
{
    if (!function_exists('activity_for_tingkatan')) {
        require_once __DIR__ . '/app.php';
    }
    $slot = activity_for_tingkatan($pdo, $tingkatan, $tanggal, $jam);

    return is_array($slot) ? $slot : null;
}

/**
 * Buka sesi tanpa syarat login role petugas (scan pembimbing/munawib/santri pembuka/petugas Jamaah).
 * Idempotent jika sudah terbuka.
 * Sumber: auto:pembimbing|munawib|pembuka_santri|petugas1_santri|petugas2_santri|petugas
 * Validasi sumber mengikuti kategori: JAMAAH vs TA'LIM.
 *
 * @return array{ok:bool,pesan:string,sesi:?array<string,mixed>}
 */
function sesi_presensi_buka_otomatis(
    PDO $pdo,
    int $jadwalKegiatanId,
    string $tanggal,
    int $olehRefId,
    string $olehNama,
    string $sumber
): array {
    if (!sesi_presensi_siap($pdo)) {
        return sesi_presensi_gagal('Tabel sesi belum ada. Jalankan migrasi 002.');
    }
    sesi_presensi_ensure_mode_buka_column($pdo);
    if ($jadwalKegiatanId <= 0 || !sesi_presensi_tanggal_sah($tanggal)) {
        return sesi_presensi_gagal('Data pembuka sesi otomatis tidak lengkap.');
    }

    $sumberNorm = strtolower(trim($sumber));
    if (!in_array($sumberNorm, [
        'pembimbing',
        'munawib',
        'pembuka_santri',
        'petugas1_santri',
        'petugas2_santri',
        'petugas',
    ], true)) {
        return sesi_presensi_gagal('Sumber pembuka otomatis tidak dikenal.');
    }
    $tagAuto = 'auto:' . $sumberNorm;

    $jadwal = sesi_presensi_jadwal($pdo, $jadwalKegiatanId);
    if ($jadwal === null) {
        return sesi_presensi_gagal('Jadwal tidak ditemukan.');
    }
    if ((int) ($jadwal['is_active'] ?? 0) !== 1) {
        return sesi_presensi_gagal('Kegiatan tidak aktif.');
    }

    $kategori = strtoupper(trim((string) ($jadwal['kategori_kegiatan'] ?? 'TAALIM')));
    if ($kategori === '') {
        $kategori = 'TAALIM';
    }
    if (!sesi_presensi_sumber_boleh_buka_otomatis($kategori, $sumberNorm)) {
        return sesi_presensi_gagal(sesi_presensi_pesan_sumber_ditolak($kategori, $sumberNorm));
    }
    if ($sumberNorm === 'petugas') {
        $petugasTetap = (int) ($jadwal['petugas_user_id'] ?? 0);
        if ($petugasTetap <= 0 || $olehRefId <= 0 || $petugasTetap !== $olehRefId) {
            return sesi_presensi_gagal('Hanya petugas tetap (users) yang ditugaskan pada jadwal ini yang boleh membuka sesi lewat jalur ini.');
        }
    }
    if (in_array($sumberNorm, ['pembuka_santri', 'petugas1_santri', 'petugas2_santri'], true) && $olehRefId > 0) {
        ensure_jadwal_petugas_jamaah_santri_columns($pdo);
        $kolomMap = [
            'pembuka_santri' => 'pembuka_santri_id',
            'petugas1_santri' => 'petugas1_santri_id',
            'petugas2_santri' => 'petugas2_santri_id',
        ];
        $kolom = $kolomMap[$sumberNorm];
        $idDiJadwal = 0;
        if (column_exists($pdo, 'jadwal_kegiatan', $kolom)) {
            $stCek = $pdo->prepare('SELECT `' . $kolom . '` FROM jadwal_kegiatan WHERE id = :id LIMIT 1');
            $stCek->execute(['id' => $jadwalKegiatanId]);
            $idDiJadwal = (int) ($stCek->fetchColumn() ?: 0);
        }
        if ($idDiJadwal !== $olehRefId) {
            return sesi_presensi_gagal('Santri ini tidak ditugaskan sebagai pembuka pada jadwal Jamaah tersebut.');
        }
    }

    $hariJadwal = (int) ($jadwal['hari_ke'] ?? -1);
    $hariTanggal = (int) (new DateTimeImmutable($tanggal, sesi_presensi_timezone()))->format('N');
    if ($hariJadwal !== 0 && $hariJadwal !== $hariTanggal) {
        return sesi_presensi_gagal('Jadwal ini tidak berjalan pada tanggal tersebut.');
    }

    $jamMulaiJadwal = (string) ($jadwal['jam_mulai'] ?? '');
    if (sesi_presensi_sebelum_jam_mulai($tanggal, $jamMulaiJadwal)) {
        return sesi_presensi_gagal(sesi_presensi_pesan_belum_jam_mulai($jamMulaiJadwal));
    }

    $ada = sesi_presensi_baris($pdo, $jadwalKegiatanId, $tanggal);
    if ($ada !== null) {
        if ((string) ($ada['status'] ?? '') === 'terbuka') {
            return ['ok' => true, 'pesan' => 'Sesi sudah terbuka.', 'sesi' => $ada];
        }

        return sesi_presensi_gagal('Sesi sudah ditutup.');
    }

    $dibukaPada = (new DateTimeImmutable('now', sesi_presensi_timezone()))->format('Y-m-d H:i:s');
    $menit = sesi_presensi_menit_batas($pdo, (string) $jadwal['jam_mulai'], (string) $jadwal['jam_selesai']);
    $batas = date('Y-m-d H:i:s', strtotime($dibukaPada) + ($menit * 60));
    $nama = mb_substr(trim($olehNama), 0, 120);
    if ($nama === '') {
        $nama = 'Pembuka otomatis #' . max(0, $olehRefId);
    }
    $petugasJadwal = (int) ($jadwal['petugas_user_id'] ?? 0);
    $userIdSimpan = $olehRefId > 0 ? $olehRefId : 0;
    $modeBuka = 'Normal';
    $hasMode = column_exists($pdo, 'sesi_presensi', 'mode_buka');

    try {
        if ($hasMode) {
            $stmt = $pdo->prepare('
                INSERT INTO sesi_presensi (
                    jadwal_kegiatan_id, kegiatan_id, tanggal, status,
                    dibuka_oleh_user_id, dibuka_oleh_nama, dibuka_pada, mode_buka,
                    petugas_jadwal_user_id, pengganti, alasan_pengganti, batas_tutup
                ) VALUES (
                    :jadwal, :kegiatan, :tanggal, "terbuka",
                    :user_id, :nama, :dibuka, :mode,
                    :petugas, 0, :alasan, :batas
                )
            ');
            $stmt->execute([
                'jadwal' => $jadwalKegiatanId,
                'kegiatan' => (int) $jadwal['kegiatan_id'],
                'tanggal' => $tanggal,
                'user_id' => $userIdSimpan,
                'nama' => $nama,
                'dibuka' => $dibukaPada,
                'mode' => $modeBuka,
                'petugas' => $petugasJadwal > 0 ? $petugasJadwal : null,
                'alasan' => mb_substr($tagAuto, 0, 255),
                'batas' => $batas,
            ]);
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO sesi_presensi (
                    jadwal_kegiatan_id, kegiatan_id, tanggal, status,
                    dibuka_oleh_user_id, dibuka_oleh_nama, dibuka_pada,
                    petugas_jadwal_user_id, pengganti, alasan_pengganti, batas_tutup
                ) VALUES (
                    :jadwal, :kegiatan, :tanggal, "terbuka",
                    :user_id, :nama, :dibuka,
                    :petugas, 0, :alasan, :batas
                )
            ');
            $stmt->execute([
                'jadwal' => $jadwalKegiatanId,
                'kegiatan' => (int) $jadwal['kegiatan_id'],
                'tanggal' => $tanggal,
                'user_id' => $userIdSimpan,
                'nama' => $nama,
                'dibuka' => $dibukaPada,
                'petugas' => $petugasJadwal > 0 ? $petugasJadwal : null,
                'alasan' => mb_substr($tagAuto, 0, 255),
                'batas' => $batas,
            ]);
        }
    } catch (PDOException $e) {
        $kode = (string) ($e->errorInfo[1] ?? '');
        if ($kode !== '1062' && !str_contains(strtolower($e->getMessage()), 'duplicate')) {
            throw $e;
        }
        $ada = sesi_presensi_baris($pdo, $jadwalKegiatanId, $tanggal);
        if ($ada !== null && (string) ($ada['status'] ?? '') === 'terbuka') {
            return ['ok' => true, 'pesan' => 'Sesi sudah terbuka.', 'sesi' => $ada];
        }

        return sesi_presensi_gagal('Sesi sudah ditutup.');
    }

    $sesi = sesi_presensi_baris($pdo, $jadwalKegiatanId, $tanggal);

    return [
        'ok' => true,
        'pesan' => 'Jendela dibuka normal oleh ' . $nama . ' · ' . substr($dibukaPada, 11, 5) . ' WIB.',
        'sesi' => $sesi,
    ];
}

/**
 * Saat saklar mati, scan tetap diizinkan. Saat hidup, sesi harus terbuka dan belum lewat batas.
 *
 * @return array{diizinkan:bool,alasan:string}
 */
function sesi_presensi_scan_diizinkan(PDO $pdo, int $jadwalKegiatanId, string $tanggal, string $jam, string $kategori = ''): array
{
    if (!sesi_presensi_jendela_wajib($pdo)) {
        return ['diizinkan' => true, 'alasan' => ''];
    }
    if (!table_exists($pdo, 'sesi_presensi')) {
        return ['diizinkan' => false, 'alasan' => 'Tabel sesi presensi belum ada.'];
    }
    $sesi = sesi_presensi_baris($pdo, $jadwalKegiatanId, $tanggal);
    if ($sesi === null || (string) ($sesi['status'] ?? '') !== 'terbuka') {
        $kat = trim($kategori);
        if ($kat === '' && $jadwalKegiatanId > 0 && table_exists($pdo, 'kegiatan')) {
            $stKat = $pdo->prepare('
                SELECT COALESCE(k.kategori_kegiatan, "TAALIM")
                FROM jadwal_kegiatan j
                INNER JOIN kegiatan k ON k.id = j.kegiatan_id
                WHERE j.id = :id
                LIMIT 1
            ');
            $stKat->execute(['id' => $jadwalKegiatanId]);
            $kat = (string) ($stKat->fetchColumn() ?: 'TAALIM');
        }

        return ['diizinkan' => false, 'alasan' => sesi_presensi_pesan_tunggu_pembuka($kat !== '' ? $kat : 'TAALIM')];
    }
    $batas = strtotime((string) ($sesi['batas_tutup'] ?? ''));
    $saat = strtotime($tanggal . ' ' . substr(trim($jam), 0, 8));
    if ($batas !== false && $saat !== false && $saat > $batas) {
        return ['diizinkan' => false, 'alasan' => 'Sesi melewati batas.'];
    }

    return ['diizinkan' => true, 'alasan' => ''];
}

/**
 * Slot jadwal pada tanggal itu yang tidak punya baris sesi, dikelompokkan per petugas tetap.
 *
 * @return array{siap:bool,pesan:string,jumlah:int,baris:list<array{petugas_user_id:?int,petugas_nama:string,jumlah:int}>}
 */
function sesi_presensi_ringkasan_tidak_tercatat(PDO $pdo, string $tanggal): array
{
    $kosong = ['siap' => false, 'pesan' => '', 'jumlah' => 0, 'baris' => []];
    if (!sesi_presensi_tanggal_sah($tanggal)) {
        $kosong['pesan'] = 'Tanggal tidak sah.';

        return $kosong;
    }
    if (!sesi_presensi_siap($pdo)) {
        $kosong['pesan'] = 'Tabel sesi belum ada. Jalankan migrasi 002.';

        return $kosong;
    }

    $hari = (int) date('N', strtotime($tanggal));
    $saringKategori = column_exists($pdo, 'kegiatan', 'kategori_kegiatan')
        ? 'AND UPPER(COALESCE(k.kategori_kegiatan, "TAALIM")) <> "EXTRA"'
        : '';
    $gabungUser = table_exists($pdo, 'users')
        ? 'LEFT JOIN users u ON u.id = j.petugas_user_id'
        : '';
    $namaSql = $gabungUser !== '' ? 'MAX(u.nama)' : '""';
    $stmt = $pdo->prepare('
        SELECT j.petugas_user_id,
               ' . $namaSql . ' AS petugas_nama,
               COUNT(*) AS jumlah
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id AND k.is_active = 1
        ' . $gabungUser . '
        LEFT JOIN sesi_presensi s
          ON s.jadwal_kegiatan_id = j.id AND s.tanggal = :tanggal
        WHERE (j.hari_ke = 0 OR j.hari_ke = :hari)
          AND s.id IS NULL
          ' . $saringKategori . '
        GROUP BY j.petugas_user_id
        ORDER BY jumlah DESC, j.petugas_user_id ASC
    ');
    $stmt->execute(['tanggal' => $tanggal, 'hari' => $hari]);
    $baris = [];
    $jumlah = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $n = (int) ($row['jumlah'] ?? 0);
        $jumlah += $n;
        $id = (int) ($row['petugas_user_id'] ?? 0);
        $baris[] = [
            'petugas_user_id' => $id > 0 ? $id : null,
            'petugas_nama' => trim((string) ($row['petugas_nama'] ?? '')),
            'jumlah' => $n,
        ];
    }

    return ['siap' => true, 'pesan' => '', 'jumlah' => $jumlah, 'baris' => $baris];
}

/**
 * @return array{ok:bool,pesan:string,sesi:null}
 */
function sesi_presensi_gagal(string $pesan): array
{
    return ['ok' => false, 'pesan' => $pesan, 'sesi' => null];
}

function sesi_presensi_tanggal_sah(string $tanggal): bool
{
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) === 1;
}

/**
 * @return array<string,mixed>|null
 */
function sesi_presensi_baris(PDO $pdo, int $jadwalKegiatanId, string $tanggal): ?array
{
    if (!table_exists($pdo, 'sesi_presensi') || $jadwalKegiatanId <= 0 || !sesi_presensi_tanggal_sah($tanggal)) {
        return null;
    }
    $stmt = $pdo->prepare('
        SELECT * FROM sesi_presensi
        WHERE jadwal_kegiatan_id = :jadwal AND tanggal = :tanggal
        LIMIT 1
    ');
    $stmt->execute(['jadwal' => $jadwalKegiatanId, 'tanggal' => $tanggal]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

/**
 * @return array<string,mixed>|null
 */
function sesi_presensi_jadwal(PDO $pdo, int $jadwalKegiatanId): ?array
{
    ensure_kegiatan_kategori_column($pdo);
    ensure_jadwal_petugas_jamaah_santri_columns($pdo);
    $colP1 = column_exists($pdo, 'jadwal_kegiatan', 'petugas1_santri_id')
        ? ', j.petugas1_santri_id' : ', NULL AS petugas1_santri_id';
    $colP2 = column_exists($pdo, 'jadwal_kegiatan', 'petugas2_santri_id')
        ? ', j.petugas2_santri_id' : ', NULL AS petugas2_santri_id';
    $colImam = column_exists($pdo, 'jadwal_kegiatan', 'pembuka_santri_id')
        ? ', j.pembuka_santri_id' : ', NULL AS pembuka_santri_id';
    $stmt = $pdo->prepare('
        SELECT j.id, j.kegiatan_id, j.hari_ke, j.jam_mulai, j.jam_selesai, j.petugas_user_id,
               k.is_active, COALESCE(k.kategori_kegiatan, "TAALIM") AS kategori_kegiatan
               ' . $colImam . $colP1 . $colP2 . '
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id
        WHERE j.id = :id
        LIMIT 1
    ');
    $stmt->execute(['id' => $jadwalKegiatanId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

function sesi_presensi_menit_batas(PDO $pdo, string $jamMulai, string $jamSelesai): int
{
    $awal = strtotime('1970-01-01 ' . substr(trim($jamMulai), 0, 8));
    $akhir = strtotime('1970-01-01 ' . substr(trim($jamSelesai), 0, 8));
    $menitSlot = 5;
    if ($awal !== false && $akhir !== false) {
        $selisih = $akhir - $awal;
        if ($selisih <= 0) {
            $selisih += 86400;
        }
        $menitSlot = (int) floor($selisih / 60);
    }
    $cap = (int) app_setting($pdo, 'presensi_jendela_batas_menit', '180');
    if ($cap <= 0) {
        $cap = 180;
    }
    $cap = min(180, max(5, $cap));

    return max(5, min($cap, max(5, $menitSlot)));
}
