@extends('admin.layout')

@section('title', 'Cấu hình hệ thống')

@php
    $missing = array_keys(array_filter(array_intersect_key($values, \App\Services\Settings\SettingService::EDITABLE), fn ($v) => $v === null));
    $hours = is_array($values['store_hours']) ? $values['store_hours'] : [];
    $weights = is_array($values['recommendation_weights']) ? $values['recommendation_weights'] : [];
    // [name, nhãn, type, thuộc tính thêm, gợi ý]
    $groups = [
        'Cửa hàng' => [
            ['store_name', 'Tên cửa hàng', 'text', 'maxlength=100'],
            ['store_address', 'Địa chỉ cửa hàng', 'text', 'maxlength=255'],
            ['store_lat', 'Vĩ độ', 'number', 'step=any min=-90 max=90'],
            ['store_lng', 'Kinh độ', 'number', 'step=any min=-180 max=180'],
        ],
        'Giao hàng (VNĐ, km)' => [
            ['shipping_base_fee', 'Phí giao cơ bản', 'number', 'step=1 min=0 max=1000000'],
            ['shipping_free_km', 'Số km đã gồm trong phí cơ bản', 'number', 'step=1 min=0 max=100'],
            ['shipping_fee_per_km', 'Phí mỗi km tiếp theo', 'number', 'step=1 min=0 max=1000000'],
            ['shipping_max_radius_km', 'Bán kính giao tối đa', 'number', 'step=1 min=1 max=100'],
            ['shipping_free_threshold', 'Giá miễn phí giao', 'number', 'step=1 min=0 max=999999999'],
        ],
        'Vận hành' => [
            ['reserve_minutes_vnpay', 'Time giữ hàng thanh toán online (phút)', 'number', 'step=1 min=5 max=60'],
            ['auto_complete_hours', 'Tự hoàn thành đơn sau khi giao (giờ)', 'number', 'step=1 min=1 max=720'],
            ['expiry_warning_days', 'Cảnh báo lô sắp hết hạn trước (ngày)', 'number', 'step=1 min=1 max=90'],
        ],
        'Hạng thành viên VIP (VNĐ)' => [
            ['vip_silver_min_spend', 'Chi tiêu tối thiểu hạng Bạc', 'number', 'step=1 min=1 max=999999999'],
            ['vip_gold_min_spend', 'Chi tiêu tối thiểu hạng Vàng', 'number', 'step=1 min=1 max=999999999'],
            ['vip_diamond_min_spend', 'Chi tiêu tối thiểu hạng Kim cương', 'number', 'step=1 min=1 max=999999999'],
        ],
    ];
    // Một dòng ghi chú ngắn cho cả nhóm thay cho gợi ý dài dưới từng ô.
    $notes = [
        'Vận hành' => 'Thời gian giữ hàng áp dụng cho đơn thanh toán trực tuyến mới.',
    ];
    $field = fn (string $name) => old($name, $values[$name] ?? '');
@endphp

@section('content')
<div class="page">
    <div class="page-head"><h1>Cấu hình hệ thống</h1></div>
    @foreach ((array) session('setting_warnings') as $warning)
        <div class="flash flash-error" role="status" data-testid="setting-warning"><p>{{ $warning }}</p></div>
    @endforeach

    @if ($missing)
        <div class="flash flash-error" role="alert" data-testid="setting-missing">
            <p>Thiếu hoặc sai kiểu cấu hình: {{ implode(', ', array_map(fn ($k) => \App\Services\Settings\SettingService::LABELS[$k][0] ?? $k, $missing)) }}. Không thể lưu cho tới khi bổ sung dữ liệu cấu hình.</p>
        </div>
    @endif

    <form class="settings-form" method="POST" action="{{ route('admin.settings.update') }}" data-testid="settings-form" data-once>
        @csrf
        @method('PUT')
        <div class="cols cols-even">
            @foreach ($groups as $title => $fields)
                <fieldset class="card">
                    <legend><h2>{{ $title }}</h2></legend>
                    @if (isset($notes[$title]))<p class="muted">{{ $notes[$title] }}</p>@endif
                    <div @class(['form-grid', 'operation-fields' => $title === 'Vận hành'])>
                        @foreach ($fields as [$name, $label, $type, $attrs])
                            <div @class(['field-wide' => in_array($name, ['store_name', 'store_address'], true)])>
                                <label for="{{ $name }}">{{ $label }} *</label>
                                @if ($name === 'store_address')
                                    <textarea id="{{ $name }}" name="{{ $name }}" rows="2" {!! $attrs !!} required
                                        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>{{ $field($name) }}</textarea>
                                @else
                                    <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" value="{{ $field($name) }}" {!! $attrs !!} required
                                        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
                                @endif
                                @error($name)<p class="error" id="{{ $name }}-error">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                        @if ($title === 'Cửa hàng')
                            @foreach (['open' => 'Giờ mở cửa', 'close' => 'Giờ đóng cửa'] as $part => $label)
                                <div>
                                    <label for="store_hours_{{ $part }}">{{ $label }} *</label>
                                    <input type="time" id="store_hours_{{ $part }}" name="store_hours[{{ $part }}]" value="{{ old("store_hours.$part", $hours[$part] ?? '') }}" required
                                        @error("store_hours.$part") aria-invalid="true" aria-describedby="store_hours_{{ $part }}-error" @enderror>
                                    @error("store_hours.$part")<p class="error" id="store_hours_{{ $part }}-error">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                        @endif
                    </div>
                </fieldset>
            @endforeach
        </div>
        <fieldset class="card">
            <legend><h2>Trọng số gợi ý sản phẩm</h2></legend>
            <p class="muted" id="weights-hint">Mỗi trọng số từ 0 đến 1, tổng bằng 1. Dùng cho mục “Gợi ý cho bạn” ở trang chủ app.</p>
            <div class="form-grid">
                @foreach (['category' => 'Danh mục quan tâm', 'purchase' => 'Đã mua', 'favorite_view' => 'Yêu thích/đã xem', 'popularity' => 'Phổ biến'] as $key => $label)
                    <div>
                        <label for="weight_{{ $key }}">{{ $label }} *</label>
                        <input type="number" id="weight_{{ $key }}" name="recommendation_weights[{{ $key }}]" value="{{ old("recommendation_weights.$key", $weights[$key] ?? '') }}" step="any" min="0" max="1" required aria-describedby="weights-hint @error("recommendation_weights.$key") weight_{{ $key }}-error @enderror"
                            @error("recommendation_weights.$key") aria-invalid="true" @enderror>
                        @error("recommendation_weights.$key")<p class="error" id="weight_{{ $key }}-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            @error('recommendation_weights')<p class="error" data-testid="weights-error">{{ $message }}</p>@enderror
        </fieldset>
        <fieldset class="card">
            <legend><h2>Chính sách cửa hàng</h2></legend>
            <label for="store_policies">Nội dung chính sách *</label>
            <textarea id="store_policies" name="store_policies" rows="8" maxlength="5000" required @error('store_policies') aria-describedby="store_policies-error" @enderror @error('store_policies') aria-invalid="true" @enderror>{{ $field('store_policies') }}</textarea>
            @error('store_policies')<p class="error" id="store_policies-error">{{ $message }}</p>@enderror
        </fieldset>
        @include('admin._save-bar', ['submit' => 'Lưu cấu hình', 'saveDisabled' => $missing])
    </form>
</div>
@endsection
