<?php

declare(strict_types=1);

namespace Fulguleaf\Exceptions;

class ValidationException extends AppException
{
    /** @param array<int, string|int> $translationParams */
    public function __construct(string $message = '', ?string $translationKey = null, array $translationParams = [])
    {
        parent::__construct($message === '' ? 'ValidationException' : $message, 422, $translationKey, $translationParams);
    }
}
