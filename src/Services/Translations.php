<?php

declare(strict_types=1);

namespace Pluxleaf\Services;
use Pluxleaf\Exceptions\ValidationException;
use Pluxleaf\Core\Config;
use Pluxleaf\Core\DataFile;

class Translations
{
    /** Versioned APCu keys never go stale; keep entries until eviction/restart. */
    public const CACHE_TTL = 0;

    /** @var array<string, array<string, string>> */
    private array $metaCache = [];

    /** @var list<string>|null */
    private ?array $localeList = null;

    public function __construct(
        private readonly string $langDir,
        private readonly TranslationCache $cache,
        private readonly string $cachePrefix
    ) {
    }

    public static function create(Config $config, ?TranslationCache $cache = null): self
    {
        if ($cache === null) {
            // APCu is optional: only use it when the extension is present and
            // enabled for this SAPI. Otherwise language files are plain PHP
            // arrays loaded through OPcache, memoized only for this request.
            $apcu = function_exists('apcu_fetch')
                && function_exists('apcu_store')
                && function_exists('apcu_delete')
                && function_exists('apcu_enabled')
                && apcu_enabled();
            $cache = $apcu ? new ApcuTranslationCache() : new ArrayTranslationCache();
        }
        return new self($config->langDir(), $cache, $config->siteId());
    }

    /**
     * Locales are autodetected from the language files present in langDir
     * (e.g. src/Lang/fr_FR.php, src/Lang/en_US.php, src/Lang/de_DE.php →
     * ['de_DE', 'en_US', 'fr_FR']). Short language codes (?lang=fr) resolve
     * against the installed prefixes dynamically.
     *
     * @return list<string>
     */
    public function locales(): array
    {
        if ($this->localeList !== null) {
            return $this->localeList;
        }
        $dir = rtrim($this->langDir, '/');
        $found = [];
        if (is_dir($dir)) {
            $entries = @scandir($dir);
            if (is_array($entries)) {
                foreach ($entries as $entry) {
                    if (!is_string($entry)) {
                        continue;
                    }
                    if (preg_match('/^([A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,8})?)\.php$/', $entry, $m)) {
                        $code = $m[1];
                        if (is_file($dir . '/' . $entry)) {
                            $found[$code] = $code;
                        }
                    }
                }
            }
        }
        $locales = array_values($found);
        sort($locales, SORT_STRING);
        $this->localeList = $locales;
        return $locales;
    }

    public function defaultLocale(): string
    {
        $locales = $this->locales();
        if (in_array('fr_FR', $locales, true)) {
            return 'fr_FR';
        }
        return $locales[0] ?? 'fr_FR';
    }

    public function normalizeLocale(?string $locale): string
    {
        if (!is_string($locale) || $locale === '') {
            return $this->defaultLocale();
        }
        $candidate = str_replace('-', '_', trim($locale));
        $locales = $this->locales();
        if (in_array($candidate, $locales, true)) {
            return $candidate;
        }
        foreach ($locales as $known) {
            if (strcasecmp($known, $candidate) === 0) {
                return $known;
            }
        }
        // Short language code (e.g. ?lang=fr): resolve dynamically against
        // the installed language files, preferring the default locale.
        $lang = strtolower(explode('_', $candidate)[0]);
        $default = $this->defaultLocale();
        $matches = [];
        foreach ($locales as $known) {
            $knownLang = strtolower(explode('_', $known)[0]);
            if ($knownLang === $lang) {
                if ($known === $default) {
                    return $known;
                }
                $matches[] = $known;
            }
        }
        if ($matches !== []) {
            return $matches[0];
        }
        return $default;
    }

    /**
     * Locale metadata (locale_* keys) from the raw language file. These are
     * fixed standards (writing direction, first weekday, default currency…),
     * never editable UI strings, so they stay out of all()/save().
     */
    public function meta(string $locale, string $key, string $default = ''): string
    {
        return $this->localeMeta($locale)[$key] ?? $default;
    }

    /** @return array<string, string> locale_* metadata of a locale file */
    public function localeMeta(string $locale): array
    {
        $locale = $this->normalizeLocale($locale);
        if (!array_key_exists($locale, $this->metaCache)) {
            $out = [];
            $file = $this->fileFor($locale);
            if (is_file($file) && is_readable($file)) {
                try {
                    $raw = (new DataFile($file, 0644, 0755))->readStrict();
                    foreach ($raw as $k => $v) {
                        if (is_string($k) && is_string($v) && strpos($k, 'locale_') === 0) {
                            $out[$k] = $v;
                        }
                    }
                } catch (\RuntimeException) {
                }
            }
            $this->metaCache[$locale] = $out;
        }
        return $this->metaCache[$locale];
    }

    public function label(string $locale): string
    {
        if (!in_array($locale, $this->locales(), true)) {
            return strtoupper(str_replace('_', ' ', $locale));
        }
        $name = $this->meta($locale, 'locale_language_name');
        if ($name !== '') {
            return $name;
        }
        return strtoupper(str_replace('_', ' ', $locale));
    }

    private function cacheKey(string $locale): string
    {
        $file = $this->fileFor($locale);
        $hash = is_file($file) ? (string) @md5_file($file) : 'missing';
        return $this->cachePrefix . '.lang.' . $hash;
    }

    /** @return array<string, string> */
    public function all(string $locale): array
    {
        $locale = $this->normalizeLocale($locale);
        $key = $this->cacheKey($locale);
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $file = $this->fileFor($locale);
        // Missing/unreadable/corrupt locale file degrades to an empty map so the
        // requested -> other -> key fallback still runs; failed loads are not cached.
        if (!is_file($file) || !is_readable($file)) {
            return [];
        }
        try {
            $loaded = (new DataFile($file, 0644, 0755))->readStrict();
        } catch (\RuntimeException) {
            return [];
        }
        $data = [];
        foreach ($loaded as $k => $v) {
            if (is_string($k) && is_string($v) && strpos($k, 'locale_') !== 0) {
                $data[$k] = $v;
            }
        }
        $this->cache->set($key, $data, self::CACHE_TTL);
        return $data;
    }

    public function get(string $key, ?string $locale = null): string
    {
        $locale = $this->normalizeLocale($locale);
        if (strpos($key, 'locale_') === 0) {
            $value = $this->meta($locale, $key);
            return $value !== '' ? $value : $key;
        }
        $order = [$locale];
        $default = $this->defaultLocale();
        if ($default !== $locale) {
            $order[] = $default;
        }
        foreach ($this->locales() as $candidate) {
            if (!in_array($candidate, $order, true)) {
                $order[] = $candidate;
            }
        }
        foreach ($order as $candidate) {
            $all = $this->all($candidate);
            if (array_key_exists($key, $all)) {
                return $all[$key];
            }
        }
        return $key;
    }

    private function fileFor(string $locale): string
    {
        $locale = $this->normalizeLocale($locale);
        return rtrim($this->langDir, '/') . '/' . $locale . '.php';
    }

    /** @return list<string> */
    public function keys(): array
    {
        $keys = [];
        foreach ($this->locales() as $locale) {
            $keys = array_merge($keys, array_keys($this->all($locale)));
        }
        $keys = array_values(array_unique($keys));
        sort($keys);
        return $keys;
    }

    /** @param array<string, string> $values */
    public function save(string $locale, array $values): void
    {
        if (!in_array($locale, $this->locales(), true)) {
            throw new ValidationException('Invalid locale.', 'invalid_locale');
        }
        $oldCacheKey = $this->cacheKey($locale);
        $clean = [];
        $existing = $this->all($locale);
        foreach ($values as $k => $v) {
            if (!is_string($k) || !preg_match('/^[a-z0-9_]{1,64}$/', $k) || strpos($k, 'locale_') === 0) {
                continue;
            }
            $clean[$k] = trim((string) $v);
        }
        foreach ($existing as $k => $v) {
            if (!array_key_exists($k, $clean)) {
                $clean[$k] = $v;
            }
        }
        foreach ($this->locales() as $other) {
            if ($other === $locale) {
                continue;
            }
            foreach ($this->all($other) as $k => $v) {
                if (!array_key_exists($k, $clean)) {
                    $clean[$k] = $v;
                }
            }
        }
        // Locale metadata is fixed per file: preserve this locale's own
        // locale_* keys, never import another locale's. They stay at the
        // top of the file, behind a separator comment, in canonical order.
        $meta = $this->localeMeta($locale);
        $metaOrder = ['locale_dir', 'locale_first_day_of_week', 'locale_first_week', 'locale_calendar', 'locale_timezone_default', 'locale_currency_default', 'locale_currency_symbol', 'locale_date_style', 'locale_measurement_default', 'locale_language', 'locale_language_name', 'locale_locales'];
        foreach ($meta as $k => $v) {
            $clean[$k] = $v;
        }
        $ordered = [];
        foreach ($metaOrder as $metaKey) {
            if (isset($clean[$metaKey])) {
                $ordered[$metaKey] = $clean[$metaKey];
                unset($clean[$metaKey]);
            }
        }
        foreach ($meta as $k => $v) {
            if (isset($clean[$k])) {
                $ordered[$k] = $clean[$k];
                unset($clean[$k]);
            }
        }
        ksort($clean);
        $ordered = array_merge($ordered, $clean);
        $headerParts = ["Language file for '{$locale}' — editable from the admin panel."];
        foreach ($metaOrder as $metaKey) {
            if (isset($meta[$metaKey])) {
                $headerParts[] = substr($metaKey, 7) . '=' . $meta[$metaKey];
            }
        }
        (new DataFile($this->fileFor($locale), 0644, 0755))->write(
            $ordered,
            implode(' ', $headerParts),
            '--- Locale metadata (fixed standards — not editable translations) ---'
        );
        // Remove the previous version's entry; the new file content yields
        // a new md5-based cache key automatically.
        $this->cache->delete($oldCacheKey);
        $this->cache->delete($this->cacheKey($locale));
    }
}
