<?php

namespace App\Models;

use App\Enums\AiMessageRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['role', 'content', 'payload', 'provider', 'model', 'prompt_tokens', 'completion_tokens', 'latency_ms', 'is_fallback'])]
class AiMessage extends Model
{
    const UPDATED_AT = null; // bảng chỉ ghi thêm

    protected function casts(): array
    {
        return [
            'role' => AiMessageRole::class,
            'payload' => 'array',
            'is_fallback' => 'boolean',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }
}
