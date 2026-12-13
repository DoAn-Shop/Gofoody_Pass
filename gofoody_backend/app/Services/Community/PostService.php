<?php

namespace App\Services\Community;

use App\Enums\AdminAction;
use App\Enums\PostReportStatus;
use App\Enums\PostStatus;
use App\Exceptions\BusinessException;
use App\Http\Requests\Api\V1\Post\StorePostRequest;
use App\Models\AdminActivityLog;
use App\Models\Post;
use App\Models\PostImage;
use App\Models\PostReport;
use App\Models\User;
use App\Services\Media\CloudinaryService;
use App\Services\Notification\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

// Bài công thức. Ảnh upload NGOÀI transaction (giống ProductImageService); lỗi giữa chừng → discard ảnh vừa upload.
// Ảnh bị thay/xóa chỉ dọn Cloudinary SAU commit nên DB không bao giờ trỏ tới ảnh đã mất.
class PostService
{
    public const CLOUDINARY_FOLDER = 'posts';

    public function __construct(
        private readonly CloudinaryService $cloudinary,
        private readonly NotificationService $notifications,
    ) {}

    // ---- Đọc ----

    public function paginatePublished(?User $viewer): LengthAwarePaginator
    {
        return Post::published()->withCounters($viewer)
            ->with(['user' => fn ($u) => $u->withTrashed()->select('id', 'name', 'avatar_url'), 'images'])
            ->latest('published_at')->latest('id')
            ->paginate(20);
    }

    public function paginateMine(User $user): LengthAwarePaginator
    {
        return Post::where('user_id', $user->id)->withCounters($user)
            ->with(['user:id,name,avatar_url', 'images'])
            ->latest('id')->paginate(20);
    }

    // Công khai: chỉ bài published; bài khác (kể cả của chính mình) → 404, chủ bài xem qua findMine().
    public function findPublished(int $id, ?User $viewer): Post
    {
        return $this->withDetail(Post::published()->withCounters($viewer))->findOrFail($id);
    }

    public function findMine(User $user, int $id): Post
    {
        return $this->withDetail(Post::where('user_id', $user->id)->withCounters($user))->findOrFail($id);
    }

    private function withDetail(Builder $query): Builder
    {
        return $query->with([
            'user' => fn ($u) => $u->withTrashed()->select('id', 'name', 'avatar_url'),
            'images',
            // SP ẩn/xóa mềm/danh mục ẩn → product = null: nguyên liệu hiển thị như chưa liên kết, không vào cart_items.
            'ingredients.product' => fn ($p) => $p->visible()->forCard(),
        ]);
    }

    // ---- Chủ bài ----

    public function create(User $user, array $data): Post
    {
        $uploaded = $this->uploadAll($data['images']);

        try {
            return DB::transaction(function () use ($user, $data, $uploaded) {
                $post = new Post($this->content($data));
                $post->forceFill(['user_id' => $user->id, 'status' => PostStatus::Pending])->save();
                $this->saveIngredients($post, $data['ingredients']);
                $this->saveImages($post, $uploaded, 0);

                return $post;
            });
        } catch (Throwable $e) {
            $this->discardAll(array_column($uploaded, 'public_id'));
            throw $e;
        }
    }

    // Sửa = thay toàn bộ nội dung; bài published/rejected quay về pending để duyệt lại. Bài hidden không sửa được.
    public function update(User $user, int $id, array $data): Post
    {
        $uploaded = $this->uploadAll($data['images'] ?? []);

        try {
            [$post, $removed] = DB::transaction(function () use ($user, $id, $data, $uploaded) {
                $post = $this->lockOwned($user, $id);
                if ($post->status === PostStatus::Hidden) {
                    throw new BusinessException('POST_NOT_EDITABLE', 409);
                }

                $existing = $post->images()->get()->keyBy('id');
                $keep = array_map('intval', $data['keep_image_ids'] ?? []);
                if (array_diff($keep, $existing->keys()->all()) !== []) {
                    throw ValidationException::withMessages(['keep_image_ids' => __('api.posts.image_invalid')]);
                }
                $total = count($keep) + count($uploaded);
                if ($total < 1 || $total > StorePostRequest::MAX_IMAGES) {
                    throw ValidationException::withMessages(['images' => __('api.posts.image_count')]);
                }

                $removed = $existing->except($keep);
                PostImage::whereKey($removed->modelKeys())->delete(); // Eloquent except() đánh lại chỉ số, keys() không phải id
                foreach ($keep as $i => $imageId) {
                    $existing[$imageId]->update(['sort_order' => $i]);
                }
                $this->saveImages($post, $uploaded, count($keep));

                $post->ingredients()->delete();
                $this->saveIngredients($post, $data['ingredients']);

                $post->fill($this->content($data))->forceFill(['status' => PostStatus::Pending, 'reject_reason' => null])->save();

                return [$post, $removed->pluck('public_id')];
            });
        } catch (Throwable $e) {
            $this->discardAll(array_column($uploaded, 'public_id'));
            throw $e;
        }

        $this->discardAll($removed->all());

        return $post;
    }

    // Xóa thật: ảnh/nguyên liệu/thích/bình luận/báo cáo xóa theo FK cascade; ảnh Cloudinary dọn sau commit.
    public function delete(User $user, int $id): void
    {
        $publicIds = DB::transaction(function () use ($user, $id) {
            $post = $this->lockOwned($user, $id);
            $ids = $post->images()->pluck('public_id');
            $post->delete();

            return $ids;
        });

        $this->discardAll($publicIds->all());
    }

    // ---- Admin kiểm duyệt (Admin\PostController, Admin\PostReportController) ----

    public function approve(int $id, User $admin): Post
    {
        return DB::transaction(function () use ($id, $admin) {
            $post = $this->lockInStatus($id, PostStatus::Pending);
            $post->forceFill([
                'status' => PostStatus::Published, 'reject_reason' => null, 'published_at' => now(),
                'moderated_by' => $admin->id, 'moderated_at' => now(),
            ])->save();
            AdminActivityLog::record($admin, AdminAction::PostApproved, 'post', $post->id, null);
            $this->notifications->postModerated($post);

            return $post;
        });
    }

    public function reject(int $id, User $admin, string $reason): Post
    {
        return DB::transaction(function () use ($id, $admin, $reason) {
            $post = $this->lockInStatus($id, PostStatus::Pending);
            $post->forceFill([
                'status' => PostStatus::Rejected, 'reject_reason' => $reason,
                'moderated_by' => $admin->id, 'moderated_at' => now(),
            ])->save();
            AdminActivityLog::record($admin, AdminAction::PostRejected, 'post', $post->id, ['reason' => $reason]);
            $this->notifications->postModerated($post);

            return $post;
        });
    }

    // Ẩn bài đang đăng; mọi báo cáo BÀI (không phải bình luận) đang chờ → content_hidden.
    public function hide(int $id, User $admin, ?int $reportId = null): Post
    {
        return DB::transaction(function () use ($id, $admin, $reportId) {
            $post = $this->lockInStatus($id, PostStatus::Published);
            if ($reportId !== null) {
                $this->lockPendingReport($reportId);
            }
            $post->forceFill(['status' => PostStatus::Hidden, 'moderated_by' => $admin->id, 'moderated_at' => now()])->save();
            PostReport::where('post_id', $post->id)->whereNull('comment_id')->where('status', PostReportStatus::Pending)
                ->update(['status' => PostReportStatus::ContentHidden, 'handled_by' => $admin->id, 'handled_at' => now()]);
            AdminActivityLog::record($admin, AdminAction::PostHidden, 'post', $post->id, $reportId ? ['report_id' => $reportId] : null);

            return $post;
        });
    }

    // Admin xử lý một báo cáo: action hide → ẩn bài hoặc ẩn bình luận tùy đích của báo cáo.
    public function hideByReport(int $reportId, User $admin): void
    {
        $report = PostReport::whereKey($reportId)->first(['id', 'post_id', 'comment_id']) ?? throw new BusinessException('NOT_FOUND', 404);

        if ($report->comment_id === null) {
            $this->hide($report->post_id, $admin, $report->id);

            return;
        }

        // Thứ tự khóa chung với PostInteractionService::report*: post → comment → report.
        DB::transaction(function () use ($report, $admin) {
            Post::whereKey($report->post_id)->lockForUpdate()->firstOrFail();
            $comment = $report->comment()->lockForUpdate()->firstOrFail();
            $this->lockPendingReport($report->id);

            $comment->forceFill(['is_hidden' => true])->save();
            PostReport::where('comment_id', $comment->id)->where('status', PostReportStatus::Pending)
                ->update(['status' => PostReportStatus::ContentHidden, 'handled_by' => $admin->id, 'handled_at' => now()]);
            // Không ghi nội dung bình luận vào nhật ký (giống review.hidden).
            AdminActivityLog::record($admin, AdminAction::PostCommentHidden, 'post_comment', $comment->id, ['post_id' => $report->post_id, 'report_id' => $report->id]);
        });
    }

    public function dismissReport(int $reportId, User $admin): void
    {
        DB::transaction(function () use ($reportId, $admin) {
            $this->lockPendingReport($reportId)
                ->forceFill(['status' => PostReportStatus::Dismissed, 'handled_by' => $admin->id, 'handled_at' => now()])->save();
        });
    }

    // ---- Nội bộ ----

    // Bài của người khác trả 404 như không tồn tại (không lộ bài chưa đăng).
    private function lockOwned(User $user, int $id): Post
    {
        return Post::whereKey($id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
    }

    private function lockInStatus(int $id, PostStatus $expected): Post
    {
        $post = Post::whereKey($id)->lockForUpdate()->firstOrFail();
        if ($post->status !== $expected) {
            throw new BusinessException('INVALID_TRANSITION', 409);
        }

        return $post;
    }

    private function lockPendingReport(int $reportId): PostReport
    {
        $report = PostReport::whereKey($reportId)->lockForUpdate()->firstOrFail();
        if ($report->status !== PostReportStatus::Pending) {
            throw new BusinessException('INVALID_TRANSITION', 409);
        }

        return $report;
    }

    private function content(array $data): array
    {
        return [
            'title' => $data['title'],
            'description' => $data['description'],
            'cook_minutes' => (int) $data['cook_minutes'],
            'servings' => (int) $data['servings'],
            'steps' => array_values($data['steps']),
        ];
    }

    private function saveIngredients(Post $post, array $ingredients): void
    {
        foreach (array_values($ingredients) as $i => $row) {
            $post->ingredients()->create([
                'name' => $row['name'],
                'amount' => $row['amount'],
                'product_id' => isset($row['product_id']) ? (int) $row['product_id'] : null,
                'sort_order' => $i,
            ]);
        }
    }

    /** @param array<int, array{url: string, public_id: string}> $uploaded */
    private function saveImages(Post $post, array $uploaded, int $offset): void
    {
        foreach ($uploaded as $i => $img) {
            $post->images()->create(['url' => $img['url'], 'public_id' => $img['public_id'], 'sort_order' => $offset + $i]);
        }
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @return array<int, array{url: string, public_id: string, bytes: int}>
     */
    private function uploadAll(array $files): array
    {
        $uploaded = [];
        try {
            foreach (array_values($files) as $file) {
                $uploaded[] = $this->cloudinary->upload($file, self::CLOUDINARY_FOLDER);
            }
        } catch (Throwable $e) {
            $this->discardAll(array_column($uploaded, 'public_id'));
            throw $e;
        }

        return $uploaded;
    }

    /** @param iterable<string> $publicIds */
    private function discardAll(iterable $publicIds): void
    {
        foreach ($publicIds as $publicId) {
            $this->cloudinary->discard($publicId);
        }
    }
}
