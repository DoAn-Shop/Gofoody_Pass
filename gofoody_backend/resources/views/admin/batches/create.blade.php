@extends('admin.layout')

@section('title', 'Nhập lô mới')

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.batches.index'])</p>
            <h1>Nhập lô mới</h1>
        </div>
    </div>
    {{-- Khóa nút khi gửi: bấm đúp không tạo hai lô (mã tự sinh sẽ không bị trùng nên backend không chặn được). --}}
    <form method="POST" action="{{ route('admin.batches.store') }}" data-testid="batch-create-form" data-once>
        @csrf
        <div class="cols cols-even">
            <section class="card">
                <h2>Sản phẩm và số lượng</h2>
                <div class="form-grid">
                    <div>
                        <label for="product_id">Sản phẩm *</label>
                        <select id="product_id" name="product_id" required @error('product_id') aria-invalid="true" aria-describedby="product_id-error" @enderror>
                            <option value="">Chọn sản phẩm</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>{{ $product->name_vi }} ({{ $product->sku }}){{ $product->is_active ? '' : ' – đang ẩn' }}</option>
                            @endforeach
                        </select>
                        @error('product_id')<p class="error" id="product_id-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="batch_code">Mã lô</label>
                        <input type="text" id="batch_code" name="batch_code" value="{{ old('batch_code') }}" maxlength="50" aria-describedby="batch_code-hint @error('batch_code') batch_code-error @enderror" @error('batch_code') aria-invalid="true" @enderror>
                        <p class="muted" id="batch_code-hint">Để trống để tự sinh theo dạng LO{{ today()->format('ymd') }}-1.</p>
                        @error('batch_code')<p class="error" id="batch_code-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="quantity_imported">Số lượng nhập *</label>
                        <input type="number" id="quantity_imported" name="quantity_imported" value="{{ old('quantity_imported') }}" min="1" max="1000000" required @error('quantity_imported') aria-invalid="true" aria-describedby="quantity_imported-error" @enderror>
                        @error('quantity_imported')<p class="error" id="quantity_imported-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="import_price">Giá nhập (₫)</label>
                        <input type="number" id="import_price" name="import_price" value="{{ old('import_price') }}" min="0" @error('import_price') aria-invalid="true" aria-describedby="import_price-error" @enderror>
                        @error('import_price')<p class="error" id="import_price-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>
            <section class="card">
                <h2>Ngày và ghi chú</h2>
                <div class="form-grid">
                    <div>
                        <label for="mfg_date">Ngày sản xuất</label>
                        <input type="date" id="mfg_date" name="mfg_date" value="{{ old('mfg_date') }}" @error('mfg_date') aria-invalid="true" aria-describedby="mfg_date-error" @enderror>
                        @error('mfg_date')<p class="error" id="mfg_date-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="exp_date">Hạn sử dụng *</label>
                        <input type="date" id="exp_date" name="exp_date" value="{{ old('exp_date') }}" required @error('exp_date') aria-invalid="true" aria-describedby="exp_date-error" @enderror>
                        @error('exp_date')<p class="error" id="exp_date-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="imported_at">Ngày nhập</label>
                        <input type="date" id="imported_at" name="imported_at" value="{{ old('imported_at', today()->toDateString()) }}" @error('imported_at') aria-invalid="true" aria-describedby="imported_at-error" @enderror>
                        @error('imported_at')<p class="error" id="imported_at-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="note">Ghi chú</label>
                        <input type="text" id="note" name="note" value="{{ old('note') }}" maxlength="255" @error('note') aria-invalid="true" aria-describedby="note-error" @enderror>
                        @error('note')<p class="error" id="note-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>
        </div>
        @include('admin._save-bar', ['submit' => 'Nhập lô', 'cancel' => \App\Support\AdminList::url('admin.batches.index')])
    </form>
</div>
@endsection
