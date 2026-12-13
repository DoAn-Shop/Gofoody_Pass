<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SetPasswordRequest;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Services\Auth\AccountLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Quên mật khẩu web quản trị (Admin/Staff) và người được mời (Staff/Shipper) tự đặt mật khẩu.
// Liên kết sai/hết hạn/đã dùng/tài khoản bị khóa đều hiện cùng một thông báo, không nói lý do cụ thể.
class AccountLinkController extends Controller
{
    public function __construct(private readonly AccountLinkService $links) {}

    public function showForgot(): View
    {
        return view('admin.auth.forgot');
    }

    // Luôn cùng một câu trả lời, có hay không có tài khoản (không lộ email nào tồn tại).
    public function sendResetLink(ForgotPasswordRequest $request): RedirectResponse
    {
        $this->links->sendResetLink($request->validated('email'));

        return redirect()->route('admin.password.request')->with('status', __('api.account_link.sent'));
    }

    public function showReset(Request $request, int $user): View
    {
        return $this->form($request, $user, AccountLinkService::RESET);
    }

    public function reset(SetPasswordRequest $request, int $user): RedirectResponse|View
    {
        return $this->complete($request, $user, AccountLinkService::RESET);
    }

    public function showInvitation(Request $request, int $user): View
    {
        return $this->form($request, $user, AccountLinkService::INVITE);
    }

    public function acceptInvitation(SetPasswordRequest $request, int $user): RedirectResponse|View
    {
        return $this->complete($request, $user, AccountLinkService::INVITE);
    }

    private function form(Request $request, int $id, string $purpose): View
    {
        // absolute: false khớp AccountLinkService::url() (ký đường dẫn tương đối, host lấy từ APP_URL).
        $account = $request->hasValidSignature(false) ? $this->links->find($id, (string) $request->query('fp'), $purpose) : null;

        return view('admin.auth.password', ['purpose' => $purpose, 'account' => $account, 'done' => false]);
    }

    private function complete(SetPasswordRequest $request, int $id, string $purpose): RedirectResponse|View
    {
        $account = $request->hasValidSignature(false)
            ? $this->links->complete($id, (string) $request->query('fp'), $purpose, $request->validated('password'))
            : null;
        if (! $account) {
            return view('admin.auth.password', ['purpose' => $purpose, 'account' => null, 'done' => false]);
        }
        // Shipper không đăng nhập web quản trị: báo mở app.
        if ($account->role === UserRole::Shipper) {
            return view('admin.auth.password', ['purpose' => $purpose, 'account' => $account, 'done' => true]);
        }

        return redirect()->route('admin.login')->with('status', __('api.account_link.done'));
    }
}
