<?php
declare(strict_types=1);

function app_encoding_convert(string $value, string $to, string $from): ?string
{
    if (function_exists('mb_convert_encoding')) {
        $available = array_map('strtolower', mb_list_encodings());
        if (in_array(strtolower($to), $available, true) && in_array(strtolower($from), $available, true)) {
            try {
                return mb_convert_encoding($value, $to, $from);
            } catch (ValueError) {
            }
        }
    }

    if (function_exists('iconv')) {
        try {
            $converted = @iconv($from, $to, $value);
            return $converted === false ? null : $converted;
        } catch (ValueError) {
        }
    }

    return null;
}

function app_encoding_is_valid_utf8(string $value): bool
{
    return function_exists('mb_check_encoding')
        ? mb_check_encoding($value, 'UTF-8')
        : preg_match('//u', $value) === 1;
}

function app_repair_encoding_candidate(string $value): ?array
{
    if (!app_encoding_is_valid_utf8($value)
        || preg_match('/[\x{0980}-\x{09FF}]/u', $value) === 1
        || preg_match('/[ÓÃÂ¦§ªº░▒▓┐└┬┼]/u', $value) !== 1) {
        return null;
    }

    foreach (['CP850', 'CP437', 'Windows-1252'] as $codepage) {
        $bytes = app_encoding_convert($value, $codepage, 'UTF-8');
        if ($bytes === null || !app_encoding_is_valid_utf8($bytes)
            || preg_match('/[\x{0980}-\x{09FF}]/u', $bytes) !== 1) {
            continue;
        }

        $roundTrip = app_encoding_convert($bytes, 'UTF-8', $codepage);
        if ($roundTrip === $value) {
            return ['value' => $bytes, 'codepage' => $codepage];
        }
    }

    return null;
}

function app_looks_garbled(string $value): bool
{
    return app_repair_encoding_candidate($value) !== null;
}
