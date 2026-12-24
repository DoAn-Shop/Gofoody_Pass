@php
    $maxImages = \App\Services\Catalog\ProductImageService::MAX_IMAGES;
    $images = $product?->images ?? collect();
    $primaryId = ($images->firstWhere('id', old('primary_image')) ?? $images->firstWhere('is_primary', true))?->id;
    $imageErrors = [...$errors->get('images'), ...collect($errors->get('images.*'))->flatten(), ...$errors->get('primary_image'), ...collect($errors->get('remove_images.*'))->flatten()];
@endphp
<fieldset class="card" data-image-fields data-testid="product-image-fields">
    <legend class="sec-head"><h2>Ảnh sản phẩm</h2><p data-image-count>{{ $images->count() }} / {{ $maxImages }} ảnh</p></legend>
    @include('admin._image-errors')
    <div class="tiles">
        @if ($images->isNotEmpty())
            <ul role="list" data-testid="image-list" aria-label="Ảnh hiện có">
                @foreach ($images as $image)
                    <li class="tile">
                        <img src="{{ $image->url }}" alt="Ảnh {{ $loop->iteration }} của {{ $product->name_vi }}" loading="lazy">
                        <p class="tile-tags"><span class="pill when-main">Ảnh chính</span><span class="pill pill-muted when-sub">Ảnh phụ</span><span class="pill pill-danger when-removed">Sẽ gỡ khi lưu</span></p>
                        <div class="tile-actions">
                            <label class="tile-btn set-main"><input type="radio" name="primary_image" value="{{ $image->id }}" aria-label="Đặt ảnh {{ $loop->iteration }} làm ảnh chính" @checked($image->id === $primaryId)>Đặt chính</label>
                            <label class="tile-btn"><input type="checkbox" name="remove_images[]" value="{{ $image->id }}" aria-label="Gỡ ảnh {{ $loop->iteration }}" data-image-remove @checked(in_array($image->id, (array) old('remove_images', [])))><span class="when-kept">Gỡ ảnh</span><span class="when-removed">Giữ lại</span></label>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        @include('admin._image-input', ['id' => 'images', 'name' => 'images[]', 'label' => 'Chọn thêm ảnh', 'maxCount' => $maxImages, 'multiple' => true])
    </div>
    <p class="error" id="images-problem" role="alert" data-image-error hidden></p>
    <p class="note" id="images-hint">JPG, PNG hoặc WebP, tối đa {{ $maxImages }} ảnh, mỗi ảnh không quá {{ \App\Services\Media\CloudinaryService::MAX_MB }} MB. Thêm, gỡ và đổi ảnh chính chỉ áp dụng khi bạn bấm lưu.
        @if ($images->isNotEmpty()) Tệp vẫn được lưu trên Cloudinary. Nếu gỡ ảnh chính mà không chọn ảnh khác, ảnh đầu tiên còn lại sẽ là ảnh chính.@endif</p>
</fieldset>
