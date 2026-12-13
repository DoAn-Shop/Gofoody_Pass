{{-- Danh sách tài khoản: mới nhất trước, 20 dòng/trang, lọc từ khóa, vai trò, trạng thái. Chỉ admin. --}}
@extends('admin.layout')

@section('title', 'Tài khoản')

@php
    use App\Enums\UserRole;
    use App\Enums\UserStatus;
    $hasFilter = filled($filters['q'] ?? null) || filled($filters['role'] ?? null) || filled($filters['status'] ?? null);
@endphp

@section('content')
<div class="card">
    <h1>Tài khoản</h1>

    @if ($errors->hasAny(['q', 'role', 'status', 'page']))
        <div class="flash flash-error" role="alert" data-testid="filter-error">
            @foreach (['q', 'role', 'status', 'page'] as $field)
                @error($field)<p>{{ $message }}</p>@enderror
            @endforeach
        </div>
    @endif

    <p><a href="{{ route('admin.users.create') }}" class="btn" data-testid="user-create-link">+ Tạo tài khoản nhân viên/shipper</a></p>

    <form method="GET" action="{{ route('admin.users.index') }}" class="filter" data-testid="user-filter" data-reset-on-show>
        <div>
            <label for="q">Từ khóa</label>
            <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Tên, email, SĐT">
        </div>
        <div>
            <label for="role">Vai trò</label>
            <select id="role" name="role">
                <option value="">Tất cả vai trò</option>
                @foreach (UserRole::cases() as $role)
                    <option value="{{ $role->value }}" @selected(($filters['role'] ?? null) === $role->value)>{{ $role->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="status">Trạng thái</label>
            <select id="status" name="status">
                <option value="">Tất cả trạng thái</option>
                @foreach (UserStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit">Lọc</button>
        @if ($hasFilter)
            <a href="{{ route('admin.users.index') }}">Bỏ lọc</a>
        @endif
    </form>

    @if ($users->isEmpty())
        <div class="empty" data-testid="users-empty">
            @if ($users->currentPage() > 1)
                <p>Trang này không có tài khoản.</p>
                <p><a href="{{ $users->url(1) }}">Về trang 1</a></p>
            @elseif ($hasFilter)
                <p>Không có tài khoản phù hợp bộ lọc.</p>
            @else
                <p>Chưa có tài khoản.</p>
            @endif
        </div>
    @else
        <div class="table-wrap">
            <table data-testid="users-table">
                <thead>
                    <tr>
                        <th scope="col">Họ tên</th>
                        <th scope="col">Liên hệ</th>
                        <th scope="col">Vai trò</th>
                        <th scope="col">Trạng thái</th>
                        <th scope="col">Hạng VIP</th>
                        <th scope="col" style="white-space: normal;">Đăng nhập gần nhất</th>
                        <th scope="col">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr data-testid="user-row-{{ $user->id }}">
                            <td style="white-space: normal;">{{ $user->name }}</td>
                            <td>{{ $user->email }}<br><span class="muted">{{ $user->phone ?? '—' }}</span></td>
                            <td style="white-space: normal;">
                                {{ $user->role->label() }}
                                @if ($user->role === UserRole::Shipper && $user->active_deliveries_count > 0)
                                    <br><span class="muted">Đang giữ {{ $user->active_deliveries_count }} đơn</span>
                                @endif
                            </td>
                            <td>
                                @if ($user->status === UserStatus::Locked)
                                    <span class="pill pill-danger">{{ $user->status->label() }}</span>
                                @else
                                    <span class="pill">{{ $user->status->label() }}</span>
                                @endif
                            </td>
                            <td data-testid="user-vip-{{ $user->id }}">
                                {{-- Chỉ khách hàng có hạng; chỉ xem, không sửa tay. --}}
                                @if ($user->role !== UserRole::Customer)
                                    <span class="muted">—</span>
                                @elseif ($vipThresholds === null)
                                    <span class="muted">Chưa cấu hình ngưỡng</span>
                                @else
                                    <span class="pill">{{ \App\Services\Vip\VipService::tierForSpend((int) $user->vip_spend, $vipThresholds)->label() }}</span>
                                    <br><span class="muted">{{ \App\Support\Money::vnd($user->vip_spend) }}</span>
                                @endif
                            </td>
                            <td style="white-space: normal;">{{ $user->last_login_at?->format('d/m/Y H:i') ?? ($user->invitation_pending_at ? 'Chờ nhận lời mời' : 'Chưa đăng nhập') }}</td>
                            <td>
                                {{-- Backend vẫn chặn tự khóa, khóa admin và khóa shipper đang giữ đơn; ẩn nút chỉ để giao diện gọn. --}}
                                @if ($user->role === UserRole::Admin || $user->id === auth()->id())
                                    <span class="muted">—</span>
                                @else
                                <div class="actions" style="margin: 0; gap: 8px;">
                                    {{-- Chỉ nhân viên/shipper mới sửa được (không sửa khách hàng). --}}
                                    @if (in_array($user->role, [UserRole::Staff, UserRole::Shipper], true))
                                        <a href="{{ route('admin.users.edit', $user->id) }}" class="btn-outline" data-testid="user-edit-link" aria-label="Sửa {{ $user->name }}">Sửa</a>
                                    @endif
                                    {{-- Cùng điều kiện với AdminUserService::isPendingInvitation (service kiểm lại khi gửi). --}}
                                    @if ($user->invitation_pending_at && $user->status === UserStatus::Active)
                                    <form method="POST" action="{{ route('admin.users.invite', $user->id) }}" data-testid="user-invite-form" data-once>
                                        @csrf
                                        <button type="submit" class="outline" aria-label="Gửi lại lời mời cho {{ $user->name }}">Gửi lại lời mời</button>
                                    </form>
                                    @endif
                                    @if ($user->status === UserStatus::Locked)
                                    <form method="POST" action="{{ route('admin.users.unlock', $user->id) }}" data-testid="user-unlock-form">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="outline" aria-label="Mở khóa {{ $user->name }}">Mở khóa</button>
                                    </form>
                                    @else
                                    <form method="POST" action="{{ route('admin.users.lock', $user->id) }}" data-testid="user-lock-form" onsubmit="return confirm('Khóa tài khoản này? Người dùng sẽ bị đăng xuất khỏi app và web quản trị. Dữ liệu và đơn hàng được giữ nguyên.')">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="outline" aria-label="Khóa {{ $user->name }}">Khóa</button>
                                    </form>
                                    @endif
                                    {{-- Hộp xác nhận ngắn; backend vẫn kiểm lại quyền và nghĩa vụ chưa xong, còn nghĩa vụ thì báo lý do cụ thể, không xóa. --}}
                                    <form method="POST" action="{{ route('admin.users.destroy', $user->id) }}" data-testid="user-delete-form"
                                        onsubmit="if (!confirm({{ \Illuminate\Support\Js::from('Bạn có muốn xóa vĩnh viễn tài khoản "'.$user->name.'" ('.$user->email.')?') }})) return false; this.querySelector('button').disabled = true;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="outline danger" aria-label="Xóa {{ $user->name }}">Xóa</button>
                                    </form>
                                </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @include('admin._pager', ['page' => $users])
</div>
@endsection
