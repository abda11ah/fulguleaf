<?php

declare(strict_types=1);

namespace Pluxleaf\Captcha;

use Pluxleaf\Core\Config;

/**
 * Automatic discovery of CaptchaVerifier implementations in
 * modules/<provider>/Verifiers (one module per provider). Adding a class there
 * that implements CaptchaVerifier makes it available everywhere, including
 * the admin provider selector, without touching this factory.
 */
final class CaptchaVerifierFactory
{
    /** @var list<class-string<CaptchaVerifier>>|null */
    private static ?array $classes = null;

    /** @return list<class-string<CaptchaVerifier>> */
    public static function classes(): array
    {
        if (self::$classes !== null) {
            return self::$classes;
        }
        $found = [];
        $root = dirname(__DIR__, 2);
        $files = glob($root . '/modules/*/Verifiers/*.php') ?: [];
        foreach ($files as $file) {
            $short = basename($file, '.php');
            $moduleDir = basename(dirname(dirname($file)));
            $class = 'Pluxleaf\\Modules\\' . $moduleDir . '\\Verifiers\\' . $short;
            if (!class_exists($class)) {
                continue;
            }
            $ref = new \ReflectionClass($class);
            if ($ref->isAbstract() || $ref->isInterface()) {
                continue;
            }
            if (!$ref->implementsInterface(CaptchaVerifier::class)) {
                continue;
            }
            $found[] = $class;
        }
        usort($found, static fn(string $a, string $b): int => strcmp($a::providerId(), $b::providerId()));
        self::$classes = $found;
        return self::$classes;
    }

    /** @return array<string, string> provider id => label */
    public static function options(): array
    {
        $options = [];
        foreach (self::classes() as $class) {
            $options[$class::providerId()] = $class::label();
        }
        return $options;
    }

    /** @return class-string<CaptchaVerifier>|null */
    public static function classFor(string $provider): ?string
    {
        foreach (self::classes() as $class) {
            if ($class::providerId() === trim($provider)) {
                return $class;
            }
        }
        return null;
    }

    /** @return array<string, array<string, mixed>> */
    public static function fieldsFor(string $provider): array
    {
        foreach (self::classes() as $class) {
            if ($class::providerId() === trim($provider)) {
                return $class::fields();
            }
        }
        return [];
    }

    /**
     * Per-provider field getter: secret fields resolve from the secrets store,
     * other fields from the module's params array in module_params (with legacy
     * storage fallback and field defaults).
     *
     * @param array<string, mixed> $providerParams
     * @return callable(string): mixed
     */
    public static function settingGetter(string $provider, Config $config, callable $rawSetting, array $providerParams = []): callable
    {
        $provider = trim($provider);
        $fields = self::fieldsFor($provider);
        return static function (string $field) use ($provider, $config, $rawSetting, $fields, $providerParams): mixed {
            $def = $fields[$field] ?? [];
            if (!empty($def['secret'])) {
                $key = (string) ($def['storage'] ?? ($provider . '_' . $field));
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

    /** @return array<string, array<string, mixed>> */
    public static function decodeParams(string $json): array
    {
        $trimmed = trim($json);
        if ($trimmed === '') {
            return [];
        }
        $data = json_decode($trimmed, true);
        return is_array($data) ? $data : [];
    }

    public static function create(string $provider, Config $config, callable $setting, array $providerParams = []): ?CaptchaVerifier
    {
        $provider = trim($provider);
        if ($provider === '') {
            return null;
        }
        $fieldSetting = self::settingGetter($provider, $config, $setting, $providerParams);
        foreach (self::classes() as $class) {
            if ($class::providerId() === $provider) {
                return $class::create($config, $fieldSetting);
            }
        }
        return null;
    }
}
