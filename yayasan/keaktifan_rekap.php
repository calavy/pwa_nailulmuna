<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/app.php';
require_once __DIR__ . '/../helpers/app_path.php';

$query = $_SERVER['QUERY_STRING'] ?? '';
$params = [];
if ($query !== '') {
    $map = [];
    parse_str($query, $map);
    $aliases = [
        'mode' => ['mode', 'kb_mode'],
        'month' => ['month', 'kb_month'],
        'year' => ['year', 'kb_year'],
        'tingkatan' => ['tingkatan', 'kb_tingkatan'],
    ];
    foreach ($aliases as $targetKey => $sourceKeys) {
        foreach ($sourceKeys as $sourceKey) {
            if (isset($map[$sourceKey]) && (string) $map[$sourceKey] !== '') {
                $params[$targetKey] = $map[$sourceKey];
                break;
            }
        }
    }
}

$target = app_href('/rekap/santri_bagus.php');
if ($params !== []) {
    $target .= '?' . http_build_query($params);
}
header('Location: ' . $target, true, 302);
exit;
