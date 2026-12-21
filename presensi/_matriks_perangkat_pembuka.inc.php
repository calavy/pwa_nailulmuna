<?php

declare(strict_types=1);

/**
 * Ringkasan sekali lihat: whitelist HP + matriks aturan pembuka sesi.
 * Dipakai di perangkat.php dan jendela.php.
 *
 * Variabel opsional:
 * - $matriksPerangkatAktif: list perangkat (jika belum di-set, diload di sini)
 * - $matriksTampilkanLinkPerangkat: bool, default true bila bukan halaman perangkat
 */

if (!function_exists('presensi_scan_perangkat_daftar')) {
    require_once dirname(__DIR__) . '/helpers/presensi_scan_perangkat.php';
}

$matriksPerangkatAktif = $matriksPerangkatAktif ?? null;
if (!is_array($matriksPerangkatAktif)) {
    presensi_scan_perangkat_ensure_schema($pdo);
    $matriksPerangkatAktif = presensi_scan_perangkat_daftar($pdo, 'aktif');
}
$matriksTampilkanLinkPerangkat = $matriksTampilkanLinkPerangkat ?? true;
$matriksPadaHalamanPerangkat = $matriksPadaHalamanPerangkat ?? false;

/**
 * Pecah label undangan menjadi nama + pos (konvensi: "Nama @ Pos" / "Nama · Pos" / "Nama | Pos").
 *
 * @return array{nama:string,pos:string}
 */
$matriksPecahLabel = static function (string $label): array {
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
};
?>
<div class="border rounded p-3 mb-4 bg-white">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h2 class="h6 mb-0">Matriks perangkat &amp; pembuka sesi</h2>
        <div class="d-flex flex-wrap gap-2">
            <a class="small" href="<?= htmlspecialchars(app_href('/presensi/petugas.php')) ?>">Petugas &amp; Perangkat</a>
            <?php if ($matriksTampilkanLinkPerangkat && !$matriksPadaHalamanPerangkat): ?>
                <a class="small" href="<?= htmlspecialchars(app_href('/presensi/perangkat.php')) ?>">Kelola perangkat</a>
            <?php endif; ?>
        </div>
    </div>
    <p class="text-muted small mb-3 mb-md-2">
        Sekali lihat: HP whitelist dan siapa yang boleh membuka sesi lewat scan pertama setelah jam mulai.
        Cadangan darurat: buka manual di jendela Ketertiban.
    </p>

    <div class="row g-3">
        <div class="col-lg-6">
            <h3 class="small text-uppercase text-muted mb-2">Perangkat HP whitelist</h3>
            <?php if ($matriksPerangkatAktif === []): ?>
                <p class="small text-muted mb-0">Belum ada HP terdaftar. Buat undangan di halaman perangkat.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th>Nama</th>
                            <th>Pos</th>
                            <th>Status / token</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($matriksPerangkatAktif as $p): ?>
                            <?php
                            $pecah = $matriksPecahLabel((string) ($p['label'] ?? ''));
                            $statusP = strtolower(trim((string) ($p['status'] ?? 'aktif')));
                            $tokenHint = 'terdaftar #' . (int) ($p['id'] ?? 0);
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($pecah['nama']) ?></td>
                                <td class="small"><?= htmlspecialchars($pecah['pos']) ?></td>
                                <td class="small">
                                    <span class="badge text-bg-<?= $statusP === 'aktif' ? 'success' : 'secondary' ?>"><?= htmlspecialchars($statusP !== '' ? $statusP : 'aktif') ?></span>
                                    <span class="text-muted ms-1"><?= htmlspecialchars($tokenHint) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="form-text small mb-0 mt-1">Pos diambil dari label undangan (contoh: <code>HP Pak Ahmad @ Masjid</code>).</p>
            <?php endif; ?>
        </div>
        <div class="col-lg-6">
            <h3 class="small text-uppercase text-muted mb-2">Aturan pembuka sesi (scan pertama)</h3>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th>Jenis</th>
                        <th>Boleh buka otomatis</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr>
                        <td><strong>Jamaah</strong> (sholat)</td>
                        <td class="small">Imam, Petugas 1, Petugas 2, atau Munawib harian</td>
                    </tr>
                    <tr>
                        <td><strong>Ta'lim</strong> / pengajian</td>
                        <td class="small">Munawib dan Pembimbing saja (tanpa Petugas 1/2)</td>
                    </tr>
                    <tr>
                        <td><strong>Cadangan darurat</strong></td>
                        <td class="small">Buka manual Ketertiban di jendela presensi mulai <strong>H+10</strong> (wajib alasan; status log = Buka Manual)</td>
                    </tr>
                    </tbody>
                </table>
            </div>
            <p class="form-text small mb-0 mt-1">
                Sesi tanpa pembukaan hingga jadwal berakhir tetap <em>tidak tercatat</em> (bukan ALPA).
            </p>
        </div>
    </div>
</div>
