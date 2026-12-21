<?php

declare(strict_types=1);

/**
 * Data & simpan untuk halaman Petugas & Perangkat (Jamaah Imam/P1/P2 + ringkas Ta'lim).
 */

require_once __DIR__ . '/sesi_presensi.php';
require_once __DIR__ . '/jadwal_jamaah.php';
require_once __DIR__ . '/jadwal_jamaah_pembimbing.php';
require_once __DIR__ . '/presensi_scan_perangkat.php';
require_once __DIR__ . '/kegiatan_kategori.php';
require_once __DIR__ . '/santri_operasional.php';

/**
 * @return list<array{id:int,nama:string,nis:string,kelompok:?string}>
 */
function presensi_petugas_daftar_santri_opsi(PDO $pdo): array
{
    if (!table_exists($pdo, 'santri')) {
        return [];
    }
    $namaCol = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $nisCol = column_exists($pdo, 'santri', 'nis') ? 'nis' : "''";
    $tingCol = column_exists($pdo, 'santri', 'tingkatan') ? 'tingkatan' : "''";
    $sql = '
        SELECT id, COALESCE(' . $namaCol . ', "") AS nama, COALESCE(' . $nisCol . ', "") AS nis,
               COALESCE(' . $tingCol . ', "") AS tingkatan
        FROM santri s
        WHERE ' . santri_sql_aktif_only('s') . '
        ORDER BY nama ASC
        LIMIT 4000
    ';
    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $r) {
        $ting = (string) ($r['tingkatan'] ?? '');
        $out[] = [
            'id' => (int) ($r['id'] ?? 0),
            'nama' => trim((string) ($r['nama'] ?? '')),
            'nis' => trim((string) ($r['nis'] ?? '')),
            'kelompok' => function_exists('jadwal_tingkatan_kelompok_dari_nama')
                ? jadwal_tingkatan_kelompok_dari_nama($ting)
                : null,
        ];
    }

    return $out;
}

/**
 * Pecah label perangkat menjadi nama + pos.
 *
 * @return array{nama:string,pos:string}
 */
function presensi_petugas_pecah_label_perangkat(string $label): array
{
    $label = trim($label);
    if ($label === '') {
        return ['nama' => '—', 'pos' => '—'];
    }
    foreach ([' @ ', ' · ', ' | ', ' - '] as $pemisah) {
        $pos = mb_strpos($label, $pemisah);
        if ($pos !== false) {
            $nama = trim(mb_substr($label, 0, $pos));
            $lokasi = trim(mb_substr($label, $pos + mb_strlen($pemisah)));

            return [
                'nama' => $nama !== '' ? $nama : $label,
                'pos' => $lokasi !== '' ? $lokasi : '—',
            ];
        }
    }

    return ['nama' => $label, 'pos' => '—'];
}

/**
 * Baris jadwal Jamaah dikelompokkan per sholat + jam + kelompok Putra/Putri.
 *
 * @return list<array<string,mixed>>
 */
function presensi_petugas_jamaah_baris(PDO $pdo, int $hariKe): array
{
    ensure_jadwal_petugas_jamaah_santri_columns($pdo);
    ensure_kegiatan_kategori_column($pdo);
    jadwal_jamaah_munawib_ensure_schema($pdo);
    if ($hariKe < 1 || $hariKe > 7) {
        $hariKe = (int) date('N');
    }
    if (!table_exists($pdo, 'jadwal_kegiatan') || !table_exists($pdo, 'kegiatan')) {
        return [];
    }

    $namaSantri = column_exists($pdo, 'santri', 'nama_santri') ? 'nama_santri' : 'nama';
    $joinImam = column_exists($pdo, 'jadwal_kegiatan', 'pembuka_santri_id')
        ? 'LEFT JOIN santri si ON si.id = j.pembuka_santri_id' : '';
    $joinP1 = column_exists($pdo, 'jadwal_kegiatan', 'petugas1_santri_id')
        ? 'LEFT JOIN santri sp1 ON sp1.id = j.petugas1_santri_id' : '';
    $joinP2 = column_exists($pdo, 'jadwal_kegiatan', 'petugas2_santri_id')
        ? 'LEFT JOIN santri sp2 ON sp2.id = j.petugas2_santri_id' : '';

    $selImam = column_exists($pdo, 'jadwal_kegiatan', 'pembuka_santri_id')
        ? 'j.pembuka_santri_id, COALESCE(si.' . $namaSantri . ', "") AS imam_nama'
        : 'NULL AS pembuka_santri_id, "" AS imam_nama';
    $selP1 = column_exists($pdo, 'jadwal_kegiatan', 'petugas1_santri_id')
        ? 'j.petugas1_santri_id, COALESCE(sp1.' . $namaSantri . ', "") AS petugas1_nama'
        : 'NULL AS petugas1_santri_id, "" AS petugas1_nama';
    $selP2 = column_exists($pdo, 'jadwal_kegiatan', 'petugas2_santri_id')
        ? 'j.petugas2_santri_id, COALESCE(sp2.' . $namaSantri . ', "") AS petugas2_nama'
        : 'NULL AS petugas2_santri_id, "" AS petugas2_nama';

    $st = $pdo->prepare('
        SELECT j.id, j.kegiatan_id, j.tingkatan, j.hari_ke, j.jam_mulai, j.jam_selesai,
               k.nama_kegiatan,
               ' . $selImam . ',
               ' . $selP1 . ',
               ' . $selP2 . '
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id AND k.is_active = 1
        ' . $joinImam . '
        ' . $joinP1 . '
        ' . $joinP2 . '
        WHERE UPPER(COALESCE(k.kategori_kegiatan, "TAALIM")) = "JAMAAH"
          AND (j.hari_ke = 0 OR j.hari_ke = :hari)
        ORDER BY j.jam_mulai ASC, k.nama_kegiatan ASC, j.tingkatan ASC
    ');
    $st->execute(['hari' => $hariKe]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    /** @var array<string, array<string,mixed>> $grup */
    $grup = [];
    foreach ($rows as $row) {
        $kel = jadwal_tingkatan_kelompok_dari_nama((string) ($row['tingkatan'] ?? '')) ?? 'putra';
        $kunci = (int) ($row['kegiatan_id'] ?? 0)
            . '|' . substr((string) ($row['jam_mulai'] ?? ''), 0, 8)
            . '|' . substr((string) ($row['jam_selesai'] ?? ''), 0, 8)
            . '|' . $kel;
        if (!isset($grup[$kunci])) {
            $mwId = jadwal_jamaah_munawib_id_hari($pdo, $hariKe, $kel);
            $mwNama = '';
            if ($mwId > 0 && table_exists($pdo, 'munawib')) {
                $stMw = $pdo->prepare('SELECT nama FROM munawib WHERE id = :id LIMIT 1');
                $stMw->execute(['id' => $mwId]);
                $mwNama = trim((string) ($stMw->fetchColumn() ?: ''));
            }
            $grup[$kunci] = [
                'kunci' => $kunci,
                'kegiatan_id' => (int) ($row['kegiatan_id'] ?? 0),
                'nama_kegiatan' => (string) ($row['nama_kegiatan'] ?? ''),
                'jam_mulai' => (string) ($row['jam_mulai'] ?? ''),
                'jam_selesai' => (string) ($row['jam_selesai'] ?? ''),
                'kelompok' => $kel,
                'kelompok_label' => jadwal_jamaah_kelompok_label($kel),
                'jadwal_ids' => [],
                'pembuka_santri_id' => (int) ($row['pembuka_santri_id'] ?? 0),
                'imam_nama' => trim((string) ($row['imam_nama'] ?? '')),
                'petugas1_santri_id' => (int) ($row['petugas1_santri_id'] ?? 0),
                'petugas1_nama' => trim((string) ($row['petugas1_nama'] ?? '')),
                'petugas2_santri_id' => (int) ($row['petugas2_santri_id'] ?? 0),
                'petugas2_nama' => trim((string) ($row['petugas2_nama'] ?? '')),
                'munawib_id' => $mwId,
                'munawib_nama' => $mwNama,
            ];
        }
        $grup[$kunci]['jadwal_ids'][] = (int) ($row['id'] ?? 0);
        // Ambil penugasan non-kosong pertama bila slot berbeda
        if ((int) ($grup[$kunci]['pembuka_santri_id'] ?? 0) <= 0 && (int) ($row['pembuka_santri_id'] ?? 0) > 0) {
            $grup[$kunci]['pembuka_santri_id'] = (int) $row['pembuka_santri_id'];
            $grup[$kunci]['imam_nama'] = trim((string) ($row['imam_nama'] ?? ''));
        }
        if ((int) ($grup[$kunci]['petugas1_santri_id'] ?? 0) <= 0 && (int) ($row['petugas1_santri_id'] ?? 0) > 0) {
            $grup[$kunci]['petugas1_santri_id'] = (int) $row['petugas1_santri_id'];
            $grup[$kunci]['petugas1_nama'] = trim((string) ($row['petugas1_nama'] ?? ''));
        }
        if ((int) ($grup[$kunci]['petugas2_santri_id'] ?? 0) <= 0 && (int) ($row['petugas2_santri_id'] ?? 0) > 0) {
            $grup[$kunci]['petugas2_santri_id'] = (int) $row['petugas2_santri_id'];
            $grup[$kunci]['petugas2_nama'] = trim((string) ($row['petugas2_nama'] ?? ''));
        }
    }

    return array_values($grup);
}

/**
 * @return array{ok:bool,pesan:string,updated:int}
 */
function presensi_petugas_jamaah_simpan_grup(
    PDO $pdo,
    array $jadwalIds,
    int $imamId,
    int $petugas1Id,
    int $petugas2Id
): array {
    ensure_jadwal_petugas_jamaah_santri_columns($pdo);
    $ids = [];
    foreach ($jadwalIds as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    $ids = array_values($ids);
    if ($ids === []) {
        return ['ok' => false, 'pesan' => 'Tidak ada slot jadwal untuk disimpan.', 'updated' => 0];
    }

    foreach ([$imamId, $petugas1Id, $petugas2Id] as $sid) {
        $cek = sesi_presensi_pembuka_santri_id_sah($pdo, $sid);
        if (!$cek['ok']) {
            return ['ok' => false, 'pesan' => (string) $cek['pesan'], 'updated' => 0];
        }
    }

    $imamId = $imamId > 0 ? $imamId : null;
    $petugas1Id = $petugas1Id > 0 ? $petugas1Id : null;
    $petugas2Id = $petugas2Id > 0 ? $petugas2Id : null;

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sql = '
        UPDATE jadwal_kegiatan
        SET pembuka_santri_id = ?,
            petugas1_santri_id = ?,
            petugas2_santri_id = ?
        WHERE id IN (' . $ph . ')
    ';
    $params = array_merge([$imamId, $petugas1Id, $petugas2Id], $ids);
    $st = $pdo->prepare($sql);
    $st->execute($params);

    return [
        'ok' => true,
        'pesan' => 'Penugasan Jamaah disimpan untuk ' . count($ids) . ' slot.',
        'updated' => $st->rowCount(),
    ];
}

/**
 * Ringkas jadwal Ta'lim: pembimbing + munawib aktif (bila ada penugasan).
 *
 * @return list<array<string,mixed>>
 */
function presensi_petugas_taalim_baris(PDO $pdo, int $hariKe): array
{
    ensure_kegiatan_kategori_column($pdo);
    if ($hariKe < 1 || $hariKe > 7) {
        $hariKe = (int) date('N');
    }
    if (!table_exists($pdo, 'jadwal_kegiatan') || !table_exists($pdo, 'kegiatan')) {
        return [];
    }
    munawib_ensure_schema($pdo);

    $st = $pdo->prepare('
        SELECT j.id, j.kegiatan_id, j.tingkatan, j.jam_mulai, j.jam_selesai, j.pembimbing_id,
               k.nama_kegiatan,
               COALESCE(p.nama_pembimbing, "") AS pembimbing_nama
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id AND k.is_active = 1
        LEFT JOIN pembimbing p ON p.id = j.pembimbing_id
        WHERE UPPER(COALESCE(k.kategori_kegiatan, "TAALIM")) = "TAALIM"
          AND (j.hari_ke = 0 OR j.hari_ke = :hari)
        ORDER BY j.jam_mulai ASC, k.nama_kegiatan ASC, j.tingkatan ASC
        LIMIT 200
    ');
    $st->execute(['hari' => $hariKe]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $tanggal = date('Y-m-d');
    $out = [];
    foreach ($rows as $row) {
        $mwNama = '';
        $pembimbingId = (int) ($row['pembimbing_id'] ?? 0);
        $jadwalId = (int) ($row['id'] ?? 0);
        $kegiatanId = (int) ($row['kegiatan_id'] ?? 0);
        if (table_exists($pdo, 'munawib_penugasan') && table_exists($pdo, 'munawib')) {
            $stMw = $pdo->prepare('
                SELECT m.nama
                FROM munawib_penugasan mp
                INNER JOIN munawib m ON m.id = mp.munawib_id AND m.is_aktif = 1
                WHERE mp.status = "AKTIF"
                  AND mp.tanggal_mulai <= :tgl AND mp.tanggal_selesai >= :tgl
                  AND (
                    (mp.jadwal_kegiatan_id IS NOT NULL AND mp.jadwal_kegiatan_id = :jid)
                    OR (mp.kegiatan_id IS NOT NULL AND mp.kegiatan_id = :kid)
                    OR (mp.pembimbing_id IS NOT NULL AND mp.pembimbing_id = :pid AND :pid > 0)
                  )
                ORDER BY mp.id DESC
                LIMIT 1
            ');
            $stMw->execute([
                'tgl' => $tanggal,
                'jid' => $jadwalId,
                'kid' => $kegiatanId,
                'pid' => $pembimbingId,
            ]);
            $mwNama = trim((string) ($stMw->fetchColumn() ?: ''));
        }
        $out[] = [
            'id' => $jadwalId,
            'nama_kegiatan' => (string) ($row['nama_kegiatan'] ?? ''),
            'tingkatan' => (string) ($row['tingkatan'] ?? ''),
            'jam_mulai' => (string) ($row['jam_mulai'] ?? ''),
            'jam_selesai' => (string) ($row['jam_selesai'] ?? ''),
            'pembimbing_nama' => trim((string) ($row['pembimbing_nama'] ?? '')),
            'munawib_nama' => $mwNama,
        ];
    }

    return $out;
}
