<?php

declare(strict_types=1);

namespace Pluxleaf\Modules\CaptchaGd\Verifiers;

use Pluxleaf\Captcha\CaptchaVerifier;
use Pluxleaf\Core\Config;

/**
 * Local GD image CAPTCHA: 6 lowercase alphanumeric characters rendered as a
 * distorted PNG. The answer is stored only as a SHA-256 hash (with its issue
 * time) in the PHP session and consumed on every verification attempt.
 */
class GDcaptchaVerifier implements CaptchaVerifier
{
    private const SESSION_HASH = 'gd_captcha_hash';
    private const SESSION_TIME = 'gd_captcha_time';
    private const TTL_SECONDS = 300;
    private const LENGTH = 6;
    // Unambiguous lowercase set: no 0/o, 1/l/i confusables.
    private const CHARSET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public function __construct(
        private readonly int $length = self::LENGTH,
        private readonly string $charset = self::CHARSET,
        private readonly int $ttl = self::TTL_SECONDS
    ) {
    }

    public static function providerId(): string
    {
        return 'gd';
    }

    public static function label(): string
    {
        return 'GD (local image)';
    }

    /** @return array<string, array<string, mixed>> */
    public static function fields(): array
    {
        return [
            'charset' => [
                'type' => 'text',
                'label' => 'captcha_charset',
                'hint' => 'captcha_charset_hint',
                'required' => false,
                'default' => self::CHARSET,
            ],
            'length' => [
                'type' => 'number',
                'label' => 'captcha_length',
                'required' => false,
                'default' => self::LENGTH,
                'min' => 4,
                'max' => 12,
            ],
            'refresh_delay' => [
                'type' => 'number',
                'label' => 'captcha_refresh_delay',
                'hint' => 'captcha_refresh_delay_hint',
                'required' => false,
                'default' => self::TTL_SECONDS,
                'min' => 1,
                'max' => 3600,
            ],
        ];
    }

    public static function create(Config $config, callable $setting): ?CaptchaVerifier
    {
        if (!extension_loaded('gd')) {
            return null;
        }
        $charset = self::sanitizeCharset((string) ($setting('charset') ?? self::CHARSET));
        $lengthRaw = $setting('length');
        $length = is_numeric($lengthRaw) ? (int) $lengthRaw : self::LENGTH;
        $length = max(4, min(12, $length));
        $delayRaw = $setting('refresh_delay');
        $delay = is_numeric($delayRaw) ? (int) $delayRaw : self::TTL_SECONDS;
        $delay = max(1, min(3600, $delay));
        return new self($length, $charset, $delay);
    }

    private static function sanitizeCharset(string $charset): string
    {
        $clean = strtolower((string) preg_replace('/[^a-z0-9]/', '', strtolower(trim($charset))));
        $clean = strtr($clean, ['0' => '', 'o' => '', '1' => '', 'l' => '', 'i' => '']);
        $clean = implode('', array_values(array_unique(str_split($clean))));
        return strlen($clean) >= 4 ? $clean : self::CHARSET;
    }

    /** Generate a new challenge image, store its answer hash, return PNG bytes. */
    private function image(): string|false
    {
        if (!extension_loaded('gd')) {
            return false;
        }
        $code = $this->randomCode();
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::SESSION_HASH] = hash('sha256', $code);
            $_SESSION[self::SESSION_TIME] = time();
        }

        $width = 180;
        $height = 56;
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            return false;
        }
        $bg = imagecolorallocate($image, 245, 245, 240);
        imagefilledrectangle($image, 0, 0, $width, $height, $bg);

        // Noise dots.
        for ($i = 0; $i < 140; $i++) {
            $shade = random_int(170, 230);
            $dot = imagecolorallocate($image, $shade, $shade, $shade);
            imagesetpixel($image, random_int(0, $width - 1), random_int(0, $height - 1), $dot);
        }
        // Distractor lines.
        for ($i = 0; $i < 4; $i++) {
            $shade = random_int(150, 200);
            $line = imagecolorallocate($image, $shade, $shade, $shade);
            imageline($image, random_int(0, $width - 1), random_int(0, $height - 1), random_int(0, $width - 1), random_int(0, $height - 1), $line);
        }

        // Characters: draw small, then upscale the glyph strip for legibility.
        $stripW = $this->length * 14 + 8;
        $stripH = 20;
        $strip = imagecreatetruecolor($stripW, $stripH);
        if ($strip === false) {
            return false;
        }
        $stripBg = imagecolorallocate($strip, 245, 245, 240);
        imagefilledrectangle($strip, 0, 0, $stripW, $stripH, $stripBg);
        for ($i = 0; $i < $this->length; $i++) {
            $r = random_int(20, 130);
            $g = random_int(20, 120);
            $b = random_int(20, 140);
            $color = imagecolorallocate($strip, $r, $g, $b);
            $x = 4 + $i * 14 + random_int(0, 2);
            $y = 2 + random_int(0, 2);
            imagestring($strip, 5, $x, $y, $code[$i], $color);
        }
        imagecopyresampled($image, $strip, 18, 13, 0, 0, $width - 36, $height - 26, $stripW, $stripH);

        ob_start();
        $ok = imagepng($image);
        $png = ob_get_clean();
        return $ok && is_string($png) && $png !== '' ? $png : false;
    }

    public function renderWidget(array $context): string
    {
        $translate = $context['translate'] ?? null;
        $url = $context['url'] ?? null;
        if (!is_callable($translate) || !is_callable($url)) {
            return '';
        }
        $locale = (string) ($context['locale'] ?? '');
        $png = $this->image();
        if ($png === false) {
            return '';
        }
        $refreshUrl = (string) $url('captcha_widget', [], ['lang' => $locale]);
        $codeLabel = htmlspecialchars((string) $translate('captcha_code'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $reloadLabel = htmlspecialchars((string) $translate('captcha_reload'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $src = 'data:image/png;base64,' . base64_encode($png);
        return '<div data-field data-captcha-refresh-delay="' . ($this->ttl * 1000) . '">'
            . '<label for="captcha-response">' . $codeLabel . '</label>'
            . '<img class="captcha-image" data-captcha-image src="' . $src . '" width="180" height="56" alt="' . $codeLabel . '">'
            . '<button type="button" class="outline small" data-captcha-reload data-captcha-refresh-url="' . htmlspecialchars($refreshUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $reloadLabel . '</button>'
            . '<input id="captcha-response" name="captcha-response" autocomplete="off" autocapitalize="none" spellcheck="false">'
            . '</div>';
    }

    public function verify(string $token, string $remoteIp): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
        $stored = $_SESSION[self::SESSION_HASH] ?? null;
        $issuedAt = (int) ($_SESSION[self::SESSION_TIME] ?? 0);
        // One-time challenge: consume it on every attempt.
        unset($_SESSION[self::SESSION_HASH], $_SESSION[self::SESSION_TIME]);
        if (!is_string($stored) || $stored === '' || $issuedAt <= 0 || time() - $issuedAt > $this->ttl) {
            return false;
        }
        $answer = strtolower(trim($token));
        if ($answer === '') {
            return false;
        }
        return hash_equals($stored, hash('sha256', $answer));
    }

    private function randomCode(): string
    {
        $max = strlen($this->charset) - 1;
        $code = '';
        for ($i = 0; $i < $this->length; $i++) {
            $code .= $this->charset[random_int(0, $max)];
        }
        return $code;
    }
}
