<?php

declare(strict_types=1);

namespace Pluxleaf\Modules\EditorTrix\Editor;

use Pluxleaf\Core\Config;
use Pluxleaf\Editor\RichTextEditor;
use function Pluxleaf\Helpers\rich_text_with_base;

class TrixRichTextEditor implements RichTextEditor
{
    public static function providerId(): string
    {
        return 'trix';
    }

    public static function label(): string
    {
        return 'Trix';
    }

    public static function create(Config $config, callable $setting): ?self
    {
        return new self();
    }

    public function assets(): array
    {
        return [
            'css' => ['/module-assets/editor-trix/css/trix.css'],
            'js' => ['/module-assets/editor-trix/js/trix-custom.js', '/module-assets/editor-trix/js/trix.js'],
        ];
    }

    public function renderField(string $name, string $html, string $label, array $context = []): string
    {
        $translate = $context['translate'] ?? null;
        $t = is_callable($translate) ? $translate : static fn(string $k): string => $k;
        $basePath = (string) ($context['base_path'] ?? '');
        $locale = (string) ($context['locale'] ?? 'fr_FR');
        $uploadUrl = (string) ($context['upload_url'] ?? ($basePath . '/admin/trix-upload?lang=' . rawurlencode($locale)));
        $labels = json_encode([
            'source' => (string) $t('trix_source'),
            'source_hint' => (string) $t('trix_source_hint'),
            'insert_image' => (string) $t('trix_insert_image'),
            'invalid_image' => (string) $t('trix_image_invalid'),
            'upload_failed' => (string) $t('upload_failed'),
            'align_left' => (string) $t('trix_align_left'),
            'align_center' => (string) $t('trix_align_center'),
            'align_right' => (string) $t('trix_align_right'),
            'align_justify' => (string) $t('trix_align_justify'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $id = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $aria = htmlspecialchars($label !== '' ? $label : $name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $value = htmlspecialchars(rich_text_with_base($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $labelsAttr = htmlspecialchars((string) $labels, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $uploadAttr = htmlspecialchars($uploadUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $insertLabel = htmlspecialchars((string) $t('trix_insert_image'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<input id="' . $id . '" type="hidden" name="' . $id . '" value="' . $value . '">'
            . '<trix-editor input="' . $id . '" aria-label="' . $aria . '" data-trix-labels="' . $labelsAttr . '" data-trix-upload-url="' . $uploadAttr . '"></trix-editor>'
            . '<input type="file" class="trix-image-upload-input visually-hidden" accept="image/png,image/jpeg,image/gif,image/webp" tabindex="-1" aria-label="' . $insertLabel . '">';
    }
}
