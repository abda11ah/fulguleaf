<?php

declare(strict_types=1);

namespace Pluxleaf\Controllers;
use Pluxleaf\Exceptions\AppException;
use Pluxleaf\Exceptions\NotFoundException;
use Pluxleaf\Exceptions\ValidationException;
use Pluxleaf\Services\Settings;
use Pluxleaf\Services\Slug;
use Pluxleaf\Services\TableSort;
use Pluxleaf\Core\Database;
use Pluxleaf\Core\DatabaseConfigWriter;
use Pluxleaf\Core\Installer;
use Pluxleaf\Core\Runtime;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use Slim\Psr7\Response as SlimResponse;
use function Pluxleaf\Helpers\url;
use function Pluxleaf\Helpers\redirect;
use function Pluxleaf\Helpers\rich_text_store;
use function Pluxleaf\Helpers\full_base_url;
use function Pluxleaf\Helpers\path_without_base;
use function Pluxleaf\Helpers\valid_origin;

class AdminController
{
    private const MAX_LOGO_BYTES = 2 * 1024 * 1024;
    protected const MAX_DOWNLOAD_BYTES = 20 * 1024 * 1024;
    protected const MAX_IMAGE_BYTES = 10 * 1024 * 1024;

    public function __construct(protected readonly Runtime $rt)
    {
    }

    protected function flash(string $type, string $message): void
    {
        $_SESSION['flash'][$type] = $message;
    }

    /** Localized display message for an exception (raw message stays in logs). */
    protected function exceptionMessage(\Throwable $e, string $locale): string
    {
        if ($e instanceof AppException && $e->translationKey !== null && $e->translationKey !== '') {
            $message = $this->rt->translations()->get($e->translationKey, $locale);
            return $e->translationParams !== [] ? sprintf($message, ...$e->translationParams) : $message;
        }
        return $e->getMessage();
    }

    /** Validated relative origin path from ?origin= query or POST body ('' when absent/invalid). */
    private function originFromRequest(Request $request): string
    {
        $raw = $request->getQueryParams()['origin'] ?? null;
        if (!is_string($raw)) {
            $data = (array) $request->getParsedBody();
            $raw = $data['origin'] ?? null;
        }
        return valid_origin($raw);
    }

    private function redirectWithOrigin(Request $request, Response $response, string $fallback): Response
    {
        $origin = $this->originFromRequest($request);
        return redirect($response, $origin !== '' ? $origin : $fallback);
    }

    /** @param array<string, mixed> $data */
    protected function jsonResponse(array $data, int $status = 200): Response
    {
        $res = new SlimResponse();
        $res->getBody()->write((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $res->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus($status);
    }

    /**
     * AJAX slug suggestion used by new article/page/category forms on title blur.
     * Returns a unique, normalised slug for the given title and content type.
     */
    public function slugAutocomplete(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $query = $request->getQueryParams();
        $title = trim((string) (is_string($query['title'] ?? null) ? $query['title'] : ''));
        $type = (string) (is_string($query['type'] ?? null) ? $query['type'] : '');
        if (!in_array($type, ['article', 'page', 'category'], true)) {
            return $this->jsonResponse(['slug' => '', 'error' => 'invalid_type'], 400);
        }
        if ($title === '') {
            return $this->jsonResponse(['slug' => '']);
        }
        try {
            if ($type === 'article') {
                $repo = $this->rt->articles();
                $slug = Slug::resolve('', $title, fn(string $s): bool => $repo->slugExists($s));
            } elseif ($type === 'page') {
                $repo = $this->rt->pages();
                $slug = Slug::resolve('', $title, fn(string $s): bool => $repo->slugExists($s));
            } else {
                $repo = $this->rt->categories();
                $slug = Slug::resolve('', $title, fn(string $s): bool => $repo->slugExists($s));
            }
        } catch (ValidationException $e) {
            return $this->jsonResponse(['slug' => '', 'error' => $this->exceptionMessage($e, $locale)], 422);
        }
        return $this->jsonResponse(['slug' => $slug]);
    }

    /** @return array<string, string> */
    private function takeFlash(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return is_array($flash) ? $flash : [];
    }

    /** @return list<int> */
    private function takeBulkSelection(string $entity): array
    {
        $stored = $_SESSION['bulk_selected'] ?? null;
        unset($_SESSION['bulk_selected']);
        if (!is_array($stored) || ($stored['entity'] ?? '') !== $entity || !is_array($stored['ids'] ?? null)) {
            return [];
        }
        return array_values(array_map('intval', $stored['ids']));
    }

    /**
     * @param array<string, mixed> $sortVars
     * @return array<string, mixed>
     */
    protected function tableListVars(string $entity, array $sortVars, string $q, int $page): array
    {
        return array_merge($sortVars, [
            'q' => $q,
            'page' => $page,
            'selectedIds' => $this->takeBulkSelection($entity),
        ]);
    }

    /** @param array<string, mixed> $vars */
    /** @return UploadedFileInterface|null */
    protected function uploadedFile(Request $request, string $name): ?UploadedFileInterface
    {
        $files = $request->getUploadedFiles();
        $file = $files[$name] ?? null;
        if ($file instanceof UploadedFileInterface && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            return $file;
        }
        return null;
    }

    protected function render(Request $request, string $template, array $vars, string $titleKey, int $status = 200, bool $trix = false): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $settings = $this->rt->settings();
        $vars['locale'] = $locale;
        $vars['currentPath'] = path_without_base($request->getUri()->getPath());
        $vars['currentQuery'] = $request->getQueryParams();
        $vars['theme'] = $this->rt->pageTheme();
        $vars['admin'] = $this->rt->auth()->user();
        $vars['flash'] = $this->takeFlash();
        $vars['settings'] = $settings->all();
        $vars['site_title'] = $this->rt->siteTitle();
        $vars['mobile_menu_position'] = Settings::mobileMenuPosition($settings->get('mobile_menu_position'));
        $logoValue = trim($settings->get('logo_filename', ''));
        $vars['logoUrl'] = $logoValue === '' ? ''
            : (strpos($logoValue, 'assets/') === 0
                ? url('/' . ltrim($logoValue, '/'))
                : url('/site/logo?v=' . rawurlencode($logoValue)));
        if ($template === 'login') {
            $vars['captcha_widget'] = $this->rt->captchaWidget($locale);
        }
        $vars['rich_editor_field'] = fn(string $name, string $html, string $label = ''): string => $this->rt->richEditorField($name, $html, $label, $locale);
        if ($trix) {
            $vars['rich_editor_assets'] = $this->rt->richEditorAssets();
        }
        $t = $this->rt->translations();
        $title = $t->get($titleKey, $locale);
        return $this->rt->htmlResponse($this->rt->view()->adminPage($template, $vars, $title, $trix), $status);
    }

    public function loginForm(Request $request, Response $response): Response
    {
        if ($this->rt->auth()->check()) {
            return redirect($response, '/admin?lang=' . rawurlencode($this->rt->localeFromRequest($request)));
        }
        $vars = ['error' => null, 'username' => ''];
        if (!empty($_SESSION['expired'])) {
            $vars['error'] = $this->rt->translations()->get('session_expired', $this->rt->localeFromRequest($request));
            unset($_SESSION['expired']);
        }
        return $this->render($request, 'login', $vars, 'login_title');
    }

    public function login(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $data = (array) $request->getParsedBody();
        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '127.0.0.1');
        $settings = $this->rt->settings();
        $captchaProvider = trim($settings->get('captcha_provider', ''));
        if ($captchaProvider !== '' && Settings::bool($settings->get('login_captcha_enabled', '0'))) {
            $token = trim((string) ($data['captcha-response'] ?? $data['h-captcha-response'] ?? ''));
            $verifier = $this->rt->captchaVerifier();
            if ($verifier === null || !$verifier->verify($token, $ip)) {
                return $this->render($request, 'login', [
                    'error' => $this->rt->translations()->get('captcha_failed', $locale),
                    'username' => $username,
                ], 'login_title', 422);
            }
        }
        $result = $this->rt->auth()->attempt($username, $password, $ip);
        if ($result === 'locked') {
            return $this->render($request, 'login', [
                // %s stays in place; login.php fills it with the live
                // countdown span (seconds remaining on the lock).
                'error' => $this->rt->translations()->get('too_many_attempts', $locale),
                'lock_seconds' => $this->rt->auth()->lockRemainingSeconds($username, $ip),
                'username' => $username,
            ], 'login_title', 429);
        }
        if ($result !== 'ok') {
            return $this->render($request, 'login', [
                'error' => $this->rt->translations()->get('invalid_credentials', $locale),
                'username' => $username,
            ], 'login_title', 401);
        }
        return redirect($response, '/admin?lang=' . rawurlencode($locale));
    }

    public function logout(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $this->rt->auth()->logout();
        return redirect($response, '/?lang=' . rawurlencode($locale));
    }

    public function dashboard(Request $request, Response $response): Response
    {
        $db = $this->rt->db();
        $counts = [
            'categories' => (int) ($db->fetchOne('SELECT COUNT(*) AS c FROM ' . $db->table('categories'))['c'] ?? 0),
            'articles' => (int) ($db->fetchOne('SELECT COUNT(*) AS c FROM ' . $db->table('articles'))['c'] ?? 0),
            'pages' => (int) ($db->fetchOne('SELECT COUNT(*) AS c FROM ' . $db->table('pages'))['c'] ?? 0),
            'downloads' => $this->rt->moduleService('downloads') !== null ? (int) ($db->fetchOne('SELECT COUNT(*) AS c FROM ' . $db->table('downloads'))['c'] ?? 0) : 0,
            'comments' => (int) ($db->fetchOne('SELECT COUNT(*) AS c FROM ' . $db->table('comments'))['c'] ?? 0),
        ];
        $diskFree = @disk_free_space($this->rt->config->root);
        $system = [
            'php_version' => PHP_VERSION,
            'sapi' => php_sapi_name(),
            'os' => trim(php_uname('s') . ' ' . php_uname('r')),
            'db_driver' => $db->driver(),
            'disk_free' => $diskFree === false ? null : (int) $diskFree,
            'memory_used' => memory_get_usage(true),
            'env' => $this->rt->config->env,
        ];
        $cards = $this->rt->dashboardCards();
        $cards[] = ['id' => 'settings', 'title_key' => 'settings', 'route' => '/admin/settings', 'icon' => 'settings', 'class' => ''];
        return $this->render($request, 'dashboard', ['counts' => $counts, 'system' => $system, 'dashboard_cards' => $cards], 'dashboard');
    }

    // ---- Categories ---------------------------------------------------------

    public function categories(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $query = $request->getQueryParams();
        $q = trim((string) (is_string($query['q'] ?? null) ? $query['q'] : ''));
        $limitRaw = is_string($query['limit'] ?? null) ? trim($query['limit']) : '';
        $limit = ($limitRaw !== '' && ctype_digit($limitRaw))
            ? max(1, min(1000, (int) $limitRaw))
            : 20;
        $vars = [
            'locale' => $locale,
            'q' => $q,
            'limit' => $limit,
            'treeData' => $this->rt->adminCategoryTree($q, $limit),
        ];
        return $this->render($request, 'categories', $vars, 'manage_categories');
    }

    /**
     * JSON move endpoint for the category tree: reassigns a category (subtree
     * move via closure table), article, or page to a new parent category.
     * Strict typing only — no coercion — with JSON errors for controller
     * outcomes; middleware failures (auth redirect, CSRF 403) stay HTML by
     * design and the client treats anything but {"ok": true} as failure.
     */
    public function treeMove(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $t = $this->rt->translations();
        $invalid = fn(): Response => $this->jsonResponse(
            ['ok' => false, 'error' => $t->get('tree_move_invalid', $locale)],
            400
        );
        if (strpos(strtolower($request->getHeaderLine('Content-Type')), 'application/json') === false) {
            return $invalid();
        }
        $raw = (string) $request->getBody();
        if (strlen($raw) > 8192) {
            return $invalid();
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return $invalid();
        }
        $type = $data['type'] ?? null;
        $id = $data['id'] ?? null;
        $parentId = $data['new_parent_id'] ?? null;
        $mode = $data['mode'] ?? null;
        $anchorId = $data['anchor_id'] ?? null;
        if (
            !in_array($type, ['category', 'article', 'page'], true)
            || !is_int($id) || $id < 1
            || !(is_int($parentId) || $parentId === null) || ($parentId !== null && $parentId < 1)
            || !in_array($mode, ['before', 'after', 'inside'], true)
            || !(is_int($anchorId) || $anchorId === null) || ($anchorId !== null && $anchorId < 1)
        ) {
            return $invalid();
        }
        try {
            if ($type === 'category') {
                if ($mode !== 'inside' && $anchorId !== null) {
                    $anchor = $this->rt->categories()->find($anchorId);
                    if (
                        $anchor !== null
                        && (int) ($anchor['parent_id'] ?? 0) !== (int) ($parentId ?? 0)
                    ) {
                        throw new ValidationException($t->get('tree_move_invalid', $locale));
                    }
                }
                $this->rt->categories()->move($id, $parentId);
            } elseif ($type === 'article') {
                if ($parentId === null) {
                    throw new ValidationException($t->get('tree_move_invalid', $locale));
                }
                $this->rt->articles()->moveCategory($id, $parentId);
            } else {
                $this->rt->pages()->moveCategory($id, $parentId);
            }
        } catch (NotFoundException) {
            return $this->jsonResponse(['ok' => false, 'error' => $t->get('tree_move_not_found', $locale)], 404);
        } catch (ValidationException $e) {
            return $this->jsonResponse(['ok' => false, 'error' => $this->exceptionMessage($e, $locale)], 422);
        } catch (\Throwable $e) {
            error_log($this->rt->config->siteName() . ' tree move failed: ' . $e->getMessage());
            return $this->jsonResponse(['ok' => false, 'error' => $t->get('tree_move_failed', $locale)], 500);
        }
        return $this->jsonResponse(['ok' => true]);
    }

    public function categoryNew(Request $request, Response $response): Response
    {
        $parentRaw = $request->getQueryParams()['parent'] ?? null;
        $parentId = '';
        if (
            is_string($parentRaw) && ctype_digit($parentRaw)
            && $this->rt->categories()->find((int) $parentRaw) !== null
        ) {
            $parentId = $parentRaw;
        }
        $vars = [
            'category' => null,
            'all' => $this->rt->categories()->all(),
            'error' => null,
            'origin' => $this->originFromRequest($request),
            'old' => ['name' => '', 'slug' => '', 'parent_id' => $parentId],
        ];
        return $this->render($request, 'category_form', $vars, 'new_category');
    }

    public function categoryCreate(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $name = trim((string) ($data['name'] ?? ''));
        $slug = trim((string) ($data['slug'] ?? ''));
        $parentId = ($data['parent_id'] ?? '') !== '' ? (int) $data['parent_id'] : null;
        try {
            if ($name === '') {
                throw new ValidationException($this->rt->translations()->get('name_required', $this->rt->localeFromRequest($request)));
            }
            $repo = $this->rt->categories();
            $finalSlug = Slug::resolve($slug, $name, fn(string $s): bool => $repo->slugExists($s));
            $repo->create($name, $finalSlug, $parentId);
        } catch (ValidationException $e) {
            $vars = [
                'category' => null,
                'all' => $this->rt->categories()->all(),
                'error' => $this->exceptionMessage($e, $this->rt->localeFromRequest($request)),
                'origin' => $this->originFromRequest($request),
                'old' => ['name' => $name, 'slug' => $slug, 'parent_id' => $parentId ?? ''],
            ];
            return $this->render($request, 'category_form', $vars, 'new_category', 422);
        }
        $this->flash('success', $this->rt->translations()->get('saved', $this->rt->localeFromRequest($request)));
        return $this->redirectWithOrigin($request, $response, '/admin/categories?lang=' . rawurlencode($this->rt->localeFromRequest($request)));
    }

    public function categoryEdit(Request $request, Response $response, array $args): Response
    {
        $cat = $this->rt->categories()->find((int) $args['id']);
        if ($cat === null) {
            throw new NotFoundException($this->rt->translations()->get('category_not_found', $this->rt->localeFromRequest($request)));
        }
        $all = $this->rt->categories()->all();
        $repo = $this->rt->categories();
        $all = array_values(array_filter($all, fn(array $c): bool => (int) $c['id'] !== (int) $cat['id'] && !$repo->isDescendant((int) $c['id'], (int) $cat['id'])));
        $vars = [
            'category' => $cat,
            'all' => $all,
            'error' => null,
            'origin' => $this->originFromRequest($request),
            'old' => $cat
        ];
        return $this->render($request, 'category_form', $vars, 'edit_category');
    }

    public function categoryUpdate(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $cat = $this->rt->categories()->find($id);
        if ($cat === null) {
            throw new NotFoundException($this->rt->translations()->get('category_not_found', $this->rt->localeFromRequest($request)));
        }
        $data = (array) $request->getParsedBody();
        $name = trim((string) ($data['name'] ?? ''));
        $slug = trim((string) ($data['slug'] ?? ''));
        $parentId = ($data['parent_id'] ?? '') !== '' ? (int) $data['parent_id'] : null;
        try {
            if ($name === '') {
                throw new ValidationException($this->rt->translations()->get('name_required', $this->rt->localeFromRequest($request)));
            }
            $repo = $this->rt->categories();
            $finalSlug = Slug::resolve($slug, $name, fn(string $s): bool => $repo->slugExists($s, $id), 'slug');
            if ($slug !== '' && Slug::normalize($slug) === (string) $cat['slug']) {
                $finalSlug = (string) $cat['slug'];
            }
            $repo->update($id, $name, $finalSlug, $parentId);
        } catch (ValidationException $e) {
            $all = array_values(array_filter($this->rt->categories()->all(), fn(array $c): bool => (int) $c['id'] !== $id));
            $vars = [
                'category' => $cat,
                'all' => $all,
                'error' => $this->exceptionMessage($e, $this->rt->localeFromRequest($request)),
                'origin' => $this->originFromRequest($request),
                'old' => ['id' => $id, 'name' => $name, 'slug' => $slug, 'parent_id' => $parentId ?? ''],
            ];
            return $this->render($request, 'category_form', $vars, 'edit_category', 422);
        }
        $this->flash('success', $this->rt->translations()->get('saved', $this->rt->localeFromRequest($request)));
        return $this->redirectWithOrigin($request, $response, '/admin/categories?lang=' . rawurlencode($this->rt->localeFromRequest($request)));
    }

    public function categoryDelete(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $locale = $this->rt->localeFromRequest($request);
        if ($this->rt->categories()->find($id) === null) {
            throw new NotFoundException($this->rt->translations()->get('category_not_found', $locale));
        }
        try {
            $warning = $this->cascadeDeleteCategories([$id], $locale);
            $this->flash('success', $this->rt->translations()->get('deleted', $locale));
            if ($warning) {
                $this->flash('error', $this->rt->translations()->get('bulk_file_cleanup_warning', $locale));
            }
        } catch (ValidationException $e) {
            $this->flash('error', $this->exceptionMessage($e, $locale));
        }
        return redirect($response, '/admin/categories?lang=' . rawurlencode($locale));
    }

    /**
     * Delete selected categories plus their descendant categories, and every
     * article/page assigned to any category in those subtrees.
     */
    private function cascadeDeleteCategories(array $ids, string $locale): bool
    {
        $catRepo = $this->rt->categories();
        $subtree = [];
        foreach ($ids as $id) {
            if ($catRepo->find($id) === null) {
                throw new ValidationException($this->rt->translations()->get('bulk_not_found', $locale));
            }
            foreach ($catRepo->descendantIds($id) as $descendantId) {
                $subtree[(int) $descendantId] = (int) $descendantId;
            }
        }
        $subtreeIds = array_values($subtree);
        $articles = $this->rt->articles()->byCategoryIds($subtreeIds);
        $pages = $this->rt->pages()->byCategoryIds($subtreeIds);
        foreach ($articles as $article) {
            $this->rt->articles()->delete((int) $article['id']);
        }
        foreach ($pages as $page) {
            $this->rt->pages()->delete((int) $page['id']);
        }
        $catRepo->deleteCascade($subtreeIds);
        $warning = false;
        foreach ($pages as $page) {
            if (!$this->deleteLinkedMedia((string) ($page['body_html'] ?? ''))) {
                $warning = true;
            }
        }
        return $warning;
    }

    public function bulkDelete(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $t = $this->rt->translations();
        $data = (array) $request->getParsedBody();
        $entity = is_string($data['entity'] ?? null) ? $data['entity'] : '';
        $paths = [
            'articles' => '/admin/articles',
            'pages' => '/admin/pages',
            'downloads' => '/admin/downloads',
        ];
        if (!isset($paths[$entity])) {
            $this->flash('error', $t->get('bulk_invalid_selection', $locale));
            return redirect($response, '/admin?lang=' . rawurlencode($locale));
        }
        $bulkModule = $this->rt->moduleForBulkEntity($entity);
        if ($bulkModule !== null && !$bulkModule['enabled']) {
            $this->flash('error', $t->get('bulk_invalid_selection', $locale));
            return redirect($response, '/admin?lang=' . rawurlencode($locale));
        }
        $path = $paths[$entity];
        $rawIds = $data['ids'] ?? null;
        $ids = [];
        try {
            if (!is_array($rawIds) || $rawIds === []) {
                throw new ValidationException($t->get('bulk_delete_none', $locale));
            }
            if (count($rawIds) > 100) {
                throw new ValidationException($t->get('bulk_too_many', $locale));
            }
            foreach ($rawIds as $raw) {
                if (!is_int($raw) && !is_string($raw)) {
                    throw new ValidationException($t->get('bulk_invalid_selection', $locale));
                }
                $str = (string) $raw;
                if (!ctype_digit($str) || (int) $str < 1) {
                    throw new ValidationException($t->get('bulk_invalid_selection', $locale));
                }
                $ids[(int) $str] = (int) $str;
            }
            $ids = array_values($ids);
            $warning = false;
            if ($entity === 'articles') {
                $repo = $this->rt->articles();
                $records = [];
                foreach ($ids as $id) {
                    $record = $repo->find($id);
                    if ($record === null) {
                        throw new ValidationException($t->get('bulk_not_found', $locale));
                    }
                    $records[$id] = $record;
                }
                foreach ($ids as $id) {
                    $repo->delete($id);
                }
            } elseif ($entity === 'pages') {
                $repo = $this->rt->pages();
                $records = [];
                foreach ($ids as $id) {
                    $record = $repo->find($id);
                    if ($record === null) {
                        throw new ValidationException($t->get('bulk_not_found', $locale));
                    }
                    $records[$id] = $record;
                }
                foreach ($ids as $id) {
                    $repo->delete($id);
                    if (!$this->deleteLinkedMedia((string) ($records[$id]['body_html'] ?? ''))) {
                        $warning = true;
                    }
                }
            } else {
                $serviceId = is_array($bulkModule) ? (string) $bulkModule['id'] : $entity;
                $repo = $this->rt->moduleService($serviceId) ?? $this->rt->moduleService($entity);
                if ($repo === null || !method_exists($repo, 'find') || !method_exists($repo, 'delete')) {
                    throw new ValidationException($t->get('bulk_not_found', $locale));
                }
                $records = [];
                foreach ($ids as $id) {
                    $record = $repo->find($id);
                    if ($record === null) {
                        throw new ValidationException($t->get('bulk_not_found', $locale));
                    }
                    $records[$id] = $record;
                }
                foreach ($ids as $id) {
                    $repo->delete($id);
                }
                if (method_exists($repo, 'cleanupBulkDeleted')) {
                    if (!$repo->cleanupBulkDeleted($records, $this->rt->config->storageDir())) {
                        $warning = true;
                    }
                }
            }
        } catch (ValidationException $e) {
            $this->flash('error', $this->exceptionMessage($e, $locale));
            $_SESSION['bulk_selected'] = ['entity' => $entity, 'ids' => $ids];
            return redirect($response, $path . '?lang=' . rawurlencode($locale));
        }
        $this->flash('success', $t->get('bulk_deleted', $locale));
        if ($warning) {
            $this->flash('error', $t->get('bulk_file_cleanup_warning', $locale));
        }
        return redirect($response, $path . '?lang=' . rawurlencode($locale));
    }

    // ---- Articles -----------------------------------------------------------

    public function articles(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $perPage = $this->rt->itemsPerPage($request);
        $query = $request->getQueryParams();
        $q = trim((string) (is_string($query['q'] ?? null) ? $query['q'] : ''));
        $total = $this->rt->articles()->count($q);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min((int) ($query['page'] ?? '1'), $totalPages));
        $sortVars = TableSort::vars('articles', $locale, $q, $query, $perPage, $page);
        $vars = array_merge($this->tableListVars('articles', $sortVars, $q, $page), [
            'perPage' => $perPage,
            'articles' => $this->rt->articles()->paginated($q, $perPage, ($page - 1) * $perPage, $sortVars['sort'], $sortVars['dir']),
            'totalPages' => $totalPages,
            'pageUrl' => static fn(int $p): string => TableSort::pageUrl('articles', $locale, $q, $sortVars['sort'], $sortVars['dir'], $p, $perPage),
        ]);
        return $this->render($request, 'articles', $vars, 'manage_articles');
    }

    public function articleNew(Request $request, Response $response): Response
    {
        $catRaw = $request->getQueryParams()['category'] ?? null;
        $catId = '';
        if (
            is_string($catRaw) && ctype_digit($catRaw)
            && $this->rt->categories()->find((int) $catRaw) !== null
        ) {
            $catId = $catRaw;
        }
        $vars = [
            'article' => null,
            'categories' => $this->rt->categories()->all(),
            'error' => null,
            'origin' => $this->originFromRequest($request),
            'old' => [
                'title' => '',
                'slug' => '',
                'category_id' => $catId,
                'body_html' => '',
                'in_menu' => 0,
                'published_at' => gmdate('Y-m-d\TH:i'),
            ],
        ];
        return $this->render($request, 'article_form', $vars, 'new_article', 200, true);
    }

    /** @return array{title: string, slug: string, category_id: int, body: string, in_menu: bool, published_at: string} */
    private function articleInput(Request $request): array
    {
        $data = (array) $request->getParsedBody();
        return [
            'title' => trim((string) ($data['title'] ?? '')),
            'slug' => trim((string) ($data['slug'] ?? '')),
            'category_id' => (int) ($data['category_id'] ?? 0),
            'body' => (string) ($data['body'] ?? ''),
            'in_menu' => Settings::bool((string) ($data['in_menu'] ?? '0')),
            'published_at' => trim((string) ($data['published_at'] ?? '')),
        ];
    }

    public function articleCreate(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $in = $this->articleInput($request);
        $old = [
            'title' => $in['title'],
            'slug' => $in['slug'],
            'category_id' => $in['category_id'] ?: '',
            'body_html' => $in['body'],
            'in_menu' => $in['in_menu'] ? 1 : 0,
            'published_at' => $in['published_at'],
        ];
        try {
            if ($in['title'] === '') {
                throw new ValidationException($this->rt->translations()->get('title_required', $locale));
            }
            if ($this->rt->categories()->find($in['category_id']) === null) {
                throw new ValidationException($this->rt->translations()->get('category_required', $locale));
            }
            $repo = $this->rt->articles();
            $slug = Slug::resolve($in['slug'], $in['title'], fn(string $s): bool => $repo->slugExists($s));
            $repo->create($in['category_id'], $in['title'], $slug, rich_text_store($in['body']), $in['in_menu'], $in['published_at']);
        } catch (ValidationException $e) {
            $vars = ['article' => null, 'categories' => $this->rt->categories()->all(), 'error' => $this->exceptionMessage($e, $locale), 'origin' => $this->originFromRequest($request), 'old' => $old];
            return $this->render($request, 'article_form', $vars, 'new_article', 422, true);
        }
        $this->flash('success', $this->rt->translations()->get('saved', $locale));
        return $this->redirectWithOrigin($request, $response, '/admin/articles?lang=' . rawurlencode($locale));
    }

    public function articleEdit(Request $request, Response $response, array $args): Response
    {
        $article = $this->rt->articles()->find((int) $args['id']);
        if ($article === null) {
            throw new NotFoundException($this->rt->translations()->get('article_not_found', $this->rt->localeFromRequest($request)));
        }
        $old = $article;
        $publishedIso = $this->rt->db()->toIso8601($article['published_at'] ?? null);
        $old['published_at'] = $publishedIso !== null ? substr($publishedIso, 0, 16) : '';
        $vars = [
            'article' => $article,
            'categories' => $this->rt->categories()->all(),
            'error' => null,
            'origin' => $this->originFromRequest($request),
            'old' => $old,
        ];
        return $this->render($request, 'article_form', $vars, 'edit_article', 200, true);
    }

    public function articleUpdate(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $locale = $this->rt->localeFromRequest($request);
        $article = $this->rt->articles()->find($id);
        if ($article === null) {
            throw new NotFoundException($this->rt->translations()->get('article_not_found', $locale));
        }
        $in = $this->articleInput($request);
        $old = [
            'id' => $id,
            'title' => $in['title'],
            'slug' => $in['slug'],
            'category_id' => $in['category_id'] ?: '',
            'body_html' => $in['body'],
            'in_menu' => $in['in_menu'] ? 1 : 0,
            'published_at' => $in['published_at'],
        ];
        try {
            if ($in['title'] === '') {
                throw new ValidationException($this->rt->translations()->get('title_required', $locale));
            }
            if ($this->rt->categories()->find($in['category_id']) === null) {
                throw new ValidationException($this->rt->translations()->get('category_required', $locale));
            }
            $repo = $this->rt->articles();
            $finalSlug = Slug::resolve($in['slug'], $in['title'], fn(string $s): bool => $repo->slugExists($s, $id));
            if ($in['slug'] !== '' && Slug::normalize($in['slug']) === (string) $article['slug']) {
                $finalSlug = (string) $article['slug'];
            }
            $repo->update($id, $in['category_id'], $in['title'], $finalSlug, rich_text_store($in['body']), $in['in_menu'], $in['published_at']);
        } catch (ValidationException $e) {
            $vars = [
                'article' => $article,
                'categories' => $this->rt->categories()->all(),
                'error' => $this->exceptionMessage($e, $locale),
                'origin' => $this->originFromRequest($request),
                'old' => $old,
            ];
            return $this->render($request, 'article_form', $vars, 'edit_article', 422, true);
        }
        $this->flash('success', $this->rt->translations()->get('saved', $locale));
        return $this->redirectWithOrigin($request, $response, '/admin/articles?lang=' . rawurlencode($locale));
    }

    public function articleDelete(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        if ($this->rt->articles()->find($id) === null) {
            throw new NotFoundException($this->rt->translations()->get('article_not_found', $this->rt->localeFromRequest($request)));
        }
        $this->rt->articles()->delete($id);
        $this->flash('success', $this->rt->translations()->get('deleted', $this->rt->localeFromRequest($request)));
        return redirect($response, '/admin/articles?lang=' . rawurlencode($this->rt->localeFromRequest($request)));
    }

    // ---- Pages --------------------------------------------------------------

    public function pages(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $perPage = $this->rt->itemsPerPage($request);
        $query = $request->getQueryParams();
        $q = trim((string) (is_string($query['q'] ?? null) ? $query['q'] : ''));
        $total = $this->rt->pages()->count($q);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min((int) ($query['page'] ?? '1'), $totalPages));
        $sortVars = TableSort::vars('pages', $locale, $q, $query, $perPage, $page);
        $specialPages = $this->rt->specialPages();
        $vars = array_merge($this->tableListVars('pages', $sortVars, $q, $page), [
            'perPage' => $perPage,
            'items' => $this->rt->pages()->paginated($q, $perPage, ($page - 1) * $perPage, $sortVars['sort'], $sortVars['dir']),
            'specialPages' => $specialPages,
            'totalPages' => $totalPages,
            'pageUrl' => static fn(int $p): string => TableSort::pageUrl('pages', $locale, $q, $sortVars['sort'], $sortVars['dir'], $p, $perPage),
        ]);
        return $this->render($request, 'pages', $vars, 'manage_pages');
    }

    public function pageNew(Request $request, Response $response): Response
    {
        $catRaw = $request->getQueryParams()['category'] ?? null;
        $catId = '';
        if (
            is_string($catRaw) && ctype_digit($catRaw)
            && $this->rt->categories()->find((int) $catRaw) !== null
        ) {
            $catId = $catRaw;
        }
        $vars = [
            'page' => null,
            'categories' => $this->rt->categories()->all(),
            'error' => null,
            'origin' => $this->originFromRequest($request),
            'old' => ['title' => '', 'slug' => '', 'category_id' => $catId, 'body_html' => '', 'in_menu' => 1],
        ];
        return $this->render($request, 'page_form', $vars, 'new_page', 200, true);
    }

    /** @return array{title: string, slug: string, category_id: int, body: string, in_menu: bool} */
    private function pageInput(Request $request): array
    {
        $data = (array) $request->getParsedBody();
        return [
            'title' => trim((string) ($data['title'] ?? '')),
            'slug' => trim((string) ($data['slug'] ?? '')),
            'category_id' => (int) ($data['category_id'] ?? 0),
            'body' => (string) ($data['body'] ?? ''),
            'in_menu' => Settings::bool((string) ($data['in_menu'] ?? '0')),
        ];
    }

    public function pageCreate(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $in = $this->pageInput($request);
        $old = [
            'title' => $in['title'],
            'slug' => $in['slug'],
            'category_id' => $in['category_id'] ?: '',
            'body_html' => $in['body'],
            'in_menu' => $in['in_menu'] ? 1 : 0,
        ];
        try {
            if ($in['title'] === '') {
                throw new ValidationException($this->rt->translations()->get('title_required', $locale));
            }
            if ($this->rt->categories()->find($in['category_id']) === null) {
                throw new ValidationException($this->rt->translations()->get('category_required', $locale));
            }
            $repo = $this->rt->pages();
            $slug = Slug::resolve($in['slug'], $in['title'], fn(string $s): bool => $repo->slugExists($s));
            $repo->create($in['category_id'], $in['title'], $slug, rich_text_store($in['body']), $in['in_menu']);
        } catch (ValidationException $e) {
            $vars = [
                'page' => null,
                'categories' => $this->rt->categories()->all(),
                'error' => $this->exceptionMessage($e, $locale),
                'origin' => $this->originFromRequest($request),
                'old' => $old,
            ];
            return $this->render($request, 'page_form', $vars, 'new_page', 422, true);
        }
        $this->flash('success', $this->rt->translations()->get('saved', $locale));
        return $this->redirectWithOrigin($request, $response, '/admin/pages?lang=' . rawurlencode($locale));
    }

    public function pageEdit(Request $request, Response $response, array $args): Response
    {
        $page = $this->rt->pages()->find((int) $args['id']);
        if ($page === null) {
            throw new NotFoundException($this->rt->translations()->get('page_not_found', $this->rt->localeFromRequest($request)));
        }
        $old = $page;
        $old['body_html'] = $page['body_html'] ?? '';
        $vars = [
            'page' => $page,
            'categories' => $this->rt->categories()->all(),
            'error' => null,
            'origin' => $this->originFromRequest($request),
            'old' => $old,
        ];
        return $this->render($request, 'page_form', $vars, 'edit_page', 200, true);
    }

    public function pageUpdate(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $locale = $this->rt->localeFromRequest($request);
        $page = $this->rt->pages()->find($id);
        if ($page === null) {
            throw new NotFoundException($this->rt->translations()->get('page_not_found', $locale));
        }
        $in = $this->pageInput($request);
        $old = [
            'id' => $id,
            'title' => $in['title'],
            'slug' => $in['slug'],
            'category_id' => $in['category_id'] ?: '',
            'body_html' => $in['body'],
            'in_menu' => $in['in_menu'] ? 1 : 0,
        ];
        try {
            if ($in['title'] === '') {
                throw new ValidationException($this->rt->translations()->get('title_required', $locale));
            }
            if ($this->rt->categories()->find($in['category_id']) === null) {
                throw new ValidationException($this->rt->translations()->get('category_required', $locale));
            }
            $repo = $this->rt->pages();
            $finalSlug = Slug::resolve($in['slug'], $in['title'], fn(string $s): bool => $repo->slugExists($s, $id));
            if ($in['slug'] !== '' && Slug::normalize($in['slug']) === (string) $page['slug']) {
                $finalSlug = (string) $page['slug'];
            }
            $repo->update($id, $in['category_id'], $in['title'], $finalSlug, rich_text_store($in['body']), $in['in_menu']);
        } catch (ValidationException $e) {
            $vars = [
                'page' => $page,
                'categories' => $this->rt->categories()->all(),
                'error' => $this->exceptionMessage($e, $locale),
                'origin' => $this->originFromRequest($request),
                'old' => $old,
            ];
            return $this->render($request, 'page_form', $vars, 'edit_page', 422, true);
        }
        $this->flash('success', $this->rt->translations()->get('saved', $locale));
        return $this->redirectWithOrigin($request, $response, '/admin/pages?lang=' . rawurlencode($locale));
    }

    public function pageDelete(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $page = $this->rt->pages()->find($id);
        if ($page === null) {
            throw new NotFoundException($this->rt->translations()->get('page_not_found', $this->rt->localeFromRequest($request)));
        }
        $locale = $this->rt->localeFromRequest($request);
        $this->rt->pages()->delete($id);
        $warning = !$this->deleteLinkedMedia((string) ($page['body_html'] ?? ''));
        $this->flash('success', $this->rt->translations()->get('deleted', $locale));
        if ($warning) {
            $this->flash('error', $this->rt->translations()->get('bulk_file_cleanup_warning', $locale));
        }
        return redirect($response, '/admin/pages?lang=' . rawurlencode($locale));
    }

    /**
     * Remove uploaded Trix images referenced by a deleted page from
     * storage/uploads (only files following our generated trix-* pattern).
     */
    private function deleteLinkedMedia(string $html): bool
    {
        if ($html === '' || !preg_match_all('~/media/(trix-[a-f0-9]{24}\.(?:jpe?g|png|gif|webp))~i', $html, $matches)) {
            return true;
        }
        $ok = true;
        foreach (array_unique($matches[1]) as $filename) {
            if (!preg_match('/^trix-[a-f0-9]{24}\.(?:jpe?g|png|gif|webp)$/i', $filename)) {
                continue;
            }
            $path = $this->rt->config->uploadsDir() . '/' . $filename;
            if (is_file($path) && !@unlink($path)) {
                $ok = false;
            }
        }
        return $ok;
    }

    // ---- Translations -------------------------------------------------------

    // ---- Settings & password ------------------------------------------------

    /** @return array<string, mixed> */
    private function settingsVars(): array
    {
        $secrets = $this->rt->config->secrets();
        $dbCfg = Database::loadConfig($this->rt->config);
        $dbPasswordSet = ((string) ($dbCfg['password'] ?? '')) !== '';
        unset($dbCfg['password']);
        $settings = $this->rt->settings();
        $logoValue = trim($settings->get('logo_filename', ''));
        $logo = basename($logoValue);
        $logoExists = $logoValue !== '' && (
            strpos($logoValue, 'assets/') === 0
            || is_file($this->rt->config->uploadsDir() . '/' . $logo)
        );
        $captchaVars = $this->captchaFieldVars(trim((string) $settings->get('captcha_provider', '')));
        return [
            'base_url' => full_base_url(),
            'themes' => Settings::themes(),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'captcha_secret_set' => $secrets->has('captcha_secret'),
            'captcha_providers' => $this->rt->captchaProviders(),
            'rich_editors' => $this->rt->richEditors(),
            'menu_modules' => $this->rt->menuModules(),
            'db' => $dbCfg,
            'db_password_set' => $dbPasswordSet,
            'logo_exists' => $logoExists,
            ...$captchaVars,
            'error' => null,
            'password_error' => null,
        ];
    }

    /**
     * AJAX database connectivity test for the Database settings tab. An empty
     * password falls back to the stored one so existing configs can be tested
     * without retyping the secret.
     */
    public function testDatabase(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $locale = $this->rt->localeFromRequest($request);
        $old = Database::loadConfig($this->rt->config);
        $driver = (string) ($data['db_driver'] ?? 'sqlite');
        $port = trim((string) ($data['db_port'] ?? ''));
        if ($port === '') {
            $port = $driver === 'pgsql' ? '5432' : '3306';
        }
        $input = [
            'driver' => $driver,
            'sqlite_path' => trim((string) ($data['db_sqlite_path'] ?? '')),
            'host' => trim((string) ($data['db_host'] ?? '')),
            'port' => $port,
            'database' => trim((string) ($data['db_database'] ?? '')),
            'user' => trim((string) ($data['db_user'] ?? '')),
            'password' => (string) ($data['db_password'] ?? ''),
        ];
        if ($input['password'] === '' && !empty($old['password'])) {
            $input['password'] = (string) $old['password'];
        }
        if ($input['sqlite_path'] === '' && !empty($old['sqlite_path'])) {
            $input['sqlite_path'] = (string) $old['sqlite_path'];
        }
        $result = (new Installer($this->rt->config))->testConnection($input);
        $message = $this->rt->translations()->get($result['code'], $locale);
        if ($result['detail'] !== '') {
            $message .= ': ' . $result['detail'];
        }
        return $this->jsonResponse(['ok' => $result['ok'], 'message' => $message]);
    }

    /**
     * Generic provider field render variables for capability/provider.
     *
     * @return array{provider_fields: array, provider_field_values: array, provider_field_secret_set: array, provider_id: string}
     */
    protected function providerFieldVars(string $capability, string $provider): array
    {
        $fields = $provider !== '' ? $this->rt->capabilityFields($capability, $provider) : [];
        $getter = $provider !== '' ? $this->rt->capabilitySettingGetter($capability, $provider) : static fn(string $key): string => '';
        $values = [];
        $secretSet = [];
        foreach ($fields as $name => $def) {
            if (!empty($def['secret'])) {
                $secretSet[$name] = trim((string) ($getter($name) ?? '')) !== '';
                $values[$name] = '';
            } else {
                $values[$name] = $getter($name);
            }
        }
        return [
            'provider_fields' => $fields,
            'provider_field_values' => $values,
            'provider_field_secret_set' => $secretSet,
            'provider_id' => $provider,
        ];
    }

    /** CAPTCHA-specific wrapper for the Admin Settings security tab. */
    protected function captchaFieldVars(string $provider): array
    {
        return $this->providerFieldVars('captcha', $provider);
    }

    /** AJAX fragment: option fields for the selected CAPTCHA provider. */
    public function captchaFields(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $provider = trim((string) ($request->getQueryParams()['provider'] ?? ''));
        if ($provider !== '' && !array_key_exists($provider, $this->rt->captchaProviders())) {
            $provider = '';
        }
        $html = $this->rt->view()->fragment('_provider_fields', $this->captchaFieldVars($provider), $locale);
        $response->getBody()->write($html);
        return $response->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, private');
    }

    public function settings(Request $request, Response $response): Response
    {
        return $this->render($request, 'settings', $this->settingsVars(), 'settings', 200, true);
    }

    private function storeLogo(UploadedFileInterface $file, string $locale): string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new ValidationException($this->rt->translations()->get('logo_invalid', $locale));
        }
        if ((int) $file->getSize() > self::MAX_LOGO_BYTES) {
            throw new ValidationException($this->rt->translations()->get('logo_invalid', $locale));
        }
        $tmp = $file->getStream()->getMetadata('uri');
        $info = is_string($tmp) && is_file($tmp) ? @getimagesize($tmp) : false;
        $mimes = [
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp',
        ];
        $type = is_array($info) ? (int) ($info[2] ?? 0) : 0;
        if (!isset($mimes[$type])) {
            throw new ValidationException($this->rt->translations()->get('logo_invalid', $locale));
        }
        $dir = $this->rt->config->uploadsDir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new ValidationException($this->rt->translations()->get('upload_failed', $locale));
        }
        $filename = 'logo-' . bin2hex(random_bytes(10)) . '.' . $mimes[$type];
        try {
            $file->moveTo($dir . '/' . $filename);
        } catch (\Throwable) {
            throw new ValidationException($this->rt->translations()->get('upload_failed', $locale));
        }
        @chmod($dir . '/' . $filename, 0640);
        return $filename;
    }

    /** Validate + persist provider option fields into module_params[module].params. */
    protected function persistProviderParams(string $capability, string $provider, array $data, string $locale): void
    {
        $settings = $this->rt->settings();
        $submittedAll = is_array($data['provider_params'] ?? null) ? $data['provider_params'] : [];
        $submitted = is_array($submittedAll[$provider] ?? null) ? $submittedAll[$provider] : [];
        if ($submitted === [] && is_array($data['captcha_params'] ?? null)) {
            $submitted = $data['captcha_params'];
        }
        $meta = $this->rt->capabilityProvider($capability, $provider, false);
        $moduleId = is_array($meta) ? (string) $meta['module_id'] : $provider;
        $allModuleParams = $this->rt->moduleParams();
        $entry = is_array($allModuleParams[$moduleId] ?? null) ? $allModuleParams[$moduleId] : [];
        $providerParams = is_array($entry['params'] ?? null) ? $entry['params'] : [];
        $getter = $this->rt->capabilitySettingGetter($capability, $provider);
        $invalid = fn(): ValidationException => new ValidationException($this->rt->translations()->get('captcha_params_invalid', $locale));
        foreach ($this->rt->capabilityFields($capability, $provider) as $fieldName => $def) {
            $type = (string) ($def['type'] ?? 'text');
            if (!empty($def['secret'])) {
                $rawSecret = trim((string) ($submitted[$fieldName] ?? ''));
                if ($rawSecret !== '') {
                    $storageKey = (string) ($def['storage'] ?? ($provider . '_' . $fieldName));
                    $this->rt->config->secrets()->put([$storageKey => $rawSecret]);
                }
                continue;
            }
            if ($type === 'bool') {
                $providerParams[$fieldName] = Settings::bool((string) ($submitted[$fieldName] ?? '0'));
                continue;
            }
            if (!array_key_exists($fieldName, $submitted)) {
                $providerParams[$fieldName] = $getter($fieldName);
                continue;
            }
            $raw = $submitted[$fieldName];
            if ($type === 'number') {
                $rawTrim = trim((string) $raw);
                if ($rawTrim === '' || !ctype_digit(ltrim($rawTrim, '-'))) {
                    throw $invalid();
                }
                $value = (int) $rawTrim;
                if ((isset($def['min']) && $value < (int) $def['min']) || (isset($def['max']) && $value > (int) $def['max'])) {
                    throw $invalid();
                }
                $providerParams[$fieldName] = $value;
            } elseif ($type === 'choice') {
                $value = (string) $raw;
                if (!array_key_exists($value, $def['options'] ?? [])) {
                    throw $invalid();
                }
                $providerParams[$fieldName] = $value;
            } else {
                $value = trim((string) $raw);
                if (!empty($def['required']) && $value === '' && trim((string) ($getter($fieldName) ?? '')) === '') {
                    throw $invalid();
                }
                $providerParams[$fieldName] = $value;
            }
        }
        $entry['params'] = $providerParams;
        $allModuleParams[$moduleId] = $entry;
        $this->rt->saveModuleParams($allModuleParams);
        if ($capability === 'captcha') {
            $settings->delete('captcha_site_key');
            $settings->delete('captcha_params');
        }
    }

    /** Backwards-compatible CAPTCHA wrapper. */
    protected function persistCaptchaParams(string $provider, array $data, string $locale): void
    {
        $this->persistProviderParams('captcha', $provider, $data, $locale);
    }

    public function settingsSave(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $locale = $this->rt->localeFromRequest($request);
        $settings = $this->rt->settings();
        try {
            if (array_key_exists('site_title', $data)) {
                $settings->set('site_title', trim((string) $data['site_title']));
            }
            if (array_key_exists('base_url', $data)) {
                $rawBase = trim((string) $data['base_url']);
                if (strpos($rawBase, '://') !== false) {
                    $parsedPath = parse_url($rawBase, PHP_URL_PATH);
                    $rawBase = is_string($parsedPath) ? $parsedPath : '';
                }
                $normalizedBase = $rawBase === '' ? '' : '/' . trim($rawBase, '/');
                if ($normalizedBase === '/') {
                    $normalizedBase = '';
                }
                $this->rt->config->setBaseUrl($normalizedBase);
            }
            if (array_key_exists('rich_editor', $data)) {
                $editor = trim((string) $data['rich_editor']);
                $allowedEditors = array_keys($this->rt->richEditors());
                if (in_array($editor, $allowedEditors, true)) {
                    $settings->set('rich_editor', $editor);
                }
            }
            if (array_key_exists('theme', $data)) {
                $theme = (string) $data['theme'];
                if (!in_array($theme, Settings::themes(), true)) {
                    throw new ValidationException($this->rt->translations()->get('invalid_theme', $locale));
                }
                $settings->set('theme', $theme);
            }
            if (array_key_exists('captcha_provider', $data)) {
                $provider = trim((string) $data['captcha_provider']);
                $allowed = array_keys($this->rt->captchaProviders());
                if (!in_array($provider, array_merge([''], $allowed), true)) {
                    $provider = '';
                }
                $settings->set('captcha_provider', $provider);
                $this->persistCaptchaParams($provider, $data, $locale);
            }
            if (array_key_exists('login_captcha_enabled', $data)) {
                $activeProvider = trim($settings->get('captcha_provider', ''));
                $enabled = $activeProvider !== '' && Settings::bool((string) $data['login_captcha_enabled']);
                $settings->set('login_captcha_enabled', $enabled ? '1' : '0');
            }
            if (array_key_exists('header_html', $data)) {
                $settings->set('header_html', rich_text_store((string) $data['header_html']));
            }
            if (array_key_exists('footer_html', $data)) {
                $settings->set('footer_html', rich_text_store((string) $data['footer_html']));
            }
            $menuParams = $this->rt->moduleParams();
            foreach ($this->rt->menuModules() as $menuModule) {
                $settingKey = (string) $menuModule['setting'];
                if (array_key_exists($settingKey, $data)) {
                    $id = (string) $menuModule['id'];
                    $entry = is_array($menuParams[$id] ?? null) ? $menuParams[$id] : [];
                    $params = is_array($entry['params'] ?? null) ? $entry['params'] : [];
                    $params['in_menu'] = Settings::bool((string) $data[$settingKey]);
                    $entry['params'] = $params;
                    $menuParams[$id] = $entry;
                    $settings->delete($settingKey);
                }
            }
            if ($menuParams !== $this->rt->moduleParams()) {
                $this->rt->saveModuleParams($menuParams);
            }
            if (array_key_exists('mobile_menu_position', $data)) {
                $position = strtolower(trim((string) $data['mobile_menu_position']));
                if (!in_array($position, ['left', 'right'], true)) {
                    throw new ValidationException($this->rt->translations()->get('invalid_mobile_menu_position', $locale));
                }
                $settings->set('mobile_menu_position', $position);
            }
            if (array_key_exists('timezone', $data)) {
                $tz = trim((string) $data['timezone']);
                if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                    throw new ValidationException($this->rt->translations()->get('invalid_timezone', $locale));
                }
                $settings->set('timezone', $tz);
            }
            if (array_key_exists('measurement_system', $data)) {
                $measurement = strtolower(trim((string) $data['measurement_system']));
                if (!in_array($measurement, ['metric', 'imperial'], true)) {
                    throw new ValidationException($this->rt->translations()->get('invalid_measurement_system', $locale));
                }
                $settings->set('measurement_system', $measurement);
            }
            $throttleLimits = [
                'login_max_attempts' => [1, 1000],
                'login_window_seconds' => [1, 86400],
                'login_lock_seconds' => [1, 604800],
            ];
            foreach ($throttleLimits as $throttleKey => [$throttleMin, $throttleMax]) {
                if (!array_key_exists($throttleKey, $data)) {
                    continue;
                }
                $rawThrottle = trim((string) $data[$throttleKey]);
                if (
                    $rawThrottle === '' || !ctype_digit($rawThrottle)
                    || (int) $rawThrottle < $throttleMin || (int) $rawThrottle > $throttleMax
                ) {
                    throw new ValidationException($this->rt->translations()->get('invalid_login_throttling', $locale));
                }
                $settings->set($throttleKey, (string) (int) $rawThrottle);
            }
            $oldLogo = basename(trim($settings->get('logo_filename', '')));
            if (Settings::bool((string) ($data['remove_logo'] ?? '0'))) {
                $settings->set('logo_filename', '');
                if ($oldLogo !== '') {
                    @unlink($this->rt->config->uploadsDir() . '/' . $oldLogo);
                }
                $oldLogo = '';
            }
            $logoFile = $this->uploadedFile($request, 'logo');
            if ($logoFile !== null) {
                $newLogo = $this->storeLogo($logoFile, $locale);
                $settings->set('logo_filename', $newLogo);
                if ($oldLogo !== '' && $oldLogo !== $newLogo) {
                    @unlink($this->rt->config->uploadsDir() . '/' . $oldLogo);
                }
            }
            if (isset($data['db_driver'])) {
                (new DatabaseConfigWriter($this->rt->config))->save([
                    'driver' => (string) $data['db_driver'],
                    'sqlite_path' => $data['db_sqlite_path'] ?? null,
                    'host' => (string) ($data['db_host'] ?? ''),
                    'port' => $data['db_port'] ?? 3306,
                    'database' => (string) ($data['db_database'] ?? ''),
                    'user' => (string) ($data['db_user'] ?? ''),
                    'password' => (string) ($data['db_password'] ?? ''),
                ]);
            }
        } catch (ValidationException $e) {
            $vars = $this->settingsVars();
            $vars['error'] = $this->exceptionMessage($e, $locale);
            return $this->render($request, 'settings', $vars, 'settings', 422, true);
        }
        $this->flash('success', $this->rt->translations()->get('saved', $locale));
        return redirect($response, '/admin/settings?lang=' . rawurlencode($locale));
    }

    public function passwordForm(Request $request, Response $response): Response
    {
        return $this->render($request, 'settings', $this->settingsVars(), 'settings', 200, true);
    }

    public function passwordSave(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $locale = $this->rt->localeFromRequest($request);
        $current = (string) ($data['current_password'] ?? '');
        $new = (string) ($data['new_password'] ?? '');
        $confirm = (string) ($data['confirm_password'] ?? '');
        try {
            $this->rt->auth()->changePassword((int) $this->rt->auth()->userId(), $current, $new, $confirm);
        } catch (ValidationException $e) {
            $vars = $this->settingsVars();
            $vars['password_error'] = $this->exceptionMessage($e, $locale);
            return $this->render($request, 'settings', $vars, 'settings', 422, true);
        }
        $this->flash('success', $this->rt->translations()->get('password_changed', $locale));
        return redirect($response, '/admin/settings?lang=' . rawurlencode($locale) . '#password');
    }
}
