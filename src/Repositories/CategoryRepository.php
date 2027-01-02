<?php

declare(strict_types=1);

namespace Pluxleaf\Repositories;
use Pluxleaf\Exceptions\NotFoundException;
use Pluxleaf\Exceptions\ValidationException;
use Pluxleaf\Core\Database;

class CategoryRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM ' . $this->db->table('categories') . ' WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        return $this->db->fetchOne('SELECT * FROM ' . $this->db->table('categories') . ' WHERE slug = ?', [$slug]);
    }

    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        if ($exceptId === null) {
            return $this->db->fetchOne('SELECT id FROM ' . $this->db->table('categories') . ' WHERE slug = ?', [$slug]) !== null;
        }
        return $this->db->fetchOne('SELECT id FROM ' . $this->db->table('categories') . ' WHERE slug = ? AND id <> ?', [$slug, $exceptId]) !== null;
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->fetchAll(
            'SELECT c.*, (SELECT COUNT(*) FROM ' . $this->db->table('categories') . ' ch WHERE ch.parent_id = c.id) AS child_count, '
            . '(SELECT COUNT(*) FROM ' . $this->db->table('articles') . ' a WHERE a.category_id = c.id) AS article_count '
            . 'FROM ' . $this->db->table('categories') . ' c ORDER BY LOWER(c.name)'
        );
    }

    /** @return list<array<string, mixed>> */
    public function children(?int $parentId): array
    {
        if ($parentId === null) {
            return $this->db->fetchAll('SELECT * FROM ' . $this->db->table('categories') . ' WHERE parent_id IS NULL ORDER BY LOWER(name)');
        }
        return $this->db->fetchAll('SELECT * FROM ' . $this->db->table('categories') . ' WHERE parent_id = ? ORDER BY LOWER(name)', [$parentId]);
    }

    /** @return list<array<string, mixed>> */
    public function tree(): array
    {
        $all = $this->all();
        $byParent = [];
        foreach ($all as $row) {
            $byParent[(int) ($row['parent_id'] ?? 0)][] = $row;
        }
        $build = function (int $parent) use (&$build, $byParent): array {
            $out = [];
            foreach ($byParent[$parent] ?? [] as $row) {
                $row['children'] = $build((int) $row['id']);
                $out[] = $row;
            }
            return $out;
        };
        return $build(0);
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
            'SELECT * FROM ' . $this->db->table('categories') . ' WHERE name LIKE ? OR slug LIKE ? ORDER BY LOWER(name) LIMIT ?',
            [$like, $like, $limit]
        );
    }

    /** @return list<int> */
    public function descendantIds(int $id): array
    {
        $rows = $this->db->fetchAll('SELECT descendant_id FROM ' . $this->db->table('category_closure') . ' WHERE ancestor_id = ?', [$id]);
        $ids = array_map(static fn (array $r): int => (int) $r['descendant_id'], $rows);
        if (!in_array($id, $ids, true)) {
            $ids[] = $id;
        }
        return array_values(array_unique($ids));
    }

    /** Delete categories and their closure rows (callers delete dependent articles/pages first). */
    public function deleteCascade(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->db->transaction(function () use ($ids, $placeholders): void {
            $this->db->execute("UPDATE " . $this->db->table('categories') . " SET parent_id = NULL WHERE id IN ($placeholders)", $ids);
            $this->db->execute(
                "DELETE FROM " . $this->db->table('category_closure') . " WHERE descendant_id IN ($placeholders) OR ancestor_id IN ($placeholders)",
                array_merge($ids, $ids)
            );
            $this->db->execute("DELETE FROM " . $this->db->table('categories') . " WHERE id IN ($placeholders)", $ids);
        });
    }

    public function hasChildren(int $id): bool
    {
        return $this->db->fetchOne('SELECT id FROM ' . $this->db->table('categories') . ' WHERE parent_id = ? LIMIT 1', [$id]) !== null;
    }

    public function hasArticles(int $id): bool
    {
        return $this->db->fetchOne('SELECT id FROM ' . $this->db->table('articles') . ' WHERE category_id = ? LIMIT 1', [$id]) !== null;
    }

    public function hasPages(int $id): bool
    {
        return $this->db->fetchOne('SELECT id FROM ' . $this->db->table('pages') . ' WHERE category_id = ? LIMIT 1', [$id]) !== null;
    }

    public function create(string $name, string $slug, ?int $parentId): int
    {
        return $this->db->transaction(function () use ($name, $slug, $parentId): int {
            if ($parentId !== null && $this->find($parentId) === null) {
                throw new ValidationException('Parent category does not exist.', 'parent_category_not_exist');
            }
            $now = $this->db->nowForStorage();
            $this->db->execute(
                'INSERT INTO ' . $this->db->table('categories') . ' (parent_id, name, slug, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
                [$parentId, $name, $slug, $now, $now]
            );
            $id = $this->db->lastInsertId();
            $this->db->execute('INSERT INTO ' . $this->db->table('category_closure') . ' (ancestor_id, descendant_id, depth) VALUES (?, ?, 0)', [$id, $id]);
            if ($parentId !== null) {
                $ancestors = $this->db->fetchAll(
                    'SELECT ancestor_id, depth FROM ' . $this->db->table('category_closure') . ' WHERE descendant_id = ?',
                    [$parentId]
                );
                foreach ($ancestors as $a) {
                    $this->db->execute(
                        'INSERT INTO ' . $this->db->table('category_closure') . ' (ancestor_id, descendant_id, depth) VALUES (?, ?, ?)',
                        [(int) $a['ancestor_id'], $id, (int) $a['depth'] + 1]
                    );
                }
            }
            return $id;
        });
    }

    public function update(int $id, string $name, string $slug, ?int $parentId): void
    {
        $current = $this->find($id);
        if ($current === null) {
            throw new NotFoundException('Category not found.', 'category_not_found');
        }
        $this->db->transaction(function () use ($id, $name, $slug, $parentId, $current): void {
            $now = $this->db->nowForStorage();
            $this->db->execute(
                'UPDATE ' . $this->db->table('categories') . ' SET name = ?, slug = ?, updated_at = ? WHERE id = ?',
                [$name, $slug, $now, $id]
            );
            $this->applyMove($current, $parentId);
        });
    }

    /** True when $candidate is a descendant of (or equal to) $ancestor. */
    public function isDescendant(int $candidate, int $ancestor): bool
    {
        return $this->db->fetchOne(
            'SELECT 1 FROM ' . $this->db->table('category_closure') . ' WHERE ancestor_id = ? AND descendant_id = ?',
            [$ancestor, $candidate]
        ) !== null;
    }

    /** Move a category (with its subtree) to a new parent. Used by the tree endpoint. */
    public function move(int $id, ?int $newParentId): void
    {
        $this->db->transaction(function () use ($id, $newParentId): void {
            $current = $this->find($id);
            if ($current === null) {
                throw new NotFoundException('Category not found.', 'category_not_found');
            }
            $this->applyMove($current, $newParentId);
        });
    }

    /**
     * Shared move core for update() and move(): validates the target parent
     * (a category must never become its own ancestor) and rewrites closure
     * rows. Caller must already be inside a transaction.
     *
     * @param array<string, mixed> $current
     */
    private function applyMove(array $current, ?int $newParentId): void
    {
        $id = (int) $current['id'];
        if ($newParentId !== null) {
            if ($newParentId === $id || $this->isDescendant($newParentId, $id)) {
                throw new ValidationException('Cannot move a category under itself or its own descendant.', 'cannot_move_under_descendant');
            }
            if ($this->find($newParentId) === null) {
                throw new ValidationException('Parent category does not exist.', 'parent_category_not_exist');
            }
        }
        if ((int) ($current['parent_id'] ?? 0) !== (int) ($newParentId ?? 0)) {
            $this->reparent($id, $newParentId);
            $this->db->execute(
                'UPDATE ' . $this->db->table('categories') . ' SET parent_id = ?, updated_at = ? WHERE id = ?',
                [$newParentId, $this->db->nowForStorage(), $id]
            );
        }
    }

    private function reparent(int $id, ?int $newParentId): void
    {
        // Subtree ids (id plus descendants).
        $subtree = $this->db->fetchAll(
            'SELECT descendant_id, depth FROM ' . $this->db->table('category_closure') . ' WHERE ancestor_id = ?',
            [$id]
        );
        if ($subtree === []) {
            $subtree = [['descendant_id' => $id, 'depth' => 0]];
        }
        $subtreeIds = array_map(static fn (array $r): int => (int) $r['descendant_id'], $subtree);
        $placeholders = implode(',', array_fill(0, count($subtreeIds), '?'));
        // Delete every closure link that reaches a subtree node from outside the subtree.
        $this->db->execute(
            "DELETE FROM " . $this->db->table('category_closure') . " WHERE descendant_id IN ($placeholders) AND ancestor_id NOT IN ($placeholders)",
            array_merge($subtreeIds, $subtreeIds)
        );
        if ($newParentId === null) {
            return;
        }
        $newAncestors = $this->db->fetchAll(
            'SELECT ancestor_id, depth FROM ' . $this->db->table('category_closure') . ' WHERE descendant_id = ?',
            [$newParentId]
        );
        // depths within subtree relative to $id
        $depthInSubtree = [];
        foreach ($subtree as $s) {
            $depthInSubtree[(int) $s['descendant_id']] = (int) $s['depth'];
        }
        foreach ($newAncestors as $a) {
            foreach ($subtreeIds as $desc) {
                $this->db->execute(
                    'INSERT INTO ' . $this->db->table('category_closure') . ' (ancestor_id, descendant_id, depth) VALUES (?, ?, ?)',
                    [(int) $a['ancestor_id'], $desc, (int) $a['depth'] + 1 + ($depthInSubtree[$desc] ?? 0)]
                );
            }
        }
    }

    public function delete(int $id): void
    {
        $cat = $this->find($id);
        if ($cat === null) {
            throw new NotFoundException('Category not found.', 'category_not_found');
        }
        if ($this->hasChildren($id)) {
            throw new ValidationException('Cannot delete a category that still has child categories.', 'cannot_delete_category_children');
        }
        if ($this->hasArticles($id)) {
            throw new ValidationException('Cannot delete a category that still has articles.', 'cannot_delete_category_articles');
        }
        if ($this->hasPages($id)) {
            throw new ValidationException('Cannot delete a category that still has pages.', 'cannot_delete_category_pages');
        }
        $this->db->transaction(function () use ($id): void {
            $this->db->execute('DELETE FROM ' . $this->db->table('category_closure') . ' WHERE descendant_id = ? OR ancestor_id = ?', [$id, $id]);
            $this->db->execute('DELETE FROM ' . $this->db->table('categories') . ' WHERE id = ?', [$id]);
        });
    }

    /** @return list<array<string, mixed>> root first, then children, self last */
    public function breadcrumbs(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT c.*, cl.depth FROM ' . $this->db->table('categories') . ' c '
            . 'JOIN ' . $this->db->table('category_closure') . ' cl ON cl.ancestor_id = c.id '
            . 'WHERE cl.descendant_id = ? ORDER BY cl.depth DESC',
            [$id]
        );
    }
}
