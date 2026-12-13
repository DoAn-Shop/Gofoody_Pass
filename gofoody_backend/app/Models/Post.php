<?php

namespace App\Models;

use App\Enums\PostStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Bài công thức cộng đồng. status/moderated_*/published_at chỉ PostService/admin gán (forceFill), không fillable.
#[Fillable(['title', 'description', 'cook_minutes', 'servings', 'steps'])]
class Post extends Model
{
    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'steps' => 'array',
            'moderated_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('posts.status', PostStatus::Published);
    }

    // Đếm bằng truy vấn có index (post_likes UNIQUE(post_id,user_id), post_comments(post_id,is_hidden,id)), không lưu bộ đếm.
    public function scopeWithCounters(Builder $query, ?User $viewer = null): void
    {
        $query->withCount(['likes', 'comments' => fn (Builder $c) => $c->where('is_hidden', false)]);

        if ($viewer) {
            $query->withExists(['likes as is_liked' => fn (Builder $l) => $l->where('user_id', $viewer->id)]);
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function moderatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(PostImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(PostIngredient::class)->orderBy('sort_order')->orderBy('id');
    }

    public function likes(): HasMany
    {
        return $this->hasMany(PostLike::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(PostComment::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(PostReport::class);
    }
}
