<?php

declare(strict_types=1);

namespace Pluxleaf\Modules\CaptchaHcaptcha\Verifiers;

use Pluxleaf\Captcha\CaptchaVerifier;
use Pluxleaf\Core\Config;

class HcaptchaVerifier implements CaptchaVerifier
{
    /** @var callable(string, array<string,string>, int): string|false */
    private $transport;

    public static function providerId(): string
    {
        return 'hcaptcha';
    }

    public static function label(): string
    {
        return 'hCaptcha';
    }

    /** @return array<string, array<string, mixed>> */
    public static function fields(): array
    {
        return [
            'site_key' => [
                'type' => 'text',
                'label' => 'captcha_site_key',
                'required' => true,
                'default' => '',
                'legacy_storage' => 'captcha_site_key',
            ],
            'secret' => [
                'type' => 'password',
                'label' => 'captcha_secret',
                'required' => true,
                'default' => '',
                'secret' => true,
                'storage' => 'captcha_secret',
            ],
        ];
    }

    public static function create(Config $config, callable $setting): ?CaptchaVerifier
    {
        $secret = trim((string) ($setting('secret') ?? ''));
        if ($secret === '') {
            return null;
        }
        return new self($secret, 'https://hcaptcha.com/siteverify', $config->isTest() ? 2 : 5);
    }

    public function __construct(
        private readonly string $secret,
        private readonly string $endpoint = 'https://hcaptcha.com/siteverify',
        private readonly int $timeout = 5,
        ?callable $transport = null
    ) {
        $this->transport = $transport ?? [$this, 'curlPost'];
    }

    public function verify(string $token, string $remoteIp): bool
    {
        if ($this->secret === '' || trim($token) === '') {
            return false;
        }
        $fields = ['secret' => $this->secret, 'response' => $token];
        if ($remoteIp !== '') {
            $fields['remoteip'] = $remoteIp;
        }
        try {
            $body = ($this->transport)($this->endpoint, $fields, $this->timeout);
        } catch (\Throwable) {
            return false;
        }
        if (!is_string($body) || $body === '') {
            return false;
        }
        $data = json_decode($body, true);
        return is_array($data) && ($data['success'] ?? false) === true;
    }

    public function renderWidget(array $context): string
    {
        $setting = $context['setting'] ?? null;
        if (!is_callable($setting)) {
            return '';
        }
        $siteKey = trim((string) $setting('site_key'));
        if ($siteKey === '') {
            return '';
        }
        $key = htmlspecialchars($siteKey, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<div class="h-captcha" data-sitekey="' . $key . '"></div>'
            . '<script src="https://js.hcaptcha.com/1/api.js" async defer mu-disabled></script>';
    }

    /**
     * @param array<string, string> $fields
     */
    private function curlPost(string $url, array $fields, int $timeout): string|false
    {
        if (!function_exists('curl_init')) {
            return false;
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return false;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $result = curl_exec($ch);
        return is_string($result) ? $result : false;
    }
}
