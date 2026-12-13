{{-- Sửa mã giảm giá. Bật/tắt và xóa nằm ở danh sách. --}}
@extends('admin.layout')

@section('title', 'Sửa '.$coupon->code)

@section('content')
<p class="back"><a href="{{ route('admin.coupons.index') }}">Quay lại mã giảm giá</a></p>

<section class="card form-card">
    <h1>Sửa mã {{ $coupon->code }}</h1>
    <p>@include('admin.coupons._status')</p>
    <p data-testid="coupon-usage">
        Đã dùng {{ $coupon->used_count }} / {{ $coupon->usage_limit ?? '∞' }} lượt
        · Còn lại {{ $coupon->usage_limit === null ? 'không giới hạn' : max(0, $coupon->usage_limit - $coupon->used_count) }}
        · {{ $ordersCount }} đơn tham chiếu (kể cả đơn đã hủy)
    </p>
    @if ($coupon->owner_user_id !== null)
        {{-- Mã cá nhân Minigame đã tính vào ngân sách – không sửa giá trị, chỉ Tắt ở danh sách (service cũng chặn). --}}
        <p class="muted" data-testid="coupon-personal-note">Mã cá nhân do Minigame phát cho {{ $coupon->owner?->name ?? 'khách' }}: không sửa được, chỉ có thể Tắt ở danh sách.</p>
    @elseif ($ordersCount > 0)
        <p class="muted" data-testid="coupon-locked-note">Mã đã được dùng trong đơn hàng: không đổi được mã, loại giảm, mức giảm và thời điểm bắt đầu. Đơn cũ giữ nguyên số tiền đã giảm.</p>
    @endif
    @if ($coupon->owner_user_id === null)
    <form method="POST" action="{{ route('admin.coupons.update', $coupon->id) }}" data-testid="coupon-edit-form" data-once>
        @csrf
        @method('PUT')
        @include('admin.coupons._form', ['locked' => $ordersCount > 0])
        <div class="actions">
            <button type="submit">Lưu thay đổi</button>
        </div>
    </form>
    @endif
</section>
@endsection
