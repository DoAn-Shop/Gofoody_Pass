@extends('admin.layout')

@section('title', 'Sửa tài khoản')

@php
    // Chỉ để báo trước trên giao diện; AdminUserService::update kiểm lại trong transaction.
    $busy = $account->role === \App\Enums\UserRole::Shipper
        && $account->deliveryAssignments()->where('status', \App\Enums\AssignmentStatus::Active)->exists();
    $role = old('role', $account->role->value);
@endphp

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.users.index'])</p>
            <h1>Sửa tài khoản</h1>
        </div>
    </div>
    <p class="muted wrap-text">{{ $account->email }}</p>
    <form method="POST" action="{{ route('admin.users.update', $account->id) }}" data-testid="user-edit-form" data-once>
        @csrf
        @method('PATCH')
        <div class="cols cols-even">
            <div>
                <section class="card">
                    <h2>Vai trò</h2>
                    <div class="form-grid">
                        <div>
                            <label for="role">Vai trò *</label>
                            <select id="role" name="role" required @if ($busy) aria-describedby="role-busy" @endif @error('role') aria-invalid="true" @enderror>
                                <option value="staff" @selected($role === 'staff') @disabled($busy)>Nhân viên</option>
                                <option value="shipper" @selected($role === 'shipper')>Shipper</option>
                            </select>
                            @if ($busy)
                                <p class="muted" id="role-busy" data-testid="role-busy">Shipper đang giữ đơn, chưa đổi được vai trò.</p>
                            @endif
                            @error('role')<p class="error" id="role-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>
            </div>
            <div>
                <section class="card">
                    <h2>Thông tin liên hệ</h2>
                    <div class="form-grid">
                        <div>
                            <label for="name">Họ tên *</label>
                            <input type="text" id="name" name="name" value="{{ old('name', $account->name) }}" minlength="2" maxlength="100" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                            @error('name')<p class="error" id="name-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="phone">Số điện thoại *</label>
                            <input type="tel" id="phone" name="phone" value="{{ old('phone', $account->phone) }}" pattern="0[0-9]{9}" maxlength="10" required @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
                            @error('phone')<p class="error" id="phone-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>
            </div>
        </div>
        @include('admin._save-bar', ['submit' => 'Lưu thay đổi', 'cancel' => \App\Support\AdminList::url('admin.users.index')])
    </form>
</div>
@endsection
