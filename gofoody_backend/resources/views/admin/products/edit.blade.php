{{-- Sửa sản phẩm và ảnh. Ẩn/mở bán, xóa nằm ở trang chi tiết. --}}
@extends('admin.layout')

@section('title', 'Sửa '.$product->name_vi)

@section('content')
<p class="back"><a href="{{ route('admin.products.show', $product->id) }}">Quay lại chi tiết sản phẩm</a></p>

<section class="card form-card" style="margin-bottom: 20px;">
    <h1>Sửa sản phẩm {{ $product->sku }}</h1>
    <form method="POST" action="{{ route('admin.products.update', $product->id) }}" data-testid="product-edit-form" data-once>
        @csrf
        @method('PUT')
        @include('admin.products._form')
        <div class="actions">
            <button type="submit">Lưu thay đổi</button>
        </div>
    </form>
</section>

@include('admin.products._images')
@endsection
