<?php

declare(strict_types=1);

namespace Fulguleaf\Exceptions;

class NotFoundException extends AppException
{
    /** @param array<int, string|int> $translationParams */
    public function __construct(string $message = '', ?string $translationKey = null, array $translationParams = [])
    {
        parent::__construct($message === '' ? 'NotFoundException' : $message, 404, $translationKey, $translationParams);
    }
}
