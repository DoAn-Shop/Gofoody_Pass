<?php

namespace App\Exceptions;

use RuntimeException;

// Lỗi nghiệp vụ có code, vd. new BusinessException('OUT_OF_STOCK', 409, errors: ['items' => [...]]).
class BusinessException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        ?string $message = null,
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message ?? __('api.errors.'.$errorCode));
    }
}
