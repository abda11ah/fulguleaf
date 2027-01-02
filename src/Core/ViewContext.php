<?php

declare(strict_types=1);

namespace Pluxleaf\Core;
use Pluxleaf\Repositories\ArticleRepository;
use Pluxleaf\Services\Csrf;
use Pluxleaf\Services\Translations;
use Pluxleaf\Services\DateFormatter;
use Pluxleaf\Helpers\helpers;

use Slim\Interfaces\RouteParserInterface;

/**
 * Request-scoped template/application context. Created per response render and
 * cleared afterwards (worker-safe); exposed to templates through global
 * helper functions in src/helpers.php instead of render() parameters.
 */
class ViewContext
{
    private static ?self $current = null;

    public function __construct(
        private readonly Translations $translations,
        private readonly string $locale,
        private readonly string $timezone,
        private readonly ?RouteParserInterface $routeParser = null,
        private readonly string $basePath = '',
        private readonly array $templateRoots = []
    ) {
    }

    /** @return list<string> */
    public function templateRoots(): array
    {
        return $this->templateRoots;
    }

    /** Resolve a partial template name across registered roots (admin/ first, then root). */
    public function partialPath(string $name): string
    {
        foreach ($this->templateRoots as $root) {
            foreach (['admin/' . ltrim($name, '/'), 'public/' . ltrim($name, '/'), ltrim($name, '/')] as $rel) {
                $candidate = rtrim($root, '/') . '/' . $rel;
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }
        return '';
    }

    public static function set(self $context): void
    {
        self::$current = $context;
    }

    public static function clear(): void
    {
        self::$current = null;
    }

    public static function current(): ?self
    {
        return self::$current;
    }

    public function t(string $key): string
    {
        return $this->translations->get($key, $this->locale);
    }

    public function locale(): string
    {
        return $this->locale;
    }

    /** @return list<string> */
    public function locales(): array
    {
        return $this->translations->locales();
    }

    public function localeLabel(string $code): string
    {
        return $this->translations->label($code);
    }

    public function basePath(): string
    {
        return $this->basePath;
    }

    public function url(string $path): string
    {
        $base = $this->basePath();
        if ($base === '' || $path === '' || $path[0] !== '/' || strpos($path, '//') === 0) {
            return $path;
        }
        if ($path === $base || strpos($path, $base . '/') === 0 || strpos($path, $base . '?') === 0) {
            return $path;
        }
        return $base . $path;
    }

    /** Slim native named-route URL generation (base path included by Slim). */
    public function route(string $name, array $data = [], array $query = []): string
    {
        if ($this->routeParser === null) {
            return $this->url('/');
        }
        return $this->routeParser->urlFor($name, $data, $query);
    }

    public function csrfToken(): string
    {
        return session_status() === PHP_SESSION_ACTIVE ? Csrf::token() : '';
    }

    public function formatDate(?string $datetime, ?string $locale = null): string
    {
        $loc = $locale ?? $this->locale;
        return DateFormatter::format(
            $datetime,
            $this->translations->meta($loc, 'locale_date_style'),
            $loc,
            $this->timezone
        );
    }

    public function formatIso(mixed $datetime): string
    {
        return ArticleRepository::normalizeDatetime(is_scalar($datetime) ? (string) $datetime : '') ?? '';
    }

    public function dir(): string
    {
        return $this->translations->meta($this->locale, 'locale_dir', 'ltr');
    }
}
