{{-- "Thông tin cá nhân" của Admin/Staff đang đăng nhập. Họ tên, email, SĐT chỉ xem; tự sửa ngày sinh, địa chỉ cá nhân, ảnh đại diện.
     D211: bố cục Hồ sơ / Thông tin tài khoản / Thông tin bổ sung; đổi ảnh qua chọn → xem trước → Lưu ảnh/Hủy (không còn ô file thô). --}}
@extends('admin.layout')

@section('title', 'Thông tin cá nhân')

@push('head')
<style>
    /* CSS chỉ cho trang này; chỉ dùng token vai trò của layout nên Light/Dark tự đổi theo. */
    /* Tiêu đề + card cùng một cột, căn giữa vùng nội dung để khoảng trống hai bên đều nhau. */
    .profile-page { max-width: 880px; margin-inline: auto; }
    .profile-card { border-radius: 8px; padding: 0; }
    .profile-section { padding: 24px; }
    .profile-section + .profile-section { border-top: 1px solid var(--border); }
    .profile-section h2 { margin: 0 0 16px; font-size: 16px; }
    .profile-section h2 + .profile-section-note { margin-top: -12px; }
    .profile-section-note { margin: 0 0 16px; color: var(--text-muted); font-size: 14px; }
    .profile-head { display: flex; align-items: center; gap: 16px 24px; }
    .profile-avatar-slot { flex: none; }
    .profile-avatar { width: 88px; height: 88px; border-radius: 50%; object-fit: cover; border: 1px solid var(--border); background: var(--image-placeholder); display: flex; align-items: center; justify-content: center; font-size: 28px; font-weight: 700; color: var(--text-strong); }
    .profile-avatar[hidden] { display: none; }
    .profile-avatar.is-preview { border: 2px solid var(--accent); }
    .profile-identity { flex: 1 1 auto; min-width: 0; }
    .profile-name { margin: 0; font-size: 18px; font-weight: 700; color: var(--text-strong); overflow-wrap: anywhere; }
    .profile-role { margin: 2px 0 0; color: var(--text-muted); }
    .profile-avatar-form { margin-top: 6px; }
    .avatar-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .avatar-actions[hidden] { display: none; }
    .avatar-actions button { min-height: 40px; padding: 7px 16px; }
    /* Nhãn dạng chữ liên kết (không viền/nền); ô file thật (sr-only) vẫn nhận focus bàn phím nên vòng focus vẽ lên nhãn. min-height giữ vùng bấm. */
    label.avatar-pick { display: inline-flex; align-items: center; gap: 6px; min-height: 32px; margin: 0; padding: 0; border: 0; border-radius: 4px; background: none; color: var(--link); font-weight: 600; cursor: pointer; }
    label.avatar-pick:hover { text-decoration: underline; }
    /* input[type=file] của layout đặt width:100%, mạnh hơn .sr-only → ô ẩn vẫn tràn ngang; ép lại kích thước 1px. */
    #avatar.sr-only { width: 1px; height: 1px; min-height: 0; padding: 0; border: 0; }
    .profile-avatar-form:has(#avatar:focus-visible) label.avatar-pick { outline: 3px solid var(--focus); outline-offset: 2px; }
    .avatar-pick svg { width: 18px; height: 18px; flex: none; }
    .avatar-status { margin: 0 0 8px; overflow-wrap: anywhere; }
    .avatar-status[hidden] { display: none; }
    .profile-avatar-form .error, .profile-form .error { margin-top: 6px; }
    .profile-avatar-form .error[hidden] { display: none; }
    .profile-info { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 24px; margin: 0; }
    .profile-info dt { color: var(--text-muted); font-size: 14px; }
    .profile-info dd { margin: 2px 0 0; color: var(--text); font-weight: 600; overflow-wrap: anywhere; }
    .profile-form label:first-child { margin-top: 0; }
    .date-row { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .date-row input { flex: 0 1 220px; width: auto; min-width: 0; }
    button.text-btn { background: transparent; color: var(--link); padding: 9px 12px; }
    button.text-btn:hover { background: var(--surface-hover); }
    @media (max-width: 600px) {
        .profile-section { padding: 16px; }
        .profile-head { flex-direction: column; align-items: center; text-align: center; }
        .profile-identity { width: 100%; }
        .avatar-actions { justify-content: center; }
        .profile-info { grid-template-columns: minmax(0, 1fr); gap: 12px; }
        .date-row input { flex: 1 1 100%; }
    }
</style>
@endpush

@section('content')
<div class="profile-page">
<h1>Thông tin cá nhân</h1>
@php($avatarMaxMb = \App\Services\Account\AccountService::AVATAR_MAX_MB)
<div class="card profile-card" data-testid="profile-page">
    <section class="profile-section profile-head" aria-labelledby="profile-heading">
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
            {{-- Chọn ảnh: chọn → xem trước → Lưu ảnh hoặc Hủy. --}}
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

    <section class="profile-section" aria-labelledby="account-heading">
        <h2 id="account-heading">Thông tin tài khoản</h2>
        <p class="profile-section-note">Các thông tin này chỉ để xem, không tự chỉnh sửa tại đây.</p>
        <dl class="profile-info" data-testid="profile-readonly">
            <div><dt>Họ và tên</dt><dd>{{ $user->name }}</dd></div>
            <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
            <div><dt>Số điện thoại</dt><dd>{{ $user->phone ?: 'Chưa cập nhật' }}</dd></div>
            <div><dt>Vai trò</dt><dd>{{ $user->role->label() }}</dd></div>
        </dl>
    </section>

    <section class="profile-section" aria-labelledby="extra-heading">
        <h2 id="extra-heading">Thông tin bổ sung</h2>
        <form class="profile-form" method="POST" action="{{ route('admin.profile.update') }}" data-testid="profile-form" data-once>
            @csrf
            @method('PATCH')
            <label for="birth_date">Ngày sinh</label>
            <div class="date-row">
                <input type="date" id="birth_date" name="birth_date" value="{{ old('birth_date', $user->birth_date?->format('Y-m-d')) }}" min="1900-01-01" max="{{ now()->toDateString() }}" data-testid="profile-birth-date" @error('birth_date') aria-describedby="birth-date-error" aria-invalid="true" @enderror>
                <button type="button" class="text-btn" data-testid="birth-date-clear" onclick="this.form.birth_date.value = ''">Xóa ngày sinh</button>
            </div>
            @error('birth_date')<p class="error" id="birth-date-error">{{ $message }}</p>@enderror

            <label for="personal_address">Địa chỉ cá nhân</label>
            <textarea id="personal_address" name="personal_address" maxlength="255" @error('personal_address') aria-describedby="personal-address-error" aria-invalid="true" @enderror>{{ old('personal_address', $user->personal_address) }}</textarea>
            @error('personal_address')<p class="error" id="personal-address-error">{{ $message }}</p>@enderror

            <div class="actions">
                <button type="submit">Lưu thay đổi</button>
            </div>
        </form>
    </section>
</div>
</div>
{{-- Không có JS: vẫn chọn ảnh qua nhãn và hiện nút "Lưu ảnh" để upload như trước. --}}
<noscript><style>[data-avatar-confirm][hidden] { display: flex; } [data-avatar-reselect], [data-avatar-cancel] { display: none; }</style></noscript>
<script>
// Chọn ảnh → xem trước cục bộ (object URL) → chỉ upload khi bấm "Lưu ảnh". Kiểm loại/dung lượng ở đây chỉ cho UX; server vẫn kiểm (UpdateAvatarRequest).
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
