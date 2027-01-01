<?php

declare(strict_types=1);

/**
 * Short global template helpers backed by the request-scoped ViewContext
 * (and the Fulguleaf\Helpers helpers). Keeps templates readable: e(), t(), url()…
 */

function e(mixed $value): string
{
    return \Fulguleaf\Helpers\e($value);
}

function t(string $key): string
{
    return \Fulguleaf\Helpers\t($key);
}

function base_path(): string
{
    return \Fulguleaf\Helpers\base_path();
}

function url(string $path): string
{
    return \Fulguleaf\Helpers\url($path);
}

function route(string $name, array $data = [], array $query = []): string
{
    return \Fulguleaf\Helpers\route($name, $data, $query);
}

function current_locale(): string
{
    return \Fulguleaf\Helpers\current_locale();
}

/** @return list<string> */
function available_locales(): array
{
    return \Fulguleaf\Helpers\available_locales();
}

function locale_label(string $code): string
{
    return \Fulguleaf\Helpers\locale_label($code);
}

function csrf_token(): string
{
    return \Fulguleaf\Helpers\csrf_token();
}

function format_date(?string $datetime, ?string $locale = null): string
{
    return \Fulguleaf\Helpers\format_date($datetime, $locale);
}

function format_iso(mixed $datetime): string
{
    return \Fulguleaf\Helpers\format_iso($datetime);
}

function text_dir(): string
{
    return \Fulguleaf\Helpers\text_dir();
}

function langSwitchUrl(string $path, array $query, string $locale): string
{
    return \Fulguleaf\Helpers\langSwitchUrl($path, $query, $locale);
}

function path_without_base(string $path): string
{
    return \Fulguleaf\Helpers\path_without_base($path);
}

function renderPagination(int $page, int $totalPages, callable $url, string $label = '', int $perPage = 0, string $selectorLabel = '', string $previousLabel = 'Previous', string $nextLabel = 'Next', string $paginationLabel = 'Pagination'): string
{
    return \Fulguleaf\Helpers\renderPagination($page, $totalPages, $url, $label, $perPage, $selectorLabel, $previousLabel, $nextLabel, $paginationLabel);
}

function formatBytes(int $bytes): string
{
    return \Fulguleaf\Helpers\formatBytes($bytes);
}

function excerpt(string $html, int $length = 150): string
{
    return \Fulguleaf\Helpers\excerpt($html, $length);
}

function menuToggleIcon(): string
{
    return \Fulguleaf\Helpers\menuToggleIcon();
}

function rich_text_with_base(string $html): string
{
    return \Fulguleaf\Helpers\rich_text_with_base($html);
}

function rich_text_display(string $html): string
{
    return \Fulguleaf\Helpers\rich_text_display($html);
}
