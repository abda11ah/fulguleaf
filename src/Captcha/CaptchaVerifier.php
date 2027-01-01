<?php

declare(strict_types=1);

namespace Fulguleaf\Captcha;

interface CaptchaVerifier
{
    public function verify(string $token, string $remoteIp): bool;
}
