{{-- Ảnh danh mục: một ảnh; thay hoặc gỡ chỉ đổi dữ liệu trong CSDL, tệp cũ vẫn giữ trên Cloudinary. --}}
<section class="card form-card" data-testid="category-image-manager">
    <h2>Ảnh danh mục</h2>

    @error('image')
        <div class="flash flash-error" role="alert" data-testid="image-error"><p>{{ $message }}</p></div>
    @enderror

    @if ($category->image_url)
        <img src="{{ $category->image_url }}" alt="Ảnh danh mục {{ $category->name_vi }}" style="width: 180px; aspect-ratio: 1; object-fit: cover; border-radius: 8px; display: block; background: var(--image-placeholder);" data-testid="category-image">
    @else
        <p class="empty" data-testid="category-image-empty">Chưa có ảnh.</p>
    @endif

    {{-- Kiểm dung lượng ngay ở trình duyệt: file vượt post_max_size của PHP sẽ không tới được Form Request. --}}
    <form method="POST" action="{{ route('admin.categories.image.store', $category->id) }}" enctype="multipart/form-data" data-testid="image-upload-form" data-once>
        @csrf
        <label for="image">{{ $category->image_url ? 'Chọn ảnh thay thế' : 'Chọn ảnh' }} (jpg, png, webp, tối đa 5 MB)</label>
        <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" required onchange="this.setCustomValidity(this.files[0] && this.files[0].size > 5 * 1024 * 1024 ? 'Ảnh không được lớn hơn 5 MB.' : ''); this.reportValidity()">
        <div class="actions">
            <button type="submit">{{ $category->image_url ? 'Thay ảnh' : 'Tải ảnh lên' }}</button>
        </div>
    </form>

    @if ($category->image_url)
        <form method="POST" action="{{ route('admin.categories.image.destroy', $category->id) }}" class="actions" data-testid="image-delete-form" onsubmit="return confirm('Gỡ ảnh khỏi danh mục? Tệp vẫn được lưu trên Cloudinary.')">
            @csrf
            @method('DELETE')
            <button type="submit" class="outline">Gỡ ảnh</button>
        </form>
    @endif
</section>
