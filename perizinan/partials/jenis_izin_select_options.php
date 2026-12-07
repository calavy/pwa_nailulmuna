<?php

declare(strict_types=1);

require_once __DIR__ . '/../../helpers/perizinan_jenis.php';

/** @var string $selectedJenis */
/** @var bool $includeSakit */
$selectedJenis = strtoupper(trim((string) ($selectedJenis ?? 'KELUAR')));
if ($selectedJenis === 'PULANG') {
    $selectedJenis = 'TUGAS';
}
$jenisIzinKecuali = array_map('strtoupper', (array) ($jenisIzinKecuali ?? []));
if (!empty($includeSakit) && !in_array('SAKIT', $jenisIzinKecuali, true)): ?>
    <option value="SAKIT" <?= $selectedJenis === 'SAKIT' ? 'selected' : '' ?>>Sakit</option>
<?php endif;
foreach (perizinan_jenis_izin_dropdown() as $kode => $label):
    if (in_array($kode, $jenisIzinKecuali, true) || ($kode === 'SAKIT' && !empty($includeSakit))) {
        continue;
    }
    ?>
    <option value="<?= htmlspecialchars($kode) ?>" <?= $selectedJenis === $kode ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
<?php endforeach; ?>
