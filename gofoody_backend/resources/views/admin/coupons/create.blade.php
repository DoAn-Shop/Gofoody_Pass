{{-- Thêm mã giảm giá. Mã mới luôn ở trạng thái tắt; bật ở danh sách sau khi kiểm lại. --}}
@extends('admin.layout')

@section('title', 'Thêm mã giảm giá')

@section('content')
<p class="back"><a href="{{ route('admin.coupons.index') }}">Quay lại mã giảm giá</a></p>

<div class="card form-card">
    <h1>Thêm mã giảm giá</h1>
    <p class="muted">Mã mới ở trạng thái tắt; bấm Bật ở danh sách khi sẵn sàng.</p>
    <form method="POST" action="{{ route('admin.coupons.store') }}" data-testid="coupon-create-form" data-once>
        @csrf
        @include('admin.coupons._form', ['coupon' => null])
        <div class="actions">
            <button type="submit">Lưu mã</button>
        </div>
    </form>
</div>
@endsection
