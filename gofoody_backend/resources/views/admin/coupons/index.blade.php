{{-- Danh sách mã giảm giá: mới nhất trước, 20 dòng/trang, lọc từ khóa (mã/tên), trạng thái và chương trình (Coupon::program()). --}}
@extends('admin.layout')

@section('title', 'Mã giảm giá')

@php
    $hasFilter = filled($filters['q'] ?? null) || filled($filters['state'] ?? null) || filled($filters['program'] ?? null);
    $programs = ['general' => 'Voucher chung', 'vip' => 'Ưu đãi VIP', 'minigame' => 'Minigame (mã cá nhân)'];
    $money = \App\Support\Money::vnd(...);
@endphp

@push('head')
<style>
    /* Bảng 8 cột không cuộn ngang: mô tả, mức giảm, số lượng được xuống dòng; ngày giờ và nút giữ một dòng. */
    [data-testid=coupons-table] th, [data-testid=coupons-table] td { white-space: normal; }
    [data-testid=coupons-table] td:nth-child(1) { min-width: 8rem; }
    [data-testid=coupons-table] td:nth-child(2) { min-width: 12rem; }
    [data-testid=coupons-table] td:nth-child(4) { white-space: nowrap; }
    [data-testid=coupons-table] th:nth-child(5), [data-testid=coupons-table] th:nth-child(6) { min-width: 6.5rem; }
    /* Nhiều nhãn trong ô Trạng thái xếp dọc có khoảng cách. */
    .coupon-pills { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; }
</style>
@endpush

@section('content')
<div class="card">
    <h1>Mã giảm giá</h1>

    @if ($errors->hasAny(['q', 'state', 'program', 'page']))
        <div class="flash flash-error" role="alert" data-testid="filter-error">
            @foreach (['q', 'state', 'program', 'page'] as $field)
                @error($field)<p>{{ $message }}</p>@enderror
            @endforeach
        </div>
    @endif

    <p><a href="{{ route('admin.coupons.create') }}" class="btn" data-testid="coupon-create-link">+ Thêm mã giảm giá</a></p>

    <form method="GET" action="{{ route('admin.coupons.index') }}" class="filter" data-testid="coupon-filter" data-reset-on-show>
        <div>
            <label for="q">Mã hoặc tên</label>
            <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100">
        </div>
        <div>
            <label for="state">Trạng thái</label>
            <select id="state" name="state">
                <option value="">Tất cả</option>
                <option value="running" @selected(($filters['state'] ?? null) === 'running')>Đang chạy</option>
                <option value="upcoming" @selected(($filters['state'] ?? null) === 'upcoming')>Sắp chạy</option>
                <option value="expired" @selected(($filters['state'] ?? null) === 'expired')>Hết hạn</option>
                <option value="inactive" @selected(($filters['state'] ?? null) === 'inactive')>Đã tắt</option>
            </select>
        </div>
        <div>
            <label for="program">Chương trình</label>
            <select id="program" name="program">
                <option value="">Tất cả</option>
                @foreach ($programs as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['program'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit">Lọc</button>
        @if ($hasFilter)
            <a href="{{ route('admin.coupons.index') }}">Bỏ lọc</a>
        @endif
    </form>

    @if ($coupons->isEmpty())
        <div class="empty" data-testid="coupons-empty">
            @if ($coupons->currentPage() > 1)
                <p>Trang này không có mã giảm giá.</p>
                <p><a href="{{ $coupons->url(1) }}">Về trang 1</a></p>
            @elseif ($hasFilter)
                <p>Không có mã phù hợp bộ lọc.</p>
            @else
                <p>Chưa có mã giảm giá.</p>
            @endif
        </div>
    @else
        <div class="table-wrap">
            <table data-testid="coupons-table">
                <thead>
                    <tr>
                        <th scope="col">Mã</th>
                        <th scope="col">Chương trình</th>
                        <th scope="col">Mức giảm</th>
                        <th scope="col">Thời gian</th>
                        <th scope="col" class="num">Đã dùng / Giới hạn</th>
                        <th scope="col" class="num">Còn lại</th>
                        <th scope="col">Trạng thái</th>
                        <th scope="col">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($coupons as $coupon)
                        <tr>
                            @php $program = $coupon->program(); @endphp
                            <td>@if ($program === 'minigame'){{ $coupon->code }}@else<a href="{{ route('admin.coupons.edit', $coupon->id) }}">{{ $coupon->code }}</a>@endif<br><span class="muted">{{ $coupon->name }}</span></td>
                            <td data-testid="coupon-program">
                                <span class="pill pill-muted">{{ $programs[$program] ?? $program }}</span>
                                <br><span class="muted">
                                    @if ($program === 'minigame')
                                        Khách trúng Minigame{{ $coupon->owner ? ' – '.$coupon->owner->name : '' }}, chỉ chủ mã dùng được
                                    @elseif ($coupon->is_public)
                                        Hiện trong "Chọn mã" của app{{ $program === 'vip' ? ', khách đủ hạng mới dùng được' : '' }}
                                    @else
                                        Không hiện trong app, khách tự nhập mã được gửi
                                    @endif
                                </span>
                            </td>
                            <td>
                                @if ($coupon->type->isShipping())<span class="muted">Phí giao:</span> @endif
                                @if ($coupon->type === \App\Enums\CouponType::ShipPercent && (int) $coupon->value >= 100 && $coupon->max_discount_amount === null)
                                    {{ 'Miễn phí giao' }}
                                @elseif ($coupon->type->isPercent())
                                    {{ $coupon->value }}%@if ($coupon->max_discount_amount !== null), tối đa {{ $money($coupon->max_discount_amount) }}@endif
                                @else
                                    {{ $money($coupon->value) }}
                                @endif
                                @if ($coupon->min_order_amount > 0)
                                    <br><span class="muted">Đơn từ {{ $money($coupon->min_order_amount) }}</span>
                                @endif
                            </td>
                            <td>{{ $coupon->starts_at->format('d/m/Y H:i') }}<br>{{ $coupon->ends_at->format('d/m/Y H:i') }}</td>
                            <td class="num">{{ $coupon->used_count }} / {{ $coupon->usage_limit ?? '∞' }}</td>
                            <td class="num" data-testid="coupon-remaining">{{ $coupon->usage_limit === null ? 'Không giới hạn' : max(0, $coupon->usage_limit - $coupon->used_count) }}</td>
                            <td><div class="coupon-pills">@include('admin.coupons._status')<span class="pill pill-muted" data-testid="coupon-public">{{ $coupon->is_public ? 'Công khai' : 'Riêng tư' }}</span>@if ($coupon->min_tier)<span class="pill pill-muted" data-testid="coupon-min-tier">Hạng {{ $coupon->min_tier->label() }}+</span>@endif</div></td>
                            <td>
                                <div class="actions" style="margin: 0; flex-wrap: nowrap;">
                                    @if ($program !== 'minigame')
                                        <a href="{{ route('admin.coupons.edit', $coupon->id) }}" class="btn-outline" aria-label="Sửa {{ $coupon->code }}">Sửa</a>
                                    @endif
                                    <form method="POST" action="{{ route('admin.coupons.visibility', $coupon->id) }}" data-testid="coupon-visibility-form" @if ($coupon->is_active) onsubmit="return confirm('Tắt mã này? Khách sẽ không áp dụng được cho tới khi bật lại.')" @endif>
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="is_active" value="{{ $coupon->is_active ? 0 : 1 }}">
                                        <button type="submit" class="outline" aria-label="{{ $coupon->is_active ? 'Tắt' : 'Bật' }} {{ $coupon->code }}">{{ $coupon->is_active ? 'Tắt' : 'Bật' }}</button>
                                    </form>
                                    @if ($program === 'minigame')
                                        {{-- Mã cá nhân đã tính vào ngân sách Minigame, chỉ được Tắt. --}}
                                        <span class="muted" data-testid="coupon-personal-hint" style="display: inline-flex; align-items: center; min-height: 48px;">Mã cá nhân: chỉ được Tắt.</span>
                                    @elseif (! $coupon->has_orders && ! $coupon->has_usages)
                                        {{-- Mã đã dùng trong đơn chỉ còn Sửa/Tắt; server vẫn chặn xóa. --}}
                                        <form method="POST" action="{{ route('admin.coupons.destroy', $coupon->id) }}" data-testid="coupon-delete-form" onsubmit="return confirm('Xóa vĩnh viễn mã này? Chỉ xóa được mã chưa dùng trong đơn nào.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="outline danger" aria-label="Xóa {{ $coupon->code }}">Xóa</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @include('admin._pager', ['page' => $coupons])
</div>
@endsection
