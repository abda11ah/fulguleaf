<?php

declare(strict_types=1);

namespace Pluxleaf\Repositories;
use Pluxleaf\Exceptions\NotFoundException;
use Pluxleaf\Exceptions\ValidationException;
use Pluxleaf\Services\TableSort;
use Pluxleaf\Core\Database;

class ArticleRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM ' . $this->db->table('articles') . ' WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        return $this->db->fetchOne('SELECT * FROM ' . $this->db->table('articles') . ' WHERE slug = ?', [$slug]);
    }

    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        if ($exceptId === null) {
            return $this->db->fetchOne('SELECT id FROM ' . $this->db->table('articles') . ' WHERE slug = ?', [$slug]) !== null;
        }
        return $this->db->fetchOne('SELECT id FROM ' . $this->db->table('articles') . ' WHERE slug = ? AND id <> ?', [$slug, $exceptId]) !== null;
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->fetchAll(
            'SELECT a.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('articles') . ' a '
            . 'LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = a.category_id ORDER BY COALESCE(a.published_at, a.created_at) DESC, a.id DESC'
        );
    }

    /**
     * Lightweight id/title/category listing grouped by category id, for the
     * admin category tree.
     *
     * @return array<int, list<array{id: int, title: string}>>
     */
    public function titlesByCategory(): array
    {
        $grouped = [];
        $rows = $this->db->fetchAll('SELECT id, title, category_id FROM ' . $this->db->table('articles') . ' ORDER BY LOWER(title)');
        foreach ($rows as $row) {
            $grouped[(int) $row['category_id']][] = ['id' => (int) $row['id'], 'title' => (string) $row['title']];
        }
        return $grouped;
    }

    /** Reassign an article to another category (tree drag & drop). */
    public function moveCategory(int $id, int $categoryId): void
    {
        $this->db->transaction(function () use ($id, $categoryId): void {
            if ($this->find($id) === null) {
                throw new NotFoundException('Article not found.', 'article_not_found');
            }
            if ($this->db->fetchOne('SELECT id FROM ' . $this->db->table('categories') . ' WHERE id = ?', [$categoryId]) === null) {
                throw new ValidationException('Category does not exist.', 'category_does_not_exist');
            }
            $this->db->execute(
                'UPDATE ' . $this->db->table('articles') . ' SET category_id = ?, updated_at = ? WHERE id = ?',
                [$categoryId, $this->db->nowForStorage(), $id]
            );
        });
    }

    /** @return list<array<string, mixed>> */
    public function inMenu(): array
    {
        return $this->db->fetchAll(
            'SELECT a.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('articles') . ' a '
            . 'LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = a.category_id WHERE a.in_menu = 1 '
            . 'ORDER BY COALESCE(a.published_at, a.created_at) DESC, a.id DESC'
        );
    }

    /** @return list<array<string, mixed>> */
    public function byCategory(?int $categoryId): array
    {
        if ($categoryId === null) {
            return $this->all();
        }
        return $this->db->fetchAll(
            'SELECT a.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('articles') . ' a '
            . 'JOIN ' . $this->db->table('categories') . ' c ON c.id = a.category_id WHERE a.category_id = ? '
            . 'ORDER BY COALESCE(a.published_at, a.created_at) DESC, a.id DESC',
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
            "SELECT * FROM " . $this->db->table('articles') . " WHERE category_id IN ($placeholders) ORDER BY id",
            $categoryIds
        );
    }

    /** @return list<array<string, mixed>> */
    public function byCategoryPaginated(int $categoryId, int $limit, int $offset): array
    {
        return $this->db->fetchAll(
            'SELECT a.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('articles') . ' a '
            . 'JOIN ' . $this->db->table('categories') . ' c ON c.id = a.category_id WHERE a.category_id = ? '
            . 'ORDER BY COALESCE(a.published_at, a.created_at) DESC, a.id DESC LIMIT ? OFFSET ?',
            [$categoryId, $limit, $offset]
        );
    }

    public function countByCategory(int $categoryId): int
    {
        return (int) ($this->db->fetchOne('SELECT COUNT(*) AS c FROM ' . $this->db->table('articles') . ' WHERE category_id = ?', [$categoryId])['c'] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    public function latest(int $limit = 10, int $offset = 0): array
    {
        return $this->db->fetchAll(
            'SELECT a.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('articles') . ' a '
            . 'LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = a.category_id ORDER BY COALESCE(a.published_at, a.created_at) DESC, a.id DESC LIMIT ? OFFSET ?',
            [$limit, $offset]
        );
    }

    /** @return list<array<string, mixed>> */
    public function paginated(?string $q, int $limit, int $offset, ?string $sort = null, ?string $dir = null): array
    {
        $q = trim((string) $q);
        $orderBy = TableSort::orderBy('articles', $sort, $dir);
        if ($q === '') {
            return $this->db->fetchAll(
                'SELECT a.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('articles') . ' a '
                . 'LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = a.category_id '
                . 'ORDER BY ' . $orderBy . ' LIMIT ? OFFSET ?',
                [$limit, $offset]
            );
        }
        $like = '%' . $q . '%';
        return $this->db->fetchAll(
            'SELECT a.*, c.name AS category_name, c.slug AS category_slug FROM ' . $this->db->table('articles') . ' a '
            . 'LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = a.category_id '
            . 'WHERE a.title LIKE ? OR a.slug LIKE ? OR a.body_html LIKE ? OR c.name LIKE ? '
            . 'ORDER BY ' . $orderBy . ' LIMIT ? OFFSET ?',
            [$like, $like, $like, $like, $limit, $offset]
        );
    }

    public function count(?string $q = null): int
    {
        $q = trim((string) $q);
        if ($q === '') {
            return (int) ($this->db->fetchOne('SELECT COUNT(*) AS c FROM ' . $this->db->table('articles'))['c'] ?? 0);
        }
        $like = '%' . $q . '%';
        return (int) ($this->db->fetchOne(
            'SELECT COUNT(*) AS c FROM ' . $this->db->table('articles') . ' a LEFT JOIN ' . $this->db->table('categories') . ' c ON c.id = a.category_id '
            . 'WHERE a.title LIKE ? OR a.slug LIKE ? OR a.body_html LIKE ? OR c.name LIKE ?',
            [$like, $like, $like, $like]
        )['c'] ?? 0);
    }

    public function create(int $categoryId, string $title, string $slug, string $bodyHtml, bool $inMenu = false, ?string $publishedAt = null): int
    {
        $now = $this->db->nowForStorage();
        $publishedIso = self::normalizeDatetime($publishedAt);
        $publishedAt = $publishedIso !== null ? $this->db->toStorageDatetime($publishedIso) : null;
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('articles') . ' (category_id, title, slug, body_html, in_menu, published_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$categoryId, $title, $slug, $bodyHtml, $inMenu ? 1 : 0, $publishedAt ?? $now, $now, $now]
        );
        return $this->db->lastInsertId();
    }

    public function update(int $id, int $categoryId, string $title, string $slug, string $bodyHtml, bool $inMenu = false, ?string $publishedAt = null): void
    {
        $now = $this->db->nowForStorage();
        $existing = $this->find($id);
        $publishedIso = self::normalizeDatetime($publishedAt);
        $publishedAt = ($publishedIso !== null ? $this->db->toStorageDatetime($publishedIso) : null)
            ?? (isset($existing['published_at']) && $existing['published_at'] !== null && $existing['published_at'] !== ''
                ? (string) $existing['published_at'] : $now);
        $this->db->execute(
            'UPDATE ' . $this->db->table('articles') . ' SET category_id = ?, title = ?, slug = ?, body_html = ?, in_menu = ?, published_at = ?, updated_at = ? WHERE id = ?',
            [$categoryId, $title, $slug, $bodyHtml, $inMenu ? 1 : 0, $publishedAt, $now, $id]
        );
    }

    public function delete(int $id): void
    {
        $this->db->transaction(function () use ($id): void {
            $this->db->execute('DELETE FROM ' . $this->db->table('comments') . ' WHERE article_id = ?', [$id]);
            $this->db->execute('DELETE FROM ' . $this->db->table('articles') . ' WHERE id = ?', [$id]);
        });
    }

    /** Convert an HTML datetime-local or stored datetime into Y-m-d H:i:s (UTC). */
    /**
     * App-layer ISO 8601 representation of any stored or input datetime
     * (native DATETIME string, ISO string, form value, or unix epoch).
     * Storage format conversion happens in Database::toStorageDatetime().
     */
    public static function normalizeDatetime(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            if (ctype_digit(ltrim($value, '-')) && strlen(ltrim($value, '-')) >= 9) {
                $dt = new \DateTimeImmutable('@' . $value);
            } else {
                $dt = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
            }
            return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        } catch (\Throwable) {
            return null;
        }
    }
}
