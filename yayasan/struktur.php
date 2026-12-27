<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/app_path.php';
require_once __DIR__ . '/../helpers/pengurus.php';

require_roles(['admin', 'pengurus']);
pengurus_ensure_schema($pdo);

/**
 * @return list<array<string,mixed>>
 */
function yayasan_struktur_cari_pengurus(PDO $pdo, string $jabatan, string $bidang = ''): array
{
    if (!pengurus_tabel_siap($pdo)) {
        return [];
    }
    $sql = 'SELECT * FROM pengurus WHERE status = "aktif" AND LOWER(TRIM(COALESCE(jabatan, ""))) LIKE :jab';
    $params = ['jab' => '%' . mb_strtolower($jabatan) . '%'];
    if ($bidang !== '') {
        $sql .= ' AND LOWER(TRIM(COALESCE(bidang, ""))) LIKE :bid';
        $params['bid'] = '%' . mb_strtolower($bidang) . '%';
    }
    $sql .= ' ORDER BY nama_lengkap ASC';
    $st = $pdo->prepare($sql);
    $st->execute($params);

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$tingkat = [
    1 => [
        ['id' => 'pengasuh', 'jabatan' => 'Pengasuh', 'bidang' => '', 'label' => 'Pengasuh'],
    ],
    2 => [
        ['id' => 'ketua', 'jabatan' => 'Ketua Yayasan', 'bidang' => '', 'label' => 'Ketua Yayasan'],
    ],
    3 => [
        ['id' => 'kabid-kes', 'jabatan' => 'Kepala Bidang', 'bidang' => 'Kesehatan', 'label' => 'Kepala Bidang Kesehatan'],
        ['id' => 'kabid-tertib', 'jabatan' => 'Kepala Bidang', 'bidang' => 'Ketertiban', 'label' => 'Kepala Bidang Ketertiban'],
    ],
    4 => [
        ['id' => 'koord-kes', 'jabatan' => 'Koordinator', 'bidang' => 'Kesehatan', 'label' => 'Koordinator Kesehatan'],
        ['id' => 'koord-tertib', 'jabatan' => 'Koordinator', 'bidang' => 'Ketertiban', 'label' => 'Koordinator Ketertiban'],
    ],
    5 => [
        ['id' => 'awan-kes', 'jabatan' => "A'wan", 'bidang' => 'Kesehatan', 'label' => "A'wan Kesehatan"],
        ['id' => 'awan-tertib', 'jabatan' => "A'wan", 'bidang' => 'Ketertiban', 'label' => "A'wan Ketertiban"],
    ],
];

$pilih = trim((string) ($_GET['kotak'] ?? ''));
$dataKotak = [];
$labelKotak = [];
foreach ($tingkat as $items) {
    foreach ($items as $item) {
        $dataKotak[$item['id']] = yayasan_struktur_cari_pengurus($pdo, $item['jabatan'], $item['bidang']);
        $labelKotak[$item['id']] = $item['label'];
    }
}
$detail = ($pilih !== '' && isset($dataKotak[$pilih])) ? $dataKotak[$pilih] : [];
$detailLabel = $labelKotak[$pilih] ?? '';

$pageTitle = 'Struktur';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.struktur-bagan { display: flex; flex-direction: column; align-items: center; gap: .35rem; }
.struktur-row { display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; width: 100%; }
.struktur-kotak {
    min-width: 11rem;
    max-width: 16rem;
    border: 1px solid #c5d4e4;
    border-radius: .6rem;
    background: #fff;
    padding: .7rem .8rem;
    text-align: center;
    text-decoration: none;
    color: inherit;
}
.struktur-kotak:hover, .struktur-kotak.is-aktif { border-color: #1e3a5f; background: #f4f7fb; }
.struktur-kotak .jabatan { font-weight: 700; color: #1e3a5f; font-size: .9rem; }
.struktur-kotak .nama { font-size: .8rem; margin-top: .25rem; }
.struktur-garis { width: 2px; height: .9rem; background: #c5d4e4; }
</style>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1">Yayasan</p>
    <h1 class="h4 mb-1">Struktur</h1>
    <p class="text-muted mb-0">Bagan Pengasuh, Ketua Yayasan, Kepala Bidang, Koordinator, dan A'wan. Klik kotak untuk melihat data pengurus.</p>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body struktur-bagan">
        <?php $nomor = 0; ?>
        <?php foreach ($tingkat as $items): ?>
            <?php if ($nomor > 0): ?><div class="struktur-garis"></div><?php endif; ?>
            <div class="struktur-row">
                <?php foreach ($items as $item): ?>
                    <?php
                    $isi = $dataKotak[$item['id']];
                    $namaTampil = $isi === []
                        ? 'Belum diisi'
                        : implode(', ', array_map(static fn(array $r): string => (string) $r['nama_lengkap'], $isi));
                    ?>
                    <a class="struktur-kotak<?= $pilih === $item['id'] ? ' is-aktif' : '' ?>" href="<?= htmlspecialchars(app_href('/yayasan/struktur.php?kotak=' . rawurlencode($item['id']))) ?>">
                        <div class="jabatan"><?= htmlspecialchars($item['label']) ?></div>
                        <div class="nama<?= $isi === [] ? ' text-muted' : '' ?>"><?= htmlspecialchars($namaTampil) ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php $nomor++; ?>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($pilih !== '' && $detailLabel !== ''): ?>
<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5 mb-3"><?= htmlspecialchars($detailLabel) ?></h2>
        <?php if ($detail === []): ?>
            <p class="text-muted mb-0">Belum ada pengurus aktif pada jabatan ini. Isi jabatan dan bidang di Data Pengurus.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>NIP</th>
                            <th>Nama</th>
                            <th>No. HP</th>
                            <th>Jabatan</th>
                            <th>Bidang</th>
                            <th>Sumber</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($detail as $row): ?>
                        <tr>
                            <td class="font-monospace small"><?= htmlspecialchars((string) ($row['nip_pengurus'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string) ($row['nama_lengkap'] ?? '')) ?></td>
                            <td><?= trim((string) ($row['no_hp'] ?? '')) !== '' ? htmlspecialchars((string) $row['no_hp']) : '—' ?></td>
                            <td><?= htmlspecialchars((string) ($row['jabatan'] ?? '—')) ?></td>
                            <td><?= htmlspecialchars((string) ($row['bidang'] ?? '—')) ?></td>
                            <td><?= htmlspecialchars((string) ($row['sumber_asal'] ?? '—')) ?></td>
                            <td><?= htmlspecialchars((string) ($row['status'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/footer.php';
