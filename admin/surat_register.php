<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';

require_login();

$qs = trim((string) ($_SERVER['QUERY_STRING'] ?? ''));
$target = '/admin/surat_nomor.php' . ($qs !== '' ? ('?' . $qs) : '');
header('Location: ' . app_href($target));
exit;
