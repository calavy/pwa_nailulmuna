<?php

/**
 * Satu sumber pengaturan lokal: file .env di akar proyek.
 * Nilai yang sudah ada di lingkungan sistem tidak ditimpa.
 */

function pondok_load_env(?string $path = null): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    $path = $path ?? dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (!is_file($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }
        $eq = strpos($line, '=');
        if ($eq === false) {
            continue;
        }
        $key = trim(substr($line, 0, $eq));
        if ($key === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
            continue;
        }
        if (getenv($key) !== false) {
            continue;
        }
        $value = trim(substr($line, $eq + 1));
        $len = strlen($value);
        if ($len >= 2) {
            $quote = $value[0];
            if (($quote === '"' || $quote === "'") && $value[$len - 1] === $quote) {
                $value = substr($value, 1, -1);
            }
        }
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
    }
}

function pondok_app_mode(): string
{
    pondok_load_env();
    $mode = getenv('APP_MODE');
    if ($mode !== false && trim((string) $mode) !== '') {
        return strtolower(trim((string) $mode));
    }

    return strtolower(trim((string) ($GLOBALS['pondok_env'] ?? '')));
}

function pondok_is_latihan(): bool
{
    return pondok_app_mode() === 'latihan';
}

/**
 * Pesan WhatsApp yang tidak dikirim saat ruang latihan.
 *
 * @return array{success:bool,skipped:bool,skipped_reason:string,http_code:int,error:string,response:string,target:string,attempts:int}
 */
function pondok_latihan_wa_blocked(string $target, string $kind, string $message): array
{
    $snippet = preg_replace('/\s+/u', ' ', $message) ?? $message;
    if (function_exists('mb_substr')) {
        $snippet = mb_substr($snippet, 0, 180);
    } else {
        $snippet = substr($snippet, 0, 180);
    }
    $kind = trim($kind) !== '' ? trim($kind) : 'general';
    error_log('[latihan] WA tidak dikirim kind=' . $kind . ' target=' . $target . ' pesan=' . $snippet);

    return [
        'success' => false,
        'skipped' => true,
        'skipped_reason' => 'latihan',
        'http_code' => 0,
        'error' => '',
        'response' => 'latihan',
        'target' => $target,
        'attempts' => 0,
    ];
}
