@extends('admin.layout')

@section('title', 'Thêm sản phẩm')

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.products.index'])</p>
            <div>
                <h1>Thêm sản phẩm</h1>
                <p>Sản phẩm mới ở trạng thái ẩn. Nhập lô trước khi mở bán.</p>
            </div>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.products.store') }}" enctype="multipart/form-data" data-testid="product-create-form" data-once data-busy-label="Đang lưu…">
        @csrf
        <div class="cols cols-form">
            <div>@include('admin.products._form', ['product' => null, 'unitLocked' => false])</div>
            @include('admin.products._images', ['product' => null])
        </div>
        @include('admin._save-bar', ['submit' => 'Lưu sản phẩm', 'cancel' => \App\Support\AdminList::url('admin.products.index')])
    </form>
</div>
@endsection
