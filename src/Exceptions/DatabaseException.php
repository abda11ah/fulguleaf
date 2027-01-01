<?php

declare(strict_types=1);

namespace Pluxleaf\Exceptions;

class DatabaseException extends AppException
{
    /** @param array<int, string|int> $translationParams */
    public function __construct(string $message = '', ?string $translationKey = null, array $translationParams = [])
    {
        // Detailed English messages stay in logs; users see the generic
        // localized database_unavailable message.
        parent::__construct($message === '' ? 'DatabaseException' : $message, 500, $translationKey ?? 'database_unavailable', $translationParams);
    }
}
