<?php

declare(strict_types=1);

namespace Pluxleaf\Core;
use Pluxleaf\Repositories\ArticleRepository;
use Pluxleaf\Repositories\CategoryRepository;
use Pluxleaf\Repositories\CommentRepository;
use Pluxleaf\Repositories\PageRepository;
use Pluxleaf\Exceptions\DatabaseException;
use Pluxleaf\Captcha\CaptchaVerifier;
use Pluxleaf\Editor\RichTextEditor;
use Pluxleaf\Services\Auth;
use Pluxleaf\Services\Settings;
use Pluxleaf\Services\Translations;
use Pluxleaf\Services\TranslationCache;
use function Pluxleaf\Helpers\url;
use function Pluxleaf\Helpers\wantsPartialRequest;
use function Pluxleaf\Helpers\path_without_base;

/**
 * Per-request service graph. Built fresh for every HTTP request so no state
 * leaks between FrankenPHP worker requests and database switches take effect.
 */
class Runtime
{
    private bool $dbTried = false;
    private ?Database $db = null;
    private ?DatabaseException $dbError = null;
    private ?Translations $translations = null;
    private ?\Slim\Interfaces\RouteParserInterface $routeParser = null;
    private string $basePath = '';

    public function __construct(public readonly Config $config, private readonly ?TranslationCache $cache = null)
    {
    }

    public function setRouter(?\Slim\Interfaces\RouteParserInterface $routeParser, string $basePath): void
    {
        $this->routeParser = $routeParser;
        $this->basePath = $basePath;
    }

    public function db(): Database
    {
        if (!$this->dbTried) {
            $this->dbTried = true;
            try {
                $this->db = Database::connect($this->config);
            } catch (DatabaseException $e) {
                $this->dbError = $e;
            }
        }
        if ($this->dbError !== null) {
            throw $this->dbError;
        }
        assert($this->db !== null);
        return $this->db;
    }

    /** @var list<array<string, mixed>>|null */
    private ?array $moduleList = null;

    /** Discovered HMVC modules with enabled state resolved from module_params. */
    public function modules(): array
    {
        if ($this->moduleList !== null) {
            return $this->moduleList;
        }
        $discovered = ModuleManager::discover($this->config->root);
        $paramsJson = '{}';
        try {
            $paramsJson = $this->settings()->get('module_params', '{}');
        } catch (\Throwable) {
        }
        $this->moduleList = ModuleManager::withState($discovered, is_string($paramsJson) ? $paramsJson : '{}');
        return $this->moduleList;
    }

    /** @return list<string> Enabled modules' routes.php files, in manifest order. */
    public function moduleRouteFiles(): array
    {
        $files = [];
        foreach ($this->modules() as $module) {
            if (!$module['enabled']) {
                continue;
            }
            $file = (string) $module['dir'] . '/routes.php';
            if (is_file($file)) {
                $files[] = $file;
            }
        }
        return $files;
    }

    public function moduleEnabled(string $id): bool
    {
        foreach ($this->modules() as $module) {
            if ((string) $module['id'] === $id) {
                return (bool) $module['enabled'];
            }
        }
        return false;
    }

    /** @return array<string, array<string, mixed>> Decoded module_params setting. */
    public function moduleParams(): array
    {
        try {
            return ModuleManager::decodeParams($this->settings()->get('module_params', '{}'));
        } catch (\Throwable) {
            return [];
        }
    }

    /** @param array<string, mixed> $params */
    public function saveModuleParams(array $params): void
    {
        $this->settings()->set('module_params', (string) json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->moduleList = null;
    }

    /** Generic module service instance from manifest services[id] (Database-aware). */
    public function moduleService(string $id): ?object
    {
        foreach ($this->modules() as $module) {
            if ((string) $module['id'] !== $id || !$module['enabled']) {
                continue;
            }
            $services = $module['manifest']['services'] ?? null;
            $class = is_array($services) ? ($services[$id] ?? null) : null;
            if (!is_string($class) || !class_exists($class)) {
                return null;
            }
            try {
                $ref = new \ReflectionClass($class);
                $ctor = $ref->getConstructor();
                $params = $ctor?->getParameters() ?? [];
                if ($params === []) {
                    return $ref->newInstance();
                }
                $type = $params[0]->getType();
                $typeName = $type instanceof \ReflectionNamedType ? $type->getName() : null;
                if ($typeName === Database::class || $typeName === null) {
                    return $ref->newInstance($this->db());
                }
                return $ref->newInstance($this->config);
            } catch (\Throwable) {
                return null;
            }
        }
        return null;
    }

    /**
     * Modules declaring a menu entry, for admin settings toggles.
     *
     * @return list<array{id: string, setting: string, label_key: string, enabled: bool, checked: bool}>
     */
    public function menuModules(): array
    {
        $out = [];
        try {
            $settings = $this->settings();
        } catch (\Throwable) {
            return $out;
        }
        $moduleParams = $this->moduleParams();
        foreach ($this->modules() as $module) {
            $menu = $module['manifest']['menu'] ?? null;
            if (!is_array($menu)) {
                continue;
            }
            $id = (string) $module['id'];
            $default = !empty($menu['default']);
            $params = is_array($moduleParams[$id]['params'] ?? null) ? $moduleParams[$id]['params'] : [];
            $checked = array_key_exists('in_menu', $params)
                ? (bool) $params['in_menu']
                : $default;
            $out[] = [
                'id' => $id,
                'setting' => (string) ($menu['setting'] ?? ($id . '_in_menu')),
                'label_key' => (string) ($menu['label_key'] ?? $menu['title_key'] ?? ''),
                'enabled' => (bool) $module['enabled'],
                'checked' => $checked,
            ];
        }
        return $out;
    }

    /** Visible menu items from enabled modules' manifest menu entries. */
    public function menuItems(string $locale): array
    {
        $items = [];
        try {
            $settings = $this->settings();
        } catch (\Throwable) {
            return $items;
        }
        $moduleParams = $this->moduleParams();
        foreach ($this->modules() as $module) {
            if (!$module['enabled']) {
                continue;
            }
            $menu = $module['manifest']['menu'] ?? null;
            if (!is_array($menu)) {
                continue;
            }
            $id = (string) $module['id'];
            $params = is_array($moduleParams[$id]['params'] ?? null) ? $moduleParams[$id]['params'] : [];
            $default = !empty($menu['default']);
            $visible = array_key_exists('in_menu', $params) ? (bool) $params['in_menu'] : $default;
            if (!$visible) {
                continue;
            }
            $setting = (string) ($menu['setting'] ?? '');
            $path = (string) ($menu['path'] ?? '');
            $url = null;
            $routeName = (string) ($menu['route'] ?? '');
            if ($routeName !== '' && $this->routeParser !== null) {
                try {
                    $url = $this->routeParser->urlFor($routeName, [], ['lang' => $locale]);
                } catch (\Throwable) {
                    $url = null;
                }
            }
            if ($url === null) {
                $url = url($path . '?lang=' . rawurlencode($locale));
            }
            $parsedPath = parse_url((string) $url, PHP_URL_PATH);
            $items[] = [
                'id' => (string) $module['id'],
                'title_key' => (string) ($menu['title_key'] ?? ''),
                'setting' => $setting,
                'path' => is_string($parsedPath) ? path_without_base($parsedPath) : $path,
                'url' => $url,
                'order' => (int) ($menu['order'] ?? ($module['manifest']['order'] ?? 100)),
            ];
        }
        usort($items, static fn(array $a, array $b): int => ((int) $a['order']) <=> ((int) $b['order']));
        return $items;
    }

    /**
     * Virtual special pages declared by enabled modules (manifest special_page:
     * {path, title_key} or list of those).
     *
     * @return list<array{id: string, module_id: string, path: string, title_key: string, url: string, in_menu: bool}>
     */
    public function specialPages(): array
    {
        $pages = [];
        $moduleParams = $this->moduleParams();
        foreach ($this->modules() as $module) {
            if (!$module['enabled']) {
                continue;
            }
            $spec = $module['manifest']['special_page'] ?? null;
            if (!is_array($spec)) {
                continue;
            }
            $entries = array_is_list($spec) ? $spec : [$spec];
            $id = (string) $module['id'];
            $params = is_array($moduleParams[$id]['params'] ?? null) ? $moduleParams[$id]['params'] : [];
            $menu = is_array($module['manifest']['menu'] ?? null) ? $module['manifest']['menu'] : [];
            $inMenu = array_key_exists('in_menu', $params)
                ? (bool) $params['in_menu']
                : (!empty($menu) ? !empty($menu['default']) : true);
            foreach ($entries as $entry) {
                if (!is_array($entry) || !isset($entry['path'])) {
                    continue;
                }
                $path = '/' . ltrim((string) $entry['path'], '/');
                $pages[] = [
                    'id' => 'module:' . $id,
                    'module_id' => $id,
                    'path' => $path,
                    'title_key' => (string) ($entry['title_key'] ?? ($entry['title'] ?? $id)),
                    'url' => url($path),
                    'in_menu' => $inMenu,
                ];
            }
        }
        return $pages;
    }

    /** Extra paths contributed by enabled modules to the XML sitemap. */
    public function sitemapPaths(): array
    {
        $paths = [];
        foreach ($this->modules() as $module) {
            if (!$module['enabled']) {
                continue;
            }
            $extra = $module['manifest']['sitemap_paths'] ?? [];
            if (is_array($extra)) {
                foreach ($extra as $path) {
                    if (is_string($path) && $path !== '' && !in_array($path, $paths, true)) {
                        $paths[] = $path;
                    }
                }
            }
        }
        return $paths;
    }

    /** Generic capability providers (metadata id => description), enabled modules only. */
    public function capabilityProviders(string $capability, bool $onlyEnabled = true): array
    {
        return CapabilityRegistry::providers($this->modules(), $capability, $onlyEnabled);
    }

    public function capabilityProvider(string $capability, string $id, bool $onlyEnabled = true): ?array
    {
        return CapabilityRegistry::provider($this->modules(), $capability, $id, $onlyEnabled);
    }

    /** All providers declared by a module (used by Extensions settings UI). */
    public function moduleProviders(string $moduleId): array
    {
        return CapabilityRegistry::moduleProviders($this->modules(), $moduleId);
    }

    public function capabilityFields(string $capability, string $provider): array
    {
        return CapabilityRegistry::fields($this->modules(), $capability, $provider);
    }

    public function capabilityParams(string $capability, string $provider): array
    {
        return CapabilityRegistry::params($this->modules(), $this->moduleParams(), $capability, $provider);
    }

    public function capabilitySettingGetter(string $capability, string $provider): callable
    {
        $raw = fn(string $key): string => $this->settings()->get($key, '');
        $fields = $this->capabilityFields($capability, $provider);
        return CapabilityRegistry::settingGetter($this->config, $fields, $raw, $this->capabilityParams($capability, $provider));
    }

    /** @return array<string, string> provider id => label */
    public function richEditors(): array
    {
        $out = [];
        foreach ($this->capabilityProviders('rich_editor') as $id => $meta) {
            $out[(string) $id] = (string) ($meta['label'] ?? $id);
        }
        return $out;
    }

    /** Configured rich editor id (rich_editor setting, default trix). */
    public function richEditorId(): string
    {
        try {
            $id = trim($this->settings()->get('rich_editor', 'trix'));
        } catch (\Throwable) {
            $id = 'trix';
        }
        return $id !== '' ? $id : 'trix';
    }

    public function richEditor(): ?RichTextEditor
    {
        $provider = $this->richEditorId();
        $allowed = $this->capabilityProviders('rich_editor');
        if ($allowed === []) {
            return null;
        }
        if (!isset($allowed[$provider])) {
            $provider = (string) array_key_first($allowed);
        }
        $raw = fn(string $key): string => $this->settings()->get($key, '');
        $instance = CapabilityRegistry::create(
            $this->modules(),
            'rich_editor',
            $provider,
            $this->config,
            $raw,
            $this->capabilityParams('rich_editor', $provider)
        );
        return $instance instanceof RichTextEditor ? $instance : null;
    }

    /** Render the configured rich editor widget (plain textarea fallback). */
    public function richEditorField(string $name, string $html, string $label, string $locale): string
    {
        $editor = $this->richEditor();
        if ($editor === null) {
            return '<textarea id="' . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" name="'
                . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
                . htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</textarea>';
        }
        $context = [
            'translate' => fn(string $key): string => $this->translations()->get($key, $locale),
            'base_path' => $this->basePath,
            'locale' => $locale,
            'upload_url' => $this->basePath . '/admin/trix-upload?lang=' . rawurlencode($locale),
        ];
        return $editor->renderField($name, $html, $label, $context);
    }

    /** @return array{css: list<string>, js: list<string>} */
    public function richEditorAssets(): array
    {
        $editor = $this->richEditor();
        if ($editor === null) {
            return ['css' => [], 'js' => []];
        }
        $assets = $editor->assets();
        return [
            'css' => is_array($assets['css'] ?? null) ? array_values(array_filter($assets['css'], 'is_string')) : [],
            'js' => is_array($assets['js'] ?? null) ? array_values(array_filter($assets['js'], 'is_string')) : [],
        ];
    }

    /** Find a discovered module by id. */
    public function moduleById(string $id): ?array
    {
        foreach ($this->modules() as $module) {
            if ((string) $module['id'] === $id) {
                return $module;
            }
        }
        return null;
    }

    /** Enabled module declaring a bulk-delete entity (generic guard). */
    public function moduleForBulkEntity(string $entity): ?array
    {
        foreach ($this->modules() as $module) {
            if ((string) ($module['manifest']['bulk_entity'] ?? '') === $entity) {
                return $module;
            }
        }
        return null;
    }

    /** Dashboard navigation cards generated from enabled module manifests. */
    public function dashboardCards(): array
    {
        $cards = [];
        foreach ($this->modules() as $module) {
            if (!$module['enabled']) {
                continue;
            }
            $dash = $module['manifest']['dashboard'] ?? null;
            if (!is_array($dash) || !isset($dash['route'])) {
                continue;
            }
            $cards[] = [
                'id' => $module['id'],
                'title_key' => (string) ($dash['title_key'] ?? 'module_name'),
                'route' => (string) $dash['route'],
                'icon' => (string) ($dash['icon'] ?? ''),
                'class' => (string) ($dash['class'] ?? ''),
            ];
        }
        return $cards;
    }

    public function settings(): Settings
    {
        return new Settings($this->db());
    }

    public function auth(): Auth
    {
        return new Auth($this->db(), $this->config);
    }

    public function translations(): Translations
    {
        if ($this->translations === null) {
            $moduleDirs = [];
            foreach ($this->modules() as $module) {
                if (is_dir($module['lang_dir'])) {
                    $moduleDirs[(string) $module['id']] = (string) $module['lang_dir'];
                }
            }
            $this->translations = Translations::create($this->config, $this->cache, $moduleDirs);
        }
        return $this->translations;
    }

    public function view(): View
    {
        $timezone = 'UTC';
        try {
            $timezone = Settings::timezoneValue($this->settings()->get('timezone', 'UTC'));
        } catch (\Throwable) {
        }
        $roots = [];
        foreach ($this->modules() as $module) {
            if ($module['enabled'] && is_dir($module['templates_dir'])) {
                $roots[] = (string) $module['templates_dir'];
            }
        }
        $roots[] = $this->config->templatesDir();
        return new View($roots, $this->translations(), $timezone, $this->routeParser, $this->basePath);
    }

    public function categories(): CategoryRepository
    {
        return new CategoryRepository($this->db());
    }

    public function articles(): ArticleRepository
    {
        return new ArticleRepository($this->db());
    }

    public function comments(): CommentRepository
    {
        return new CommentRepository($this->db());
    }

    public function pages(): PageRepository
    {
        return new PageRepository($this->db());
    }

    public function itemsPerPage(\Psr\Http\Message\ServerRequestInterface $request): int
    {
        $query = $request->getQueryParams();
        return Settings::perPageValue(is_string($query['per_page'] ?? null) ? $query['per_page'] : null);
    }

    public function wantsPartial(\Psr\Http\Message\ServerRequestInterface $request): bool
    {
        return wantsPartialRequest(['HTTP_X_REQUESTED_WITH' => $request->getHeaderLine('X-Requested-With')]);
    }

    public function pageTheme(): string
    {
        return Settings::resolveTheme($this->settings()->get('theme', 'default'));
    }

    /** Displayed site title: database settings row, falling back to config site_name. */
    public function siteTitle(): string
    {
        try {
            $title = trim($this->settings()->get('site_title', ''));
        } catch (\Throwable) {
            $title = '';
        }
        return $title !== '' ? $title : $this->config->siteName();
    }

    /**
     * Site chrome data shared by public pages and the error page (menus, logo,
     * header/footer content, menu toggles and current path).
     *
     * @return array<string, mixed>
     */
    public function publicShellVars(\Psr\Http\Message\ServerRequestInterface $request, string $locale): array
    {
        $settings = $this->settings();
        $logo = trim($settings->get('logo_filename', ''));
        $logoUrl = $logo === '' ? ''
            : (strpos($logo, 'assets/') === 0
                ? url('/' . ltrim($logo, '/'))
                : url('/site/logo?v=' . rawurlencode($logo)));
        return [
            'locale' => $locale,
            'tree' => $this->categories()->tree(),
            'pages' => $this->pages()->inMenu(),
            'menuArticles' => $this->articles()->inMenu(),
            'settings' => $settings->all(),
            'site_title' => $this->siteTitle(),
            'logoUrl' => $logoUrl,
            'header_html' => $settings->get('header_html', ''),
            'footer_html' => $settings->get('footer_html', ''),
            'menu_items' => $this->menuItems($locale),
            'mobile_menu_position' => Settings::mobileMenuPosition($settings->get('mobile_menu_position')),
            'currentPath' => path_without_base($request->getUri()->getPath()),
            'currentQuery' => $request->getQueryParams(),
        ];
    }

    /**
     * Admin category tree: categories with their articles/pages attached.
     * Without $q, at most $limit elements (categories + articles + pages,
     * depth-first) are returned. With $q, matching nodes are returned with
     * all their ancestors, bypassing the limit.
     *
     * @return array{tree: list<array<string, mixed>>, uncategorisedPages: list<array<string, mixed>>, shown: int, total: int}
     */
    public function adminCategoryTree(string $q, int $limit): array
    {
        $articles = $this->articles()->titlesByCategory();
        $pages = $this->pages()->titlesByCategory();
        $uncatPages = $pages[0] ?? [];

        $attach = function (array $nodes) use (&$attach, $articles, $pages): array {
            $out = [];
            foreach ($nodes as $node) {
                $id = (int) $node['id'];
                $node['articles'] = $articles[$id] ?? [];
                $node['pages'] = $pages[$id] ?? [];
                $node['children'] = $attach($node['children'] ?? []);
                $node['matched'] = false;
                $out[] = $node;
            }
            return $out;
        };
        $tree = $attach($this->categories()->tree());

        $countAll = function (array $nodes, array $uncat) use (&$countAll): int {
            $n = count($uncat);
            foreach ($nodes as $node) {
                $n += 1 + count($node['articles']) + count($node['pages']) + $countAll($node['children'], []);
            }
            return $n;
        };
        $total = $countAll($tree, $uncatPages);

        if ($q !== '') {
            $titleMatches = static fn (string $title): bool => mb_stripos($title, $q) !== false;
            $hasMatch = function (array $node) use (&$hasMatch, $titleMatches): bool {
                if ($titleMatches((string) $node['name'])) {
                    return true;
                }
                foreach ($node['articles'] as $a) {
                    if ($titleMatches((string) $a['title'])) {
                        return true;
                    }
                }
                foreach ($node['pages'] as $p) {
                    if ($titleMatches((string) $p['title'])) {
                        return true;
                    }
                }
                foreach ($node['children'] as $child) {
                    if ($hasMatch($child)) {
                        return true;
                    }
                }
                return false;
            };
            $budget = max(0, $limit);
            $filterNode = function (array $node, bool $expanded) use (&$filterNode, &$budget, $titleMatches, $hasMatch): ?array {
                $matched = $titleMatches((string) $node['name']);
                $subtreeMatch = $matched || $hasMatch($node);
                if (!$matched && !$subtreeMatch && !$expanded) {
                    return null;
                }
                // A non-matching node kept only as a descendant of a matched
                // category counts against the configured element limit.
                $includedAsDescendant = false;
                if (!$matched && !$subtreeMatch && $expanded) {
                    if ($budget <= 0) {
                        return null;
                    }
                    $budget--;
                    $includedAsDescendant = true;
                }
                $showDescendants = $matched || $expanded;
                $arts = [];
                foreach ($node['articles'] as $a) {
                    $aMatched = $titleMatches((string) $a['title']);
                    if ($aMatched) {
                        $a['matched'] = true;
                        $arts[] = $a;
                    } elseif ($showDescendants && $budget > 0) {
                        $a['matched'] = false;
                        $arts[] = $a;
                        $budget--;
                    }
                }
                $pgs = [];
                foreach ($node['pages'] as $p) {
                    $pMatched = $titleMatches((string) $p['title']);
                    if ($pMatched) {
                        $p['matched'] = true;
                        $pgs[] = $p;
                    } elseif ($showDescendants && $budget > 0) {
                        $p['matched'] = false;
                        $pgs[] = $p;
                        $budget--;
                    }
                }
                $children = [];
                foreach ($node['children'] as $child) {
                    $kept = $filterNode($child, $showDescendants);
                    if ($kept !== null) {
                        $children[] = $kept;
                    }
                }
                if (!$matched && !$includedAsDescendant && $children === [] && $arts === [] && $pgs === []) {
                    return null;
                }
                $node['matched'] = $matched;
                $node['children'] = $children;
                $node['articles'] = $arts;
                $node['pages'] = $pgs;
                return $node;
            };
            $filtered = [];
            foreach ($tree as $node) {
                $kept = $filterNode($node, false);
                if ($kept !== null) {
                    $filtered[] = $kept;
                }
            }
            $uncat = [];
            foreach ($uncatPages as $p) {
                $p['matched'] = $titleMatches((string) $p['title']);
                if ($p['matched']) {
                    $uncat[] = $p;
                }
            }
            return [
                'tree' => $filtered,
                'uncategorisedPages' => $uncat,
                'shown' => $countAll($filtered, $uncat),
                'total' => $total,
            ];
        }

        $budget = max(0, $limit);
        $shown = 0;
        $sliceNodes = function (array $nodes) use (&$sliceNodes, &$budget, &$shown): array {
            $out = [];
            foreach ($nodes as $node) {
                if ($budget <= 0) {
                    break;
                }
                $budget--;
                $shown++;
                $node['articles'] = array_slice($node['articles'], 0, $budget);
                $shown += count($node['articles']);
                $budget -= count($node['articles']);
                $node['pages'] = array_slice($node['pages'], 0, $budget);
                $shown += count($node['pages']);
                $budget -= count($node['pages']);
                $node['children'] = $sliceNodes($node['children']);
                $out[] = $node;
            }
            return $out;
        };
        $tree = $sliceNodes($tree);
        $uncatPages = array_slice($uncatPages, 0, $budget);
        $shown += count($uncatPages);

        return [
            'tree' => $tree,
            'uncategorisedPages' => $uncatPages,
            'shown' => $shown,
            'total' => $total,
        ];
    }

    public function htmlResponse(string $html, int $status = 200): \Psr\Http\Message\ResponseInterface
    {
        $res = new \Slim\Psr7\Response();
        $res->getBody()->write($html);
        return $res->withHeader('Content-Type', 'text/html; charset=utf-8')->withStatus($status);
    }

    public function localeFromRequest(\Psr\Http\Message\ServerRequestInterface $request): string
    {
        $q = $request->getQueryParams();
        $lang = is_string($q['lang'] ?? null) ? $q['lang'] : null;
        if ($lang === null) {
            $parsed = (array) $request->getParsedBody();
            $lang = is_string($parsed['lang'] ?? null) ? $parsed['lang'] : null;
        }
        return $this->translations()->normalizeLocale($lang);
    }

    /** Resolve a CAPTCHA verifier by provider id (auto-discovered classes). */
    public function captchaVerifierFor(string $provider): ?CaptchaVerifier
    {
        $provider = trim($provider);
        if ($provider === '' || $this->capabilityProvider('captcha', $provider) === null) {
            return null;
        }
        $raw = fn(string $key): string => $this->settings()->get($key, '');
        $instance = CapabilityRegistry::create(
            $this->modules(),
            'captcha',
            $provider,
            $this->config,
            $raw,
            $this->capabilityParams('captcha', $provider)
        );
        return $instance instanceof CaptchaVerifier ? $instance : null;
    }

    /** Detected provider id => label for admin selector. */
    public function captchaProviders(): array
    {
        $out = [];
        foreach ($this->capabilityProviders('captcha') as $id => $meta) {
            $out[(string) $id] = (string) ($meta['label'] ?? $id);
        }
        return $out;
    }

    /** Option schema for a provider (empty for none/unknown). */
    public function captchaFields(string $provider): array
    {
        return $this->capabilityFields('captcha', $provider);
    }

    /** Module declaring the given CAPTCHA provider (generic capability lookup). */
    public function moduleForCaptchaProvider(string $provider): ?array
    {
        foreach ($this->modules() as $module) {
            foreach (CapabilityRegistry::normalizeProvides(is_array($module['manifest'] ?? null) ? $module['manifest'] : []) as $entry) {
                if ($entry['capability'] === 'captcha' && $entry['id'] === trim($provider)) {
                    return $module;
                }
            }
        }
        return null;
    }

    /** Saved params for a CAPTCHA provider, stored in module_params[moduleId].params. */
    public function captchaParamsForProvider(string $provider): array
    {
        return $this->capabilityParams('captcha', $provider);
    }

    /** Per-provider field getter over module_params params (+ secrets/legacy). */
    public function captchaSettingGetter(string $provider): callable
    {
        return $this->capabilitySettingGetter('captcha', $provider);
    }

    /** Render the configured CAPTCHA form widget (provider-agnostic). */
    public function captchaWidget(string $locale): string
    {
        $provider = trim($this->settings()->get('captcha_provider', ''));
        $verifier = $this->captchaVerifierFor($provider);
        if ($verifier === null) {
            return '';
        }
        $context = [
            'translate' => fn(string $key): string => $this->translations()->get($key, $locale),
            'setting' => $this->captchaSettingGetter($provider),
            'url' => function (string $routeName, array $params = [], array $query = []): string {
                if ($this->routeParser !== null) {
                    try {
                        return $this->routeParser->urlFor($routeName, $params, $query);
                    } catch (\Throwable) {
                    }
                }
                return url('/' . ltrim($routeName, '/'));
            },
            'provider' => $provider,
            'locale' => $locale,
        ];
        return $verifier->renderWidget($context);
    }

    /** Return the configured CAPTCHA verifier, or null meaning fail closed. */
    public function captchaVerifier(): ?CaptchaVerifier
    {
        $provider = trim($this->settings()->get('captcha_provider'));
        return $this->captchaVerifierFor($provider);
    }
}
