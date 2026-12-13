<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Bình luận một cấp, hiện ngay; is_hidden chỉ admin gán khi xử lý báo cáo.
#[Fillable(['content'])]
class PostComment extends Model
{
    protected function casts(): array
    {
        return ['is_hidden' => 'boolean'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(PostReport::class, 'comment_id');
    }
}
