<?php

declare(strict_types=1);

namespace Pluxleaf\Services;
use Pluxleaf\Core\Database;

class Settings
{
    public const DEFAULTS = [
        'theme' => 'default',
        'captcha_provider' => '',
        'captcha_site_key' => '',
        'login_captcha_enabled' => '0',
        'header_html' => '',
        'footer_html' => '',
        'logo_filename' => '',
        'sitemap_in_menu' => '1',
        'downloads_in_menu' => '1',
        'mobile_menu_position' => 'right',
        'timezone' => 'UTC',
        'measurement_system' => 'metric',
        'login_max_attempts' => '5',
        'login_window_seconds' => '180',
        'login_lock_seconds' => '20',
    ];

    public static function perPageValue(?string $value): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw)) {
            return 10;
        }
        $n = (int) $raw;
        if ($n < 1) {
            return 10;
        }
        return min($n, 1000);
    }

    public static function timezoneValue(?string $value): string
    {
        $tz = trim((string) $value);
        if ($tz === '' || !in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            return 'UTC';
        }
        return $tz;
    }

    public static function measurementValue(?string $value): string
    {
        $v = strtolower(trim((string) $value));
        return $v === 'imperial' ? 'imperial' : 'metric';
    }

    public static function mobileMenuPosition(?string $value): string
    {
        $position = strtolower(trim((string) $value));
        return in_array($position, ['left', 'right'], true) ? $position : 'right';
    }

    public static function bool(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
    }

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, string> */
    public function all(): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM settings');
        $out = self::DEFAULTS;
        foreach ($rows as $row) {
            if (is_string($row['key'] ?? null)) {
                $out[$row['key']] = (string) ($row['value'] ?? '');
            }
        }
        return $out;
    }

    public function get(string $key, ?string $default = null): string
    {
        $all = $this->all();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }
        return $default ?? (self::DEFAULTS[$key] ?? '');
    }

    public function set(string $key, string $value): void
    {
        $keyCol = $this->db->quoteIdentifier('key');
        $valueCol = $this->db->quoteIdentifier('value');
        $updated = $this->db->execute("UPDATE settings SET {$valueCol} = ? WHERE {$keyCol} = ?", [$value, $key]);
        if ($updated === 0) {
            $exists = $this->db->fetchOne("SELECT * FROM settings WHERE {$keyCol} = ?", [$key]);
            if ($exists === null) {
                $this->db->execute("INSERT INTO settings ({$keyCol}, {$valueCol}) VALUES (?, ?)", [$key, $value]);
            }
        }
    }

    /** @return list<string> */
    public static function themes(): array
    {
        return ['default', 'light', 'dark', 'sepia', 'ocean', 'forest', 'slate', 'stone', 'rose', 'blue', 'green', 'orange'];
    }

    /** @return array{ring: string, fill: string, highlight: string} */
    public static function themeSwatch(string $theme): array
    {
        return match ($theme) {
            'light' => ['ring' => '#d6d3d1', 'fill' => '#ffffff', 'highlight' => '#d9491d'],
            'dark' => ['ring' => '#27272a', 'fill' => '#18181b', 'highlight' => '#a1a1aa'],
            'sepia' => ['ring' => '#7a4f1d', 'fill' => '#e6d3ae', 'highlight' => '#f8f1e3'],
            'ocean' => ['ring' => '#0f4c81', 'fill' => '#4a9bd1', 'highlight' => '#d6ecfa'],
            'forest' => ['ring' => '#1f3d28', 'fill' => '#2f5e3b', 'highlight' => '#7fce8b'],
            'slate' => ['ring' => '#0f172a', 'fill' => '#334155', 'highlight' => '#cbd5e1'],
            'stone' => ['ring' => '#44403c', 'fill' => '#78716c', 'highlight' => '#e7e5e4'],
            'rose' => ['ring' => '#9f1239', 'fill' => '#fb7185', 'highlight' => '#ffe4e6'],
            'blue' => ['ring' => '#1d4ed8', 'fill' => '#60a5fa', 'highlight' => '#dbeafe'],
            'green' => ['ring' => '#15803d', 'fill' => '#4ade80', 'highlight' => '#dcfce7'],
            'orange' => ['ring' => '#c2410c', 'fill' => '#fb923c', 'highlight' => '#ffedd5'],
            default => ['ring' => '#b83c16', 'fill' => '#f26a3d', 'highlight' => '#ffd7c2'],
        };
    }

    public static function resolveTheme(?string $value): string
    {
        return in_array($value, self::themes(), true) ? (string) $value : 'default';
    }
}
