<?php

declare(strict_types=1);

namespace Fulguleaf\Core;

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
        if ($driver === 'sqlite') {
            $new = [
                'driver' => 'sqlite',
                'sqlite_path' => (string) ($input['sqlite_path'] ?? ($old['sqlite_path'] ?? ($this->config->defaultSqlitePath()))),
            ];
        } else {
            $new = [
                'driver' => $driver,
                'host' => trim((string) ($input['host'] ?? '127.0.0.1')),
                'port' => (int) ($input['port'] ?? ($driver === 'pgsql' ? 5432 : 3306)),
                'database' => trim((string) ($input['database'] ?? '')),
                'user' => trim((string) ($input['user'] ?? '')),
                // Empty password leaves the stored secret unchanged.
                'password' => ($input['password'] ?? '') !== '' ? (string) $input['password'] : (string) ($old['password'] ?? ''),
            ];
        }
        $store->write($new);
    }

}
