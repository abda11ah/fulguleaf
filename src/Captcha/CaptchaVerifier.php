<?php

declare(strict_types=1);

namespace Pluxleaf\Captcha;

use Pluxleaf\Core\Config;

interface CaptchaVerifier
{
    /** Stable provider identifier stored in settings (e.g. hcaptcha, gd). */
    public static function providerId(): string;

    /** Human-readable label shown in the admin provider selector. */
    public static function label(): string;

    /**
     * Option schema for the admin settings form. Hash of field name => definition:
     *  - type:     text|password|bool|number|choice
     *  - label:    lang key for the field label
     *  - required: bool
     *  - default:  mixed
     *  - options:  array<value, lang-key> for choice fields
     *  - min/max:  numeric bounds for number fields
     *  - secret:   bool - stored write-only in the secrets store (storage key)
     *  - storage:  explicit storage key (secrets store for secret fields)
     *  - hint:     optional lang key rendered as field hint
     * Non-secret values are persisted in module_params under the owning module's params.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function fields(): array;

    /** Build the verifier from config/secrets; null when unavailable (fail closed). */
    public static function create(Config $config, callable $setting): ?CaptchaVerifier;

    public function verify(string $token, string $remoteIp): bool;


    /**
     * Provider-specific form widget HTML (empty string when unavailable).
     * Keeps templates provider-agnostic: they only echo the returned markup.
     *
     * Context keys:
     *  - translate: callable(string): string
     *  - setting:   callable(string): string (read arbitrary settings values)
     *  - url:       callable(string $routeName, array $params = [], array $query = []): string
     *  - provider:  string
     *  - locale:    string
     *
     * @param array<string, mixed> $context
     */
    public function renderWidget(array $context): string;
}
