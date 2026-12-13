<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReviewReportStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewReportIndexRequest;
use App\Models\ReviewReport;
use App\Services\Review\ReviewService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Báo cáo đánh giá phía admin: xem/lọc báo cáo đánh giá, bỏ qua báo cáo hoặc ẩn đánh giá. Không xóa review hay lịch sử báo cáo.
class ReviewReportController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    public function index(ReviewReportIndexRequest $request): View
    {
        $status = ReviewReportStatus::tryFrom((string) $request->validated('status'));
        // Sản phẩm/người dùng đã xóa mềm vẫn hiện tên để admin đối chiếu; người dùng chỉ lấy id + tên.
        $users = fn ($q) => $q->withTrashed()->select('id', 'name');

        return view('admin.review-reports.index', [
            'reports' => ReviewReport::with([
                'review.product' => fn ($q) => $q->withTrashed(),
                'review.user' => $users,
                'reporter' => $users,
                'handledBy' => $users,
            ])
                ->when($status, fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(20)->withQueryString(),
            'status' => $status,
        ]);
    }

    // PATCH /admin/review-reports/{report} {action: dismiss|hide}. Người xử lý luôn là user đang đăng nhập.
    public function update(Request $request, ReviewReport $report): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', 'string', Rule::in(['dismiss', 'hide'])]], [], ['action' => 'thao tác'])['action'];

        return $action === 'hide'
            ? $this->attempt(fn () => $this->reviews->hideByReport($report->id, $request->user()), __('api.review.hidden'))
            : $this->attempt(fn () => $this->reviews->dismissReport($report->id, $request->user()), __('api.review.dismissed'));
    }

    private function attempt(Closure $run, string $message): RedirectResponse
    {
        try {
            $run();
        } catch (BusinessException $e) {
            // Báo cáo đã xử lý (INVALID_TRANSITION 409) hoặc review không còn: về danh sách kèm lỗi.
            return back()->withErrors(['review' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return back()->with('status', $message);
    }
}
