<?php

declare(strict_types=1);

/**
 * Mengisi database pwa_latihan dengan data fiktif.
 * Menolak jalan jika mode bukan latihan atau database bukan pwa_latihan.
 * Tidak membaca database lain dan tidak menghapus data.
 *
 *   C:\xampp\php\php.exe scripts\isi_data_latihan.php
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Jalankan dari terminal: php scripts/isi_data_latihan.php\n");
    exit(1);
}

require dirname(__DIR__) . '/config/database.php';

$mode = pondok_app_mode();
$currentDb = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($mode !== 'latihan' || strtolower($currentDb) !== 'pwa_latihan') {
    fwrite(STDERR, "Ditolak. Mode={$mode} database={$currentDb}. Skrip ini hanya untuk APP_MODE=latihan dan database pwa_latihan.\n");
    exit(1);
}

$sudah = (int) $pdo->query("SELECT COUNT(*) FROM santri WHERE nis = 'LTH0001'")->fetchColumn();
if ($sudah > 0) {
    $kegiatanAda = $pdo->query("SELECT id FROM kegiatan WHERE nama_kegiatan = 'Kegiatan Contoh Pagi' ORDER BY id ASC LIMIT 1")->fetchColumn();
    $kegiatanIdAda = (int) $kegiatanAda;
    if ($kegiatanIdAda <= 0) {
        fwrite(STDERR, "Data contoh sudah ada, tetapi kegiatan contoh tidak ditemukan. Jadwal tidak diisi.\n");
        exit(1);
    }
    $pagiSudah = (int) $pdo->query('SELECT COUNT(*) FROM jadwal_kegiatan WHERE kegiatan_id = ' . $kegiatanIdAda)->fetchColumn();
    $slotPagi = $pagiSudah > 0 ? 0 : isi_jadwal_contoh($pdo, $kegiatanIdAda);
    $uji = isi_jadwal_uji_lima_menit($pdo);
    $santriTetap = (int) $pdo->query('SELECT COUNT(*) FROM santri')->fetchColumn();
    $absenTetap = (int) $pdo->query('SELECT COUNT(*) FROM presensi')->fetchColumn();
    fwrite(STDOUT, "Jadwal uji 5 menit: {$uji['jumlah']} slot, {$uji['mulai']}–{$uji['selesai']}.\n");
    if ($slotPagi > 0) {
        fwrite(STDOUT, "Jadwal pagi contoh diisi: {$slotPagi} slot.\n");
    }
    fwrite(STDOUT, "Santri {$santriTetap}, absen {$absenTetap}. Jadwal 07:00 tidak dihapus.\n");
    exit(0);
}

$isiLain = (int) $pdo->query('SELECT COUNT(*) FROM santri')->fetchColumn();
if ($isiLain > 0) {
    fwrite(STDERR, "Database pwa_latihan sudah berisi santri. Tidak ada yang diubah atau dihapus.\n");
    exit(1);
}

$wali = [
    ['Wali Contoh Satu', '6289900001001', 'WC-0001'],
    ['Wali Contoh Dua', '6289900001002', 'WC-0002'],
    ['Wali Contoh Tiga', '6289900001003', 'WC-0003'],
    ['Wali Contoh Empat', '6289900001004', 'WC-0004'],
    ['Wali Contoh Lima', '6289900001005', 'WC-0005'],
];

$santriNama = [
    'Ahmad Contoh', 'Budi Contoh', 'Cahya Contoh', 'Dani Contoh',
    'Eka Contoh', 'Fajar Contoh', 'Gilang Contoh', 'Hadi Contoh',
    'Intan Contoh', 'Joko Contoh', 'Kiki Contoh', 'Lala Contoh',
    'Mira Contoh', 'Nisa Contoh', 'Omar Contoh', 'Putri Contoh',
    'Raka Contoh', 'Sari Contoh', 'Tari Contoh', 'Umar Contoh',
];

$petugas = [
    ['Petugas Contoh Absensi', 'petugas.contoh1', 'petugas_absensi'],
    ['Petugas Contoh Pengurus', 'petugas.contoh2', 'pengurus'],
    ['Petugas Contoh Admin', 'petugas.contoh3', 'admin'],
];

$passwordHash = password_hash('latihan123', PASSWORD_DEFAULT);
$pinHash = password_hash('123456', PASSWORD_DEFAULT);

$pdo->beginTransaction();
try {
    $insKelas = $pdo->prepare('INSERT INTO kelas (nama_kelas) VALUES (:nama)');
    $insKelas->execute(['nama' => 'Kelas Contoh A']);
    $kelasA = (int) $pdo->lastInsertId();
    $insKelas->execute(['nama' => 'Kelas Contoh B']);
    $kelasB = (int) $pdo->lastInsertId();

    $insKegiatan = $pdo->prepare('INSERT INTO kegiatan (nama_kegiatan, is_active) VALUES (:nama, 1)');
    $insKegiatan->execute(['nama' => 'Kegiatan Contoh Pagi']);
    $kegiatanId = (int) $pdo->lastInsertId();
    isi_jadwal_contoh($pdo, $kegiatanId);
    isi_jadwal_uji_lima_menit($pdo);

    $insUser = $pdo->prepare('INSERT INTO users (nama, username, password, role) VALUES (:nama, :username, :password, :role)');
    foreach ($petugas as $row) {
        $insUser->execute([
            'nama' => $row[0],
            'username' => $row[1],
            'password' => $passwordHash,
            'role' => $row[2],
        ]);
    }

    $insWali = $pdo->prepare('INSERT INTO wali_santri (nama, no_wa, nomor_id, alamat) VALUES (:nama, :no_wa, :nomor_id, :alamat)');
    $waliIds = [];
    foreach ($wali as $row) {
        $insWali->execute([
            'nama' => $row[0],
            'no_wa' => $row[1],
            'nomor_id' => $row[2],
            'alamat' => 'Alamat contoh, bukan data asli',
        ]);
        $waliIds[] = (int) $pdo->lastInsertId();
    }

    $insSantri = $pdo->prepare('
        INSERT INTO santri (
            nis, nama, nama_santri, jenis_kelamin, kelas_id, tingkatan, qr,
            no_wa_wali, nama_ayah, wali_santri_id, wali_portal_pin_hash,
            is_aktif, status_santri
        ) VALUES (
            :nis, :nama, :nama_santri, :jk, :kelas_id, :tingkatan, :qr,
            :no_wa, :nama_ayah, :wali_id, :pin,
            1, \'AKTIF\'
        )
    ');

    $santriIds = [];
    foreach ($santriNama as $i => $nama) {
        $nis = sprintf('LTH%04d', $i + 1);
        $waliIndex = intdiv($i, 4);
        $insSantri->execute([
            'nis' => $nis,
            'nama' => $nama,
            'nama_santri' => $nama,
            'jk' => $i % 2 === 0 ? 'Laki-laki' : 'Perempuan',
            'kelas_id' => $i < 10 ? $kelasA : $kelasB,
            'tingkatan' => $i < 10 ? 'Tingkatan Contoh A' : 'Tingkatan Contoh B',
            'qr' => $nis,
            'no_wa' => $wali[$waliIndex][1],
            'nama_ayah' => $wali[$waliIndex][0],
            'wali_id' => $waliIds[$waliIndex],
            'pin' => $pinHash,
        ]);
        $santriIds[] = (int) $pdo->lastInsertId();
    }

    $insPresensi = $pdo->prepare('
        INSERT INTO presensi (santri_id, kegiatan_id, tanggal_presensi, jam_presensi, status_presensi, catatan)
        VALUES (:santri_id, :kegiatan_id, :tanggal, :jam, :status, :catatan)
    ');
    $hari = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
    for ($day = 9; $day >= 0; $day--) {
        $tanggal = $hari->modify('-' . $day . ' days')->format('Y-m-d');
        $jarak = 9 - $day;
        foreach ($santriIds as $i => $santriId) {
            $status = status_contoh($i, $jarak);
            $insPresensi->execute([
                'santri_id' => $santriId,
                'kegiatan_id' => $kegiatanId,
                'tanggal' => $tanggal,
                'jam' => '07:00:00',
                'status' => $status,
                'catatan' => 'data contoh latihan',
            ]);
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Gagal mengisi data contoh: ' . $e->getMessage() . "\n");
    exit(1);
}

$jumlahPresensi = (int) $pdo->query('SELECT COUNT(*) FROM presensi')->fetchColumn();
$jumlahAlpa = (int) $pdo->query("SELECT COUNT(*) FROM presensi WHERE status_presensi = 'ALPA'")->fetchColumn();
fwrite(STDOUT, "Selesai. Petugas: 3, wali: 5, santri: 20, presensi: {$jumlahPresensi} (alpa: {$jumlahAlpa}).\n");
fwrite(STDOUT, "Login petugas: petugas.contoh1 / petugas.contoh2 / petugas.contoh3 kata sandi latihan123\n");
fwrite(STDOUT, "Portal wali: NIS LTH0001 sampai LTH0020, PIN 123456\n");
exit(0);

function isi_jadwal_contoh(PDO $pdo, int $kegiatanId): int
{
    $tingkatan = ['Tingkatan Contoh A', 'Tingkatan Contoh B'];
    $cek = $pdo->prepare('
        SELECT id FROM jadwal_kegiatan
        WHERE kegiatan_id = :kid AND tingkatan = :tk AND hari_ke = :hari
        LIMIT 1
    ');
    $ins = $pdo->prepare('
        INSERT INTO jadwal_kegiatan (kegiatan_id, tingkatan, hari_ke, jam_mulai, jam_selesai, tempat)
        VALUES (:kid, :tk, :hari, "07:00:00", "08:00:00", "Musala Contoh")
    ');
    $jumlah = 0;
    foreach ($tingkatan as $namaTingkatan) {
        for ($hari = 1; $hari <= 7; $hari++) {
            $cek->execute(['kid' => $kegiatanId, 'tk' => $namaTingkatan, 'hari' => $hari]);
            if ($cek->fetchColumn()) {
                continue;
            }
            $ins->execute(['kid' => $kegiatanId, 'tk' => $namaTingkatan, 'hari' => $hari]);
            $jumlah++;
        }
    }

    return $jumlah;
}

/**
 * Dua belas kegiatan terpisah, masing-masing lima menit, berurutan sejak kelipatan berikutnya.
 * Hanya jadwal kegiatan "Uji 5 Menit .." yang diganti. Jadwal pagi tidak disentuh.
 *
 * @return array{jumlah:int,mulai:string,selesai:string}
 */
function isi_jadwal_uji_lima_menit(PDO $pdo): array
{
    $zona = new DateTimeZone('Asia/Jakarta');
    $sekarang = new DateTimeImmutable('now', $zona);
    $awal = awal_uji_lima_menit($sekarang);
    $hariKe = (int) $awal->format('N');
    $cari = $pdo->prepare('SELECT id FROM kegiatan WHERE nama_kegiatan = :nama ORDER BY id ASC LIMIT 1');
    $buat = $pdo->prepare('INSERT INTO kegiatan (nama_kegiatan, is_active) VALUES (:nama, 1)');
    $ids = [];
    for ($i = 1; $i <= 12; $i++) {
        $nama = sprintf('Uji 5 Menit %02d', $i);
        $cari->execute(['nama' => $nama]);
        $id = (int) $cari->fetchColumn();
        if ($id <= 0) {
            $buat->execute(['nama' => $nama]);
            $id = (int) $pdo->lastInsertId();
        }
        $ids[] = $id;
    }
    $penanda = implode(',', array_fill(0, count($ids), '?'));
    $pdo->prepare('DELETE FROM jadwal_kegiatan WHERE kegiatan_id IN (' . $penanda . ')')->execute($ids);
    $ins = $pdo->prepare('
        INSERT INTO jadwal_kegiatan
            (kegiatan_id, tingkatan, hari_ke, jam_mulai, jam_selesai, tempat, jendela_jam_buka, jendela_durasi_menit)
        VALUES
            (:kid, :tk, :hari, :mulai, :selesai, "Musala Contoh", :buka, 5)
    ');
    $jumlah = 0;
    $cursor = $awal;
    foreach ($ids as $id) {
        $mulai = $cursor;
        $selesai = $cursor->modify('+5 minutes');
        if ($selesai->format('Y-m-d') !== $mulai->format('Y-m-d')) {
            break;
        }
        foreach (['Tingkatan Contoh A', 'Tingkatan Contoh B'] as $tingkatan) {
            $ins->execute([
                'kid' => $id,
                'tk' => $tingkatan,
                'hari' => $hariKe,
                'mulai' => $mulai->format('H:i:s'),
                'selesai' => $selesai->format('H:i:s'),
                'buka' => $mulai->format('H:i:s'),
            ]);
            $jumlah++;
        }
        $cursor = $selesai;
    }

    return [
        'jumlah' => $jumlah,
        'mulai' => $awal->format('H:i'),
        'selesai' => $cursor->format('H:i'),
    ];
}

function awal_uji_lima_menit(DateTimeImmutable $sekarang): DateTimeImmutable
{
    $menit = (int) $sekarang->format('i');
    $detik = (int) $sekarang->format('s');
    $sisa = (5 - ($menit % 5)) % 5;
    $padaMenit = $sekarang->setTime((int) $sekarang->format('H'), $menit, 0);
    if ($sisa === 0 && $detik === 0) {
        $awal = $padaMenit;
    } else {
        $tambah = $sisa === 0 ? 5 : $sisa;
        $awal = $padaMenit->modify('+' . $tambah . ' minutes');
    }
    $akhir = $awal->modify('+60 minutes');
    if ($akhir->format('Y-m-d') !== $awal->format('Y-m-d')) {
        return $awal->setTime(22, 55, 0);
    }

    return $awal;
}

function status_contoh(int $indeks, int $hariKe): string
{
    if ($indeks < 5) {
        return 'HADIR';
    }
    if ($indeks < 10) {
        return $hariKe === 2 ? 'ALPA' : 'HADIR';
    }
    if ($indeks < 14) {
        return in_array($hariKe, [1, 4, 7], true) ? 'ALPA' : 'HADIR';
    }
    if ($indeks < 17) {
        return in_array($hariKe, [0, 2, 3, 5, 7, 9], true) ? 'ALPA' : 'HADIR';
    }
    if ($indeks === 17) {
        return in_array($hariKe, [3, 4], true) ? 'IZIN' : 'HADIR';
    }
    if ($indeks === 18) {
        return in_array($hariKe, [5, 6], true) ? 'SAKIT' : 'HADIR';
    }

    return match ($hariKe % 4) {
        0 => 'ALPA',
        1 => 'IZIN',
        2 => 'SAKIT',
        default => 'HADIR',
    };
}
