@extends('admin.layout')

@section('title', 'Sửa '.$product->name_vi)

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back"><a href="{{ route('admin.products.show', $product->id) }}">Quay lại chi tiết sản phẩm</a></p>
            <h1>Sửa sản phẩm {{ $product->sku }}</h1>
            @include('admin.products._status')
        </div>
    </div>
    <form method="POST" action="{{ route('admin.products.update', $product->id) }}" enctype="multipart/form-data" data-testid="product-edit-form" data-once data-busy-label="Đang lưu…">
        @csrf
        @method('PUT')
        <div class="cols cols-form">
            <div>@include('admin.products._form')</div>
            @include('admin.products._images')
        </div>
        @include('admin._save-bar', ['submit' => 'Lưu thay đổi', 'cancel' => route('admin.products.show', $product->id)])
    </form>
</div>
@endsection
