<?php

declare(strict_types=1);

namespace Pluxleaf\Editor;

use Pluxleaf\Core\Config;

/**
 * Rich-text editor provider contract. Implementations live in
 * modules/<editor>/Editor/ and are auto-discovered by RichTextEditorFactory.
 */
interface RichTextEditor
{
    /** Stable provider id stored in the rich_editor setting (e.g. trix). */
    public static function providerId(): string;

    /** Human-readable label for the admin selector. */
    public static function label(): string;

    /** Build the editor; null when unavailable (falls back to plain textarea). */
    public static function create(Config $config, callable $setting): ?self;

    /**
     * Render the hidden input + editor widget for a form field.
     *
     * Context keys:
     *  - translate: callable(string): string
     *  - base_path: string
     *  - locale:    string
     *  - upload_url: string (editor media upload endpoint, if any)
     *
     * @param array<string, mixed> $context
     */
    public function renderField(string $name, string $html, string $label, array $context = []): string;

    /**
     * Asset paths (app-relative, e.g. /module-assets/editor-trix/css/trix.css).
     *
     * @return array{css: list<string>, js: list<string>}
     */
    public function assets(): array;
}
