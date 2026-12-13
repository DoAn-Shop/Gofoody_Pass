@extends('admin.layout')

@section('title', 'Đăng nhập')

{{-- Khung đăng nhập riêng cho Admin/Staff; không còn bộ chọn giao diện (trang dùng giao diện đã lưu trên trình duyệt, mặc định Sáng). --}}
@push('head')
@include('admin.auth._styles')
@endpush

@section('content')
<main class="login-wrap">
    <form method="POST" action="{{ route('admin.login.attempt') }}" class="card login-card" novalidate>
        @csrf
        <div class="login-brand">
            <span class="login-mark" aria-hidden="true">G</span>
            <div>
                <h1>GoFoody – Quản trị</h1>
                <p class="muted">Dành cho nhân viên và quản trị viên cửa hàng.</p>
            </div>
        </div>

        @if (session('status'))
            <div class="flash flash-ok" role="status" data-testid="flash-status"><p>{{ session('status') }}</p></div>
        @endif

        <label for="login">Email hoặc số điện thoại</label>
        <input type="text" id="login" name="login" value="{{ old('login') }}" autocomplete="username" required autofocus
               @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
        @error('login')
            <p class="error" id="login-error" role="alert">{{ $message }}</p>
        @enderror

        <label for="password">Mật khẩu</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required
               @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
        @error('password')
            <p class="error" id="password-error" role="alert">{{ $message }}</p>
        @enderror

        <button type="submit">Đăng nhập</button>
        {{-- Quên mật khẩu qua liên kết email (Admin/Staff). --}}
        <p class="login-foot login-foot-end"><a href="{{ route('admin.password.request') }}" data-testid="forgot-password-link">Quên mật khẩu?</a></p>
    </form>
</main>
<script>
    // Chặn bấm nhiều lần: mỗi lần gửi đều tốn một lượt của limiter login.
    document.querySelector('form').addEventListener('submit', function () {
        const button = this.querySelector('button[type=submit]');
        button.disabled = true;
        button.textContent = 'Đang đăng nhập…';
    });
</script>
@endsection
