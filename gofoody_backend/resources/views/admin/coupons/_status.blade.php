{{-- Trạng thái mã giảm giá: cùng thứ tự kiểm với CouponService::evaluate, luôn kèm chữ, không chỉ dựa vào màu. --}}
@if (! $coupon->is_active)
    <span class="pill pill-muted">Đã tắt</span>
@elseif (now()->lt($coupon->starts_at))
    <span class="pill pill-muted">Sắp chạy</span>
@elseif (now()->gt($coupon->ends_at))
    <span class="pill pill-danger">Hết hạn</span>
@elseif ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit)
    <span class="pill pill-danger">Hết lượt</span>
@else
    <span class="pill">Đang chạy</span>
@endif
