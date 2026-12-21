<?php

declare(strict_types=1);

require_once __DIR__ . '/../../helpers/izin_bidang.php';

/** @var bool $keluargaIntiRequired */
$keluargaIntiRequired = !empty($keluargaIntiRequired);
$hubLabel = izin_bidang_hubungan_label();
$namaVal = (string) ($keluargaIntiNama ?? '');
$hubVal = izin_bidang_hubungan_normalize((string) ($keluargaIntiHubungan ?? ''));
$santriSelectId = (string) ($keluargaIntiSantriSelectId ?? 'santri-permohonan-select');
?>
<div class="col-12 mt-1 pt-2 border-top" id="wrap-keluarga-inti">
    <h2 class="h6 mb-1">Keluarga inti (saat kejadian)</h2>
    <p class="small text-muted mb-2">Diisi petugas saat izin diajukan. Tidak perlu tersimpan di data master santri terlebih dahulu.</p>
    <div class="row g-2">
        <div class="col-md-6">
            <label class="form-label">Nama keluarga inti<?= $keluargaIntiRequired ? ' <span class="text-danger">*</span>' : '' ?></label>
            <input type="text" class="form-control" name="keluarga_inti_nama" id="keluarga-inti-nama"
                   maxlength="120" value="<?= htmlspecialchars($namaVal) ?>"
                   placeholder="Nama yang menjemput / dihubungi"
                   <?= $keluargaIntiRequired ? 'required' : '' ?>>
        </div>
        <div class="col-md-6">
            <label class="form-label">Hubungan<?= $keluargaIntiRequired ? ' <span class="text-danger">*</span>' : '' ?></label>
            <select class="form-select" name="keluarga_inti_hubungan" id="keluarga-inti-hubungan" <?= $keluargaIntiRequired ? 'required' : '' ?>>
                <option value="">— pilih —</option>
                <?php foreach ($hubLabel as $kode => $label): ?>
                    <option value="<?= htmlspecialchars($kode) ?>" <?= $hubVal === $kode ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <div class="alert alert-warning small py-2 mb-0 d-none" id="keluarga-inti-ulang-flag" role="status">
                Peringatan: hubungan yang sama sudah muncul untuk santri ini dalam 1 bulan terakhir.
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var hub = document.getElementById('keluarga-inti-hubungan');
    var flag = document.getElementById('keluarga-inti-ulang-flag');
    var santriSel = document.getElementById(<?= json_encode($santriSelectId) ?>);
    if (!hub || !flag) return;
    var url = <?= json_encode(app_href('/perizinan/cek_keluarga_ulang.php')) ?>;
    function cek() {
        var sid = 0;
        if (santriSel) {
            if (santriSel.multiple) {
                var opts = santriSel.selectedOptions || [];
                sid = opts.length ? parseInt(opts[0].value, 10) || 0 : 0;
            } else {
                sid = parseInt(santriSel.value || '0', 10) || 0;
            }
        }
        var h = (hub.value || '').trim();
        if (!sid || !h) {
            flag.classList.add('d-none');
            return;
        }
        fetch(url + '?santri_id=' + encodeURIComponent(String(sid)) + '&hubungan=' + encodeURIComponent(h), {
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (data && data.ulang) flag.classList.remove('d-none');
            else flag.classList.add('d-none');
        }).catch(function () { flag.classList.add('d-none'); });
    }
    hub.addEventListener('change', cek);
    if (santriSel) santriSel.addEventListener('change', cek);
})();
</script>
