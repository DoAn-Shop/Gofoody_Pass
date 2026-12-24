@extends('admin.layout')

@section('title', 'Tạo tài khoản')

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.users.index'])</p>
            <h1>Tạo tài khoản nhân viên/shipper</h1>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.users.store') }}" data-testid="user-create-form" data-once>
        @csrf
        <div class="cols cols-even">
            <div>
                <section class="card">
                    <h2>Thông tin tài khoản</h2>
                    <div class="form-grid">
                        <div>
                            <label for="role">Vai trò *</label>
                            <select id="role" name="role" required @error('role') aria-invalid="true" aria-describedby="role-error" @enderror>
                                <option value="staff" @selected(old('role') === 'staff')>Nhân viên</option>
                                <option value="shipper" @selected(old('role') === 'shipper')>Shipper</option>
                            </select>
                            @error('role')<p class="error" id="role-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="name">Họ tên *</label>
                            <input type="text" id="name" name="name" value="{{ old('name') }}" minlength="2" maxlength="100" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                            @error('name')<p class="error" id="name-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="email">Email *</label>
                            <input type="email" id="email" name="email" value="{{ old('email') }}" maxlength="150" required autocomplete="off" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                            @error('email')<p class="error" id="email-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="phone">Số điện thoại *</label>
                            <input type="tel" id="phone" name="phone" value="{{ old('phone') }}" pattern="0[0-9]{9}" maxlength="10" required aria-describedby="phone-hint @error('phone') phone-error @enderror" @error('phone') aria-invalid="true" @enderror>
                            <p class="muted" id="phone-hint">10 chữ số, bắt đầu bằng 0.</p>
                            @error('phone')<p class="error" id="phone-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>
            </div>
            <div>
                <section class="card">
                    <h2>Đăng nhập</h2>
                    <div class="form-grid">
                        <div class="field-wide">
                            <label class="check">
                                <input type="checkbox" name="invite" value="1" id="invite" data-invite @checked(old('invite')) data-testid="user-invite-toggle">
                                Gửi lời mời qua email (người dùng tự đặt mật khẩu, liên kết có hạn 24 giờ)
                            </label>
                        </div>
                        <div data-password-field>
                            <label for="password">Mật khẩu ban đầu *</label>
                            <input type="password" id="password" name="password" minlength="8" required autocomplete="new-password" aria-describedby="password-hint @error('password') password-error @enderror" @error('password') aria-invalid="true" @enderror>
                            <p class="muted" id="password-hint">Ít nhất 8 ký tự, có cả chữ và số.</p>
                            @error('password')<p class="error" id="password-error">{{ $message }}</p>@enderror
                        </div>
                        <div data-password-field>
                            <label for="password_confirmation">Nhập lại mật khẩu *</label>
                            <input type="password" id="password_confirmation" name="password_confirmation" minlength="8" required autocomplete="new-password">
                        </div>
                    </div>
                </section>
            </div>
        </div>
        @include('admin._save-bar', ['submit' => 'Tạo tài khoản', 'cancel' => \App\Support\AdminList::url('admin.users.index')])
    </form>
</div>
@endsection
