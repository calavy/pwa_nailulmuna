<?php

if (!function_exists('pondok_is_latihan')) {
    require_once dirname(__DIR__, 2) . '/config/env.php';
}
if (!pondok_is_latihan() || !empty($GLOBALS['pondok_latihan_banner_shown'])) {
    return;
}
$GLOBALS['pondok_latihan_banner_shown'] = true;
?>
<style>
    .ruang-latihan-banner {
        position: sticky;
        top: 0;
        z-index: 5000;
        background: #9a3412;
        color: #fff;
        text-align: center;
        font: 800 0.84rem/1.3 system-ui, sans-serif;
        letter-spacing: 0.16em;
        padding: 0.45rem 0.75rem;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.28);
    }
    @media print {
        .ruang-latihan-banner { display: none !important; }
    }
</style>
<div class="ruang-latihan-banner" role="status">RUANG LATIHAN</div>
