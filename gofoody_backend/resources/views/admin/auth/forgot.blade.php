@extends('admin.layout')

@section('title', 'Quên mật khẩu')

{{-- Chỉ Admin/Staff. Luôn hiện cùng một thông báo dù email có hay không (không lộ tài khoản). --}}
@push('head')
@include('admin.auth._styles')
@endpush

@section('content')
<main class="login-wrap">
    <form method="POST" action="{{ route('admin.password.email') }}" class="card login-card" novalidate data-testid="forgot-form">
        @csrf
        <div class="login-brand">
            <span class="login-mark" aria-hidden="true">G</span>
            <div>
                <h1>Quên mật khẩu</h1>
                <p class="muted">Nhập email tài khoản quản trị để nhận liên kết đặt lại.</p>
            </div>
        </div>

        @if (session('status'))
            <div class="flash flash-ok" role="status" data-testid="flash-status"><p>{{ session('status') }}</p></div>
        @endif

        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="email" maxlength="150" required autofocus
               @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        @error('email')
            <p class="error" id="email-error" role="alert">{{ $message }}</p>
        @enderror

        <button type="submit">Gửi liên kết</button>
        <p class="login-foot"><a href="{{ route('admin.login') }}">Quay lại đăng nhập</a></p>
    </form>
</main>
<script>
    document.querySelector('form').addEventListener('submit', function () {
        const button = this.querySelector('button[type=submit]');
        button.disabled = true;
        button.textContent = 'Đang gửi…';
    });
</script>
@endsection
