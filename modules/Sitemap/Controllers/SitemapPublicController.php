<?php

declare(strict_types=1);

namespace Pluxleaf\Modules\Sitemap\Controllers;

use Pluxleaf\Controllers\PublicController;
use Pluxleaf\Repositories\ArticleRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response as SlimResponse;
use function Pluxleaf\Helpers\base_path;
use function Pluxleaf\Helpers\e;

class SitemapPublicController extends PublicController
{
    public function sitemap(Request $request, Response $response): Response
    {
        $locale = $this->rt->localeFromRequest($request);
        $vars = [
            'categories' => $this->rt->categories()->tree(),
            'articles' => $this->rt->articles()->all(),
            'allPages' => $this->rt->pages()->all(),
            'downloads' => $this->moduleDownloads(),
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
        foreach ($this->rt->sitemapPaths() as $extraPath) {
            $urls[] = ['loc' => $base . $extraPath];
        }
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

    /** @return list<array<string, mixed>> Downloads list when that module provides a repository service. */
    private function moduleDownloads(): array
    {
        $repo = $this->rt->moduleService('downloads');
        if ($repo === null || !method_exists($repo, 'all')) {
            return [];
        }
        $all = $repo->all();
        return is_array($all) ? $all : [];
    }
}
