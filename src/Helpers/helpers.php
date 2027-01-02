<?php

declare(strict_types=1);

namespace Pluxleaf\Helpers;

use Pluxleaf\Core\Config;
use Pluxleaf\Core\ViewContext;
use Pluxleaf\Services\RichText;
use Psr\Http\Message\ResponseInterface as Response;

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Current base_url as a Slim base path ('' at domain root). */
function base_path(): string
{
    $context = ViewContext::current();
    return $context !== null ? $context->basePath() : Config::baseUrlForRoot(dirname(__DIR__, 2));
}

/** Translated string for the current request locale (template helper). */
function t(string $key): string
{
    $context = ViewContext::current();
    return $context !== null ? $context->t($key) : $key;
}

function current_locale(): string
{
    $context = ViewContext::current();
    return $context !== null ? $context->locale() : 'fr_FR';
}

/** @return list<string> */
function available_locales(): array
{
    $context = ViewContext::current();
    return $context !== null ? $context->locales() : [];
}

function locale_label(string $code): string
{
    $context = ViewContext::current();
    return $context !== null ? $context->localeLabel($code) : strtoupper($code);
}

function csrf_token(): string
{
    $context = ViewContext::current();
    return $context !== null ? $context->csrfToken() : '';
}

function format_date(?string $datetime, ?string $locale = null): string
{
    $context = ViewContext::current();
    return $context !== null ? $context->formatDate($datetime, $locale) : (string) $datetime;
}

function format_iso(mixed $datetime): string
{
    $context = ViewContext::current();
    return $context !== null ? $context->formatIso($datetime) : '';
}

function text_dir(): string
{
    $context = ViewContext::current();
    return $context !== null ? $context->dir() : 'ltr';
}

function route(string $name, array $data = [], array $query = []): string
{
    $context = ViewContext::current();
    return $context !== null ? $context->route($name, $data, $query) : url('/');
}

/** Full current site URL for display (scheme + host + base path + trailing slash). */
function full_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $base = base_path();
    return $scheme . '://' . $host . ($base === '' ? '/' : $base . '/');
}

/** Prefix a root-relative application path with base_url (idempotent). */
function url(string $path): string
{
    $context = ViewContext::current();
    if ($context !== null) {
        return $context->url($path);
    }
    $base = base_path();
    if ($base === '' || $path === '' || $path[0] !== '/' || strpos($path, '//') === 0) {
        return $path;
    }
    if ($path === $base || strpos($path, $base . '/') === 0 || strpos($path, $base . '?') === 0) {
        return $path;
    }
    return $base . $path;
}

/**
 * Validate an origin return path: root-relative only (no scheme/host,
 * no protocol-relative, no traversal). Returns '' when invalid/absent.
 */
function valid_origin(mixed $origin): string
{
    $origin = is_string($origin) ? trim($origin) : '';
    if ($origin === '' || $origin === '/' || $origin[0] !== '/' || strpos($origin, '//') === 0
        || strpos($origin, '://') !== false || strpos($origin, '..') !== false
        || strpos($origin, "\0") !== false) {
        return '';
    }
    return rtrim($origin, '/');
}

/** Remove base_url prefix from a request path (for route comparisons). */
function path_without_base(string $path): string
{
    $base = base_path();
    if ($path === '' || $path[0] !== '/') {
        $path = '/' . $path;
    }
    if ($base !== '' && ($path === $base || strpos($path, $base . '/') === 0)) {
        $path = substr($path, strlen($base));
        return $path === '' ? '/' : $path;
    }
    return $path;
}

function redirect(Response $response, string $url, int $status = 303): Response
{
    return $response->withHeader('Location', url($url))->withStatus($status);
}

/** Prefix stored root-relative media URLs (/media/…) for display/editor. */
function rich_text_with_base(string $html): string
{
    $base = base_path();
    if ($base === '' || $html === '') {
        return $html;
    }
    return str_replace(
        ['"/media/', "'/media/"],
        ["\"{$base}/media/", "'{$base}/media/"],
        $html
    );
}

/** Sanitized rich text for rendering (stored relative media gets base_url). */
function rich_text_display(string $html): string
{
    return rich_text_with_base(RichText::sanitize($html));
}

/** Sanitized rich text for storage: media URLs stored site-relative only. */
function rich_text_store(string $html): string
{
    $base = base_path();
    if ($base !== '' && $html !== '') {
        $html = str_replace(
            ["\"{$base}/media/", "'{$base}/media/"],
            ['"/media/', "'/media/"],
            $html
        );
    }
    return RichText::sanitize($html);
}

function wantsPartialRequest(array $server): bool
{
    return strtolower((string) ($server['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
}

/** Plain-text excerpt of sanitized rich HTML for cards/lists. */
function excerpt(string $html, int $length = 150): string
{
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $length)) . '…';
}

/**
 * Build a language-switch URL for the current page, replacing only `lang` and
 * preserving every other query parameter (q, page, filters, ...).
 *
 * @param array<string, mixed> $query
 */
function langSwitchUrl(string $path, array $query, string $locale): string
{
    $path = $path === '' ? '/' : path_without_base($path);
    $query['lang'] = $locale;
    return url($path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
}

function formatBytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / (1024 * 1024), 1) . ' MB';
}

/**
 * Oat.ink pagination (<menu class="buttons">) shared by public and admin lists.
 *
 * @param callable(int):string $url
 */
function partial_file(string $name): string
{
    $context = ViewContext::current();
    return $context !== null ? $context->partialPath($name) : '';
}

function renderPagination(int $page, int $totalPages, callable $url, string $label = '', int $perPage = 0, string $selectorLabel = '', string $previousLabel = 'Previous', string $nextLabel = 'Next', string $paginationLabel = 'Pagination'): string
{
    $perPage = $perPage > 0 ? $perPage : 10;
    $nav = '';
    if ($totalPages > 1) {
        $page = max(1, min($page, $totalPages));
        $h = static fn (int $p): string => e($url($p));
        $parts = [];
        if ($page > 1) {
            $parts[] = '<li><a class="button outline small" href="' . $h($page - 1) . '">&larr; ' . e($previousLabel) . '</a></li>';
        }
        $start = max(1, $page - 2);
        $end = min($totalPages, $page + 2);
        if ($start > 1) {
            $parts[] = '<li><a class="button outline small" href="' . $h(1) . '">1</a></li>';
            if ($start > 2) {
                $parts[] = '<li><span class="button outline small" aria-disabled="true">…</span></li>';
            }
        }
        for ($p = $start; $p <= $end; $p++) {
            if ($p === $page) {
                $parts[] = '<li><a class="button small" aria-current="page" href="' . $h($p) . '">' . $p . '</a></li>';
            } else {
                $parts[] = '<li><a class="button outline small" href="' . $h($p) . '">' . $p . '</a></li>';
            }
        }
        if ($end < $totalPages) {
            if ($end < $totalPages - 1) {
                $parts[] = '<li><span class="button outline small" aria-disabled="true">…</span></li>';
            }
            $parts[] = '<li><a class="button outline small" href="' . $h($totalPages) . '">' . $totalPages . '</a></li>';
        }
        if ($page < $totalPages) {
            $parts[] = '<li><a class="button outline small" href="' . $h($page + 1) . '">' . e($nextLabel) . ' &rarr;</a></li>';
        }
        $nav = '<nav aria-label="' . e($label !== '' ? $label : $paginationLabel) . '"><menu class="buttons">' . implode('', $parts) . '</menu></nav>';
    }
    $aria = $selectorLabel !== '' ? $selectorLabel : 'Items per page';
    $selector = '<div class="pagination-per-page hstack"><label class="hstack">'
        . ($selectorLabel !== '' ? '<span class="text-light">' . e($selectorLabel) . '</span>' : '')
        . '<input type="number" name="per_page" min="1" max="1000" step="1" value="' . e((string) $perPage) . '" data-per-page-select aria-label="' . e($aria) . '">'
        . '</label></div>';
    return '<div class="pagination-bar hstack justify-between">' . $nav . $selector . '</div>';
}

function menuToggleIcon(): string
{
    return '<svg class="menu-toggle-icon" viewBox="0 0 24 24" preserveAspectRatio="xMidYMid meet" shape-rendering="geometricPrecision" aria-hidden="true" focusable="false">'
        . '<g class="menu-lines">'
        . '<line class="menu-line" x1="4" y1="6" x2="20" y2="6"></line>'
        . '<line class="menu-line" x1="4" y1="12" x2="20" y2="12"></line>'
        . '<line class="menu-line" x1="4" y1="18" x2="20" y2="18"></line>'
        . '</g>'
        . '<g class="menu-cross" aria-hidden="true">'
        . '<line class="menu-line" x1="5" y1="5" x2="19" y2="19"></line>'
        . '<line class="menu-line" x1="19" y1="5" x2="5" y2="19"></line>'
        . '</g>'
        . '</svg>';
}
