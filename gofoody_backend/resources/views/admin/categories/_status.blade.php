{{-- Trạng thái danh mục: luôn kèm chữ, không chỉ dựa vào màu. --}}
@if ($category->trashed())
    <span class="pill pill-danger">Đã xóa</span>
@elseif ($category->is_active)
    <span class="pill">Đang hiển thị</span>
@else
    <span class="pill pill-muted">Đang ẩn</span>
@endif
