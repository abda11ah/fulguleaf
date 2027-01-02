<?php

declare(strict_types=1);

namespace Pluxleaf\Core;

use Pluxleaf\Services\Settings;
use Pluxleaf\Services\Translations;

/**
 * Fresh-install flow used by install.php (web). Validates the combined form,
 * writes storage/database.php, applies the per-engine SQL files, creates the
 * initial admin account and writes the .install_done lock. There is no
 * automatic schema upgrade afterwards: schemas/schema.*.sql are the single
 * source for table definitions, applied only here.
 */
class Installer
{
    public function __construct(private readonly Config $config)
    {
    }

    public static function isInstalled(Config $config): bool
    {
        return is_file($config->root . '/.install_done');
    }

    public static function markInstalled(Config $config): void
    {
        @file_put_contents($config->root . '/.install_done', gmdate('Y-m-d\TH:i:s\Z') . "\n", LOCK_EX);
    }

    /**
     * Prefixed Pluxleaf tables already present in the submitted database
     * (empty when the database is unreachable-free of Pluxleaf tables).
     *
     * @param array<string, mixed> $input
     * @return list<string>
     */
    public function existingTables(array $input): array
    {
        $result = $this->validate($input);
        if ($result['errors'] !== []) {
            throw new \InvalidArgumentException(implode(' ', $result['errors']));
        }
        $v = $result['values'];
        $cfg = $v['driver'] === 'sqlite'
            ? ['driver' => 'sqlite', 'sqlite_path' => $v['sqlite_path']]
            : [
                'driver' => $v['driver'], 'host' => $v['host'], 'port' => (int) $v['port'],
                'database' => $v['database'], 'user' => $v['user'], 'password' => $v['password'],
            ];
        $pdo = $this->rawPdo($v['driver'], $cfg);
        return $this->existingTablesOn($pdo, $v['driver'], $v['db_prefix']);
    }

    /** @return list<string> */
    private function existingTablesOn(\PDO $pdo, string $driver, string $prefix): array
    {
        $names = array_map(static fn(string $t): string => $prefix . $t, Database::TABLES);
        $marks = implode(',', array_fill(0, count($names), '?'));
        if ($driver === 'sqlite') {
            $sql = "SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ($marks)";
        } elseif ($driver === 'pgsql') {
            $sql = "SELECT tablename AS name FROM pg_tables WHERE schemaname = 'public' AND tablename IN ($marks)";
        } else {
            $sql = "SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($marks)";
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($names);
        return array_map('strval', array_column($stmt->fetchAll(), 'name'));
    }

    private function dropTables(\PDO $pdo, string $driver, string $prefix): void
    {
        if ($driver === 'mariadb' || $driver === 'mysql') {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        } elseif ($driver === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = OFF');
        }
        try {
            foreach (array_reverse(Database::TABLES) as $logical) {
                $quoted = $driver === 'pgsql'
                    ? 'public."' . str_replace('"', '""', $prefix . $logical) . '"'
                    : ($driver === 'sqlite'
                        ? '"' . str_replace('"', '""', $prefix . $logical) . '"'
                        : '`' . str_replace('`', '``', $prefix . $logical) . '`');
                $cascade = $driver === 'pgsql' ? ' CASCADE' : '';
                $pdo->exec("DROP TABLE IF EXISTS $quoted$cascade");
            }
        } finally {
            if ($driver === 'mariadb' || $driver === 'mysql') {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            } elseif ($driver === 'sqlite') {
                $pdo->exec('PRAGMA foreign_keys = ON');
            }
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{values: array<string, string>, errors: array<string, string>}
     */
    public function validate(array $input): array
    {
        $values = [
            'driver' => (string) ($input['driver'] ?? 'sqlite'),
            'sqlite_path' => trim((string) ($input['sqlite_path'] ?? '')),
            'host' => trim((string) ($input['host'] ?? '127.0.0.1')),
            'port' => trim((string) ($input['port'] ?? '')),
            'database' => trim((string) ($input['database'] ?? '')),
            'user' => trim((string) ($input['user'] ?? '')),
            'password' => (string) ($input['password'] ?? ''),
            'db_prefix' => trim((string) ($input['db_prefix'] ?? '')),
            'tables_action' => (string) ($input['tables_action'] ?? ''),
            'username' => trim((string) ($input['username'] ?? '')),
            'admin_password' => (string) ($input['admin_password'] ?? ''),
            'admin_password_confirm' => (string) ($input['admin_password_confirm'] ?? ''),
            'base_url' => trim((string) ($input['base_url'] ?? '')),
            'site_title' => trim((string) ($input['site_title'] ?? '')),
            'theme' => (string) ($input['theme'] ?? 'default'),
        ];
        $errors = [];
        if ($values['db_prefix'] !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $values['db_prefix']) !== 1) {
            $errors['db_prefix'] = 'invalid_db_prefix';
        }
        if (!in_array($values['tables_action'], ['', 'overwrite', 'skip'], true)) {
            $errors['tables_action'] = 'invalid_tables_action';
        }
        if (!in_array($values['driver'], ['sqlite', 'mariadb', 'pgsql'], true)) {
            $errors['driver'] = 'invalid_driver';
        }
        if ($values['driver'] === 'sqlite') {
            if ($values['sqlite_path'] === '') {
                $values['sqlite_path'] = $this->config->defaultSqlitePath();
            }
        } else {
            if ($values['host'] === '') {
                $errors['host'] = 'host_required';
            }
            if (
                $values['port'] === '' || !ctype_digit($values['port'])
                || (int) $values['port'] < 1 || (int) $values['port'] > 65535
            ) {
                $errors['port'] = 'invalid_port';
            }
            if ($values['database'] === '') {
                $errors['database'] = 'database_name_required';
            }
            if ($values['user'] === '') {
                $errors['user'] = 'database_user_required';
            }
        }
        if ($values['username'] === '') {
            $errors['username'] = 'username_required';
        }
        if ($values['admin_password'] === '') {
            $errors['admin_password'] = 'password_required';
        }
        if ($values['admin_password'] !== $values['admin_password_confirm']) {
            $errors['admin_password_confirm'] = 'passwords_do_not_match';
        }
        if (!in_array($values['theme'], Settings::themes(), true)) {
            $errors['theme'] = 'invalid_theme';
        }
        $rawBase = $values['base_url'];
        if (strpos($rawBase, '://') !== false) {
            $parsed = parse_url($rawBase, PHP_URL_PATH);
            $rawBase = is_string($parsed) ? $parsed : '';
        }
        $basePath = valid_origin($rawBase);
        if ($values['base_url'] !== '' && $basePath === '' && trim($rawBase, '/') !== '') {
            $errors['base_url'] = 'invalid_base_url';
        }
        $values['base_path'] = $basePath;
        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function install(array $input): array
    {
        $result = $this->validate($input);
        if ($result['errors'] !== []) {
            throw new \InvalidArgumentException(implode(' ', $result['errors']));
        }
        $v = $result['values'];
        $driver = $v['driver'];
        $writerInput = $driver === 'sqlite'
            ? ['driver' => 'sqlite', 'sqlite_path' => $v['sqlite_path'], 'db_prefix' => $v['db_prefix']]
            : [
                'driver' => $driver,
                'host' => $v['host'],
                'port' => (int) $v['port'],
                'database' => $v['database'],
                'user' => $v['user'],
                'password' => $v['password'],
                'db_prefix' => $v['db_prefix'],
            ];
        (new DatabaseConfigWriter($this->config))->save($writerInput);

        $suffix = $driver === 'sqlite' ? 'sqlite' : ($driver === 'pgsql' ? 'psql' : 'mariadb');
        $schemaFile = $this->config->root . '/schemas/schema.' . $suffix . '.sql';
        $initFile = $this->config->root . '/schemas/init.' . $suffix . '.sql';

        $cfg = Database::loadConfig($this->config);
        $pdo = $this->rawPdo($driver, $cfg);
        $action = $v['tables_action'];
        $existing = $this->existingTablesOn($pdo, $driver, $v['db_prefix']);
        if ($existing !== [] && $action === '') {
            throw new \InvalidArgumentException('tables_already_exist');
        }
        if ($action === 'overwrite' && $existing !== []) {
            $this->dropTables($pdo, $driver, $v['db_prefix']);
        }
        if ($action !== 'skip') {
            foreach ([$schemaFile, $initFile] as $file) {
                $this->applySqlFile($pdo, $file, $v['db_prefix'], $driver);
            }
        }

        $db = Database::connect($this->config, $cfg);
        $this->createAdmin($db, $v['username'], $v['admin_password']);
        $settings = new Settings($db);
        $settings->set('theme', $v['theme']);
        if ($v['site_title'] !== '') {
            $translations = Translations::create($this->config);
            foreach ($translations->locales() as $loc) {
                $all = $translations->all($loc);
                $all['site_title'] = $v['site_title'];
                $translations->save($loc, $all);
            }
        }
        $this->writeBaseUrl($v['base_path']);
        self::markInstalled($this->config);
        return $v;
    }

    /** @param array<string, mixed> $cfg */
    private function rawPdo(string $driver, array $cfg): \PDO
    {
        if ($driver === 'sqlite') {
            $path = (string) ($cfg['sqlite_path'] ?? $this->config->defaultSqlitePath());
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0700, true);
            }
            $pdo = new \PDO('sqlite:' . $path, null, null, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON');
            return $pdo;
        }
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (string) ($cfg['port'] ?? ($driver === 'pgsql' ? '5432' : '3306'));
        $name = (string) ($cfg['database'] ?? '');
        $user = (string) ($cfg['user'] ?? '');
        $password = (string) ($cfg['password'] ?? '');
        $dsn = $driver === 'pgsql'
            ? "pgsql:host={$host};port={$port};dbname={$name}"
            : "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        return new \PDO($dsn, $user, $password, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    /**
     * Explicit (non-regex) prefixing of the logical schema/init SQL: every
     * known table phrase is rewritten with strtr, once, longest first by
     * construction of the pair list. Handles CREATE/INSERT/FROM/JOIN/
     * UPDATE/REFERENCES/TABLE contexts plus PostgreSQL sequence literals
     * and MariaDB FK constraint names (unique per shared database).
     */
    private function prefixSql(string $sql, string $prefix, string $driver = ''): string
    {
        if ($sql === '' || ($prefix === '' && $driver !== 'pgsql')) {
            return $sql;
        }
        $qual = $driver === 'pgsql' ? 'public.' : '';
        $pairs = ['CONSTRAINT fk_' => 'CONSTRAINT ' . $prefix . 'fk_'];
        foreach (Database::TABLES as $table) {
            $pairs['CREATE TABLE ' . $table] = 'CREATE TABLE ' . $qual . $prefix . $table;
            $pairs['INSERT INTO ' . $table] = 'INSERT INTO ' . $qual . $prefix . $table;
            $pairs['FROM ' . $table] = 'FROM ' . $qual . $prefix . $table;
            $pairs['JOIN ' . $table] = 'JOIN ' . $qual . $prefix . $table;
            $pairs['UPDATE ' . $table] = 'UPDATE ' . $qual . $prefix . $table;
            $pairs['REFERENCES ' . $table] = 'REFERENCES ' . $qual . $prefix . $table;
            $pairs["pg_get_serial_sequence('" . $table . "'"] = "pg_get_serial_sequence('" . $qual . $prefix . $table . "'";
        }
        return strtr($sql, $pairs);
    }

    private function applySqlFile(\PDO $pdo, string $file, string $prefix = '', string $driver = ''): void
    {
        $sql = $this->prefixSql((string) @file_get_contents($file), $prefix, $driver);
        foreach (explode(";\n", $sql) as $statement) {
            $lines = [];
            foreach (explode("\n", $statement) as $line) {
                if (strpos($line, '--') === 0) {
                    continue;
                }
                $lines[] = $line;
            }
            $statement = trim(implode("\n", $lines));
            if ($statement === '') {
                continue;
            }
            $pdo->exec($statement);
        }
    }

    private function createAdmin(Database $db, string $username, string $password): void
    {
        $db->execute('DELETE FROM ' . $db->table('users') . ' WHERE username = ?', [$username]);
        if ($username !== 'admin') {
            $db->execute('DELETE FROM ' . $db->table('users') . ' WHERE username = ?', ['admin']);
        }
        $db->execute(
            'INSERT INTO ' . $db->table('users') . ' (username, password_hash, created_at) VALUES (?, ?, ?)',
            [$username, password_hash($password, PASSWORD_DEFAULT), time()]
        );
    }

    private function writeBaseUrl(string $basePath): void
    {
        $envFile = $this->config->root . '/.env';
        $lines = is_file($envFile) ? file($envFile, FILE_IGNORE_NEW_LINES) : [];
        if (!is_array($lines)) {
            $lines = [];
        }
        $found = false;
        foreach ($lines as $i => $line) {
            if (strpos(trim((string) $line), 'BASE_URL=') === 0) {
                $lines[$i] = 'BASE_URL=' . $basePath;
                $found = true;
            }
        }
        if (!$found) {
            $lines[] = 'BASE_URL=' . $basePath;
        }
        @file_put_contents($envFile, implode("\n", $lines) . "\n", LOCK_EX);
        putenv('BASE_URL=' . $basePath);
        $_ENV['BASE_URL'] = $basePath;
    }
}
