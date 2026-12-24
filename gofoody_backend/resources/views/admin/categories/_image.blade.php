@php($imageErrors = $errors->get('image'))
<fieldset class="card" data-image-fields data-testid="category-image-fields">
    <legend class="sec-head"><h2>Ảnh danh mục</h2></legend>
    @include('admin._image-errors')
    <div class="tiles">
        @if ($category->image_url)
            <ul role="list" aria-label="Ảnh hiện có">
                <li class="tile">
                    <img src="{{ $category->image_url }}" alt="Ảnh danh mục {{ $category->name_vi }}" data-testid="category-image">
                    <p class="tile-tags"><span class="pill when-kept when-current">Đang dùng</span><span class="pill pill-warn when-replaced">Sẽ thay khi lưu</span><span class="pill pill-danger when-removed">Sẽ gỡ khi lưu</span></p>
                    <div class="tile-actions">
                        <label class="tile-btn"><input type="checkbox" name="remove_image" value="1" aria-label="Gỡ ảnh danh mục" data-image-remove @checked(old('remove_image'))><span class="when-kept">Gỡ ảnh</span><span class="when-removed">Giữ lại</span></label>
                    </div>
                </li>
            </ul>
        @endif
        @include('admin._image-input', ['id' => 'image', 'name' => 'image', 'label' => $category->image_url ? 'Chọn ảnh thay thế' : 'Chọn ảnh', 'maxCount' => 1, 'multiple' => false])
    </div>
    <p class="error" id="image-problem" role="alert" data-image-error hidden></p>
    <p class="note" id="images-hint">Một ảnh JPG, PNG hoặc WebP, không quá {{ \App\Services\Media\CloudinaryService::MAX_MB }} MB. Thay hoặc gỡ ảnh chỉ áp dụng khi bạn bấm lưu.
        @if ($category->image_url) Tệp vẫn được lưu trên Cloudinary.@else<span data-testid="category-image-empty">Danh mục chưa có ảnh.</span>@endif</p>
</fieldset>
