@extends('admin.layout')

@section('title', ($prize->exists ? 'Sửa' : 'Thêm').' phần thưởng')

@php $quiz = $game->slug === 'ingredient_quiz'; @endphp

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back"><a href="{{ route('admin.minigame.index') }}">Quay lại Minigame</a></p>
            <h1>{{ $prize->exists ? 'Sửa' : 'Thêm' }} phần thưởng – {{ $game->name }}</h1>
        </div>
    </div>
    @include('admin.minigame._errors')
    @if ($prize->exists)
        <p class="muted">Đã trúng {{ $prize->awarded_count }}, đang giữ chỗ {{ $prize->reserved_count }}. Voucher đã phát giữ nguyên cấu hình cũ.</p>
    @endif
    <form method="POST" action="{{ $prize->exists ? route('admin.minigame.prizes.update', [$game->slug, $prize->id]) : route('admin.minigame.prizes.store', $game->slug) }}" data-testid="prize-form">
        @csrf
        @if ($prize->exists)
            @method('PUT')
        @endif
        <div class="cols cols-even">
            <div>
                <section class="card">
                    <h2>Thông tin phần thưởng</h2>
                    <div class="form-grid">
                        <div class="field-wide">
                            <label for="name">Tên hiển thị</label>
                            <input type="text" id="name" name="name" maxlength="100" required value="{{ old('name', $prize->name) }}">
                        </div>
                        <div>
                            <label for="coupon_type">Loại voucher</label>
                            <select id="coupon_type" name="coupon_type">
                                @unless ($quiz)
                                    <option value="">Không trúng (ô trống)</option>
                                @endunless
                                @foreach (\App\Enums\CouponType::cases() as $type)
                                    <option value="{{ $type->value }}" @selected(old('coupon_type', $prize->coupon_type?->value) === $type->value)>{{ $type->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="value">Mức giảm (đ hoặc %)</label>
                            <input type="number" id="value" name="value" min="0" required value="{{ old('value', $prize->value ?? 0) }}">
                        </div>
                    </div>
                    <div>
                        <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $prize->is_active))> Đang bật</label>
                    </div>
                </section>
            </div>
            <div>
                <section class="card">
                    <h2>Điều kiện và thời hạn</h2>
                    <div class="form-grid">
                        <div>
                            <label for="max_discount_amount">Giảm tối đa (bắt buộc với loại %)</label>
                            <input type="number" id="max_discount_amount" name="max_discount_amount" min="1" value="{{ old('max_discount_amount', $prize->max_discount_amount) }}">
                        </div>
                        <div>
                            <label for="min_order_amount">Đơn tối thiểu (đ)</label>
                            <input type="number" id="min_order_amount" name="min_order_amount" min="0" required value="{{ old('min_order_amount', $prize->min_order_amount ?? 0) }}">
                        </div>
                        <div>
                            <label for="valid_days">Hiệu lực (ngày)</label>
                            <input type="number" id="valid_days" name="valid_days" min="1" max="90" required value="{{ old('valid_days', $prize->valid_days) }}">
                        </div>
                    </div>
                </section>
                <section class="card">
                    <h2>Số lượng và thứ tự</h2>
                    <div class="form-grid">
                        @unless ($quiz)
                            <div>
                                <label for="weight">Trọng số</label>
                                <input type="number" id="weight" name="weight" min="0" required value="{{ old('weight', $prize->weight ?? 0) }}">
                            </div>
                        @endunless
                        <div>
                            <label for="stock">Số lượng tối đa</label>
                            <input type="number" id="stock" name="stock" min="0" placeholder="Không giới hạn" value="{{ old('stock', $prize->stock) }}">
                        </div>
                        <div>
                            <label for="sort_order">Thứ tự</label>
                            <input type="number" id="sort_order" name="sort_order" min="0" value="{{ old('sort_order', $prize->sort_order ?? 0) }}">
                        </div>
                    </div>
                </section>
            </div>
        </div>
        @include('admin._save-bar', ['submit' => 'Lưu', 'cancel' => route('admin.minigame.index')])
    </form>
</div>
@endsection
