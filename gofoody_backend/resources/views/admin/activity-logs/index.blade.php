@extends('admin.layout')

@section('title', 'Nhật ký thao tác')

@php
    use App\Enums\AdminAction;
    use App\Enums\UserRole;
    use App\Enums\UserStatus;

    $hasFilter = filled($filters['action'] ?? null);
    $shipper = fn ($id) => $id ? ($userNames[$id] ?? "#{$id}") : null;
@endphp

@section('content')
<div class="page">
    @include('admin._list-head', ['title' => 'Nhật ký thao tác', 'count' => $logs->total(), 'unit' => 'thao tác'])
    @include('admin._filter-error', ['fields' => ['action', 'page']])
    <div class="card list-card">
        <form method="GET" action="{{ route('admin.activity-logs.index') }}" class="filter" data-testid="log-filter" data-reset-on-show>
            <div>
                <label for="action">Thao tác</label>
                <select id="action" name="action">
                    <option value="">Tất cả</option>
                    @foreach (AdminAction::cases() as $case)
                        <option value="{{ $case->value }}" @selected(($filters['action'] ?? null) === $case->value)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit">Lọc</button>
            @if ($hasFilter)
                <a href="{{ route('admin.activity-logs.index') }}">Bỏ lọc</a>
            @endif
        </form>

        @if ($logs->isEmpty())
            <div class="empty" data-testid="logs-empty">
                @if ($logs->currentPage() > 1)
                    <p>Trang này không có dữ liệu.</p>
                    <p><a href="{{ $logs->url(1) }}">Về trang 1</a></p>
                @elseif ($hasFilter)
                    <p>Không có nhật ký phù hợp bộ lọc.</p>
                @else
                    <p>Chưa có nhật ký thao tác.</p>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table class="wrap-text" data-testid="logs-table">
                    <thead>
                        <tr>
                            <th scope="col">Thời gian</th>
                            <th scope="col">Người thực hiện</th>
                            <th scope="col">Thao tác</th>
                            <th scope="col">Đối tượng</th>
                            <th scope="col">Chi tiết</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            @php $c = $log->changes ?? []; @endphp
                            <tr>
                                <td class="date">{{ $log->created_at->format('d/m/Y H:i') }}</td>
                                <td>@if ($log->actor){{ $log->actor->name }} <span class="sub">({{ $log->actor->role->label() }})</span>@else<span class="muted">{{ \App\Services\Account\AdminUserService::DELETED_LABEL }}</span>@endif</td>
                                <td>{{ $log->action->label() }}</td>
                                <td>
                                    @switch($log->subject_type)
                                        @case('user') {{ $userNames[$log->subject_id] ?? 'Tài khoản' }} (#{{ $log->subject_id }}) @break
                                        @case('order')
                                            @if (isset($orderCodes[$log->subject_id]))
                                                <a href="{{ route('admin.orders.show', [$log->subject_id, 'list' => 'admin.activity-logs.index']) }}">{{ $orderCodes[$log->subject_id] }}</a>
                                            @else
                                                Đơn #{{ $log->subject_id }}
                                            @endif
                                            @break
                                        @case('review') Đánh giá #{{ $log->subject_id }} @break
                                        @case('post') <a href="{{ route('admin.posts.show', [$log->subject_id, 'list' => 'admin.activity-logs.index']) }}">Bài cộng đồng #{{ $log->subject_id }}</a> @break
                                        @case('post_comment') Bình luận #{{ $log->subject_id }} @break
                                        @case('batch') <a href="{{ route('admin.batches.show', [$log->subject_id, 'list' => 'admin.activity-logs.index']) }}">Lô #{{ $log->subject_id }}</a> @break
                                        @case('sepay_receipt') <a href="{{ route('admin.sepay-receipts.show', [$log->subject_id, 'list' => 'admin.activity-logs.index']) }}">Giao dịch SePay #{{ $log->subject_id }}</a> @break
                                        @default Cấu hình hệ thống
                                    @endswitch
                                </td>
                                <td>
                                    @switch($log->action)
                                        @case(AdminAction::UserDeleteBlocked) Vai trò: {{ UserRole::tryFrom($c['role'] ?? '')?->label() ?? '—' }} · lý do: {{ implode(', ', array_map(fn ($r) => trim(__('api.user.delete_reasons.'.$r, ['count' => ''])), $c['reasons'] ?? [])) }} @break
                                        @case(AdminAction::UserDeleted)
                                        @case(AdminAction::UserCreated) Vai trò: {{ UserRole::tryFrom($c['role'] ?? '')?->label() ?? '—' }} @break
                                        @case(AdminAction::UserInvited) Vai trò: {{ UserRole::tryFrom($c['role'] ?? '')?->label() ?? '—' }}@if (! empty($c['resent'])) · gửi lại @endif @break
                                        @case(AdminAction::UserLocked)
                                        @case(AdminAction::UserUnlocked)
                                            {{ UserStatus::tryFrom($c['status']['from'] ?? '')?->label() }} → {{ UserStatus::tryFrom($c['status']['to'] ?? '')?->label() }}
                                            @break
                                        @case(AdminAction::UserUpdated)

                                            @if (isset($c['role']))<div>Vai trò: {{ UserRole::tryFrom($c['role']['from'] ?? '')?->label() }} → {{ UserRole::tryFrom($c['role']['to'] ?? '')?->label() }}</div>@endif
                                            <div class="muted">Trường đã đổi: {{ implode(', ', array_map(fn ($f) => ['name' => 'họ tên', 'phone' => 'SĐT', 'role' => 'vai trò'][$f] ?? $f, $c['fields'] ?? [])) ?: '—' }}</div>
                                            @break
                                        @case(AdminAction::SettingsUpdated)
                                            @foreach ($c as $key => $diff)
                                                <div>{{ \App\Services\Settings\SettingService::label($key) }}: {{ \App\Services\Settings\SettingService::displayValue($key, $diff['from'] ?? null) }} → {{ \App\Services\Settings\SettingService::displayValue($key, $diff['to'] ?? null) }}</div>
                                            @endforeach
                                            @break
                                        @case(AdminAction::ReviewHidden) Báo cáo #{{ $c['report_id'] ?? '—' }}, sản phẩm #{{ $c['product_id'] ?? '—' }} @break
                                        @case(AdminAction::PostRejected) Lý do: {{ $c['reason'] ?? '—' }} @break
                                        @case(AdminAction::PostHidden) @if ($c['report_id'] ?? null) Báo cáo #{{ $c['report_id'] }} @endif @break
                                        @case(AdminAction::PostCommentHidden) Báo cáo #{{ $c['report_id'] ?? '—' }}, bài #{{ $c['post_id'] ?? '—' }} @break
                                        @case(AdminAction::BatchArchived) Mã lô: {{ $c['batch_code'] ?? '—' }}@if (! empty($c['disposed'])); tự động giảm tồn {{ $c['disposed'] }} đơn vị @endif @break
                                        @case(AdminAction::SepayNoted) {{ isset($c['order_code']) ? 'Liên kết đơn '.$c['order_code'] : 'Ghi chú nội bộ' }} @break
                                        @case(AdminAction::SepayConfirmed) Đơn {{ $c['order_code'] ?? '—' }} @break
                                        @case(AdminAction::SepayResolved) {{ \App\Enums\SepayResolution::tryFrom($c['resolution'] ?? '')?->label() ?? '—' }} @break
                                        @case(AdminAction::OrderAssigned)
                                            Shipper: @if ($c['from_shipper_id'] ?? null){{ $shipper($c['from_shipper_id']) }} → @endif{{ $shipper($c['to_shipper_id'] ?? null) ?? '—' }}
                                            @break
                                    @endswitch
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @include('admin._pager', ['page' => $logs])
    </div>
</div>
@endsection
