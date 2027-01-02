<?php

declare(strict_types=1);

namespace Pluxleaf\Core;

/**
 * Database configuration persistence (outside the database and web root).
 */
class DatabaseConfigWriter
{
    public function __construct(private readonly Config $config)
    {
    }

    /** @param array<string, mixed> $input */
    public function save(array $input): void
    {
        $store = $this->config->databaseConfig();
        $old = $store->read();
        $requested = (string) ($input['driver'] ?? 'sqlite');
        $driver = in_array($requested, ['mariadb', 'pgsql'], true) ? $requested : 'sqlite';
        // Explicit db_prefix wins; omitted (Admin settings) keeps the stored one.
        $prefix = array_key_exists('db_prefix', $input)
            ? trim((string) $input['db_prefix'])
            : trim((string) ($old['db_prefix'] ?? ''));
        if ($driver === 'sqlite') {
            $new = [
                'driver' => 'sqlite',
                'sqlite_path' => (string) ($input['sqlite_path'] ?? ($old['sqlite_path'] ?? ($this->config->defaultSqlitePath()))),
                'db_prefix' => $prefix,
            ];
        } else {
            $new = [
                'driver' => $driver,
                'host' => trim((string) ($input['host'] ?? '127.0.0.1')),
                'port' => ($input['port'] ?? '') !== '' && (int) $input['port'] >= 1 && (int) $input['port'] <= 65535
                    ? (int) $input['port']
                    : ($driver === 'pgsql' ? 5432 : 3306),
                'database' => trim((string) ($input['database'] ?? '')),
                'user' => trim((string) ($input['user'] ?? '')),
                // Empty password leaves the stored secret unchanged.
                'password' => ($input['password'] ?? '') !== '' ? (string) $input['password'] : (string) ($old['password'] ?? ''),
                'db_prefix' => $prefix,
            ];
        }
        $store->write($new);
    }

}
