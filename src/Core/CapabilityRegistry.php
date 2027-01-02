<?php

declare(strict_types=1);

namespace Pluxleaf\Core;

use Pluxleaf\Captcha\CaptchaVerifierFactory;
use Pluxleaf\Editor\RichTextEditorFactory;

/**
 * Generic capability/provider registry. Modules declare providers through the
 * manifest "provides" map (e.g. {"captcha":"gd","rich_editor":"trix"} or
 * capability => list / provider descriptors). Kernel code resolves providers
 * through this registry instead of hardcoding module ids or feature keys.
 */
final class CapabilityRegistry
{
    /** @var array<string, array{options: callable, class: ?callable, create: callable}> */
    private static array $adapters = [];

    /** Built-in adapters are registered lazily; future capabilities can register too. */
    private static function adapters(): array
    {
        if (self::$adapters === []) {
            self::$adapters = [
                'captcha' => [
                    'options' => static fn(): array => CaptchaVerifierFactory::options(),
                    'class' => static fn(string $id): ?string => CaptchaVerifierFactory::classFor($id),
                    'create' => static fn(string $id, Config $config, callable $setting, array $params): ?object
                        => CaptchaVerifierFactory::create($id, $config, $setting, $params),
                ],
                'rich_editor' => [
                    'options' => static fn(): array => RichTextEditorFactory::options(),
                    'class' => static fn(string $id): ?string => RichTextEditorFactory::classFor($id),
                    'create' => static fn(string $id, Config $config, callable $setting, array $params): ?object
                        => RichTextEditorFactory::create($id, $config, $setting),
                ],
            ];
        }
        return self::$adapters;
    }

    /**
     * Register a capability adapter (used by core features or extension modules).
     *
     * @param callable(): array<string,string> $options provider id => label
     * @param callable(string): ?class-string $class provider id => class
     * @param callable(string, Config, callable, array): ?object $create
     */
    public static function registerAdapter(string $capability, callable $options, callable $class, callable $create): void
    {
        self::adapters();
        self::$adapters[trim($capability)] = [
            'options' => $options,
            'class' => $class,
            'create' => $create,
        ];
    }

    /** @return array<string,string> provider id => label for a capability (all discovered). */
    public static function labels(string $capability): array
    {
        $adapter = self::adapters()[trim($capability)] ?? null;
        if ($adapter === null) {
            return [];
        }
        try {
            $labels = ($adapter['options'])();
            return is_array($labels) ? array_map('strval', $labels) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string, mixed>|null */
    public static function classFor(string $capability, string $id): ?string
    {
        $adapter = self::adapters()[trim($capability)] ?? null;
        if ($adapter === null || $adapter['class'] === null) {
            return null;
        }
        try {
            $class = ($adapter['class'])($id);
            return is_string($class) ? $class : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Normalize manifest "provides" into entries.
     *
     * @param array<string, mixed> $manifest
     * @return list<array{capability: string, id: string, label_key: string, class: string}>
     */
    public static function normalizeProvides(array $manifest): array
    {
        $entries = [];
        $add = static function (string $capability, string $id, string $labelKey = '', string $class = '') use (&$entries): void {
            $capability = trim($capability);
            $id = trim($id);
            if ($capability === '' || $id === '') {
                return;
            }
            $entries[] = [
                'capability' => $capability,
                'id' => $id,
                'label_key' => $labelKey,
                'class' => $class,
            ];
        };
        $expand = static function (string $capability, mixed $value) use ($add): void {
            if (is_string($value)) {
                $add($capability, $value);
                return;
            }
            if (!is_array($value)) {
                return;
            }
            if (isset($value['id']) && is_string($value['id'])) {
                $add($capability, $value['id'], (string) ($value['label_key'] ?? ''), (string) ($value['class'] ?? ''));
                return;
            }
            foreach ($value as $key => $item) {
                if (is_string($item)) {
                    $add($capability, $item);
                } elseif (is_array($item) && isset($item['id']) && is_string($item['id'])) {
                    $add($capability, $item['id'], (string) ($item['label_key'] ?? ''), (string) ($item['class'] ?? ''));
                } elseif (is_string($key)) {
                    $add($capability, $key, is_string($item) ? $item : '', '');
                }
            }
        };

        $provides = $manifest['provides'] ?? null;
        if (is_array($provides)) {
            if (array_is_list($provides)) {
                foreach ($provides as $descriptor) {
                    if (is_array($descriptor) && isset($descriptor['capability'], $descriptor['id'])) {
                        $add((string) $descriptor['capability'], (string) $descriptor['id'], (string) ($descriptor['label_key'] ?? ''), (string) ($descriptor['class'] ?? ''));
                    }
                }
            } else {
                foreach ($provides as $capability => $value) {
                    if (is_string($capability)) {
                        $expand($capability, $value);
                    }
                }
            }
        }
        return $entries;
    }

    /**
     * Providers declared across modules for a capability.
     *
     * @param list<array<string, mixed>> $modules
     * @return array<string, array<string, mixed>> provider id => metadata
     */
    public static function providers(array $modules, string $capability, bool $onlyEnabled = true): array
    {
        $capability = trim($capability);
        $labels = self::labels($capability);
        $out = [];
        foreach ($modules as $module) {
            if ($onlyEnabled && !$module['enabled']) {
                continue;
            }
            $manifest = $module['manifest'] ?? [];
            foreach (self::normalizeProvides(is_array($manifest) ? $manifest : []) as $entry) {
                if ($entry['capability'] !== $capability) {
                    continue;
                }
                $id = $entry['id'];
                $class = $entry['class'] !== '' ? $entry['class'] : (self::classFor($capability, $id) ?? '');
                $out[$id] = [
                    'id' => $id,
                    'capability' => $capability,
                    'module_id' => (string) $module['id'],
                    'module_dir' => (string) $module['dir'],
                    'enabled' => (bool) $module['enabled'],
                    'label_key' => $entry['label_key'],
                    'label' => $labels[$id] ?? ($entry['label_key'] !== '' ? $entry['label_key'] : $id),
                    'class' => $class,
                ];
            }
        }
        return $out;
    }

    /**
     * @param list<array<string, mixed>> $modules
     * @return array<string, mixed>|null
     */
    public static function provider(array $modules, string $capability, string $id, bool $onlyEnabled = true): ?array
    {
        $all = self::providers($modules, $capability, $onlyEnabled);
        return $all[trim($id)] ?? null;
    }

    /**
     * All providers for a specific module (across capabilities).
     *
     * @param list<array<string, mixed>> $modules
     * @return list<array<string, mixed>>
     */
    public static function moduleProviders(array $modules, string $moduleId): array
    {
        $out = [];
        foreach ($modules as $module) {
            if ((string) $module['id'] !== $moduleId) {
                continue;
            }
            $manifest = is_array($module['manifest'] ?? null) ? $module['manifest'] : [];
            foreach (self::normalizeProvides($manifest) as $entry) {
                $capability = $entry['capability'];
                $labels = self::labels($capability);
                $class = $entry['class'] !== '' ? $entry['class'] : (self::classFor($capability, $entry['id']) ?? '');
                $out[] = [
                    'id' => $entry['id'],
                    'capability' => $capability,
                    'module_id' => (string) $module['id'],
                    'module_dir' => (string) $module['dir'],
                    'enabled' => (bool) $module['enabled'],
                    'label_key' => $entry['label_key'],
                    'label' => $labels[$entry['id']] ?? ($entry['label_key'] !== '' ? $entry['label_key'] : $entry['id']),
                    'class' => $class,
                ];
            }
        }
        return $out;
    }

    /** @return array<string, array<string, mixed>> */
    public static function fields(array $modules, string $capability, string $id): array
    {
        $meta = self::provider($modules, $capability, $id, false);
        if ($meta === null || $meta['class'] === '' || !class_exists($meta['class'])) {
            return [];
        }
        if (method_exists($meta['class'], 'fields')) {
            try {
                $fields = $meta['class']::fields();
                return is_array($fields) ? $fields : [];
            } catch (\Throwable) {
                return [];
            }
        }
        return [];
    }

    /**
     * @param list<array<string, mixed>> $modules
     * @param array<string, array<string, mixed>> $moduleParams
     * @return array<string, mixed>
     */
    public static function params(array $modules, array $moduleParams, string $capability, string $id): array
    {
        $meta = self::provider($modules, $capability, $id, false);
        if ($meta === null) {
            return [];
        }
        $entry = $moduleParams[$meta['module_id']] ?? null;
        return is_array($entry) && is_array($entry['params'] ?? null) ? $entry['params'] : [];
    }

    /**
     * Generic provider field getter over module_params params (+ secrets/legacy).
     *
     * @param array<string, mixed> $providerParams
     * @param array<string, array<string, mixed>> $fields
     * @return callable(string): mixed
     */
    public static function settingGetter(Config $config, array $fields, callable $rawSetting, array $providerParams): callable
    {
        return static function (string $field) use ($config, $rawSetting, $fields, $providerParams): mixed {
            $def = $fields[$field] ?? [];
            if (!empty($def['secret'])) {
                $key = (string) ($def['storage'] ?? $field);
                $value = $config->secrets()->get($key, '');
                return is_string($value) ? $value : '';
            }
            if (array_key_exists($field, $providerParams)) {
                return $providerParams[$field];
            }
            if (isset($def['legacy_storage'])) {
                $legacy = $rawSetting((string) $def['legacy_storage']);
                if (is_string($legacy) && trim($legacy) !== '') {
                    return $legacy;
                }
            }
            if (array_key_exists('default', $def)) {
                return $def['default'];
            }
            $value = $rawSetting($field);
            return is_string($value) ? $value : '';
        };
    }

    /**
     * Instantiate a provider. Built-in capabilities use their adapter; custom
     * capabilities use the manifest-declared class (static create() or new).
     *
     * @param array<string, mixed> $params
     */
    public static function create(array $modules, string $capability, string $id, Config $config, callable $rawSetting, array $params = []): ?object
    {
        $capability = trim($capability);
        $id = trim($id);
        $meta = self::provider($modules, $capability, $id, false);
        if ($meta === null || !$meta['enabled']) {
            return null;
        }
        $adapter = self::adapters()[$capability] ?? null;
        if ($adapter !== null) {
            try {
                $instance = ($adapter['create'])($id, $config, $rawSetting, $params);
                return is_object($instance) ? $instance : null;
            } catch (\Throwable) {
                return null;
            }
        }
        $class = (string) ($meta['class'] ?? '');
        if ($class === '' || !class_exists($class)) {
            return null;
        }
        $fields = self::fields($modules, $capability, $id);
        $getter = self::settingGetter($config, $fields, $rawSetting, $params);
        try {
            if (method_exists($class, 'create')) {
                $instance = $class::create($config, $getter);
                return is_object($instance) ? $instance : null;
            }
            $ref = new \ReflectionClass($class);
            $ctor = $ref->getConstructor();
            if ($ctor === null || $ctor->getNumberOfRequiredParameters() === 0) {
                return $ref->newInstance();
            }
            return $ref->newInstance($config, $getter);
        } catch (\Throwable) {
            return null;
        }
    }
}
