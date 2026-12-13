<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PostReportStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\PostReport;
use App\Services\Community\PostService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Báo cáo bài/bình luận cộng đồng, staff + admin. Cùng mẫu ReviewReportController: bỏ qua hoặc ẩn nội dung, không xóa.
class PostReportController extends Controller
{
    public function __construct(private readonly PostService $posts) {}

    public function index(Request $request): View
    {
        $status = PostReportStatus::tryFrom((string) $request->query('status'));
        $target = in_array($request->query('target'), ['post', 'comment'], true) ? $request->query('target') : null;
        $users = fn ($q) => $q->withTrashed()->select('id', 'name');

        return view('admin.post-reports.index', [
            'reports' => PostReport::with(['post:id,title,status,user_id', 'post.user' => $users, 'comment.user' => $users, 'reporter' => $users, 'handledBy' => $users])
                ->when($status, fn ($q) => $q->where('status', $status))
                ->when($target === 'post', fn ($q) => $q->whereNull('comment_id'))
                ->when($target === 'comment', fn ($q) => $q->whereNotNull('comment_id'))
                ->latest('id')->paginate(20)->withQueryString(),
            'status' => $status,
            'target' => $target,
        ]);
    }

    // PATCH /admin/post-reports/{id} {action: dismiss|hide}. hide = ẩn bài (báo cáo bài) hoặc ẩn bình luận (báo cáo bình luận).
    public function update(Request $request, int $id): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', 'string', Rule::in(['dismiss', 'hide'])]], [], ['action' => 'thao tác'])['action'];

        try {
            $action === 'hide'
                ? $this->posts->hideByReport($id, $request->user())
                : $this->posts->dismissReport($id, $request->user());
        } catch (BusinessException $e) {
            return back()->withErrors(['report' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return back()->with('status', __($action === 'hide' ? 'api.posts.report_hidden' : 'api.posts.report_dismissed'));
    }
}
