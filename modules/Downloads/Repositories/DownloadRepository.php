<?php

declare(strict_types=1);

namespace Pluxleaf\Modules\Downloads\Repositories;
use Pluxleaf\Services\TableSort;
use Pluxleaf\Core\Database;

class DownloadRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM ' . $this->db->table('downloads') . ' WHERE id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->fetchAll('SELECT * FROM ' . $this->db->table('downloads') . ' ORDER BY created_at DESC, id DESC');
    }

    /** @return list<array<string, mixed>> */
    public function paginated(?string $q, int $limit, int $offset, ?string $sort = null, ?string $dir = null): array
    {
        $q = trim((string) $q);
        $orderBy = TableSort::orderBy('downloads', $sort, $dir);
        if ($q === '') {
            return $this->db->fetchAll(
                'SELECT d.* FROM ' . $this->db->table('downloads') . ' d ORDER BY ' . $orderBy . ' LIMIT ? OFFSET ?',
                [$limit, $offset]
            );
        }
        $like = '%' . $q . '%';
        return $this->db->fetchAll(
            'SELECT d.* FROM ' . $this->db->table('downloads') . ' d WHERE d.title LIKE ? OR d.description LIKE ? OR d.original_name LIKE ? ORDER BY ' . $orderBy . ' LIMIT ? OFFSET ?',
            [$like, $like, $like, $limit, $offset]
        );
    }

    public function count(?string $q = null): int
    {
        $q = trim((string) $q);
        if ($q === '') {
            return (int) ($this->db->fetchOne('SELECT COUNT(*) AS c FROM ' . $this->db->table('downloads'))['c'] ?? 0);
        }
        $like = '%' . $q . '%';
        return (int) ($this->db->fetchOne(
            'SELECT COUNT(*) AS c FROM ' . $this->db->table('downloads') . ' WHERE title LIKE ? OR description LIKE ? OR original_name LIKE ?',
            [$like, $like, $like]
        )['c'] ?? 0);
    }

    public function create(string $title, string $description, string $filename, string $originalName, string $mime, int $size): int
    {
        $now = $this->db->nowForStorage();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('downloads') . ' (title, description, filename, original_name, mime, size, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$title, $description, $filename, $originalName, $mime, $size, $now]
        );
        return $this->db->lastInsertId();
    }

    public function update(int $id, string $title, string $description): void
    {
        $this->db->execute('UPDATE ' . $this->db->table('downloads') . ' SET title = ?, description = ? WHERE id = ?', [$title, $description, $id]);
    }

    public function setFile(int $id, string $filename, string $originalName, string $mime, int $size): void
    {
        $this->db->execute(
            'UPDATE ' . $this->db->table('downloads') . ' SET filename = ?, original_name = ?, mime = ?, size = ? WHERE id = ?',
            [$filename, $originalName, $mime, $size, $id]
        );
    }

    /** Clean up stored files for bulk-deleted records; returns false on failure. */
    public function cleanupBulkDeleted(array $records, string $storageDir): bool
    {
        $ok = true;
        $dir = rtrim($storageDir, '/') . '/downloads';
        foreach ($records as $record) {
            $stored = basename((string) ($record['filename'] ?? ''));
            if ($stored === '' || !preg_match('/^file-[a-f0-9]{24}\.[a-z0-9]{1,10}$/i', $stored)) {
                continue;
            }
            $path = $dir . '/' . $stored;
            if (is_file($path) && !@unlink($path)) {
                $ok = false;
            }
        }
        return $ok;
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM ' . $this->db->table('downloads') . ' WHERE id = ?', [$id]);
    }
}
