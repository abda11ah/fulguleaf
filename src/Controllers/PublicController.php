<?php

declare(strict_types=1);

namespace Pluxleaf\Controllers;
use Pluxleaf\Repositories\ArticleRepository;
use Pluxleaf\Exceptions\NotFoundException;
use Pluxleaf\Core\Runtime;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response as SlimResponse;
use Slim\Psr7\Stream;
use function Pluxleaf\Helpers\e;
use function Pluxleaf\Helpers\base_path;
use function Pluxleaf\Helpers\url;
use function Pluxleaf\Helpers\redirect;

class PublicController
{
    public function __construct(private readonly Runtime $rt)
    {
    }

    /** @param array<string, mixed> $vars */
    private function renderPublic(Request $request, string $template, array $vars, string $locale, int $status = 200): Response
    {
        $shell = $this->rt->publicShellVars($request, $locale);
        $all = array_merge($shell, $vars, ['locale' => $locale]);
        $title = (string) ($all['title'] ?? $this->rt->siteTitle());
        $html = $this->rt->view()->publicPage(
            $template,
            $all,
            $locale,
            $this->rt->pageTheme(),
            $title,
            $this->rt->wantsPartial($request)
        );
        return $this->rt->htmlResponse($html, $status);
    }

    public function home(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $perPage = $this->rt->itemsPerPage($request);
        $total = $this->rt->articles()->count();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min((int) ($request->getQueryParams()['page'] ?? '1'), $totalPages));
        $articles = $this->rt->articles()->latest($perPage, ($page - 1) * $perPage);
        $featured = $page === 1 ? ($articles[0] ?? null) : null;
        $cards = $featured !== null ? array_slice($articles, 1) : $articles;
        $featuredPosts = $this->rt->articles()->latest(5);
        $vars = [
            'articles' => $articles,
            'featured' => $featured,
            'cards' => $cards,
            'featuredPosts' => $featuredPosts,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
            'pageUrl' => static fn (int $p): string => url('/?lang=' . rawurlencode($locale) . '&per_page=' . $perPage . ($p > 1 ? '&page=' . $p : '')),
            'title' => $this->rt->siteTitle(),
        ];
        return $this->renderPublic($request, 'home', $vars, $locale);
    }

    public function category(Request $request, Response $response, array $args): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $cat = $this->rt->categories()->findBySlug((string) $args['slug']);
        if ($cat === null) {
            throw new NotFoundException($this->rt->translations()->get('category_not_found', $locale));
        }
        $id = (int) $cat['id'];
        $perPage = $this->rt->itemsPerPage($request);
        $total = $this->rt->articles()->countByCategory($id);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min((int) ($request->getQueryParams()['page'] ?? '1'), $totalPages));
        $vars = [
            'category' => $cat,
            'breadcrumbs' => $this->rt->categories()->breadcrumbs($id),
            'children' => $this->rt->categories()->children($id),
            'pages' => $this->rt->pages()->byCategory($id),
            'articles' => $this->rt->articles()->byCategoryPaginated($id, $perPage, ($page - 1) * $perPage),
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
            'pageUrl' => static fn (int $p): string => url('/category/' . rawurlencode((string) $cat['slug']) . '?lang=' . rawurlencode($locale) . '&per_page=' . $perPage . ($p > 1 ? '&page=' . $p : '')),
            'title' => (string) $cat['name'],
        ];
        return $this->renderPublic($request, 'category', $vars, $locale);
    }

    /** @return array<string, mixed> */
    private function articleVars(Request $request, array $article, string $locale): array
    {
        $cat = $this->rt->categories()->find((int) $article['category_id']);
        $crumbs = $cat !== null ? $this->rt->categories()->breadcrumbs((int) $cat['id']) : [];
        return [
            'article' => $article,
            'category' => $cat,
            'breadcrumbs' => $crumbs,
            'comments' => $this->rt->comments()->forArticle((int) $article['id']),
            'captcha_widget' => $this->rt->captchaWidget($locale),
            'comment_error' => null,
            'comment_old' => ['author_name' => '', 'author_email' => '', 'body' => ''],
            'title' => (string) $article['title'],
        ];
    }

    public function article(Request $request, Response $response, array $args): Response
    {
        // Anonymous session carrying the comment form's CSRF token.
        $this->rt->auth()->sessionStart();
        $locale = $this->rt->localeFromRequest($request);
        $article = $this->rt->articles()->findBySlug((string) $args['slug']);
        if ($article === null) {
            throw new NotFoundException($this->rt->translations()->get('article_not_found', $locale));
        }
        return $this->renderPublic($request, 'article', $this->articleVars($request, $article, $locale), $locale);
    }

    public function page(Request $request, Response $response, array $args): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $page = $this->rt->pages()->findBySlug((string) $args['slug']);
        if ($page === null) {
            throw new NotFoundException($this->rt->translations()->get('page_not_found', $locale));
        }
        $categoryId = isset($page['category_id']) && $page['category_id'] !== null ? (int) $page['category_id'] : null;
        $cat = $categoryId !== null ? $this->rt->categories()->find($categoryId) : null;
        $vars = [
            'page' => $page,
            'category' => $cat,
            'breadcrumbs' => $cat !== null ? $this->rt->categories()->breadcrumbs((int) $cat['id']) : [],
            'title' => (string) $page['title'],
        ];
        return $this->renderPublic($request, 'page', $vars, $locale);
    }

    public function search(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $query = $request->getQueryParams();
        $q = trim((string) (is_string($query['q'] ?? null) ? $query['q'] : ''));
        $perPage = $this->rt->itemsPerPage($request);
        $total = $q === '' ? 0 : $this->rt->articles()->count($q);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min((int) ($query['page'] ?? '1'), $totalPages));
        $vars = [
            'q' => $q,
            'articles' => $q === '' ? [] : $this->rt->articles()->paginated($q, $perPage, ($page - 1) * $perPage),
            'pages' => $q === '' ? [] : $this->rt->pages()->search($q),
            'categories' => $q === '' ? [] : $this->rt->categories()->search($q),
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
            'pageUrl' => static fn (int $p): string => url('/search?lang=' . rawurlencode($locale) . '&q=' . rawurlencode($q) . '&per_page=' . $perPage . ($p > 1 ? '&page=' . $p : '')),
            'title' => $this->rt->translations()->get('search', $locale),
        ];
        return $this->renderPublic($request, 'search', $vars, $locale);
    }

    public function sitemap(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $vars = [
            'categories' => $this->rt->categories()->tree(),
            'articles' => $this->rt->articles()->all(),
            'allPages' => $this->rt->pages()->all(),
            'downloads' => $this->rt->downloads()->all(),
            'title' => $this->rt->translations()->get('sitemap', $locale),
        ];
        return $this->renderPublic($request, 'sitemap', $vars, $locale);
    }

    public function sitemapXml(Request $request, Response $response): Response
    {
        $uri = $request->getUri();
        $base = $uri->getScheme() . '://' . $uri->getHost() . ($uri->getPort() !== null ? ':' . $uri->getPort() : '');
        $base .= base_path();
        $urls = [['loc' => $base . '/']];
        foreach ($this->rt->categories()->all() as $cat) {
            $urls[] = ['loc' => $base . '/category/' . rawurlencode((string) $cat['slug'])];
        }
        foreach ($this->rt->pages()->all() as $page) {
            $urls[] = ['loc' => $base . '/page/' . rawurlencode((string) $page['slug'])];
        }
        foreach ($this->rt->articles()->all() as $article) {
            $urls[] = [
                'loc' => $base . '/article/' . rawurlencode((string) $article['slug']),
                'lastmod' => ArticleRepository::normalizeDatetime((string) ($article['updated_at'] ?? '')),
            ];
        }
        $urls[] = ['loc' => $base . '/sitemap'];
        $urls[] = ['loc' => $base . '/downloads'];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>' . e($u['loc']) . '</loc>';
            if (!empty($u['lastmod'])) {
                $xml .= '<lastmod>' . e($u['lastmod']) . '</lastmod>';
            }
            $xml .= "</url>\n";
        }
        $xml .= '</urlset>';
        $res = new SlimResponse();
        $res->getBody()->write($xml);
        return $res->withHeader('Content-Type', 'application/xml; charset=utf-8');
    }

    public function downloads(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $vars = [
            'downloads' => $this->rt->downloads()->all(),
            'title' => $this->rt->translations()->get('downloads', $locale),
        ];
        return $this->renderPublic($request, 'downloads', $vars, $locale);
    }

    public function downloadFile(Request $request, Response $response, array $args): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $download = $this->rt->downloads()->find((int) $args['id']);
        if ($download === null) {
            throw new NotFoundException($this->rt->translations()->get('download_not_found', $locale));
        }
        $filename = basename((string) $download['filename']);
        $path = $this->rt->config->downloadsDir() . '/' . $filename;
        if ($filename === '' || !is_file($path)) {
            throw new NotFoundException($this->rt->translations()->get('download_not_found', $locale));
        }
        $original = str_replace(["\r", "\n", '"'], '', (string) $download['original_name']);
        if ($original === '') {
            $original = $filename;
        }
        $stream = new Stream(fopen($path, 'rb'));
        $res = new SlimResponse();
        $res = $res->withBody($stream)
            ->withHeader('Content-Type', (string) ($download['mime'] ?: 'application/octet-stream'))
            ->withHeader('Content-Length', (string) filesize($path))
            ->withHeader('Content-Disposition', 'attachment; filename="' . $original . '"; filename*=UTF-8\'\'' . rawurlencode($original));
        return $res;
    }

    public function logo(Request $request, Response $response): Response
    {
        $value = trim($this->rt->settings()->get('logo_filename', ''));
        $filename = basename($value);
        // Bundled asset default (assets/logo.png) or legacy logo.png fallback.
        if (strpos($value, 'assets/') === 0) {
            $assetRoot = realpath($this->rt->config->root . '/public/assets');
            $asset = realpath($this->rt->config->root . '/public/' . ltrim($value, '/'));
            if (
                $assetRoot === false || $asset === false
                || strpos($asset, $assetRoot . DIRECTORY_SEPARATOR) !== 0
                || !is_file($asset)
            ) {
                throw new NotFoundException('Logo not found.', 'logo_not_found');
            }
            $info = @getimagesize($asset);
            $mime = is_array($info) && isset($info['mime']) ? (string) $info['mime'] : 'application/octet-stream';
            $res = new SlimResponse();
            $res->getBody()->write((string) file_get_contents($asset));
            return $res->withHeader('Content-Type', $mime)->withHeader('Cache-Control', 'public, max-age=3600');
        }
        $path = $this->rt->config->uploadsDir() . '/' . $filename;
        if ($filename === '' || !is_file($path)) {
            $isDefaultLogo = $filename === 'logo.png';
            $fallback = $this->rt->config->root . '/public/assets/' . ($isDefaultLogo ? 'logo.png' : 'favicon.svg');
            if (!is_file($fallback)) {
                throw new NotFoundException('Logo not found.', 'logo_not_found');
            }
            $res = new SlimResponse();
            $res->getBody()->write((string) file_get_contents($fallback));
            return $res->withHeader('Content-Type', $isDefaultLogo ? 'image/png' : 'image/svg+xml');
        }
        $info = @getimagesize($path);
        $mime = is_array($info) && isset($info['mime']) ? (string) $info['mime'] : 'application/octet-stream';
        $res = new SlimResponse();
        $res->getBody()->write((string) file_get_contents($path));
        return $res->withHeader('Content-Type', $mime)->withHeader('Cache-Control', 'public, max-age=3600');
    }

    /** Generic CAPTCHA widget fragment endpoint (provider-agnostic refresh). */
    public function captchaWidget(Request $request, Response $response): Response
    {
        $this->rt->auth()->sessionStart();
        $locale = $this->rt->localeFromRequest($request);
        $html = $this->rt->captchaWidget($locale);
        $res = new SlimResponse();
        $res->getBody()->write($html);
        return $res
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, private')
            ->withHeader('Pragma', 'no-cache');
    }

    public function media(Request $request, Response $response, array $args): Response
    {
        $filename = (string) ($args['filename'] ?? '');
        if (!preg_match('/^trix-[a-f0-9]{24}\.(?:jpg|jpeg|png|gif|webp)$/', $filename)) {
            throw new NotFoundException('Image not found.', 'image_not_found');
        }
        $path = $this->rt->config->uploadsDir() . '/' . $filename;
        if (!is_file($path)) {
            throw new NotFoundException('Image not found.', 'image_not_found');
        }
        $info = @getimagesize($path);
        $mime = is_array($info) && isset($info['mime']) ? (string) $info['mime'] : 'application/octet-stream';
        $res = new SlimResponse();
        $res->getBody()->write((string) file_get_contents($path));
        return $res
            ->withHeader('Content-Type', $mime)
            ->withHeader('Cache-Control', 'public, max-age=31536000, immutable')
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }

    public function comment(Request $request, Response $response, array $args): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $article = $this->rt->articles()->findBySlug((string) $args['slug']);
        if ($article === null) {
            throw new NotFoundException($this->rt->translations()->get('article_not_found', $locale));
        }
        $data = (array) $request->getParsedBody();
        $author = trim((string) ($data['author_name'] ?? ''));
        $email = trim((string) ($data['author_email'] ?? ''));
        $body = trim((string) ($data['body'] ?? ''));
        $token = trim((string) ($data['captcha-response'] ?? $data['h-captcha-response'] ?? ''));

        $error = null;
        $t = $this->rt->translations();
        if ($author === '') {
            $error = $t->get('comment_name_required', $locale);
        } elseif (mb_strlen($author) > 100) {
            $error = $t->get('comment_name_too_long', $locale);
        } elseif ($email !== '' && (mb_strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $error = $t->get('comment_email_invalid', $locale);
        } elseif ($body === '') {
            $error = $t->get('comment_body_required', $locale);
        } elseif (mb_strlen($body) > 5000) {
            $error = $t->get('comment_body_too_long', $locale);
        }
        if ($error === null) {
            $verifier = $this->rt->captchaVerifier();
            $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');
            if ($verifier === null || !$verifier->verify($token, $ip)) {
                $error = $t->get('comment_captcha_failed', $locale);
            }
        }
        if ($error !== null) {
            $vars = $this->articleVars($request, $article, $locale);
            $vars['comment_error'] = $error;
            $vars['comment_old'] = ['author_name' => $author, 'author_email' => $email, 'body' => $body];
            return $this->renderPublic($request, 'article', $vars, $locale, 422);
        }

        $this->rt->comments()->create((int) $article['id'], $author, $email === '' ? null : $email, $body);
        $redirect = '/article/' . rawurlencode((string) $article['slug']) . '?lang=' . rawurlencode($locale);
        return redirect($response, $redirect, 303);
    }
}
