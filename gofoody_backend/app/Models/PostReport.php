<?php

namespace App\Models;

use App\Enums\PostReportStatus;
use App\Enums\ReviewReportReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// comment_id NULL = báo cáo bài; comment_key = comment_id ?? 0 để UNIQUE(post_id, comment_key, reporter_id) chặn trùng.
#[Fillable(['reason', 'detail'])]
class PostReport extends Model
{
    protected function casts(): array
    {
        return [
            'reason' => ReviewReportReason::class,
            'status' => PostReportStatus::class,
            'handled_at' => 'datetime',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(PostComment::class, 'comment_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
