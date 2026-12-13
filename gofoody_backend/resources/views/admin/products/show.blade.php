{{-- Chi tiết sản phẩm. Staff chỉ xem; thao tác chỉ hiện với admin, route gắn role:admin và service kiểm lại. --}}
@extends('admin.layout')

@section('title', $product->name_vi)

@php
    $hasStock = $physical['available'] + $physical['reserved'] > 0;
@endphp

@section('content')
<p class="back"><a href="{{ route('admin.products.index') }}">Quay lại danh sách sản phẩm</a></p>

<section class="card" style="margin-bottom: 20px;" data-testid="product-info">
    <h1>{{ $product->name_vi }}</h1>
    <p><strong>Trạng thái:</strong> @include('admin.products._status')</p>
    <p><strong>SKU:</strong> {{ $product->sku }} · <strong>Slug:</strong> {{ $product->slug }}</p>
    @if ($product->name_en)<p><strong>Tên tiếng Anh:</strong> {{ $product->name_en }}</p>@endif
    <p><strong>Danh mục:</strong> {{ $product->category?->name_vi ?? '—' }}{{ $product->category?->trashed() ? ' (đã xóa)' : ($product->category?->is_active === false ? ' (đang ẩn)' : '') }} · <strong>Đơn vị:</strong> {{ $product->unit?->name_vi ?? '—' }}</p>
    <p><strong>Giá bán:</strong> {{ \App\Support\Money::vnd($product->price) }}
        @if ($product->sale_price !== null)
            · <strong>Giá khuyến mãi:</strong> {{ \App\Support\Money::vnd($product->sale_price) }}
            ({{ $product->sale_start_at?->format('d/m/Y H:i') ?? 'không giới hạn' }} – {{ $product->sale_end_at?->format('d/m/Y H:i') ?? 'không giới hạn' }})
        @endif
    </p>
    @if ($product->tags)<p><strong>Thẻ:</strong> {{ $product->tags }}</p>@endif
    @if ($product->description_vi)<p style="white-space: pre-line;"><strong>Mô tả:</strong> {{ $product->description_vi }}</p>@endif
    @if ($product->description_en)<p style="white-space: pre-line;"><strong>Mô tả tiếng Anh:</strong> {{ $product->description_en }}</p>@endif
</section>

<section class="card" style="margin-bottom: 20px;" data-testid="product-stock">
    <h2>Tồn kho</h2>
    <dl class="stats">
        <div><dt>Có thể bán</dt><dd><span data-testid="stock-sellable">{{ (int) $product->stock }}</span></dd></div>
        <div><dt>Còn trong kho (mọi lô)</dt><dd><span data-testid="stock-available">{{ $physical['available'] }}</span></dd></div>
        <div><dt>Đang giữ cho đơn</dt><dd><span data-testid="stock-reserved">{{ $physical['reserved'] }}</span></dd></div>
    </dl>
    <p style="margin-bottom: 0;"><a href="{{ route('admin.batches.index', ['product_id' => $product->id]) }}" class="link" data-testid="product-batches-link">Xem lô hàng của sản phẩm</a></p>
</section>

<section class="card" style="margin-bottom: 20px;" data-testid="product-images">
    <h2>Ảnh ({{ $product->images->count() }})</h2>
    @if ($product->images->isEmpty())
        <p class="empty">Chưa có ảnh.</p>
    @else
        <ul class="image-grid">
            @foreach ($product->images as $image)
                <li>
                    <img src="{{ $image->url }}" alt="Ảnh {{ $loop->iteration }} của {{ $product->name_vi }}" loading="lazy">
                    @if ($image->is_primary)<span class="pill">Ảnh chính</span>@endif
                </li>
            @endforeach
        </ul>
    @endif
</section>

@can('admin')
    <section class="card" data-testid="product-admin-actions">
        <h2>Thao tác quản trị</h2>
        @if ($product->trashed())
            <form method="POST" action="{{ route('admin.products.restore', $product->id) }}" data-testid="product-restore-form">
                @csrf
                @method('PATCH')
                <p class="muted">Sản phẩm khôi phục sẽ ở trạng thái ẩn, giữ nguyên SKU và slug.</p>
                <button type="submit">Khôi phục</button>
            </form>
        @else
            <div class="actions" style="margin-top: 0;">
                <a href="{{ route('admin.products.edit', $product->id) }}" class="btn" data-testid="product-edit-link">Sửa thông tin và ảnh</a>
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
                @endunless
            </div>
            @if ($hasStock)
                <p class="muted" data-testid="delete-blocked-note" style="margin: 10px 0 0; font-size: 14px; line-height: 1.5;">Không thể Xóa sản phẩm nếu còn số lượng trong Lô Hàng hay là đang giữ cho đơn (kể cả ở lô khóa, lô hết hạn)</p>
            @endif
        @endif
    </section>
@endcan
@endsection
