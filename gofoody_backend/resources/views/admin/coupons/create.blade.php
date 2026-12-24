@extends('admin.layout')

@section('title', 'Thêm mã giảm giá')

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.coupons.index'])</p>
            <h1>Thêm mã giảm giá</h1>
        </div>
    </div>
    <p class="muted">Mã mới ở trạng thái tắt; bấm Bật ở danh sách khi sẵn sàng.</p>
    <form method="POST" action="{{ route('admin.coupons.store') }}" data-testid="coupon-create-form" data-once>
        @csrf
        @include('admin.coupons._form', ['coupon' => null])
        @include('admin._save-bar', ['submit' => 'Lưu mã', 'cancel' => \App\Support\AdminList::url('admin.coupons.index')])
    </form>
</div>
@endsection
