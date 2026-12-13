{{-- Thêm sản phẩm. SP mới luôn ẩn; lưu xong chuyển sang trang sửa để thêm ảnh. --}}
@extends('admin.layout')

@section('title', 'Thêm sản phẩm')

@section('content')
<p class="back"><a href="{{ route('admin.products.index') }}">Quay lại danh sách sản phẩm</a></p>

<div class="card form-card">
    <h1>Thêm sản phẩm</h1>
    <p class="muted">Sản phẩm mới ở trạng thái ẩn. Sau khi lưu, bạn thêm ảnh ở trang sửa và nhập lô trước khi mở bán.</p>
    <form method="POST" action="{{ route('admin.products.store') }}" data-testid="product-create-form" data-once>
        @csrf
        @include('admin.products._form', ['product' => null, 'unitLocked' => false])
        <div class="actions">
            <button type="submit">Lưu sản phẩm</button>
        </div>
    </form>
</div>
@endsection
