<?php

declare(strict_types=1);

namespace Pluxleaf\Repositories;
use Pluxleaf\Exceptions\NotFoundException;
use Pluxleaf\Exceptions\ValidationException;
use Pluxleaf\Services\TableSort;
use Pluxleaf\Core\Database;

class PageRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM ' . $this->db->table('pages') . ' WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        return $this->db->fetchOne('SELECT * FROM ' . $this->db->table('pages') . ' WHERE slug = ?', [$slug]);
    }

    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        if ($exceptId === null) {
            return $this->db->fetchOne('SELECT id FROM ' . $this->db->table('pages') . ' WHERE slug = ?', [$slug]) !== null;
        }
        return $this->db->fetchOne('SELECT id FROM ' . $this->db->table('pages') . ' WHERE slug = ? AND id <> ?', [$slug, $exceptId]) !== null;
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->fetchAll(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('pages') . ' p '
            . 'LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = p.category_id ORDER BY p.title'
        );
    }

    /**
     * Lightweight id/title/category listing grouped by category id (key 0 =
     * uncategorised), for the admin category tree.
     *
     * @return array<int, list<array{id: int, title: string}>>
     */
    public function titlesByCategory(): array
    {
        $grouped = [];
        $rows = $this->db->fetchAll('SELECT id, title, category_id FROM ' . $this->db->table('pages') . ' ORDER BY LOWER(title)');
        foreach ($rows as $row) {
            $grouped[(int) ($row['category_id'] ?? 0)][] = ['id' => (int) $row['id'], 'title' => (string) $row['title']];
        }
        return $grouped;
    }

    /** Reassign a page to another category, or to uncategorised (null). */
    public function moveCategory(int $id, ?int $categoryId): void
    {
        $this->db->transaction(function () use ($id, $categoryId): void {
            if ($this->find($id) === null) {
                throw new NotFoundException('Page not found.', 'page_not_found');
            }
            if ($categoryId !== null
                && $this->db->fetchOne('SELECT id FROM ' . $this->db->table('categories') . ' WHERE id = ?', [$categoryId]) === null) {
                throw new ValidationException('Category does not exist.', 'category_does_not_exist');
            }
            $this->db->execute(
                'UPDATE ' . $this->db->table('pages') . ' SET category_id = ?, updated_at = ? WHERE id = ?',
                [$categoryId, $this->db->nowForStorage(), $id]
            );
        });
    }

    /** @return list<array<string, mixed>> */
    public function inMenu(): array
    {
        return $this->db->fetchAll(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('pages') . ' p '
            . 'LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = p.category_id WHERE p.in_menu = 1 ORDER BY p.title'
        );
    }

    /** @return list<array<string, mixed>> */
    public function byCategory(int $categoryId): array
    {
        return $this->db->fetchAll(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('pages') . ' p '
            . 'LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = p.category_id WHERE p.category_id = ? ORDER BY p.title',
            [$categoryId]
        );
    }

    /** @return list<array<string, mixed>> */
    public function byCategoryIds(array $categoryIds): array
    {
        $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));
        if ($categoryIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
        return $this->db->fetchAll(
            "SELECT * FROM " . $this->db->table('pages') . " WHERE category_id IN ($placeholders) ORDER BY id",
            $categoryIds
        );
    }

    /** @return list<array<string, mixed>> */
    public function paginated(?string $q, int $limit, int $offset, ?string $sort = null, ?string $dir = null): array
    {
        $q = trim((string) $q);
        $orderBy = TableSort::orderBy('pages', $sort, $dir);
        if ($q === '') {
            return $this->db->fetchAll(
                'SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('pages') . ' p '
                . 'LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = p.category_id ORDER BY ' . $orderBy . ' LIMIT ? OFFSET ?',
                [$limit, $offset]
            );
        }
        $like = '%' . $q . '%';
        return $this->db->fetchAll(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('pages') . ' p '
            . 'LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = p.category_id '
            . 'WHERE p.title LIKE ? OR p.slug LIKE ? OR p.body_html LIKE ? ORDER BY ' . $orderBy . ' LIMIT ? OFFSET ?',
            [$like, $like, $like, $limit, $offset]
        );
    }

    public function count(?string $q = null): int
    {
        $q = trim((string) $q);
        if ($q === '') {
            return (int) ($this->db->fetchOne('SELECT COUNT(*) AS c FROM ' . $this->db->table('pages'))['c'] ?? 0);
        }
        $like = '%' . $q . '%';
        return (int) ($this->db->fetchOne(
            'SELECT COUNT(*) AS c FROM ' . $this->db->table('pages') . ' WHERE title LIKE ? OR slug LIKE ? OR body_html LIKE ?',
            [$like, $like, $like]
        )['c'] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    public function search(string $q, int $limit = 5): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $like = '%' . $q . '%';
        return $this->db->fetchAll(
            'SELECT * FROM ' . $this->db->table('pages') . ' WHERE title LIKE ? OR slug LIKE ? OR body_html LIKE ? ORDER BY title LIMIT ?',
            [$like, $like, $like, $limit]
        );
    }

    public function create(?int $categoryId, string $title, string $slug, string $bodyHtml, bool $inMenu): int
    {
        $now = $this->db->nowForStorage();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('pages') . ' (category_id, title, slug, body_html, in_menu, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$categoryId, $title, $slug, $bodyHtml, $inMenu ? 1 : 0, $now, $now]
        );
        return $this->db->lastInsertId();
    }

    public function update(int $id, ?int $categoryId, string $title, string $slug, string $bodyHtml, bool $inMenu): void
    {
        $now = $this->db->nowForStorage();
        $this->db->execute(
            'UPDATE ' . $this->db->table('pages') . ' SET category_id = ?, title = ?, slug = ?, body_html = ?, in_menu = ?, updated_at = ? WHERE id = ?',
            [$categoryId, $title, $slug, $bodyHtml, $inMenu ? 1 : 0, $now, $id]
        );
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM ' . $this->db->table('pages') . ' WHERE id = ?', [$id]);
    }
}
