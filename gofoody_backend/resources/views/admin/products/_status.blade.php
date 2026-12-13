{{-- Trạng thái sản phẩm: luôn kèm chữ, không chỉ dựa vào màu. --}}
@if ($product->trashed())
    <span class="pill pill-danger">Đã xóa</span>
@elseif ($product->is_active)
    <span class="pill">Đang bán</span>
@else
    <span class="pill pill-muted">Đang ẩn</span>
@endif
