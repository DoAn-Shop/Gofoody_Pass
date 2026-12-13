<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PostReportStatus;
use App\Enums\PostStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\Community\PostService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// Kiểm duyệt bài cộng đồng, staff + admin. Chuyển trạng thái nằm ở PostService (khóa dòng, nhật ký, thông báo).
class PostController extends Controller
{
    public function __construct(private readonly PostService $posts) {}

    public function index(Request $request): View
    {
        // Giá trị lọc lạ → bỏ qua (xem tất cả), không lỗi.
        $status = PostStatus::tryFrom((string) $request->query('status'));

        return view('admin.posts.index', [
            'posts' => Post::with(['user' => fn ($q) => $q->withTrashed()->select('id', 'name')])
                ->withCount(['reports as pending_report_count' => fn ($q) => $q->where('status', PostReportStatus::Pending)])
                ->when($status, fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(20)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function show(int $id): View
    {
        $users = fn ($q) => $q->withTrashed()->select('id', 'name');

        return view('admin.posts.show', [
            'post' => Post::with([
                'user' => $users, 'moderatedBy' => $users, 'images',
                'ingredients.product' => fn ($q) => $q->withTrashed()->select('id', 'name_vi'),
                'comments' => fn ($q) => $q->latest('id')->limit(50),
                'comments.user' => $users,
            ])->withCount('likes')->findOrFail($id),
        ]);
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        return $this->attempt(fn () => $this->posts->approve($id, $request->user()), __('api.posts.approved'));
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        $reason = $request->validate(
            ['reject_reason' => ['required', 'string', 'max:500']], [], ['reject_reason' => 'lý do từ chối'],
        )['reject_reason'];

        return $this->attempt(fn () => $this->posts->reject($id, $request->user(), $reason), __('api.posts.rejected'));
    }

    public function hide(Request $request, int $id): RedirectResponse
    {
        return $this->attempt(fn () => $this->posts->hide($id, $request->user()), __('api.posts.hidden'));
    }

    private function attempt(Closure $run, string $message): RedirectResponse
    {
        try {
            $run();
        } catch (BusinessException $e) {
            // Trạng thái đã đổi (INVALID_TRANSITION 409): quay lại kèm lỗi.
            return back()->withErrors(['post' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return back()->with('status', $message);
    }
}
