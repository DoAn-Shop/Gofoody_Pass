<?php

namespace App\Services\Ai;

use RuntimeException;

// message là loại lỗi ngắn (not_configured, connection, http_error, empty, truncated, invalid_json, invalid_schema, budget), không chứa nội dung AI.
// usage: token của lời gọi lỗi (chỉ số nguyên hợp lệ, thiếu thì null) để vẫn được cộng vào ai_messages.
class AiProviderException extends RuntimeException
{
    public function __construct(string $message, public readonly array $usage = [])
    {
        parent::__construct($message);
    }
}
