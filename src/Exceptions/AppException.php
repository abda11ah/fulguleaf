<?php

declare(strict_types=1);

namespace Fulguleaf\Exceptions;

use RuntimeException;

class AppException extends RuntimeException
{
    /**
     * @param array<int, string|int> $translationParams sprintf params for the translated message
     */
    public function __construct(
        string $message,
        public readonly int $status = 400,
        public readonly ?string $translationKey = null,
        public readonly array $translationParams = []
    ) {
        parent::__construct($message);
    }
}
