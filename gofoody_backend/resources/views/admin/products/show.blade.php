@extends('admin.layout')

@section('title', $product->name_vi)

@php
    $hasStock = $physical['available'] + $physical['reserved'] > 0;
@endphp

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.products.index'])</p>
            <h1>{{ $product->name_vi }}</h1>
            @include('admin.products._status')
        </div>
    </div>

    <div class="cols">
        <div>
            <section class="card" data-testid="product-info">
                <h2>Thông tin sản phẩm</h2>
                <dl class="info">
                    <div><dt>SKU</dt><dd>{{ $product->sku }}</dd></div>
                    <div><dt>Slug</dt><dd>{{ $product->slug }}</dd></div>
                    @if ($product->name_en)<div><dt>Tên tiếng Anh</dt><dd>{{ $product->name_en }}</dd></div>@endif
                    <div><dt>Danh mục</dt><dd>{{ $product->category?->name_vi ?? '—' }}{{ $product->category?->trashed() ? ' (đã xóa)' : ($product->category?->is_active === false ? ' (đang ẩn)' : '') }}</dd></div>
                    <div><dt>Đơn vị</dt><dd>{{ $product->unit?->name_vi ?? '—' }}</dd></div>
                    <div><dt>Giá bán</dt><dd>{{ \App\Support\Money::vnd($product->price) }}</dd></div>
                    @if ($product->sale_price !== null)
                        <div><dt>Giá khuyến mãi</dt><dd>{{ \App\Support\Money::vnd($product->sale_price) }}</dd></div>
                        <div><dt>Bắt đầu khuyến mãi</dt><dd>{{ $product->sale_start_at?->format('d/m/Y H:i') ?? 'Không giới hạn' }}</dd></div>
                        <div><dt>Kết thúc khuyến mãi</dt><dd>{{ $product->sale_end_at?->format('d/m/Y H:i') ?? 'Không giới hạn' }}</dd></div>
                    @endif
                    @if ($product->tags)<div class="wide"><dt>Thẻ</dt><dd>{{ preg_replace('/\s*,\s*/', ', ', $product->tags) }}</dd></div>@endif
                    @if ($product->description_vi)<div class="wide"><dt>Mô tả</dt><dd class="pre-line">{{ $product->description_vi }}</dd></div>@endif
                    @if ($product->description_en)<div class="wide"><dt>Mô tả tiếng Anh</dt><dd class="pre-line">{{ $product->description_en }}</dd></div>@endif
                </dl>
            </section>

            <section class="card" data-testid="product-images">
                <h2>Ảnh ({{ $product->images->count() }})</h2>
                @if ($product->images->isEmpty())
                    <p class="empty">Chưa có ảnh.</p>
                @else
                    <ul class="image-grid">
                        @foreach ($product->images as $image)
                            <li>
                                <img src="{{ $image->url }}" alt="Ảnh {{ $loop->iteration }} của {{ $product->name_vi }}" loading="lazy">
                                <span class="pill{{ $image->is_primary ? '' : ' pill-muted' }}">{{ $image->is_primary ? 'Ảnh chính' : 'Ảnh phụ' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div>
            @can('admin')
                <section class="card" data-testid="product-admin-actions">
                    <h2>Thao tác</h2>
                    @if ($product->trashed())
                        <form method="POST" action="{{ route('admin.products.restore', $product->id) }}" class="stack" data-testid="product-restore-form">
                            @csrf
                            @method('PATCH')
                            <div class="fields">
                                <p class="muted">Sản phẩm khôi phục sẽ ở trạng thái ẩn, giữ nguyên SKU và slug.</p>
                                <button type="submit">Khôi phục</button>
                            </div>
                        </form>
                    @else
                        <div class="stack">
                            <div class="fields">
                                <a href="{{ route('admin.products.edit', $product->id) }}" class="btn wide-btn" data-testid="product-edit-link">Sửa thông tin và ảnh</a>
                                <form method="POST" action="{{ route('admin.products.visibility', $product->id) }}" data-testid="product-visibility-form">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="is_active" value="{{ $product->is_active ? 0 : 1 }}">
                                    <button type="submit" class="outline">{{ $product->is_active ? 'Ẩn sản phẩm' : 'Mở bán' }}</button>
                                </form>
                                @unless ($hasStock)
                                    <form method="POST" action="{{ route('admin.products.destroy', $product->id) }}" data-testid="product-delete-form" onsubmit="return confirm('Xóa sản phẩm {{ $product->sku }}? Đơn cũ vẫn giữ nguyên thông tin; có thể khôi phục sau.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="outline danger">Xóa sản phẩm</button>
                                    </form>
                                @else
                                    <p class="muted" data-testid="delete-blocked-note">Không thể Xóa sản phẩm nếu còn số lượng trong Lô Hàng hay là đang giữ cho đơn (kể cả ở lô khóa, lô hết hạn)</p>
                                @endunless
                            </div>
                        </div>
                    @endif
                </section>
            @endcan

            <section class="card" data-testid="product-stock">
                <h2>Tồn kho</h2>
                <dl class="rows">
                    <div><dt>Có thể bán</dt><dd><span data-testid="stock-sellable">{{ (int) $product->stock }}</span></dd></div>
                    <div><dt>Còn trong kho (mọi lô)</dt><dd><span data-testid="stock-available">{{ $physical['available'] }}</span></dd></div>
                    <div><dt>Đang giữ cho đơn</dt><dd><span data-testid="stock-reserved">{{ $physical['reserved'] }}</span></dd></div>
                </dl>
                <p><a href="{{ route('admin.batches.index', ['product_id' => $product->id]) }}" class="link" data-testid="product-batches-link">Xem lô hàng của sản phẩm</a></p>
            </section>
        </div>
    </div>
</div>
@endsection
