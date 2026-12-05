<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/user_permissions.php';

require_roles(['admin', 'pengurus']);

$allowedMap = get_allowed_permission_key_map($pdo);
if (is_array($allowedMap) && !isset($allowedMap['kesehatan'])) {
    set_flash('error', 'Akun ini tidak punya kunci Rekomendasi kesehatan. Minta super admin menambahkannya.');
    header('Location: ' . app_href('/dashboard.php'));
    exit;
}

$pageTitle = 'Rekomendasi kesehatan';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <h1 class="h4 mb-1">Rekomendasi kesehatan</h1>
    <p class="text-muted mb-0 small">Antrean pemeriksaan izin sakit. Alur pengesahan belum dihubungkan.</p>
</div>

<div class="alert alert-light border mb-0">
    Belum ada antrean. Saklar izin sakit wali dan formulir pemeriksaan akan menyusul.
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
