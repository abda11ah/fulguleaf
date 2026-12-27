<?php

declare(strict_types=1);

namespace Fulguleaf;

/**
 * Allow-listed server-side sorting for the admin list tables.
 * Column keys map to fixed SQL expressions; direction is strictly asc|desc.
 */
final class TableSort
{
    private const CONFIG = [
        'categories' => [
            'path' => '/admin/categories',
            'default_key' => 'name',
            'default_dir' => 'asc',
            'default_order' => '(c.name IS NULL) ASC, LOWER(c.name) ASC, c.id ASC',
            'columns' => [
                'name' => 'LOWER(c.name)',
                'slug' => 'LOWER(c.slug)',
                'parent_name' => 'LOWER(p.name)',
            ],
            'id' => 'c.id',
        ],
        'articles' => [
            'path' => '/admin/articles',
            'default_key' => 'published_at',
            'default_dir' => 'desc',
            'default_order' => 'COALESCE(a.published_at, a.created_at) DESC, a.id DESC',
            'columns' => [
                'title' => 'LOWER(a.title)',
                'slug' => 'LOWER(a.slug)',
                'category_name' => 'LOWER(c.name)',
                'in_menu' => 'a.in_menu',
                'published_at' => 'COALESCE(a.published_at, a.created_at)',
            ],
            'id' => 'a.id',
        ],
        'pages' => [
            'path' => '/admin/pages',
            'default_key' => 'title',
            'default_dir' => 'asc',
            'default_order' => 'LOWER(p.title) ASC, p.id ASC',
            'columns' => [
                'title' => 'LOWER(p.title)',
                'slug' => 'LOWER(p.slug)',
                'category_name' => 'LOWER(c.name)',
                'in_menu' => 'p.in_menu',
            ],
            'id' => 'p.id',
        ],
        'downloads' => [
            'path' => '/admin/downloads',
            'default_key' => null,
            'default_dir' => 'desc',
            'default_order' => 'd.created_at DESC, d.id DESC',
            'columns' => [
                'title' => 'LOWER(d.title)',
                'file' => 'LOWER(d.original_name)',
                'size' => 'd.size',
            ],
            'id' => 'd.id',
        ],
    ];

    /** @return array{sort: ?string, dir: string} */
    public static function resolve(string $entity, array $query): array
    {
        $cfg = self::config($entity);
        $sort = is_string($query['sort'] ?? null) ? trim($query['sort']) : '';
        $dir = is_string($query['dir'] ?? null) ? strtolower(trim($query['dir'])) : '';
        if (isset($cfg['columns'][$sort]) && in_array($dir, ['asc', 'desc'], true)) {
            return ['sort' => $sort, 'dir' => $dir];
        }
        return ['sort' => $cfg['default_key'], 'dir' => $cfg['default_dir']];
    }

    public static function orderBy(string $entity, ?string $sort, ?string $dir): string
    {
        $cfg = self::config($entity);
        $sort = (string) $sort;
        $dir = strtolower((string) $dir);
        if (isset($cfg['columns'][$sort]) && in_array($dir, ['asc', 'desc'], true)) {
            $expr = $cfg['columns'][$sort];
            $d = strtoupper($dir);
            return '(' . $expr . ' IS NULL) ASC, ' . $expr . ' ' . $d . ', ' . $cfg['id'] . ' ' . $d;
        }
        return $cfg['default_order'];
    }

    public static function url(string $entity, string $locale, string $q, ?string $sort, string $dir, string $key, ?int $perPage = null, ?int $page = null): string
    {
        $cfg = self::config($entity);
        $nextDir = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
        $params = ['lang' => $locale];
        if ($q !== '') {
            $params['q'] = $q;
        }
        if ($perPage !== null) {
            $params['per_page'] = $perPage;
        }
        $params['sort'] = $key;
        $params['dir'] = $nextDir;
        if ($page !== null && $page > 1) {
            $params['page'] = $page;
        }
        return $cfg['path'] . '?' . http_build_query($params);
    }

    public static function aria(?string $sort, string $dir, string $key): string
    {
        if ($sort !== $key) {
            return '';
        }
        return $dir === 'asc' ? 'ascending' : 'descending';
    }

    public static function pageUrl(string $entity, string $locale, string $q, ?string $sort, string $dir, int $page, ?int $perPage = null): string
    {
        $cfg = self::config($entity);
        $params = ['lang' => $locale];
        if ($q !== '') {
            $params['q'] = $q;
        }
        if ($perPage !== null) {
            $params['per_page'] = $perPage;
        }
        if ($sort !== null) {
            $params['sort'] = $sort;
            $params['dir'] = $dir;
        }
        if ($page > 1) {
            $params['page'] = $page;
        }
        return $cfg['path'] . '?' . http_build_query($params);
    }

    /** @return array{sort: ?string, dir: string, sortUrl: callable, sortAria: callable} */
    public static function vars(string $entity, string $locale, string $q, array $query, ?int $perPage = null, ?int $page = null): array
    {
        $state = self::resolve($entity, $query);
        $sort = $state['sort'];
        $dir = $state['dir'];
        return [
            'sort' => $sort,
            'dir' => $dir,
            'sortUrl' => static fn (string $key): string => self::url($entity, $locale, $q, $sort, $dir, $key, $perPage, $page),
            'sortAria' => static fn (string $key): string => self::aria($sort, $dir, $key),
        ];
    }

    /** @return array<string, mixed> */
    private static function config(string $entity): array
    {
        if (!isset(self::CONFIG[$entity])) {
            throw new \InvalidArgumentException('Unknown table entity: ' . $entity);
        }
        return self::CONFIG[$entity];
    }
}
