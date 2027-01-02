<?php

declare(strict_types=1);

namespace Pluxleaf\Core;
use Pluxleaf\Repositories\ArticleRepository;
use Pluxleaf\Repositories\CategoryRepository;
use Pluxleaf\Repositories\CommentRepository;
use Pluxleaf\Repositories\DownloadRepository;
use Pluxleaf\Repositories\PageRepository;
use Pluxleaf\Exceptions\DatabaseException;
use Pluxleaf\Captcha\CaptchaVerifier;
use Pluxleaf\Captcha\CaptchaVerifierFactory;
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
            $this->translations = Translations::create($this->config, $this->cache);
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
        return new View($this->config->templatesDir(), $this->translations(), $timezone, $this->routeParser, $this->basePath);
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

    public function downloads(): DownloadRepository
    {
        return new DownloadRepository($this->db());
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
            'sitemap_in_menu' => Settings::bool($settings->get('sitemap_in_menu', '1')),
            'downloads_in_menu' => Settings::bool($settings->get('downloads_in_menu', '1')),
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
        $setting = fn(string $key): string => $this->settings()->get($key, '');
        return CaptchaVerifierFactory::create($provider, $this->config, $setting);
    }

    /** Detected provider id => label for admin selector. */
    public function captchaProviders(): array
    {
        return CaptchaVerifierFactory::options();
    }

    /** Option schema for a provider (empty for none/unknown). */
    public function captchaFields(string $provider): array
    {
        return CaptchaVerifierFactory::fieldsFor($provider);
    }

    /** Per-provider field getter over captcha_params JSON (+ secrets/legacy). */
    public function captchaSettingGetter(string $provider): callable
    {
        $raw = fn(string $key): string => $this->settings()->get($key, '');
        return CaptchaVerifierFactory::settingGetter($provider, $this->config, $raw);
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
