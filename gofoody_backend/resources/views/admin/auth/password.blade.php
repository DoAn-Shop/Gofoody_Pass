@extends('admin.layout')

@php
    $invite = $purpose === \App\Services\Auth\AccountLinkService::INVITE;
    $heading = $invite ? 'Thiết lập mật khẩu' : 'Đặt lại mật khẩu';
@endphp

@section('title', $heading)

{{-- Đặt lại mật khẩu hoặc nhận lời mời. URL chứa chữ ký: không gửi Referer ra ngoài. Không nêu lý do liên kết hỏng (sai/hết hạn/đã dùng/bị khóa). --}}
@push('head')
<meta name="referrer" content="no-referrer">
@include('admin.auth._styles')
@endpush

@section('content')
<main class="login-wrap">
    <div class="card login-card">
        <div class="login-brand">
            <span class="login-mark" aria-hidden="true">G</span>
            <div>
                <h1>{{ $heading }}</h1>
                @if ($account)<p class="muted">{{ $account->email }}</p>@endif
            </div>
        </div>

        @if (! $account)
            <div class="flash flash-error" role="alert" data-testid="link-invalid">
                <p>Liên kết không hợp lệ hoặc đã hết hạn.</p>
            </div>
            <p class="muted">{{ $invite ? 'Hãy liên hệ quản trị viên để được gửi lại lời mời.' : 'Bạn có thể yêu cầu một liên kết mới.' }}</p>
            <p class="login-foot">
                @if ($invite)
                    <a href="{{ route('admin.login') }}">Về trang đăng nhập</a>
                @else
                    <a href="{{ route('admin.password.request') }}">Gửi lại liên kết</a>
                @endif
            </p>
        @elseif ($done)
            <div class="flash flash-ok" role="status" data-testid="password-done">
                <p>Đã đặt mật khẩu. Hãy mở app GoFoody để đăng nhập tài khoản shipper.</p>
            </div>
        @else
            <form method="POST" action="{{ request()->fullUrl() }}" novalidate data-testid="password-form">
                @csrf
                <label for="password">Mật khẩu mới</label>
                <input type="password" id="password" name="password" autocomplete="new-password" required autofocus aria-describedby="password-hint @error('password') password-error @enderror"
                       @error('password') aria-invalid="true" @enderror>
                <p class="muted" id="password-hint" style="margin: 6px 0 0; font-size: 13px;">Ít nhất 8 ký tự, gồm cả chữ và số.</p>
                @error('password')
                    <p class="error" id="password-error" role="alert">{{ $message }}</p>
                @enderror

                <label for="password_confirmation">Nhập lại mật khẩu</label>
                <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required>

                <button type="submit">{{ $invite ? 'Kích hoạt tài khoản' : 'Đặt mật khẩu' }}</button>
            </form>
            <script>
                document.querySelector('[data-testid=password-form]').addEventListener('submit', function () {
                    const button = this.querySelector('button[type=submit]');
                    button.disabled = true;
                    button.textContent = 'Đang lưu…';
                });
            </script>
        @endif
    </div>
</main>
@endsection
