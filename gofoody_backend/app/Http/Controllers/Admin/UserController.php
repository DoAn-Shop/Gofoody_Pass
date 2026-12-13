<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Enums\VipTier;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Requests\Admin\UserIndexRequest;
use App\Models\User;
use App\Services\Account\AccountCleanupService;
use App\Services\Account\AdminUserService;
use App\Services\Auth\AccountLinkService;
use App\Services\Settings\SettingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// Tài khoản trên web quản trị, chỉ admin (route role:admin, kể cả GET).
class UserController extends Controller
{
    public function __construct(private readonly AdminUserService $users) {}

    public function index(UserIndexRequest $request, SettingService $settings): View
    {
        $filters = $request->validated();
        // Thiếu ngưỡng nào → null, cột hạng báo "chưa cấu hình" thay vì 500.
        $values = $settings->adminValues();
        $vipThresholds = ['dong' => 0];
        foreach (VipTier::SETTING_KEYS as $tier => $key) {
            $vipThresholds[$tier] = $values[$key];
        }

        return view('admin.users.index', [
            'users' => $this->users->paginate($filters),
            'filters' => $filters,
            'vipThresholds' => in_array(null, $vipThresholds, true) ? null : $vipThresholds,
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create');
    }

    public function store(StoreUserRequest $request, AccountLinkService $links): RedirectResponse
    {
        $user = $this->users->create($request->validated(), $request->user());
        if (! $request->boolean('invite')) {
            return redirect()->route('admin.users.index')->with('status', __('api.user.created', ['name' => $user->name, 'role' => $user->role->label()]));
        }

        // Gửi lỗi vẫn giữ tài khoản (chưa đăng nhập được) và báo rõ để admin bấm gửi lại; không báo "đã gửi".
        return $links->sendInvitation($user)
            ? redirect()->route('admin.users.index')->with('status', __('api.user.invited', ['email' => $user->email]))
            : redirect()->route('admin.users.index')->withErrors(['user' => __('api.user.invite_failed', ['name' => $user->name])])->with('error_code', 'MAIL_SEND_FAILED');
    }

    // Gửi lại lời mời cho tài khoản còn chờ kích hoạt.
    public function invite(Request $request, int $user, AccountLinkService $links): RedirectResponse
    {
        try {
            $account = $this->users->resendInvitation($user, $request->user());
        } catch (BusinessException $e) {
            return back()->withErrors(['user' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return $links->sendInvitation($account)
            ? back()->with('status', __('api.user.invited', ['email' => $account->email]))
            : back()->withErrors(['user' => __('api.user.invite_resend_failed', ['email' => $account->email])])->with('error_code', 'MAIL_SEND_FAILED');
    }

    // Chỉ nhân viên/shipper khác chính mình; service kiểm lại khi lưu.
    public function edit(Request $request, int $user): View
    {
        $account = User::findOrFail($user);
        abort_if($account->id === $request->user()->id || ! in_array($account->role, [UserRole::Staff, UserRole::Shipper], true), 403, __('api.user.not_editable'));

        return view('admin.users.edit', ['account' => $account]);
    }

    public function update(UpdateUserRequest $request, int $user): RedirectResponse
    {
        try {
            $updated = $this->users->update($user, $request->validated(), $request->user());
        } catch (BusinessException $e) {
            return back()->withInput()->withErrors(['user' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return redirect()->route('admin.users.index')
            ->with('status', $updated ? __('api.user.updated', ['name' => $updated->name]) : __('api.user.unchanged'));
    }

    public function lock(Request $request, int $user): RedirectResponse
    {
        try {
            $locked = $this->users->lock($user, $request->user());
        } catch (BusinessException $e) {
            return back()->withErrors(['user' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return back()->with('status', __('api.user.locked', ['name' => $locked->name]));
    }

    public function unlock(Request $request, int $user): RedirectResponse
    {
        try {
            $unlocked = $this->users->unlock($user, $request->user());
        } catch (BusinessException $e) {
            return back()->withErrors(['user' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return back()->with('status', __('api.user.unlocked', ['name' => $unlocked->name]));
    }

    // Xóa vật lý; dọn Cloudinary/Firebase chỉ chạy SAU commit. Thông báo chỉ nói tài khoản đã xóa, không nói gì về dọn dẹp;
    // việc dọn lỗi vẫn lưu trong account_cleanup_tasks + log `integrations` và được lịch `accounts:cleanup-retry --auto` thử lại.
    public function destroy(Request $request, int $user, AccountCleanupService $cleanup): RedirectResponse
    {
        try {
            $deleted = $this->users->delete($user, $request->user());
        } catch (BusinessException $e) {
            return back()->withErrors(['user' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        $cleanup->run($deleted['cleanup_task_ids']);

        return back()->with('status', __('api.user.deleted', ['name' => $deleted['name']]));
    }

    // Admin thử lại tay mọi việc dọn dữ liệu ngoài còn dang dở, kể cả việc đã hết lượt tự động (lịch: `accounts:cleanup-retry --auto`).
    // Không có nút trên trang Tài khoản; route giữ làm điểm bảo trì (chỉ Admin, throttle), tương đương `php artisan accounts:cleanup-retry`.
    public function retryCleanup(AccountCleanupService $cleanup): RedirectResponse
    {
        $result = $cleanup->run();

        return back()->with('status', $result['busy'] ? __('api.user.cleanup_busy') : __('api.user.cleanup_retried', $result));
    }
}
