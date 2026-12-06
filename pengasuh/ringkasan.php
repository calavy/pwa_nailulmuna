<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';

require_roles(['kiai']);

$pageTitle = 'Ringkasan';
$bodyClass = 'page-pengasuh-portal';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="pg-shell-stub">
    <p class="mb-0">Ringkasan segera hadir.</p>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
