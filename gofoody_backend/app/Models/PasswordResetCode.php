<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// attempts, used_at do Service đặt lại mật khẩu gán
#[Fillable(['user_id', 'code_hash', 'expires_at'])]
#[Hidden(['code_hash'])]
class PasswordResetCode extends Model
{
    use Prunable;

    // model:prune 03:00: mã đã dùng cũng có expires_at sau TTL vài phút → một điều kiện là đủ.
    public function prunable(): Builder
    {
        return static::where('expires_at', '<', now()->subDay());
    }

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
