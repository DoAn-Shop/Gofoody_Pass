{{-- Quản lý ảnh sản phẩm: upload từng ảnh, tối đa 5, chọn ảnh chính, gỡ ảnh (giữ tệp Cloudinary). --}}
<section class="card form-card" data-testid="product-image-manager">
    <h2>Ảnh ({{ $product->images->count() }}/{{ $maxImages }})</h2>

    @error('image')
        <div class="flash flash-error" role="alert" data-testid="image-error"><p>{{ $message }}</p></div>
    @enderror

    @if ($product->images->count() < $maxImages)
        {{-- Kiểm dung lượng ngay ở trình duyệt: file vượt post_max_size của PHP sẽ không tới được Form Request. --}}
        <form method="POST" action="{{ route('admin.products.images.store', $product->id) }}" enctype="multipart/form-data" data-testid="image-upload-form" data-once>
            @csrf
            <label for="image">Thêm một ảnh (jpg, png, webp, tối đa 5 MB)</label>
            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" required onchange="this.setCustomValidity(this.files[0] && this.files[0].size > 5 * 1024 * 1024 ? 'Ảnh không được lớn hơn 5 MB.' : ''); this.reportValidity()">
            <div class="actions">
                <button type="submit">Tải ảnh lên</button>
            </div>
        </form>
    @else
        <p class="muted" data-testid="image-limit-note">Đã đủ {{ $maxImages }} ảnh. Gỡ bớt một ảnh để thêm ảnh mới.</p>
    @endif

    @if ($product->images->isEmpty())
        <p class="empty" data-testid="images-empty">Chưa có ảnh. Ảnh đầu tiên tự động là ảnh chính.</p>
    @else
        <ul class="image-grid" data-testid="image-list">
            @foreach ($product->images as $image)
                <li>
                    <img src="{{ $image->url }}" alt="Ảnh {{ $loop->iteration }} của {{ $product->name_vi }}" loading="lazy">
                    @if ($image->is_primary)
                        <span class="pill" data-testid="primary-badge">Ảnh chính</span>
                    @else
                        <form method="POST" action="{{ route('admin.product-images.primary', $image->id) }}" data-testid="image-primary-form">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="outline" aria-label="Đặt ảnh {{ $loop->iteration }} làm ảnh chính">Đặt làm ảnh chính</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('admin.product-images.destroy', $image->id) }}" data-testid="image-delete-form" onsubmit="return confirm('Gỡ ảnh này khỏi sản phẩm? Tệp vẫn được lưu trên Cloudinary.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="outline" aria-label="Gỡ ảnh {{ $loop->iteration }}">Gỡ ảnh</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
</section>
