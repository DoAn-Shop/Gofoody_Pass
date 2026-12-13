<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

// PUT /admin/settings: đủ 18 key EDITABLE (15 + 3 ngưỡng VIP), giới hạn theo nơi đang đọc (ShippingFeeService, OrderService, BatchController, chatbot, Flutter PublicSettings).
class UpdateSettingsRequest extends FormRequest
{
    private const WEIGHT_KEYS = ['category', 'purchase', 'favorite_view', 'popularity'];

    // Trình duyệt gửi textarea với CRLF; đưa về LF như dữ liệu seed để không bị coi là "đã đổi chính sách".
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('store_policies'))) {
            $this->merge(['store_policies' => str_replace(["\r\n", "\r"], "\n", $this->input('store_policies'))]);
        }
    }

    public function rules(): array
    {
        $rules = [
            'store_name' => ['required', 'string', 'max:100'],
            'store_address' => ['required', 'string', 'max:255'],
            'store_lat' => ['required', 'numeric', 'between:-90,90'],
            'store_lng' => ['required', 'numeric', 'between:-180,180'],
            // Flutter đọc store_hours.open/close là chuỗi; chỉ trong cùng ngày, không hỗ trợ mở qua đêm.
            'store_hours' => ['required', 'array:open,close'],
            'store_hours.open' => ['required', 'date_format:H:i'],
            'store_hours.close' => ['required', 'date_format:H:i', 'after:store_hours.open'],
            'shipping_base_fee' => ['required', 'integer', 'between:0,1000000'],
            'shipping_fee_per_km' => ['required', 'integer', 'between:0,1000000'],
            'shipping_free_km' => ['required', 'integer', 'between:0,100'],
            'shipping_max_radius_km' => ['required', 'integer', 'between:1,100'],
            // Trần bằng trần subtotal của /shipping/quote.
            'shipping_free_threshold' => ['required', 'integer', 'between:0,999999999'],
            'reserve_minutes_vnpay' => ['required', 'integer', 'between:5,60'],
            'auto_complete_hours' => ['required', 'integer', 'between:1,720'],
            'expiry_warning_days' => ['required', 'integer', 'between:1,90'],
            'store_policies' => ['required', 'string', 'max:5000'],
            'recommendation_weights' => ['required', 'array:'.implode(',', self::WEIGHT_KEYS)],
            // Số nguyên dương, tăng dần nghiêm ngặt Bạc < Vàng < Kim cương.
            'vip_silver_min_spend' => ['required', 'integer', 'between:1,999999999'],
            'vip_gold_min_spend' => ['required', 'integer', 'max:999999999', 'gt:vip_silver_min_spend'],
            'vip_diamond_min_spend' => ['required', 'integer', 'max:999999999', 'gt:vip_gold_min_spend'],
        ];
        foreach (self::WEIGHT_KEYS as $key) {
            $rules["recommendation_weights.$key"] = ['required', 'numeric', 'between:0,1'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['recommendation_weights', ...array_map(fn ($k) => "recommendation_weights.$k", self::WEIGHT_KEYS)])) {
                return;
            }
            $sum = array_sum(array_map('floatval', (array) $this->input('recommendation_weights')));
            if (abs($sum - 1) > 0.001) {
                $validator->errors()->add('recommendation_weights', 'Tổng 4 trọng số gợi ý phải bằng 1 (hiện là '.round($sum, 3).').');
            }
        }];
    }

    // Giá trị đúng kiểu để SettingService lưu; JSON giữ đúng cấu trúc đang có (giờ là chuỗi, trọng số là số thực).
    /** @return array<string, mixed> */
    public function settings(): array
    {
        $data = $this->validated();
        $data['store_hours'] = ['open' => $data['store_hours']['open'], 'close' => $data['store_hours']['close']];
        $weights = [];
        foreach (self::WEIGHT_KEYS as $key) {
            $weights[$key] = (float) $data['recommendation_weights'][$key];
        }
        $data['recommendation_weights'] = $weights;

        return $data;
    }

    public function attributes(): array
    {
        return [
            'store_name' => 'tên cửa hàng',
            'store_address' => 'địa chỉ cửa hàng',
            'store_lat' => 'vĩ độ',
            'store_lng' => 'kinh độ',
            'store_hours.open' => 'giờ mở cửa',
            'store_hours.close' => 'giờ đóng cửa',
            'shipping_base_fee' => 'phí giao cơ bản',
            'shipping_fee_per_km' => 'phí mỗi km',
            'shipping_free_km' => 'số km tính trong phí cơ bản',
            'shipping_max_radius_km' => 'bán kính giao',
            'shipping_free_threshold' => 'ngưỡng miễn phí giao',
            'reserve_minutes_vnpay' => 'thời gian giữ hàng VNPay',
            'auto_complete_hours' => 'số giờ tự hoàn thành đơn',
            'expiry_warning_days' => 'số ngày cảnh báo hết hạn',
            'store_policies' => 'chính sách cửa hàng',
            'recommendation_weights' => 'trọng số gợi ý',
            'recommendation_weights.category' => 'trọng số danh mục',
            'recommendation_weights.purchase' => 'trọng số đã mua',
            'recommendation_weights.favorite_view' => 'trọng số yêu thích/đã xem',
            'recommendation_weights.popularity' => 'trọng số phổ biến',
            'vip_silver_min_spend' => 'ngưỡng hạng Bạc',
            'vip_gold_min_spend' => 'ngưỡng hạng Vàng',
            'vip_diamond_min_spend' => 'ngưỡng hạng Kim cương',
        ];
    }
}
