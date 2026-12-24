@extends('admin.layout')

@php
    $editing = $index !== null;
    $type = old('target_type', $banner['target']['type'] ?? 'none');
    $targetId = old('target_id', $banner['target']['id'] ?? null);
    $image = $banner['image_url'] ?? null;
    $active = old('is_active', ($banner['is_active'] ?? true) !== false ? '1' : '0') === '1';
    $field = fn (string $name) => $errors->has($name) ? 'aria-invalid=true aria-describedby='.$name.'-error' : '';
@endphp

@section('title', $editing ? 'Sửa banner '.($index + 1) : 'Thêm banner')

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back"><a href="{{ route('admin.banners.index') }}">Quay lại danh sách banner</a></p>
            <h1>{{ $editing ? 'Sửa banner '.($index + 1) : 'Thêm banner' }}</h1>
        </div>
    </div>
    @error('banner')
        <div class="flash flash-error" role="alert" data-testid="banner-error"><p>{{ $message }}</p></div>
    @enderror
    @error('version')
        <div class="flash flash-error" role="alert"><p>Phiên sửa không hợp lệ. Hãy tải lại trang.</p></div>
    @enderror
    <form method="POST" action="{{ $editing ? route('admin.banners.update', $index) : route('admin.banners.store') }}" enctype="multipart/form-data" data-testid="banner-form" data-once>
        @csrf
        @if ($editing) @method('PUT') @endif
        <input type="hidden" name="version" value="{{ $version }}">
        <div class="cols cols-form">
            <div>
                <section class="card">
                    <h2>Nội dung</h2>
                    <div class="form-grid">
                        @foreach ([['title_vi', 'Tiêu đề tiếng Việt *', 80], ['title_en', 'Tiêu đề tiếng Anh', 80], ['subtitle_vi', 'Phụ đề tiếng Việt', 120], ['subtitle_en', 'Phụ đề tiếng Anh', 120]] as [$name, $label, $max])
                            <div>
                                <label for="{{ $name }}">{{ $label }}</label>
                                <input type="text" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $banner[$name] ?? '') }}" maxlength="{{ $max }}" @if ($name === 'title_vi') required @endif @if (str_ends_with($name, '_en')) placeholder="Trống = dùng tiếng Việt" @endif {!! $field($name) !!}>
                                @error($name)<p class="error" id="{{ $name }}-error">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                </section>
                <section class="card">
                    <h2>Đích khi bấm</h2>
                    <div class="form-grid">
                        <div>
                            <label for="target_type">Khi khách bấm banner *</label>
                            <select id="target_type" name="target_type" required {!! $field('target_type') !!}>
                                @foreach (['none' => 'Không mở trang nào', 'category' => 'Mở một danh mục', 'product' => 'Mở một sản phẩm', 'on_sale' => 'Mở danh sách đang giảm giá'] as $value => $label)
                                    <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('target_type')<p class="error" id="target_type-error">{{ $message }}</p>@enderror
                        </div>
                        {{-- Chỉ ô ứng với loại đích được bật (ô bị disabled không gửi lên), JS đổi khi chọn loại khác. --}}
                        <div data-target-for="category" @if ($type !== 'category') hidden @endif>
                            <label for="target_category">Danh mục *</label>
                            <select id="target_category" name="target_id" @disabled($type !== 'category') {!! $field('target_id') !!}>
                                <option value="">— Chọn danh mục đang hiện —</option>
                                @foreach ($categories as $id => $name)
                                    <option value="{{ $id }}" @selected($type === 'category' && (string) $targetId === (string) $id)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div data-target-for="product" @if ($type !== 'product') hidden @endif>
                            <label for="target_product">Sản phẩm *</label>
                            <select id="target_product" name="target_id" @disabled($type !== 'product') {!! $field('target_id') !!}>
                                <option value="">— Chọn sản phẩm đang bán —</option>
                                @foreach ($products as $p)
                                    <option value="{{ $p->id }}" @selected($type === 'product' && (string) $targetId === (string) $p->id)>{{ $p->name_vi }} ({{ $p->sku }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    @error('target_id')<p class="error" id="target_id-error">{{ $message }}</p>@enderror
                </section>
            </div>
            <div>
                <section class="card">
                    <h2>Ảnh (không bắt buộc)</h2>
                    @if ($editing)
                        @include('admin.banners._preview', ['banner' => $banner])
                    @endif
                    <div class="form-grid"><div>
                    {{-- Kiểm dung lượng ngay ở trình duyệt: file vượt post_max_size của PHP sẽ không tới được Form Request. --}}
                    <label for="image">{{ $image ? 'Chọn ảnh thay thế' : 'Chọn ảnh' }}</label>
                    <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" onchange="this.setCustomValidity(this.files[0] && this.files[0].size > 5 * 1024 * 1024 ? 'Ảnh không được lớn hơn 5 MB.' : ''); this.reportValidity()" {!! $field('image') !!}>
                    @error('image')<p class="error" id="image-error">{{ $message }}</p>@enderror
                    @if ($image)
                        <label class="check"><input type="checkbox" name="remove_image" value="1" @checked(old('remove_image'))> Gỡ ảnh khỏi banner</label>
                    @endif
                    </div></div>
                </section>
                <section class="card">
                    <h2>Hiển thị</h2>
                    <div class="form-grid"><div>
                    <input type="hidden" name="is_active" value="0">
                    <label class="check"><input type="checkbox" name="is_active" value="1" @checked($active)> Hiện banner trên app</label>
                    </div></div>
                </section>
            </div>
        </div>
        @include('admin._save-bar', ['submit' => $editing ? 'Lưu thay đổi' : 'Thêm banner', 'cancel' => route('admin.banners.index')])
    </form>
</div>

<script>
    document.getElementById('target_type').addEventListener('change', function () {
        document.querySelectorAll('[data-target-for]').forEach(box => {
            const on = box.dataset.targetFor === this.value;
            box.hidden = !on;
            box.querySelector('select').disabled = !on;
        });
    });
</script>
@endsection
