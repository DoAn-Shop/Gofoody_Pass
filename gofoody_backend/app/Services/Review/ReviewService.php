<?php

namespace App\Services\Review;

use App\Enums\AdminAction;
use App\Enums\ReviewReportStatus;
use App\Exceptions\BusinessException;
use App\Models\AdminActivityLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

// Đánh giá sản phẩm và báo cáo đánh giá. Thứ tự khóa cố định: products → reviews → review_reports.
// avg_rating/review_count luôn tính lại từ các review chưa ẩn, không cộng dồn.
class ReviewService
{
    public const PER_PAGE = 10;

    // Danh sách công khai: SP phải còn hiển thị như GET /products/{id}, bỏ review bị ẩn.
    public function paginateForProduct(int $productId): LengthAwarePaginator
    {
        Product::visible()->findOrFail($productId);

        return Review::where('product_id', $productId)->where('is_hidden', false)
            ->with(['user' => fn ($q) => $q->withTrashed()->select('id', 'name')])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    // Số đánh giá theo từng mức 5→1, cùng bộ lọc với recalculate() nên tổng = review_count. Khóa số nguyên → JSON object {"5":n,...,"1":n}.
    public function breakdown(int $productId): array
    {
        $counts = Review::where('product_id', $productId)->where('is_hidden', false)
            ->groupBy('rating')->selectRaw('rating, COUNT(*) AS c')->pluck('c', 'rating');

        $result = [];
        foreach ([5, 4, 3, 2, 1] as $star) {
            $result[$star] = (int) ($counts[$star] ?? 0);
        }

        return $result;
    }

    public function create(User $user, array $data): Review
    {
        // Mọi trường hợp không đủ quyền (không tồn tại, không thuộc khách, đơn chưa giao) cùng một lỗi: không dò được dòng đơn của người khác.
        $item = OrderItem::whereKey($data['order_item_id'])
            ->whereHas('order', fn (Builder $o) => $o->where('user_id', $user->id)->whereIn('status', Order::REVIEWABLE))
            ->first() ?? throw new BusinessException('REVIEW_NOT_ALLOWED', 403);

        try {
            return DB::transaction(function () use ($user, $item, $data) {
                $this->lockProduct($item->product_id);
                if (Review::where('order_item_id', $item->id)->exists()) {
                    throw new BusinessException('ALREADY_REVIEWED', 409);
                }

                $review = $user->reviews()->create([
                    'product_id' => $item->product_id,
                    'order_item_id' => $item->id,
                    'rating' => $data['rating'],
                    'comment' => $data['comment'] ?? null,
                ]);
                $this->recalculate($item->product_id);

                return $review;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException('ALREADY_REVIEWED', 409); // dự phòng nếu khóa không chặn được (UNIQUE order_item_id)
        }
    }

    public function update(User $user, int $id, array $data): Review
    {
        $productId = $user->reviews()->whereKey($id)->value('product_id') ?? throw new BusinessException('NOT_FOUND', 404);

        return DB::transaction(function () use ($user, $id, $productId, $data) {
            $this->lockProduct($productId);
            $review = $user->reviews()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($review->is_hidden) {
                throw new BusinessException('REVIEW_NOT_ALLOWED', 403); // đã bị Admin ẩn thì không sửa, không tự khôi phục
            }

            $review->update(['rating' => $data['rating'], 'comment' => $data['comment'] ?? null, 'edited_at' => now()]);
            $this->recalculate($productId);

            return $review;
        });
    }

    public function report(User $user, int $reviewId, array $data): ReviewReport
    {
        // product_id không đổi sau khi tạo nên đọc trước để khóa đúng thứ tự; is_hidden chỉ tin sau khi đã khóa.
        $productId = Review::whereKey($reviewId)->value('product_id') ?? throw new BusinessException('NOT_FOUND', 404);

        try {
            return DB::transaction(function () use ($user, $reviewId, $productId, $data) {
                // Cùng khóa SP với hideByReport: Admin ẩn trước → is_hidden=true ở đây; báo cáo trước → Admin ẩn sau thấy report pending này.
                $this->lockProduct($productId);
                $review = Review::whereKey($reviewId)->lockForUpdate()->firstOrFail();
                if ($review->is_hidden) {
                    throw new BusinessException('NOT_FOUND', 404); // review bị ẩn coi như không tồn tại với khách
                }
                if ($review->user_id === $user->id) {
                    throw new BusinessException('FORBIDDEN', 403);
                }

                return $review->reports()->create([
                    'reporter_id' => $user->id,
                    'reason' => $data['reason'],
                    'detail' => $data['detail'] ?? null,
                    'status' => ReviewReportStatus::Pending,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException('ALREADY_REPORTED', 409); // UNIQUE(review_id, reporter_id)
        }
    }

    // Admin ẩn toàn bộ review, mọi báo cáo pending của review đó → comment_hidden.
    public function hideByReport(int $reportId, User $admin): ReviewReport
    {
        // review_id, product_id không đổi sau khi tạo (FK không cascade) nên đọc trước; trạng thái chỉ tin sau khi khóa.
        $reviewId = ReviewReport::whereKey($reportId)->value('review_id') ?? throw new BusinessException('NOT_FOUND', 404);
        $productId = Review::whereKey($reviewId)->value('product_id') ?? throw new BusinessException('NOT_FOUND', 404);

        return DB::transaction(function () use ($reportId, $reviewId, $productId, $admin) {
            $this->lockProduct($productId);
            $review = Review::whereKey($reviewId)->lockForUpdate()->firstOrFail();
            $report = $this->lockPendingReport($reportId);

            $review->update(['is_hidden' => true]);
            ReviewReport::where('review_id', $review->id)->where('status', ReviewReportStatus::Pending)
                ->update(['status' => ReviewReportStatus::CommentHidden, 'handled_by' => $admin->id, 'handled_at' => now()]);
            $this->recalculate($productId);
            // Không ghi nội dung bình luận.
            AdminActivityLog::record($admin, AdminAction::ReviewHidden, 'review', $review->id, ['report_id' => $reportId, 'product_id' => $productId]);

            return $report->refresh();
        });
    }

    // Bỏ qua đúng một báo cáo, review giữ nguyên. Chỉ giữ một khóa (report) nên không tạo vòng chờ với luồng khác.
    public function dismissReport(int $reportId, User $admin): ReviewReport
    {
        return DB::transaction(function () use ($reportId, $admin) {
            $report = $this->lockPendingReport($reportId);
            $report->update(['status' => ReviewReportStatus::Dismissed, 'handled_by' => $admin->id, 'handled_at' => now()]);

            return $report;
        });
    }

    private function lockPendingReport(int $reportId): ReviewReport
    {
        $report = ReviewReport::whereKey($reportId)->lockForUpdate()->firstOrFail();
        if ($report->status !== ReviewReportStatus::Pending) {
            throw new BusinessException('INVALID_TRANSITION', 409);
        }

        return $report;
    }

    // SP đã ẩn/xóa mềm vẫn khóa được: review gắn với lịch sử mua hàng, không với trạng thái bán.
    private function lockProduct(int $productId): void
    {
        Product::withTrashed()->whereKey($productId)->lockForUpdate()->firstOrFail();
    }

    private function recalculate(int $productId): void
    {
        $agg = Review::where('product_id', $productId)->where('is_hidden', false)
            ->selectRaw('COUNT(*) AS c, AVG(rating) AS a')->first();

        // toBase: không chạm updated_at của sản phẩm.
        Product::withTrashed()->whereKey($productId)->toBase()->update([
            'review_count' => (int) $agg->c,
            'avg_rating' => $agg->c > 0 ? round((float) $agg->a, 1) : 0,
        ]);
    }
}
