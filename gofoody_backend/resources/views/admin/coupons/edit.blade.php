@extends('admin.layout')

@section('title', 'Sửa '.$coupon->code)

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.coupons.index'])</p>
            <h1>Sửa mã {{ $coupon->code }}</h1>
        </div>
    </div>
    <div class="card">
        <p>@include('admin.coupons._status')</p>
        <p data-testid="coupon-usage">
            Đã dùng {{ $coupon->used_count }} / {{ $coupon->usage_limit ?? '∞' }} lượt
            · Còn lại {{ $coupon->usage_limit === null ? 'không giới hạn' : max(0, $coupon->usage_limit - $coupon->used_count) }}
            · {{ $ordersCount }} đơn tham chiếu (kể cả đơn đã hủy)
        </p>
        @if ($coupon->owner_user_id !== null)

            <p class="muted" data-testid="coupon-personal-note">Minigame đã phát mã này cho {{ $coupon->owner?->name ?? 'khách' }}. {{ $coupon->is_active ? 'Mã cá nhân chỉ có thể tắt.' : 'Mã cá nhân đã tắt, không thể bật lại.' }}</p>
        @elseif ($ordersCount > 0)
            <p class="muted" data-testid="coupon-locked-note">Mã đã được dùng trong đơn hàng: không đổi được mã, loại giảm, mức giảm và thời điểm bắt đầu. Đơn cũ giữ nguyên số tiền đã giảm.</p>
        @endif
    </div>
    @if ($coupon->owner_user_id === null)
    <form method="POST" action="{{ route('admin.coupons.update', $coupon->id) }}" data-testid="coupon-edit-form" data-once>
        @csrf
        @method('PUT')
        @include('admin.coupons._form', ['locked' => $ordersCount > 0])
            @include('admin._save-bar', ['submit' => 'Lưu thay đổi', 'cancel' => \App\Support\AdminList::url('admin.coupons.index')])
    </form>
    @endif
</div>
@endsection
