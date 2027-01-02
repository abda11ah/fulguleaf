<?php

declare(strict_types=1);

namespace Pluxleaf\Core;
use Pluxleaf\Exceptions\DatabaseException;
use Pluxleaf\Exceptions\ServiceUnavailableException;
use Pluxleaf\Exceptions\ValidationException;

use PDO;
use PDOException;

/**
 * Database connection factory and configuration holder (SQLite default, MariaDB switchable).
 */
class Database
{
    /** @var list<string> Logical (unprefixed) Pluxleaf table names. */
    public const TABLES = [
        'users', 'settings', 'categories', 'category_closure', 'articles',
        'pages', 'downloads', 'comments', 'login_attempts', 'sessions',
    ];

    public function __construct(
        public readonly PDO $pdo,
        public readonly string $dbPrefix = '',
    ) {
    }

    /** Physical table name for a logical name under this connection's prefix. */
    public function table(string $logical): string
    {
        // PostgreSQL: qualify with public so a prefix cannot collide with a
        // pg_catalog object of the same name (e.g. prefix pg_ + settings).
        return $this->driver() === 'pgsql'
            ? 'public.' . $this->dbPrefix . $logical
            : $this->dbPrefix . $logical;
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
                'db_prefix' => '',
            ];
        }
        if (($all['driver'] ?? 'sqlite') === 'sqlite') {
            $all['sqlite_path'] = $all['sqlite_path'] ?? ($config->storageDir() . '/database.sqlite');
        }
        $all['db_prefix'] = trim((string) ($all['db_prefix'] ?? ''));
        return $all;
    }

    /** @param array<string, mixed> $cfg */
    public static function connect(Config $config, ?array $cfg = null): self
    {
        $cfg ??= self::loadConfig($config);
        $driver = (string) ($cfg['driver'] ?? 'sqlite');
        $configFile = $config->databaseConfigPath();
        $prefix = trim((string) ($cfg['db_prefix'] ?? ''));
        $probeTable = $driver === 'pgsql' ? 'public.' . $prefix . 'settings' : $prefix . 'settings';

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
                    $pdo->query("SELECT 1 FROM {$probeTable} LIMIT 1");
                } catch (PDOException) {
                    throw new DatabaseException(
                        "The MariaDB database is not initialised. Run install.php, or edit the database configuration file ($configFile) to return to SQLite."
                    );
                }
                return new self($pdo, $prefix);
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
                    $pdo->query("SELECT 1 FROM {$probeTable} LIMIT 1");
                } catch (PDOException) {
                    throw new DatabaseException(
                        "The PostgreSQL database is not initialised. Run install.php, or edit the database configuration file ($configFile) to return to SQLite."
                    );
                }
                return new self($pdo, $prefix);
            }

            $path = (string) ($cfg['sqlite_path'] ?? $config->defaultSqlitePath());
            if (!is_file($path) || filesize($path) === 0) {
                throw new DatabaseException(
                    "The SQLite database file is missing or empty. Run install.php (see README.md), or edit the database configuration file ($configFile)."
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
                $pdo->query("SELECT 1 FROM {$probeTable} LIMIT 1");
            } catch (PDOException) {
                throw new DatabaseException(
                    "The database schema is not initialised. Run install.php, "
                        . "or edit the database configuration file ($configFile)."
                );
            }
            return new self($pdo, $prefix);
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
