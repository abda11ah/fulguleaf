<?php

declare(strict_types=1);

namespace Pluxleaf\Core;

/**
 * Single runtime configuration backed by JSON (config.json next to index.php).
 * Holds application environment, base URL, path and session settings and
 * the active database connection configuration (SQLite path or server
 * credentials). Database content settings (theme, CAPTCHA in settings table…)
 * remain in the database settings table.
 */
class Config
{
    /** Fallback only: site_name in config.json overrides it. */
    private const DEFAULT_SITE_NAME = 'Pluxleaf';

    public const CONFIG_FILE = 'config.json';

    public readonly string $env;

    /** @var array<string, mixed> */
    private array $data;

    private readonly JsonFile $file;

    public function __construct(public readonly string $root)
    {
        $this->file = new JsonFile($root . '/' . self::CONFIG_FILE, 0600);
        $this->data = $this->loadData();
        $raw = (string) ($this->data['app_env'] ?? 'production');
        // Closed, validated set; unset/unrecognised/malformed behaves as production.
        $this->env = in_array($raw, ['production', 'test'], true) ? $raw : 'production';
    }

    /** @return array<string, mixed> */
    private static function skeletonDefaults(): array
    {
        return [
            'site_name' => self::DEFAULT_SITE_NAME,
            'app_env' => 'production',
            'base_url' => '',
            'paths' => [
                'storage' => 'storage',
                'lang' => 'src/Lang',
                'templates' => 'src/Templates',
                'secrets' => 'storage/secrets.php',
            ],
            'session' => [
                'idle_seconds' => 86400,
                'absolute_seconds' => 86400,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function defaultDatabase(): array
    {
        return [
            'driver' => 'sqlite',
            'sqlite_path' => 'storage/database.sqlite',
            'db_prefix' => '',
        ];
    }

    /** @return array<string, mixed> */
    private function loadData(): array
    {
        try {
            $loaded = $this->file->readStrict();
        } catch (\RuntimeException) {
            $loaded = [];
        }
        $data = self::skeletonDefaults();
        foreach (['paths', 'session'] as $section) {
            if (isset($loaded[$section]) && is_array($loaded[$section])) {
                $data[$section] = array_merge($data[$section], $loaded[$section]);
            }
        }
        if (isset($loaded['site_name']) && is_string($loaded['site_name'])) {
            $data['site_name'] = $loaded['site_name'];
        }
        if (isset($loaded['app_env']) && is_string($loaded['app_env'])) {
            $data['app_env'] = $loaded['app_env'];
        }
        if (isset($loaded['base_url']) && is_string($loaded['base_url'])) {
            $data['base_url'] = $loaded['base_url'];
        }
        if (isset($loaded['database']) && is_array($loaded['database']) && $loaded['database'] !== []) {
            $data['database'] = array_merge(['driver' => 'sqlite', 'db_prefix' => ''], $loaded['database']);
        } else {
            $data['database'] = self::defaultDatabase();
        }
        return $data;
    }

    private function persist(): void
    {
        $this->file->write($this->data);
    }

    public function configPath(): string
    {
        return $this->root . '/' . self::CONFIG_FILE;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->data;
    }

    /** Configured site name (site_name in config.json), defaulting to Pluxleaf. */
    public function siteName(): string
    {
        $name = trim((string) ($this->data['site_name'] ?? ''));
        return $name !== '' ? $name : self::DEFAULT_SITE_NAME;
    }

    /** Safe identifier for session cookie / cache keys derived from the site name. */
    public function siteId(): string
    {
        $id = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '_', $this->siteName()));
        $id = trim($id, '_');
        return $id !== '' && !ctype_digit($id) ? $id : strtolower(self::DEFAULT_SITE_NAME);
    }

    public function isTest(): bool
    {
        return $this->env === 'test';
    }

    public function isProduction(): bool
    {
        return $this->env === 'production';
    }

    public function debug(): bool
    {
        return !$this->isProduction();
    }

    public static function normalizeBaseUrl(mixed $value): string
    {
        $base = is_string($value) ? trim($value) : '';
        if ($base === '' || $base === '/' || $base[0] !== '/' || strpos($base, '//') === 0
            || strpos($base, '://') !== false || strpos($base, '..') !== false
            || strpos($base, "\0") !== false) {
            return '';
        }
        return rtrim($base, '/');
    }

    public function baseUrl(): string
    {
        return self::normalizeBaseUrl($this->data['base_url'] ?? '');
    }

    /** Read base_url from config.json without needing an autoloaded Config instance. */
    public static function baseUrlForRoot(string $root): string
    {
        $file = $root . '/' . self::CONFIG_FILE;
        if (!is_file($file) || !is_readable($file)) {
            return '';
        }
        $data = json_decode((string) @file_get_contents($file), true);
        return is_array($data) ? self::normalizeBaseUrl($data['base_url'] ?? '') : '';
    }

    private function resolvePath(mixed $value, string $default): string
    {
        $path = is_string($value) ? trim($value) : '';
        if ($path === '') {
            $path = $default;
        }
        if (strpos($path, "\0") !== false || preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $path)) {
            throw new \InvalidArgumentException('Invalid path in config.json: traversal segments are refused.');
        }
        if ($path[0] === '/') {
            return rtrim($path, '/');
        }
        return rtrim($this->root . '/' . ltrim($path, '/'), '/');
    }

    private function pathSetting(string $key, string $default): string
    {
        $paths = is_array($this->data['paths'] ?? null) ? $this->data['paths'] : [];
        return $this->resolvePath($paths[$key] ?? null, $default);
    }

    public function secretsPath(): string
    {
        return $this->pathSetting('secrets', 'storage/secrets.php');
    }

    public function langDir(): string
    {
        return $this->pathSetting('lang', 'src/Lang');
    }

    public function storageDir(): string
    {
        return $this->pathSetting('storage', 'storage');
    }

    public function templatesDir(): string
    {
        return $this->pathSetting('templates', 'src/Templates');
    }

    public function defaultSqlitePath(): string
    {
        return $this->storageDir() . '/database.sqlite';
    }

    public function uploadsDir(): string
    {
        return $this->storageDir() . '/uploads';
    }

    public function downloadsDir(): string
    {
        return $this->storageDir() . '/downloads';
    }

    /** @return array<string, mixed> Active database connection configuration. */
    public function databaseConfig(): array
    {
        $db = is_array($this->data['database'] ?? null) ? $this->data['database'] : self::defaultDatabase();
        $driver = (string) ($db['driver'] ?? 'sqlite');
        $db['driver'] = $driver;
        $db['db_prefix'] = trim((string) ($db['db_prefix'] ?? ''));
        if ($driver === 'sqlite') {
            $rawPath = $db['sqlite_path'] ?? null;
            $db['sqlite_path'] = $this->resolvePath(
                is_string($rawPath) && $rawPath !== '' ? $rawPath : $this->defaultSqlitePath(),
                $this->defaultSqlitePath()
            );
        }
        return $db;
    }

    /** @param array<string, mixed> $database */
    public function setDatabaseConfig(array $database): void
    {
        $this->data['database'] = $database;
        $this->persist();
    }

    public function setBaseUrl(string $basePath): void
    {
        $this->data['base_url'] = self::normalizeBaseUrl($basePath);
        $this->persist();
    }

    /** @param array<string, mixed> $changes Top-level values; array sections are merged. */
    public function update(array $changes): void
    {
        foreach ($changes as $key => $value) {
            if ($key === 'database') {
                $this->data['database'] = is_array($value) ? $value : $this->data['database'];
            } elseif (is_array($value) && is_array($this->data[$key] ?? null)) {
                $this->data[$key] = array_replace_recursive($this->data[$key], $value);
            } else {
                $this->data[$key] = $value;
            }
        }
        $this->persist();
    }

    public function secrets(): SecretStore
    {
        return new SecretStore($this->secretsPath());
    }

    private function positiveInt(mixed $value, int $default): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }
        return $default;
    }

    public function sessionIdleSeconds(): int
    {
        $session = is_array($this->data['session'] ?? null) ? $this->data['session'] : [];
        return $this->positiveInt($session['idle_seconds'] ?? null, 86400);
    }

    public function sessionAbsoluteSeconds(): int
    {
        $session = is_array($this->data['session'] ?? null) ? $this->data['session'] : [];
        return $this->positiveInt($session['absolute_seconds'] ?? null, 86400);
    }

}
