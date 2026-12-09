<?php
declare(strict_types=1);

/**
 * helpers/input.php
 * -----------------------------------------------------------------------------
 * Strict server-side input parsing and length/bounds helpers for $_POST/$_GET.
 * -----------------------------------------------------------------------------
 */

/**
 * Extract a trimmed string from an input array and enforce maximum character length.
 *
 * @param array<string, mixed> $src
 * @param string $key
 * @param int $max
 * @param bool $required
 * @return string|null Returns null if missing, not a string, empty when required, or exceeds $max
 */
function input_string(array $src, string $key, int $max, bool $required = false): ?string
{
    if (!array_key_exists($key, $src)) {
        return $required ? null : '';
    }

    $raw = $src[$key];
    if (!is_string($raw)) {
        return null;
    }

    $val = trim($raw);
    if ($required && $val === '') {
        return null;
    }

    $len = function_exists('mb_strlen')
        ? mb_strlen($val, 'UTF-8')
        : (preg_match_all('/./us', $val) ?: strlen($val));

    if ($len > $max) {
        return null;
    }

    return $val;
}

/**
 * Extract a finite decimal number within [$min, $max], rounded to 2 decimal places.
 *
 * @param array<string, mixed> $src
 * @param string $key
 * @param float $min
 * @param float $max
 * @param int $scale
 * @return float|null
 */
function input_decimal(array $src, string $key, float $min = 0.0, float $max = 9999999999.99, int $scale = 2): ?float
{
    if (!array_key_exists($key, $src)) {
        return null;
    }

    $raw = $src[$key];
    if (is_string($raw)) {
        $raw = trim($raw);
    }

    if (!is_numeric($raw)) {
        return null;
    }

    $val = (float)$raw;
    if (!is_finite($val) || $val < $min || $val > $max) {
        return null;
    }

    return round($val, max(0, $scale));
}

/**
 * Extract an integer within [$min, $max].
 *
 * @param array<string, mixed> $src
 * @param string $key
 * @param int $min
 * @param int $max
 * @return int|null
 */
function input_int(array $src, string $key, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): ?int
{
    if (!array_key_exists($key, $src)) {
        return null;
    }

    $raw = $src[$key];
    if (is_string($raw)) {
        $raw = trim($raw);
    }

    if (is_int($raw)) {
        $val = $raw;
    } elseif (is_string($raw) && preg_match('/^-?\d+$/', $raw)) {
        $val = (int)$raw;
    } else {
        return null;
    }

    if ($val < $min || $val > $max) {
        return null;
    }

    return $val;
}

/**
 * Extract and validate a calendar date in strict YYYY-MM-DD format.
 *
 * @param array<string, mixed> $src
 * @param string $key
 * @return string|null Validated YYYY-MM-DD string, or null if missing/invalid
 */
function input_date(array $src, string $key): ?string
{
    $val = input_string($src, $key, 20);
    if ($val === null || $val === '') {
        return null;
    }

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $val, $m)) {
        return null;
    }

    if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return null;
    }

    return $val;
}

/**
 * Escape SQL LIKE wildcard characters (\, %, _) for safe substring matching.
 *
 * @param string $value
 * @return string
 */
function escape_like(string $value): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
}
