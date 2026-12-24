@extends('admin.layout')

@section('title', 'Đăng nhập')

@push('head')
@include('admin.auth._styles')
@endpush

@section('content')
<div class="login-split">
@include('admin.auth._brand')
<main class="login-main">
    <form method="POST" action="{{ route('admin.login.attempt') }}" class="login-card" novalidate>
        @csrf
        <div class="login-head"><h1>Đăng nhập</h1></div>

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

        <p class="login-foot"><a href="{{ route('admin.password.request') }}" data-testid="forgot-password-link">Quên mật khẩu?</a></p>
    </form>
</main>
</div>
<script>
    // Chặn bấm nhiều lần: mỗi lần gửi đều tốn một lượt của limiter login.
    document.querySelector('form').addEventListener('submit', function () {
        const button = this.querySelector('button[type=submit]');
        button.disabled = true;
        button.textContent = 'Đang đăng nhập…';
    });
</script>
@endsection
