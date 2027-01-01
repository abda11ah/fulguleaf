<?php

declare(strict_types=1);

namespace Fulguleaf\Exceptions;

class ServiceUnavailableException extends AppException
{
    /** @param array<int, string|int> $translationParams */
    public function __construct(string $message = 'Service temporarily unavailable', ?string $translationKey = null, array $translationParams = [])
    {
        parent::__construct($message, 503, $translationKey, $translationParams);
    }
}
