@extends('admin.layout')

@section('title', 'Quên mật khẩu')

@push('head')
@include('admin.auth._styles')
@endpush

@section('content')
<div class="login-split">
@include('admin.auth._brand')
<main class="login-main">
    <form method="POST" action="{{ route('admin.password.email') }}" class="login-card" novalidate data-testid="forgot-form">
        @csrf
        <div class="login-head">
            <h1>Quên mật khẩu</h1>
            <p class="muted">Nhập email tài khoản quản trị để nhận liên kết đặt lại.</p>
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
</div>
<script>
    document.querySelector('form').addEventListener('submit', function () {
        const button = this.querySelector('button[type=submit]');
        button.disabled = true;
        button.textContent = 'Đang gửi…';
    });
</script>
@endsection
