<?php

declare(strict_types=1);

namespace Pluxleaf\Editor;

use Pluxleaf\Core\Config;

/**
 * Automatic discovery of RichTextEditor implementations in
 * modules/*\/Editor/*.php (one editor per module).
 */
final class RichTextEditorFactory
{
    /** @var list<class-string<RichTextEditor>>|null */
    private static ?array $classes = null;

    /** @return list<class-string<RichTextEditor>> */
    public static function classes(): array
    {
        if (self::$classes !== null) {
            return self::$classes;
        }
        $found = [];
        $root = dirname(__DIR__, 2);
        foreach (glob($root . '/modules/*/Editor/*.php') ?: [] as $file) {
            $short = basename($file, '.php');
            $moduleDir = basename(dirname(dirname($file)));
            $class = 'Pluxleaf\\Modules\\' . $moduleDir . '\\Editor\\' . $short;
            if (!class_exists($class)) {
                continue;
            }
            $ref = new \ReflectionClass($class);
            if ($ref->isAbstract() || $ref->isInterface()) {
                continue;
            }
            if (!$ref->implementsInterface(RichTextEditor::class)) {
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

    /** @return class-string<RichTextEditor>|null */
    public static function classFor(string $provider): ?string
    {
        foreach (self::classes() as $class) {
            if ($class::providerId() === trim($provider)) {
                return $class;
            }
        }
        return null;
    }

    public static function create(string $provider, Config $config, callable $setting): ?RichTextEditor
    {
        $provider = trim($provider);
        if ($provider === '') {
            return null;
        }
        foreach (self::classes() as $class) {
            if ($class::providerId() === $provider) {
                return $class::create($config, $setting);
            }
        }
        return null;
    }
}
