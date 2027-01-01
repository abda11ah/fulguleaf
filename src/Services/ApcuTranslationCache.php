<?php

declare(strict_types=1);

namespace Fulguleaf\Services;

class ApcuTranslationCache implements TranslationCache
{
    public function get(string $key): ?array
    {
        if (!function_exists('apcu_fetch')) {
            return null;
        }
        $v = apcu_fetch($key, $ok);
        return $ok && is_array($v) ? $v : null;
    }

    public function set(string $key, array $value, int $ttl): void
    {
        if (function_exists('apcu_store')) {
            apcu_store($key, $value, $ttl);
        }
    }

    public function delete(string $key): void
    {
        if (function_exists('apcu_delete')) {
            apcu_delete($key);
        }
    }
}
