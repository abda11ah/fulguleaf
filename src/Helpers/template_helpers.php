<?php

declare(strict_types=1);

/**
 * Short global template helpers backed by the request-scoped ViewContext
 * (and the Pluxleaf\Helpers helpers). Keeps templates readable: e(), t(), url()…
 */

function e(mixed $value): string
{
    return \Pluxleaf\Helpers\e($value);
}

function t(string $key): string
{
    return \Pluxleaf\Helpers\t($key);
}

function base_path(): string
{
    return \Pluxleaf\Helpers\base_path();
}

function full_base_url(): string
{
    return \Pluxleaf\Helpers\full_base_url();
}

function url(string $path): string
{
    return \Pluxleaf\Helpers\url($path);
}

function route(string $name, array $data = [], array $query = []): string
{
    return \Pluxleaf\Helpers\route($name, $data, $query);
}

function current_locale(): string
{
    return \Pluxleaf\Helpers\current_locale();
}

/** @return list<string> */
function available_locales(): array
{
    return \Pluxleaf\Helpers\available_locales();
}

function locale_label(string $code): string
{
    return \Pluxleaf\Helpers\locale_label($code);
}

function csrf_token(): string
{
    return \Pluxleaf\Helpers\csrf_token();
}

function format_date(?string $datetime, ?string $locale = null): string
{
    return \Pluxleaf\Helpers\format_date($datetime, $locale);
}

function format_iso(mixed $datetime): string
{
    return \Pluxleaf\Helpers\format_iso($datetime);
}

function text_dir(): string
{
    return \Pluxleaf\Helpers\text_dir();
}

function valid_origin(mixed $origin): string
{
    return \Pluxleaf\Helpers\valid_origin($origin);
}

function langSwitchUrl(string $path, array $query, string $locale): string
{
    return \Pluxleaf\Helpers\langSwitchUrl($path, $query, $locale);
}

function path_without_base(string $path): string
{
    return \Pluxleaf\Helpers\path_without_base($path);
}

function renderPagination(int $page, int $totalPages, callable $url, string $label = '', int $perPage = 0, string $selectorLabel = '', string $previousLabel = 'Previous', string $nextLabel = 'Next', string $paginationLabel = 'Pagination'): string
{
    return \Pluxleaf\Helpers\renderPagination($page, $totalPages, $url, $label, $perPage, $selectorLabel, $previousLabel, $nextLabel, $paginationLabel);
}

function formatBytes(int $bytes): string
{
    return \Pluxleaf\Helpers\formatBytes($bytes);
}

function excerpt(string $html, int $length = 150): string
{
    return \Pluxleaf\Helpers\excerpt($html, $length);
}

function menuToggleIcon(): string
{
    return \Pluxleaf\Helpers\menuToggleIcon();
}

function rich_text_with_base(string $html): string
{
    return \Pluxleaf\Helpers\rich_text_with_base($html);
}

function rich_text_display(string $html): string
{
    return \Pluxleaf\Helpers\rich_text_display($html);
}


function partial_file(string $name): string
{
    return \Pluxleaf\Helpers\partial_file($name);
}
