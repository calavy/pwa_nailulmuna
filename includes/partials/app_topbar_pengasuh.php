<?php

declare(strict_types=1);

/** Topbar portal pengasuh (kiai): logo + satu nama pondok + Menu. */
$pgBrandTitle = (string) ($appBrandTitle ?? 'Pondok');
$pgLogoHref = (string) ($appLogoHref ?? '');
$pgLogoInitial = (string) ($appLogoInitial ?? 'P');
?>
<header class="app-topbar app-topbar--pengasuh">
    <div class="app-topbar-inner app-topbar-inner--pengasuh">
        <a class="pg-shell-brand" href="<?= htmlspecialchars(app_href('/pengasuh/perizinan.php')) ?>" title="<?= htmlspecialchars($pgBrandTitle) ?>">
            <?php if ($pgLogoHref !== ''): ?>
                <img class="pg-shell-brand__logo" src="<?= htmlspecialchars($pgLogoHref) ?>" alt="" decoding="async">
            <?php else: ?>
                <span class="pg-shell-brand__mark" aria-hidden="true"><?= htmlspecialchars($pgLogoInitial) ?></span>
            <?php endif; ?>
            <span class="pg-shell-brand__name"><?= htmlspecialchars($pgBrandTitle) ?></span>
        </a>
        <div class="dropdown">
            <button type="button" class="pg-shell-menu-btn dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu">
                Menu
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow">
                <li>
                    <a class="dropdown-item" href="<?= htmlspecialchars(app_href('/pengasuh/dashboard.php')) ?>">Dashboard</a>
                </li>
                <li>
                    <a class="dropdown-item" href="<?= htmlspecialchars(app_href('/settings/profil.php')) ?>">Profil saya</a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item text-danger" href="<?= htmlspecialchars(app_href('/logout.php')) ?>">Keluar</a>
                </li>
            </ul>
        </div>
    </div>
</header>
<?php
$pgPath = (string) ($requestPath ?? '');
$pgTab = 'putuskan';
if (str_contains($pgPath, '/pengasuh/dashboard')) {
    $pgTab = 'dashboard';
} elseif (str_contains($pgPath, '/pengasuh/ringkasan')) {
    $pgTab = 'ringkasan';
} elseif (str_contains($pgPath, '/pengasuh/rekap')) {
    $pgTab = 'rekap';
} elseif (!str_contains($pgPath, '/pengasuh/perizinan') && !str_contains($pgPath, '/pengasuh/izin_aksi')) {
    $pgTab = '';
}
?>
<nav class="pg-shell-tabs" aria-label="Navigasi pengasuh">
    <a class="pg-shell-tabs__link<?= $pgTab === 'dashboard' ? ' is-active' : '' ?>" href="<?= htmlspecialchars(app_href('/pengasuh/dashboard.php')) ?>">Dashboard</a>
    <a class="pg-shell-tabs__link<?= $pgTab === 'putuskan' ? ' is-active' : '' ?>" href="<?= htmlspecialchars(app_href('/pengasuh/perizinan.php')) ?>">Putuskan</a>
    <a class="pg-shell-tabs__link<?= $pgTab === 'ringkasan' ? ' is-active' : '' ?>" href="<?= htmlspecialchars(app_href('/pengasuh/ringkasan.php')) ?>">Ringkasan</a>
    <a class="pg-shell-tabs__link<?= $pgTab === 'rekap' ? ' is-active' : '' ?>" href="<?= htmlspecialchars(app_href('/pengasuh/rekap.php')) ?>">Rekap</a>
    <?php if ($pgTab === ''): ?>
    <a class="pg-shell-tabs__link" href="<?= htmlspecialchars(app_href('/pengasuh/dashboard.php')) ?>">Kembali</a>
    <?php endif; ?>
</nav>
