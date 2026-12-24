<section class="card">
    <h2>Thông tin danh mục</h2>
    <div class="form-grid">
        <div>
            <label for="name_vi">Tên tiếng Việt *</label>
            <input type="text" id="name_vi" name="name_vi" value="{{ old('name_vi', $category?->name_vi) }}" maxlength="100" required @error('name_vi') aria-invalid="true" aria-describedby="name_vi-error" @enderror>
            @error('name_vi')<p class="error" id="name_vi-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="name_en">Tên tiếng Anh</label>
            <input type="text" id="name_en" name="name_en" value="{{ old('name_en', $category?->name_en) }}" maxlength="100" @error('name_en') aria-invalid="true" aria-describedby="name_en-error" @enderror>
            @error('name_en')<p class="error" id="name_en-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="sort_order">Thứ tự hiển thị *</label>
            <input type="number" id="sort_order" name="sort_order" value="{{ old('sort_order', $category?->sort_order ?? 0) }}" min="0" max="2147483647" step="1" required aria-describedby="sort_order-hint @error('sort_order') sort_order-error @enderror" @error('sort_order') aria-invalid="true" @enderror>
            <p class="muted" id="sort_order-hint">Số nhỏ hơn hiển thị trước.</p>
            @error('sort_order')<p class="error" id="sort_order-error">{{ $message }}</p>@enderror
        </div>
    </div>
</section>
