<?php

namespace App\Services\Community;

use App\Enums\PostReportStatus;
use App\Exceptions\BusinessException;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\PostReport;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

// Thích, bình luận, báo cáo. Chỉ thao tác trên bài published; bài khác → 404 như không tồn tại.
class PostInteractionService
{
    // Idempotent: thích lại không lỗi. firstOrCreate dùng createOrFirst nên request song song đụng UNIQUE(post_id,user_id) vẫn trả bản ghi có sẵn.
    public function like(User $user, int $postId): int
    {
        $post = $this->published($postId);
        $post->likes()->firstOrCreate(['user_id' => $user->id]); // qua relation: post_id gán từ khóa ngoại, không cần fillable

        return $post->likes()->count();
    }

    public function unlike(User $user, int $postId): int
    {
        $post = $this->published($postId);
        $post->likes()->where('user_id', $user->id)->delete();

        return $post->likes()->count();
    }

    public function comments(int $postId): LengthAwarePaginator
    {
        return $this->published($postId)->comments()->where('is_hidden', false)
            ->with(['user' => fn ($u) => $u->withTrashed()->select('id', 'name', 'avatar_url')])
            ->latest('id')->paginate(20);
    }

    public function comment(User $user, int $postId, string $content): PostComment
    {
        $comment = new PostComment(['content' => $content]);
        $comment->forceFill(['post_id' => $this->published($postId)->id, 'user_id' => $user->id])->save();

        return $comment->setRelation('user', $user);
    }

    // Chỉ xóa bình luận của chính mình (kể cả đã bị ẩn); của người khác → 403.
    public function deleteComment(User $user, int $postId, int $commentId): void
    {
        $comment = PostComment::where('post_id', $postId)->findOrFail($commentId);
        if ($comment->user_id !== $user->id) {
            throw new BusinessException('FORBIDDEN', 403);
        }
        $comment->delete();
    }

    public function reportPost(User $user, int $postId, array $data): PostReport
    {
        return $this->createReport(function () use ($user, $postId, $data) {
            $post = $this->published($postId, lock: true);
            if ($post->user_id === $user->id) {
                throw new BusinessException('FORBIDDEN', 403);
            }

            return $this->newReport($user, $post->id, null, $data);
        });
    }

    public function reportComment(User $user, int $postId, int $commentId, array $data): PostReport
    {
        return $this->createReport(function () use ($user, $postId, $commentId, $data) {
            // Thứ tự khóa post → comment giống PostService::hideByReport.
            $post = $this->published($postId, lock: true);
            $comment = PostComment::where('post_id', $post->id)->whereKey($commentId)->lockForUpdate()->first();
            if ($comment === null || $comment->is_hidden) {
                throw new BusinessException('NOT_FOUND', 404);
            }
            if ($comment->user_id === $user->id) {
                throw new BusinessException('FORBIDDEN', 403);
            }

            return $this->newReport($user, $post->id, $comment->id, $data);
        });
    }

    private function createReport(callable $work): PostReport
    {
        try {
            return DB::transaction($work);
        } catch (UniqueConstraintViolationException) {
            // UNIQUE(post_id, comment_key, reporter_id)
            throw new BusinessException('ALREADY_REPORTED', 409, __('api.posts.already_reported'));
        }
    }

    private function newReport(User $user, int $postId, ?int $commentId, array $data): PostReport
    {
        $report = new PostReport(['reason' => $data['reason'], 'detail' => $data['detail'] ?? null]);
        $report->forceFill([
            'post_id' => $postId,
            'comment_id' => $commentId,
            'comment_key' => $commentId ?? 0,
            'reporter_id' => $user->id,
            'status' => PostReportStatus::Pending,
        ])->save();

        return $report;
    }

    private function published(int $postId, bool $lock = false): Post
    {
        $query = Post::published()->whereKey($postId);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }
}
