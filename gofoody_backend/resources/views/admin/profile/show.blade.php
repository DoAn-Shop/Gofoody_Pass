@extends('admin.layout')

@section('title', 'Thông tin cá nhân')
@section('content')
<div class="page">
    <div class="page-head"><h1>Thông tin cá nhân</h1></div>
    @php($avatarMaxMb = \App\Services\Account\AccountService::AVATAR_MAX_MB)
    <div class="cols cols-even" data-testid="profile-page">
        <div>
            <section class="card profile-head" aria-labelledby="profile-heading">
                <h2 id="profile-heading" class="sr-only">Hồ sơ</h2>
                <div class="profile-avatar-slot">
                    @if ($user->avatar_url)
                        <img class="profile-avatar" src="{{ $user->avatar_url }}" alt="Ảnh đại diện của {{ $user->name }}" data-testid="profile-avatar-img" data-avatar-current>
                    @else
                        <span class="profile-avatar" aria-hidden="true" data-avatar-current>{{ mb_strtoupper(mb_substr(trim($user->name), 0, 1)) }}</span>
                    @endif
                    {{-- Ảnh xem trước chỉ là object URL trong trình duyệt; chưa gửi gì lên server cho tới khi bấm "Lưu ảnh". --}}
                    <img class="profile-avatar is-preview" alt="Xem trước ảnh đại diện mới" data-testid="profile-avatar-preview" data-avatar-preview hidden>
                </div>
                <div class="profile-identity">
                    <p class="profile-name">{{ $user->name }}</p>
                    <p class="profile-role">{{ $user->role->label() }}</p>

                    <form class="profile-avatar-form" method="POST" action="{{ route('admin.profile.avatar') }}" enctype="multipart/form-data" data-testid="profile-avatar-form" data-max-mb="{{ $avatarMaxMb }}">
                        @csrf
                        <p class="avatar-status" role="status" data-testid="avatar-status" data-avatar-status hidden></p>
                        <input type="file" id="avatar" name="avatar" class="sr-only" accept="image/jpeg,image/png,image/webp" @error('avatar') aria-describedby="avatar-error" aria-invalid="true" @enderror>
                        <div class="avatar-actions" data-avatar-default>
                            <label for="avatar" class="avatar-pick" data-testid="avatar-pick">@include('admin._icon', ['name' => 'camera', 'class' => ''])Đổi ảnh đại diện</label>
                        </div>
                        <div class="avatar-actions" data-testid="avatar-confirm" data-avatar-confirm hidden>
                            <button type="submit" data-testid="avatar-save">Lưu ảnh</button>
                            <button type="button" class="outline" data-testid="avatar-reselect" data-avatar-reselect>Chọn ảnh khác</button>
                            <button type="button" class="outline" data-testid="avatar-cancel" data-avatar-cancel>Hủy</button>
                        </div>
                        <p class="error" role="alert" data-testid="avatar-client-error" data-avatar-client-error hidden></p>
                        @error('avatar')<p class="error" id="avatar-error" data-testid="avatar-server-error">{{ $message }}</p>@enderror
                    </form>
                </div>
            </section>

            <section class="card" aria-labelledby="account-heading">
                <h2 id="account-heading">Thông tin tài khoản</h2>
                <p class="muted">Các thông tin này chỉ để xem, không tự chỉnh sửa tại đây.</p>
                <dl class="info profile-info" data-testid="profile-readonly">
                    <div><dt>Họ và tên</dt><dd>{{ $user->name }}</dd></div>
                    <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                    <div><dt>Số điện thoại</dt><dd>{{ $user->phone ?: 'Chưa cập nhật' }}</dd></div>
                    <div><dt>Vai trò</dt><dd>{{ $user->role->label() }}</dd></div>
                </dl>
            </section>
        </div>
        <form class="profile-form" method="POST" action="{{ route('admin.profile.update') }}" data-testid="profile-form" data-once>
            <section class="card fields" aria-labelledby="extra-heading">
                <h2 id="extra-heading">Thông tin bổ sung</h2>
                @csrf
                @method('PATCH')
                <div>
                    <label for="birth_date">Ngày sinh</label>
                    <div class="date-row">
                        <input type="date" id="birth_date" name="birth_date" value="{{ old('birth_date', $user->birth_date?->format('Y-m-d')) }}" min="1900-01-01" max="{{ now()->toDateString() }}" data-testid="profile-birth-date" @error('birth_date') aria-describedby="birth-date-error" aria-invalid="true" @enderror>
                        <button type="button" class="outline" data-testid="birth-date-clear" onclick="this.form.birth_date.value = ''; this.form.birth_date.dispatchEvent(new Event('input', { bubbles: true }))">Xóa ngày sinh</button>
                    </div>
                    @error('birth_date')<p class="error" id="birth-date-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="personal_address">Địa chỉ cá nhân</label>
                    <textarea id="personal_address" name="personal_address" maxlength="255" @error('personal_address') aria-describedby="personal-address-error" aria-invalid="true" @enderror>{{ old('personal_address', $user->personal_address) }}</textarea>
                    @error('personal_address')<p class="error" id="personal-address-error">{{ $message }}</p>@enderror
                </div>
            </section>
            @include('admin._save-bar', [
                'submit' => 'Lưu thay đổi',
                'hasUnsavedErrors' => $errors->hasAny(['birth_date', 'personal_address']),
            ])
        </form>
    </div>
</div>
{{-- Không có JS: vẫn chọn ảnh qua nhãn và hiện nút "Lưu ảnh" để upload như trước. --}}
<noscript><style>[data-avatar-confirm][hidden] { display: flex; } [data-avatar-reselect], [data-avatar-cancel] { display: none; }</style></noscript>
<script>

(() => {
    const form = document.querySelector('[data-testid="profile-avatar-form"]');
    const input = form.querySelector('#avatar');
    const current = document.querySelector('[data-avatar-current]');
    const preview = document.querySelector('[data-avatar-preview]');
    const pick = form.querySelector('[data-avatar-default]');
    const confirm = form.querySelector('[data-avatar-confirm]');
    const status = form.querySelector('[data-avatar-status]');
    const clientError = form.querySelector('[data-avatar-client-error]');
    const serverError = form.querySelector('[data-testid="avatar-server-error"]');
    const maxMb = Number(form.dataset.maxMb);
    const types = ['image/jpeg', 'image/png', 'image/webp'];
    let url = null;

    const setPreviewing = (on) => {
        current.hidden = on; preview.hidden = !on; pick.hidden = on; confirm.hidden = !on; status.hidden = !on;
        input.tabIndex = on ? -1 : 0; // khi xem trước, bàn phím dùng nút "Chọn ảnh khác" thay cho ô file ẩn
    };
    const reset = () => {
        if (url) URL.revokeObjectURL(url);
        url = null;
        preview.removeAttribute('src');
        input.value = ''; // cho phép chọn lại đúng file vừa hủy
        status.textContent = '';
        confirm.querySelectorAll('button').forEach((b) => { b.disabled = false; });
        setPreviewing(false);
    };
    const fail = (message) => {
        reset();
        clientError.textContent = message;
        clientError.hidden = false;
        input.focus();
    };

    input.addEventListener('change', () => {
        const file = input.files[0];
        clientError.hidden = true;
        if (!file) { reset(); return; } // đóng hộp chọn file mà trình duyệt xóa lựa chọn: về trạng thái mặc định
        if (serverError) { serverError.hidden = true; input.removeAttribute('aria-invalid'); } // lần thử mới: bỏ lỗi của lần upload trước
        if (!types.includes(file.type) && !/\.(jpe?g|png|webp)$/i.test(file.name)) { fail('Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.'); return; }
        if (file.size > maxMb * 1024 * 1024) { fail(`Ảnh không được lớn hơn ${maxMb} MB.`); return; }
        if (url) URL.revokeObjectURL(url);
        url = URL.createObjectURL(file);
        preview.src = url;
        status.textContent = `Đã chọn “${file.name}”. Bấm “Lưu ảnh” để cập nhật.`; // textContent: tên file không thành HTML
        setPreviewing(true);
        confirm.querySelector('[type=submit]').focus();
    });
    preview.addEventListener('error', () => { if (url) fail('Không đọc được ảnh này, vui lòng chọn ảnh khác.'); });
    confirm.querySelector('[data-avatar-reselect]').addEventListener('click', () => input.click());
    confirm.querySelector('[data-avatar-cancel]').addEventListener('click', () => { reset(); input.focus(); });
    form.addEventListener('submit', (e) => {
        if (!input.files.length) { e.preventDefault(); return; }
        confirm.querySelectorAll('button').forEach((b) => { b.disabled = true; }); // chống bấm hai lần; throttle server vẫn là chốt chặn
    });
    // Quay lại trang bằng nút Back (bfcache): trả về trạng thái mặc định, mở lại các nút.
    window.addEventListener('pageshow', (e) => { if (e.persisted) reset(); });
})();
</script>
@endsection
