@php
    $value = fn (string $field) => old($field, $product?->{$field});
    $time = fn (string $field) => old($field, $product?->{$field}?->format('Y-m-d\TH:i'));
@endphp
<section class="card">
    <h2>Thông tin chung</h2>
    <div class="form-grid">
        <div>
            <label for="sku">SKU *</label>
            <input type="text" id="sku" name="sku" value="{{ $value('sku') }}" maxlength="50" required @error('sku') aria-invalid="true" aria-describedby="sku-error" @enderror>
            @error('sku')<p class="error" id="sku-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="name_vi">Tên tiếng Việt *</label>
            <input type="text" id="name_vi" name="name_vi" value="{{ $value('name_vi') }}" maxlength="200" required @error('name_vi') aria-invalid="true" aria-describedby="name_vi-error" @enderror>
            @error('name_vi')<p class="error" id="name_vi-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="name_en">Tên tiếng Anh</label>
            <input type="text" id="name_en" name="name_en" value="{{ $value('name_en') }}" maxlength="200" @error('name_en') aria-invalid="true" aria-describedby="name_en-error" @enderror>
            @error('name_en')<p class="error" id="name_en-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="category_id">Danh mục *</label>
            <select id="category_id" name="category_id" required @error('category_id') aria-invalid="true" aria-describedby="category_id-error" @enderror>
                <option value="">Chọn danh mục</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) $value('category_id') === (string) $category->id)>{{ $category->name_vi }}{{ $category->trashed() ? ' – đã xóa' : ($category->is_active ? '' : ' – đang ẩn') }}</option>
                @endforeach
            </select>
            @error('category_id')<p class="error" id="category_id-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="unit_id">Đơn vị *</label>
            @if ($unitLocked)
                {{-- Select disabled không được gửi đi nên kèm hidden; service vẫn chặn nếu giá trị bị đổi. --}}
                <input type="hidden" name="unit_id" value="{{ $product->unit_id }}">
                <select id="unit_id" disabled aria-describedby="unit_id-hint">
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected($product->unit_id === $unit->id)>{{ $unit->name_vi }}</option>
                    @endforeach
                </select>
                <p class="muted" id="unit_id-hint" data-testid="unit-locked-note">Không thể đổi đơn vị vì sản phẩm đã có lô hàng.</p>
            @else
                <select id="unit_id" name="unit_id" required @error('unit_id') aria-invalid="true" aria-describedby="unit_id-error" @enderror>
                    <option value="">Chọn đơn vị</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected((string) $value('unit_id') === (string) $unit->id)>{{ $unit->name_vi }}</option>
                    @endforeach
                </select>
            @endif
            @error('unit_id')<p class="error" id="unit_id-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="tags">Thẻ</label>
            <input type="text" id="tags" name="tags" value="{{ $value('tags') }}" maxlength="500" placeholder="VD: ăn sáng, chay" @error('tags') aria-invalid="true" aria-describedby="tags-error" @enderror>
            @error('tags')<p class="error" id="tags-error">{{ $message }}</p>@enderror
        </div>
    </div>
</section>
<section class="card">
    <h2>Giá và khuyến mãi</h2>
    <div class="form-grid">
        <div>
            <label for="price">Giá bán (₫) *</label>
            <input type="number" id="price" name="price" value="{{ $value('price') }}" min="1" max="999999999999" required @error('price') aria-invalid="true" aria-describedby="price-error" @enderror>
            @error('price')<p class="error" id="price-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="sale_price">Giá khuyến mãi (₫)</label>
            <input type="number" id="sale_price" name="sale_price" value="{{ $value('sale_price') }}" min="1" @error('sale_price') aria-invalid="true" aria-describedby="sale_price-error" @enderror>
            @error('sale_price')<p class="error" id="sale_price-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="sale_start_at">Bắt đầu khuyến mãi</label>
            <input type="datetime-local" id="sale_start_at" name="sale_start_at" value="{{ $time('sale_start_at') }}" @error('sale_start_at') aria-invalid="true" aria-describedby="sale_start_at-error" @enderror>
            @error('sale_start_at')<p class="error" id="sale_start_at-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="sale_end_at">Kết thúc khuyến mãi</label>
            <input type="datetime-local" id="sale_end_at" name="sale_end_at" value="{{ $time('sale_end_at') }}" @error('sale_end_at') aria-invalid="true" aria-describedby="sale_end_at-error" @enderror>
            @error('sale_end_at')<p class="error" id="sale_end_at-error">{{ $message }}</p>@enderror
        </div>
    </div>
</section>
<section class="card">
    <h2>Mô tả</h2>
    <div class="form-grid">
        <div>
            <label for="description_vi">Mô tả tiếng Việt</label>
            <textarea id="description_vi" name="description_vi" maxlength="5000" @error('description_vi') aria-invalid="true" aria-describedby="description_vi-error" @enderror>{{ $value('description_vi') }}</textarea>
            @error('description_vi')<p class="error" id="description_vi-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="description_en">Mô tả tiếng Anh</label>
            <textarea id="description_en" name="description_en" maxlength="5000" @error('description_en') aria-invalid="true" aria-describedby="description_en-error" @enderror>{{ $value('description_en') }}</textarea>
            @error('description_en')<p class="error" id="description_en-error">{{ $message }}</p>@enderror
        </div>
    </div>
</section>
