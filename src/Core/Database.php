<?php

declare(strict_types=1);

namespace Pluxleaf\Core;
use Pluxleaf\Exceptions\DatabaseException;
use Pluxleaf\Exceptions\ServiceUnavailableException;
use Pluxleaf\Exceptions\ValidationException;
use Pluxleaf\Services\Settings;

use PDO;
use PDOException;

/**
 * Database connection factory and configuration holder (SQLite default, MariaDB switchable).
 */
class Database
{
    public function __construct(public readonly PDO $pdo)
    {
    }

    public function driver(): string
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    /** Quote an identifier for the active driver (e.g. reserved column `key`). */
    public function quoteIdentifier(string $name): string
    {
        if ($this->driver() === 'mysql') {
            return '`' . str_replace('`', '``', $name) . '`';
        }
        if ($this->driver() === 'pgsql') {
            return '"' . str_replace('"', '""', $name) . '"';
        }
        return '"' . str_replace('"', '""', $name) . '"';
    }

    /**
     * Current time as a Unix timestamp (BIGINT storage on both drivers).
     * ISO 8601 is an application-layer representation only (toIso8601()).
     */
    public function nowForStorage(): int
    {
        return time();
    }

    /** Convert any stored datetime value to ISO 8601 (app-layer output). */
    public function toIso8601(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            if (is_int($value) || (is_string($value) && ctype_digit(ltrim($value, '-')) && strlen(ltrim($value, '-')) >= 9)) {
                $dt = new \DateTimeImmutable('@' . (int) $value);
            } else {
                $dt = new \DateTimeImmutable((string) $value, new \DateTimeZone('UTC'));
            }
            return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        } catch (\Throwable) {
            return null;
        }
    }

    /** Convert an ISO 8601 app-layer value to a Unix timestamp for storage. */
    public function toStorageDatetime(string $iso): ?int
    {
        $converted = $this->toIso8601($iso);
        if ($converted === null) {
            return null;
        }
        return (new \DateTimeImmutable($converted))->getTimestamp();
    }

    /**
     * Load the database configuration file, creating the SQLite default when absent.
     *
     * @return array<string, mixed>
     */
    public static function loadConfig(Config $config): array
    {
        $store = $config->databaseConfig();
        $path = $store->path();
        if (is_file($path)) {
            try {
                $all = $store->readStrict();
            } catch (\RuntimeException) {
                throw new DatabaseException(
                    "The database configuration file ($path) is corrupt or unreadable. "
                    . "Fix it or restore a valid SQLite/MariaDB configuration."
                );
            }
        } else {
            // Missing config file: default SQLite path; connect() reports an actionable
            // error if the database file/schema is not initialised.
            $all = [];
        }
        if ($all === []) {
            return [
                'driver' => 'sqlite',
                'sqlite_path' => $config->defaultSqlitePath(),
            ];
        }
        if (($all['driver'] ?? 'sqlite') === 'sqlite') {
            $all['sqlite_path'] = $all['sqlite_path'] ?? ($config->storageDir() . '/database.sqlite');
        }
        return $all;
    }

    /** @param array<string, mixed> $cfg */
    public static function connect(Config $config, ?array $cfg = null): self
    {
        $cfg ??= self::loadConfig($config);
        $driver = (string) ($cfg['driver'] ?? 'sqlite');
        $configFile = $config->databaseConfigPath();

        if (!in_array($driver, ['sqlite', 'mariadb', 'mysql', 'pgsql'], true)) {
            throw new DatabaseException(
                "Unknown database driver '$driver' in the database configuration file ($configFile). "
                . "Use 'sqlite', 'mariadb' or 'pgsql' and fix the file to recover."
            );
        }
        try {
            if ($driver === 'mariadb' || $driver === 'mysql') {
                $host = (string) ($cfg['host'] ?? '127.0.0.1');
                $port = (string) ($cfg['port'] ?? '3306');
                $name = (string) ($cfg['database'] ?? strtolower(Config::SITE_NAME));
                $user = (string) ($cfg['user'] ?? '');
                $password = (string) ($cfg['password'] ?? '');
                if ($name === '' || $user === '') {
                    throw new DatabaseException(
                        "Database is not configured: MariaDB requires database name and user. "
                        . "Edit the database configuration file ($configFile) or switch back to SQLite."
                    );
                }
                $dsn = "mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4";
                $pdo = new PDO($dsn, $user, $password, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                try {
                    $pdo->query('SELECT 1 FROM settings LIMIT 1');
                } catch (PDOException) {
                    throw new DatabaseException(
                        "The MariaDB database is not initialised. Apply config/schema.mariadb.sql and "
                        . "config/init.mariadb.sql, or edit the database configuration file ($configFile) to return to SQLite."
                    );
                }
                self::migrate($pdo, 'mariadb');
                return new self($pdo);
            }

            if ($driver === 'pgsql') {
                $host = (string) ($cfg['host'] ?? '127.0.0.1');
                $port = (string) ($cfg['port'] ?? '5432');
                $name = (string) ($cfg['database'] ?? strtolower(Config::SITE_NAME));
                $user = (string) ($cfg['user'] ?? '');
                $password = (string) ($cfg['password'] ?? '');
                if ($name === '' || $user === '') {
                    throw new DatabaseException(
                        "Database is not configured: PostgreSQL requires database name and user. "
                        . "Edit the database configuration file ($configFile) or switch back to SQLite."
                    );
                }
                $dsn = "pgsql:host=$host;port=$port;dbname=$name";
                $pdo = new PDO($dsn, $user, $password, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                try {
                    $pdo->query('SELECT 1 FROM settings LIMIT 1');
                } catch (PDOException) {
                    throw new DatabaseException(
                        "The PostgreSQL database is not initialised. Apply config/schema.psql.sql and "
                        . "config/init.psql.sql, or edit the database configuration file ($configFile) to return to SQLite."
                    );
                }
                self::migrate($pdo, 'pgsql');
                return new self($pdo);
            }

            $path = (string) ($cfg['sqlite_path'] ?? $config->defaultSqlitePath());
            if (!is_file($path) || filesize($path) === 0) {
                throw new DatabaseException(
                    "The SQLite database file is missing or empty. Initialise it with config/schema.sqlite.sql and "
                    . "config/init.sqlite.sql (see README.md), or edit the database configuration file ($configFile)."
                );
            }
            @chmod($path, 0600);
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            try {
                $pdo->query('SELECT 1 FROM settings LIMIT 1');
            } catch (PDOException) {
                throw new DatabaseException(
                    "The database schema is not initialised. Apply config/schema.sqlite.sql and config/init.sqlite.sql "
                    . "to $path (see README.md) or edit the database configuration file ($configFile)."
                );
            }
            self::migrate($pdo, 'sqlite');
            return new self($pdo);
        } catch (DatabaseException $e) {
            throw $e;
        } catch (PDOException $e) {
            $safe = $e->getMessage();
            if ($driver === 'mariadb' || $driver === 'mysql') {
                $safe = 'MariaDB connection failed.';
            }
            throw new DatabaseException(
                "Cannot connect to the database ($safe). Check the database configuration file ($configFile) "
                . "or switch back to SQLite there."
            );
        }
    }

    /**
     * Idempotently add tables/columns/settings introduced after the original
     * schema so existing Task-1 databases keep working without a re-init.
     */
    private static function migrate(PDO $pdo, string $driver): void
    {
        try {
            if ($driver === 'sqlite') {
                $cols = array_map(
                    static fn (array $r): string => (string) ($r['name'] ?? ''),
                    $pdo->query('PRAGMA table_info(articles)')->fetchAll(PDO::FETCH_ASSOC)
                );
                if (!in_array('in_menu', $cols, true)) {
                    $pdo->exec('ALTER TABLE articles ADD COLUMN in_menu INTEGER NOT NULL DEFAULT 0');
                }
                if (!in_array('published_at', $cols, true)) {
                    $pdo->exec('ALTER TABLE articles ADD COLUMN published_at INTEGER NULL');
                }
                $pdo->exec('CREATE TABLE IF NOT EXISTS pages (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    category_id INTEGER NULL REFERENCES categories(id) ON DELETE SET NULL,
                    title TEXT NOT NULL,
                    slug TEXT NOT NULL UNIQUE,
                    body_html TEXT NOT NULL DEFAULT \'\',
                    in_menu INTEGER NOT NULL DEFAULT 1,
                    created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
                    updated_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
                )');
                $pageCols = array_map(
                    static fn (array $r): string => (string) ($r['name'] ?? ''),
                    $pdo->query('PRAGMA table_info(pages)')->fetchAll(PDO::FETCH_ASSOC)
                );
                if (!in_array('category_id', $pageCols, true)) {
                    $pdo->exec('ALTER TABLE pages ADD COLUMN category_id INTEGER NULL REFERENCES categories(id) ON DELETE SET NULL');
                }
                $pdo->exec('CREATE TABLE IF NOT EXISTS downloads (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    title TEXT NOT NULL,
                    description TEXT NOT NULL DEFAULT \'\',
                    filename TEXT NOT NULL,
                    original_name TEXT NOT NULL,
                    mime TEXT NOT NULL DEFAULT \'application/octet-stream\',
                    size INTEGER NOT NULL DEFAULT 0,
                    created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
                )');
                $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)');
                foreach (Settings::DEFAULTS as $key => $value) {
                    $stmt->execute([$key, $value]);
                }
                // Currency is locale metadata (lang files), not a DB setting.
                $pdo->exec("DELETE FROM settings WHERE key = 'locale_currencies'");
                // BIGINT Unix timestamps everywhere: convert legacy
                // 'Y-m-d H:i:s' / ISO 8601 text rows to epoch integers once.
                // (SQLite columns keep their declared type; values are epochs.)
                $epochCols = [
                    'categories' => ['created_at', 'updated_at'],
                    'articles' => ['created_at', 'updated_at', 'published_at'],
                    'pages' => ['created_at', 'updated_at'],
                    'comments' => ['created_at'],
                    'downloads' => ['created_at'],
                ];
                foreach ($epochCols as $table => $cols) {
                    foreach ($cols as $col) {
                        $pdo->exec("UPDATE {$table} SET {$col} = CAST(strftime('%s', REPLACE(REPLACE({$col}, 'T', ' '), 'Z', '')) AS INTEGER) WHERE {$col} IS NOT NULL AND CAST({$col} AS TEXT) LIKE '%-%'");
                    }
                }
                return;
            }
            if ($driver === 'pgsql') {
                $epochCols = [
                    'categories' => ['created_at', 'updated_at'],
                    'articles' => ['created_at', 'updated_at', 'published_at'],
                    'pages' => ['created_at', 'updated_at'],
                    'comments' => ['created_at'],
                    'downloads' => ['created_at'],
                ];
                foreach ($epochCols as $table => $cols) {
                    foreach ($cols as $col) {
                        $stmt = $pdo->prepare("SELECT data_type FROM information_schema.columns WHERE table_name = ? AND column_name = ?");
                        $stmt->execute([$table, $col]);
                        $type = strtolower((string) ($stmt->fetchColumn() ?: ''));
                        if (in_array($type, ['character varying', 'text'], true)) {
                            $pdo->exec("ALTER TABLE {$table} ALTER COLUMN {$col} TYPE BIGINT USING CASE WHEN {$col} IS NULL THEN NULL ELSE CAST(EXTRACT(EPOCH FROM REPLACE(REPLACE({$col}::text, 'T', ' '), 'Z', '')::timestamp) AS BIGINT) END");
                        } elseif (strpos($type, 'timestamp') === 0 || $type === 'date') {
                            $pdo->exec("ALTER TABLE {$table} ALTER COLUMN {$col} TYPE BIGINT USING CAST(EXTRACT(EPOCH FROM {$col}) AS BIGINT)");
                        }
                    }
                }
                $stmt = $pdo->prepare('INSERT INTO settings ("key", "value") VALUES (?, ?) ON CONFLICT ("key") DO NOTHING');
                foreach (Settings::DEFAULTS as $key => $value) {
                    $stmt->execute([$key, $value]);
                }
                $pdo->exec("DELETE FROM settings WHERE \"key\" = 'locale_currencies'");
                return;
            }
            $cols = array_map(
                static fn (array $r): string => (string) ($r['Field'] ?? ''),
                $pdo->query('SHOW COLUMNS FROM articles')->fetchAll(PDO::FETCH_ASSOC)
            );
            if (!in_array('in_menu', $cols, true)) {
                $pdo->exec('ALTER TABLE articles ADD COLUMN in_menu TINYINT(1) NOT NULL DEFAULT 0');
            }
            if (!in_array('published_at', $cols, true)) {
                $pdo->exec('ALTER TABLE articles ADD COLUMN published_at BIGINT NULL');
            }
            $pdo->exec('CREATE TABLE IF NOT EXISTS pages (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                category_id INT NULL,
                title VARCHAR(255) NOT NULL,
                slug VARCHAR(190) NOT NULL UNIQUE,
                body_html MEDIUMTEXT NOT NULL,
                in_menu TINYINT(1) NOT NULL DEFAULT 1,
                created_at BIGINT NOT NULL DEFAULT UNIX_TIMESTAMP(),
                updated_at BIGINT NOT NULL DEFAULT UNIX_TIMESTAMP(),
                CONSTRAINT fk_pages_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $pageCols = array_map(
                static fn (array $r): string => (string) ($r['Field'] ?? ''),
                $pdo->query('SHOW COLUMNS FROM pages')->fetchAll(PDO::FETCH_ASSOC)
            );
            if (!in_array('category_id', $pageCols, true)) {
                $pdo->exec('ALTER TABLE pages ADD COLUMN category_id INT NULL');
                try {
                    $pdo->exec('ALTER TABLE pages ADD CONSTRAINT fk_pages_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL');
                } catch (PDOException) {
                    // Existing data/schema may already define an equivalent constraint.
                }
            }
            $pdo->exec('CREATE TABLE IF NOT EXISTS downloads (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                description TEXT NOT NULL,
                filename VARCHAR(255) NOT NULL,
                original_name VARCHAR(255) NOT NULL,
                mime VARCHAR(190) NOT NULL DEFAULT \'application/octet-stream\',
                size BIGINT NOT NULL DEFAULT 0,
                created_at BIGINT NOT NULL DEFAULT UNIX_TIMESTAMP()
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            // BIGINT Unix timestamps everywhere: convert legacy temporal
            // or string columns to epoch integers once. ISO 8601 exists
            // only at the application layer (Database::toIso8601()).
            $epochCols = [
                'categories' => ['created_at', 'updated_at'],
                'articles' => ['created_at', 'updated_at', 'published_at'],
                'pages' => ['created_at', 'updated_at'],
                'comments' => ['created_at'],
                'downloads' => ['created_at'],
            ];
            $pdo->exec("SET time_zone = '+00:00'");
            foreach ($epochCols as $table => $cols) {
                $colInfo = [];
                foreach ($pdo->query("SHOW COLUMNS FROM {$table}")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $colInfo[(string) $r['Field']] = $r;
                }
                foreach ($cols as $col) {
                    if (!isset($colInfo[$col])) {
                        continue;
                    }
                    $type = strtolower((string) ($colInfo[$col]['Type'] ?? ''));
                    $null = (($colInfo[$col]['Null'] ?? 'YES') === 'YES' || $col === 'published_at') ? 'NULL' : 'NOT NULL';
                    if (strpos($type, 'datetime') === 0 || strpos($type, 'timestamp') === 0) {
                        $pdo->exec("ALTER TABLE {$table} MODIFY {$col} VARCHAR(35) {$null}");
                        $type = 'varchar(35)';
                    }
                    if (strpos($type, 'varchar') === 0 || strpos($type, 'text') === 0) {
                        $pdo->exec("UPDATE {$table} SET {$col} = REPLACE(REPLACE({$col}, 'T', ' '), 'Z', '') WHERE {$col} IS NOT NULL AND {$col} LIKE '%T%'");
                        $pdo->exec("UPDATE {$table} SET {$col} = UNIX_TIMESTAMP({$col}) WHERE {$col} IS NOT NULL AND CAST({$col} AS CHAR) LIKE '%-%'");
                        $pdo->exec("ALTER TABLE {$table} MODIFY {$col} BIGINT {$null}");
                    }
                }
            }
            $stmt = $pdo->prepare('INSERT IGNORE INTO settings (`key`, `value`) VALUES (?, ?)');
            foreach (Settings::DEFAULTS as $key => $value) {
                $stmt->execute([$key, $value]);
            }
            // Currency is locale metadata (lang files), not a DB setting.
            $pdo->exec("DELETE FROM settings WHERE `key` = 'locale_currencies'");
        } catch (PDOException $e) {
            throw new DatabaseException(
                'The database schema could not be upgraded automatically: ' . $e->getMessage()
                . '. Re-initialise with config/schema.sqlite.sql and config/init.sqlite.sql if needed.'
            );
        }
    }

    /** @return list<array<string, mixed>> */
    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function execute(string $sql, array $params = []): int
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'database is locked') !== false || stripos($msg, 'database table is locked') !== false) {
                throw new ServiceUnavailableException('The database is busy; please retry in a moment.', 'database_busy');
            }
            if (stripos($msg, 'UNIQUE constraint failed') !== false || stripos($msg, 'Duplicate entry') !== false) {
                throw new ValidationException('A record with that unique value already exists.', 'duplicate_record');
            }
            throw $e;
        }
    }

    public function lastInsertId(): int
    {
        if ($this->driver() === 'pgsql') {
            return (int) $this->pdo->query('SELECT lastval()')->fetchColumn();
        }
        return (int) $this->pdo->lastInsertId();
    }

    public function transaction(callable $fn): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $fn();
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
