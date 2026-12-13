<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateOwnProfileRequest;
use App\Http\Requests\Api\V1\Me\UpdateAvatarRequest;
use App\Services\Account\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Trang "Thông tin cá nhân" của Admin/Staff đang đăng nhập. Dùng lại AccountService như /me.
class ProfileController extends Controller
{
    public function __construct(private readonly AccountService $account) {}

    public function show(Request $request): View
    {
        return view('admin.profile.show', ['user' => $request->user()]);
    }

    public function update(UpdateOwnProfileRequest $request): RedirectResponse
    {
        $this->account->updateProfile($request->user(), $request->safe()->only(['birth_date', 'personal_address']));

        return redirect()->route('admin.profile.show')->with('status', __('api.me.updated'));
    }

    // Upload lỗi (Cloudinary chưa cấu hình/ngắt kết nối) giữ nguyên ảnh cũ: AccountService chỉ ghi DB sau khi upload xong.
    public function avatar(UpdateAvatarRequest $request): RedirectResponse
    {
        try {
            $this->account->updateAvatar($request->user(), $request->file('avatar'));
        } catch (BusinessException $e) {
            return back()->withErrors(['avatar' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return redirect()->route('admin.profile.show')->with('status', __('api.me.avatar_updated'));
    }
}
