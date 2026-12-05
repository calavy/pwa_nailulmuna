<?php

declare(strict_types=1);

/**
 * Jalankan berkas migrations/NNN_nama.sql yang belum tercatat di schema_migrasi.
 *
 *   php scripts/jalankan_migrasi.php
 *   php scripts/jalankan_migrasi.php --terapkan
 *
 * Tanpa --terapkan, skrip hanya menampilkan daftar. Database kerja
 * pwa_nailulmuna dan database hosting ditolak saat --terapkan.
 */

require_once __DIR__ . '/../config/database.php';

$terapkan = in_array('--terapkan', $argv ?? [], true);
$namaDb = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$dilarang = ['pwa_nailulmuna', 'u700125577_pwanailulmuna'];

echo 'Database: ' . $namaDb . "\n";
echo 'Mode: ' . ($terapkan ? 'terapkan' : 'daftar saja') . "\n";

if ($terapkan && in_array(strtolower($namaDb), $dilarang, true)) {
    fwrite(STDERR, "Migrasi ditolak pada database kerja {$namaDb}.\n");
    exit(1);
}

$folder = dirname(__DIR__) . '/migrations';
$berkas = [];
foreach (scandir($folder) ?: [] as $nama) {
    if (!preg_match('/^(\d{3})_([a-z0-9_]+)\.sql$/', $nama, $cocok)) {
        continue;
    }
    $berkas[(int) $cocok[1]] = [
        'nomor' => (int) $cocok[1],
        'nama' => $cocok[2],
        'path' => $folder . DIRECTORY_SEPARATOR . $nama,
    ];
}
ksort($berkas);

$sudah = [];
$adaPencatat = (bool) $pdo->query("
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrasi'
")->fetchColumn();
if ($adaPencatat) {
    foreach ($pdo->query('SELECT nomor FROM schema_migrasi')->fetchAll(PDO::FETCH_COLUMN) as $nomor) {
        $sudah[(int) $nomor] = true;
    }
}

$menunggu = [];
foreach ($berkas as $item) {
    if (!isset($sudah[$item['nomor']])) {
        $menunggu[] = $item;
    }
}

if ($menunggu === []) {
    echo "Tidak ada migrasi yang menunggu.\n";
    exit(0);
}

foreach ($menunggu as $item) {
    echo sprintf("Menunggu %03d_%s.sql\n", $item['nomor'], $item['nama']);
}

if (!$terapkan) {
    echo "Tambahkan --terapkan untuk menjalankannya.\n";
    exit(0);
}

foreach ($menunggu as $item) {
    $sql = (string) file_get_contents($item['path']);
    echo sprintf("Menjalankan %03d_%s.sql\n", $item['nomor'], $item['nama']);
    try {
        foreach (migrasi_pernyataan($sql) as $pernyataan) {
            $pdo->exec($pernyataan);
        }
        $catat = $pdo->prepare('
            INSERT INTO schema_migrasi (nomor, nama, dijalankan_pada)
            VALUES (:nomor, :nama, NOW())
        ');
        $catat->execute([
            'nomor' => $item['nomor'],
            'nama' => $item['nama'],
        ]);
    } catch (Throwable $e) {
        fwrite(STDERR, 'Gagal pada ' . sprintf('%03d', $item['nomor']) . ': ' . $e->getMessage() . "\n");
        exit(1);
    }
}

echo "Selesai.\n";

/**
 * @return list<string>
 */
function migrasi_pernyataan(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    $hasil = [];
    $buf = '';
    $kutip = '';
    $panjang = strlen($sql);
    for ($i = 0; $i < $panjang; $i++) {
        $huruf = $sql[$i];
        if ($kutip === '') {
            if ($huruf === "'" || $huruf === '"') {
                $kutip = $huruf;
                $buf .= $huruf;
                continue;
            }
            if ($huruf === ';') {
                $pernyataan = trim($buf);
                if ($pernyataan !== '') {
                    $hasil[] = $pernyataan;
                }
                $buf = '';
                continue;
            }
            $buf .= $huruf;
            continue;
        }
        $buf .= $huruf;
        if ($huruf === $kutip) {
            $lanjut = $i + 1 < $panjang ? $sql[$i + 1] : '';
            if ($lanjut === $kutip) {
                $buf .= $lanjut;
                $i++;
                continue;
            }
            $kutip = '';
        }
    }
    $sisa = trim($buf);
    if ($sisa !== '') {
        $hasil[] = $sisa;
    }

    return $hasil;
}
