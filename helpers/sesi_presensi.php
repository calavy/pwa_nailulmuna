<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';
if (!function_exists('table_exists')) {
    require_once dirname(__DIR__) . '/config/database.php';
}

/**
 * Sesi presensi per baris jadwal dan tanggal.
 * Belum dipanggil dari scan atau rekap, jadi aturan kehadiran yang berjalan tidak berubah.
 * Penulis ALPA tidak ada di berkas ini. Penutup batas hanya mengubah status sesi.
 */

function sesi_presensi_jendela_wajib(PDO $pdo): bool
{
    return trim((string) app_setting($pdo, 'presensi_jendela_wajib', '0')) === '1';
}

function sesi_presensi_siap(PDO $pdo): bool
{
    return table_exists($pdo, 'sesi_presensi')
        && table_exists($pdo, 'jadwal_kegiatan')
        && column_exists($pdo, 'jadwal_kegiatan', 'petugas_user_id');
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

    $hariJadwal = (int) ($jadwal['hari_ke'] ?? -1);
    $hariTanggal = (int) date('N', strtotime($tanggal));
    if ($hariJadwal !== 0 && $hariJadwal !== $hariTanggal) {
        return sesi_presensi_gagal('Jadwal ini tidak berjalan pada tanggal tersebut.');
    }

    $ada = sesi_presensi_baris($pdo, $jadwalKegiatanId, $tanggal);
    if ($ada !== null) {
        if ((string) ($ada['status'] ?? '') === 'terbuka') {
            return ['ok' => true, 'pesan' => 'Sesi sudah terbuka.', 'sesi' => $ada];
        }

        return sesi_presensi_gagal('Sesi sudah ditutup.');
    }

    $petugasJadwal = (int) ($jadwal['petugas_user_id'] ?? 0);
    $pengganti = 0;
    $alasan = '';
    $petugasSendiri = $petugasJadwal > 0 && $petugasJadwal === $userId;
    if (!$petugasSendiri && !sesi_presensi_boleh_membuka($role, $superAdmin)) {
        return sesi_presensi_gagal('Peran ini tidak boleh membuka jendela presensi.');
    }
    if ($petugasJadwal > 0 && !$petugasSendiri) {
        $alasan = trim($alasanPengganti);
        if (mb_strlen($alasan) < 3) {
            return sesi_presensi_gagal('Pengganti wajib mengisi alasan singkat.');
        }
        $pengganti = 1;
    }

    $dibukaPada = date('Y-m-d H:i:s');
    $menit = sesi_presensi_menit_batas($pdo, (string) $jadwal['jam_mulai'], (string) $jadwal['jam_selesai']);
    $batas = date('Y-m-d H:i:s', strtotime($dibukaPada) + ($menit * 60));
    $nama = mb_substr(trim($userNama), 0, 120);
    if ($nama === '') {
        $nama = 'Pengguna #' . $userId;
    }

    try {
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

    return ['ok' => true, 'pesan' => 'Jendela presensi dibuka.', 'sesi' => $sesi];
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
 * Saat saklar mati, scan tetap diizinkan. Saat hidup, sesi harus terbuka dan belum lewat batas.
 *
 * @return array{diizinkan:bool,alasan:string}
 */
function sesi_presensi_scan_diizinkan(PDO $pdo, int $jadwalKegiatanId, string $tanggal, string $jam): array
{
    if (!sesi_presensi_jendela_wajib($pdo)) {
        return ['diizinkan' => true, 'alasan' => ''];
    }
    if (!table_exists($pdo, 'sesi_presensi')) {
        return ['diizinkan' => false, 'alasan' => 'Tabel sesi presensi belum ada.'];
    }
    $sesi = sesi_presensi_baris($pdo, $jadwalKegiatanId, $tanggal);
    if ($sesi === null || (string) ($sesi['status'] ?? '') !== 'terbuka') {
        return ['diizinkan' => false, 'alasan' => 'Sesi belum dibuka petugas.'];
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
    $stmt = $pdo->prepare('
        SELECT j.id, j.kegiatan_id, j.hari_ke, j.jam_mulai, j.jam_selesai, j.petugas_user_id, k.is_active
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
