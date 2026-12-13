{{-- Khung trang đăng nhập/quên/đặt mật khẩu. Dùng token màu của admin.layout nên theo Sáng/Tối. --}}
<style>
    .login-wrap { min-height: 100vh; display: grid; place-items: center; padding: 24px 16px; }
    .login-card { width: 100%; max-width: 420px; padding: 32px 28px; }
    .login-brand { display: flex; align-items: center; gap: 12px; margin: 0 0 20px; }
    .login-mark { display: inline-flex; align-items: center; justify-content: center; width: 44px; height: 44px; border-radius: 12px; background: var(--accent); color: var(--on-accent); font-size: 22px; font-weight: 800; flex: none; }
    .login-brand h1 { margin: 0; font-size: 20px; }
    .login-brand p { margin: 2px 0 0; font-size: 14px; }
    .login-card label:first-of-type { margin-top: 0; }
    .login-card input:focus-visible { border-color: var(--accent); }
    .login-card input[aria-invalid=true] { border-width: 2px; }
    .login-card .error { margin-top: 6px; }
    .login-card button[type=submit] { width: 100%; margin-top: 24px; min-height: 48px; }
    .login-foot { margin: 16px 0 0; font-size: 13px; text-align: center; }
    /* Chỉ link phụ của trang xác thực: không gạch chân; hover đổi màu, focus dùng viền focus chung của layout. */
    .login-foot a { font-weight: 600; text-decoration: none; border-radius: 4px; }
    .login-foot a:hover { color: var(--text-strong); }
    .login-foot-end { text-align: right; }
    @media (max-width: 480px) { .login-card { padding: 24px 18px; } }
</style>
