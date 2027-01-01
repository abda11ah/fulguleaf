<?php

declare(strict_types=1);

namespace Fulguleaf\Services;

/**
 * Formats a stored ISO 8601 UTC datetime for display.
 *
 * Styles are official ICU patterns consumed by IntlDateFormatter
 * (ext-intl): month/day names, numerals and 12/24h rendering come from
 * ICU for the target locale, in the configured display timezone.
 * An empty style uses the locale's LONG date / SHORT time format.
 * Invalid patterns fall back to that default, then to PHP's native
 * date() pattern if ext-intl is unavailable.
 */
class DateFormatter
{
    /** Current UTC time in the storage format: ISO 8601 with Z suffix. */
    public static function nowIso(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }

    public static function format(?string $datetime, ?string $style = null, string $locale = 'en_US', string $timezone = 'UTC'): string
    {
        $value = trim((string) $datetime);
        if ($value === '') {
            return '';
        }
        try {
            $dt = (ctype_digit(ltrim($value, '-')) && strlen(ltrim($value, '-')) >= 9)
                ? new \DateTimeImmutable('@' . $value)
                : new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return $value;
        }
        try {
            $tz = new \DateTimeZone($timezone);
        } catch (\Throwable) {
            $tz = new \DateTimeZone('UTC');
        }
        $dt = $dt->setTimezone(new \DateTimeZone('UTC'))->setTimezone($tz);
        $pattern = trim((string) $style);

        if (class_exists(\IntlDateFormatter::class)) {
            $formatter = $pattern === ''
                ? \IntlDateFormatter::create($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, $tz, \IntlDateFormatter::GREGORIAN)
                : \IntlDateFormatter::create($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $tz, \IntlDateFormatter::GREGORIAN, $pattern);
            if ($formatter === false && $pattern !== '') {
                $formatter = \IntlDateFormatter::create($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, $tz, \IntlDateFormatter::GREGORIAN);
            }
            if ($formatter !== false) {
                $out = $formatter->format($dt->getTimestamp());
                if (is_string($out) && $out !== '') {
                    return $out;
                }
            }
        }
        return $dt->format('Y-m-d H:i');
    }
}
