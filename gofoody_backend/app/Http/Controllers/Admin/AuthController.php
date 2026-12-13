<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use App\Services\Auth\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

// Đăng nhập web quản trị bằng session. Không có "ghi nhớ đăng nhập".
class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function showLogin(): View
    {
        return view('admin.auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        try {
            $user = $this->auth->loginAdmin($request->validated('login'), $request->validated('password'));
        } catch (BusinessException $e) {
            return back()->withErrors(['login' => $e->getMessage()])->onlyInput('login');
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate(); // đổi mã phiên, chống session fixation

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
