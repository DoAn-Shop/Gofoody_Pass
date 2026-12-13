<?php

namespace App\Http\Requests\Admin;

use App\Enums\CouponScope;
use App\Enums\CouponType;
use App\Enums\VipTier;
use App\Services\Coupon\CouponService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Thêm/sửa mã giảm giá. Giới hạn theo cột coupons. Không nhận used_count/is_active; scope chỉ "all",
// category_id bị từ chối. Trường khóa khi đã có đơn kiểm ở AdminCouponService dưới khóa dòng.
class SaveCouponRequest extends FormRequest
{
    private const DATETIME = 'date_format:Y-m-d\TH:i';

    private const MONEY_MAX = 999999999;

    protected function prepareForValidation(): void
    {
        // Lưu chữ hoa như CouponService::normalize để unique không phân biệt hoa thường và khớp lúc khách nhập.
        if (is_string($this->input('code'))) {
            $this->merge(['code' => CouponService::normalize($this->input('code'))]);
        }
    }

    public function rules(): array
    {
        // percent và ship_pct: mức giảm 1–100 và được đặt trần giảm tối đa.
        $percent = (bool) CouponType::tryFrom((string) $this->input('type'))?->isPercent();
        $creating = $this->route('coupon') === null;

        return [
            'code' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($this->route('coupon'))],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(CouponType::class)],
            'value' => ['required', 'integer', 'min:1', 'max:'.($percent ? 100 : self::MONEY_MAX)],
            'min_order_amount' => ['required', 'integer', 'min:0', 'max:'.self::MONEY_MAX],
            // Mã cố định đã là số tiền giảm, trần giảm chỉ có nghĩa với phần trăm.
            'max_discount_amount' => $percent ? ['nullable', 'integer', 'min:1', 'max:'.self::MONEY_MAX] : ['prohibited'],
            'starts_at' => ['required', self::DATETIME],
            'ends_at' => ['required', self::DATETIME, 'after:starts_at', ...($creating ? ['after:now'] : [])],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            'per_user_limit' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'scope' => ['sometimes', Rule::in([CouponScope::All->value])],
            'category_id' => ['prohibited'],
            // Độc lập is_active. Không gửi → tạo mới riêng tư (default cột), sửa giữ giá trị cũ.
            'is_public' => ['sometimes', 'boolean'],
            // Chỉ Bạc/Vàng/Kim cương; trống (→ null) = mọi hạng. Không gửi → sửa giữ giá trị cũ.
            'min_tier' => ['nullable', Rule::in(array_map(fn (VipTier $t) => $t->value, VipTier::couponTiers()))],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'Mã chỉ gồm chữ cái không dấu, chữ số, dấu gạch ngang hoặc gạch dưới.',
            'max_discount_amount.prohibited' => 'Mã giảm số tiền cố định (tạm tính hoặc phí giao) không dùng giảm tối đa, hãy để trống.',
            'scope.in' => 'Hiện chỉ hỗ trợ mã áp dụng cho toàn bộ đơn hàng.',
            'category_id.prohibited' => 'Hiện chưa hỗ trợ mã theo danh mục.',
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => 'mã', 'name' => 'tên chương trình', 'type' => 'loại giảm', 'value' => 'mức giảm',
            'min_order_amount' => 'đơn tối thiểu', 'max_discount_amount' => 'giảm tối đa',
            'starts_at' => 'thời điểm bắt đầu', 'ends_at' => 'thời điểm kết thúc',
            'usage_limit' => 'tổng lượt dùng', 'per_user_limit' => 'lượt dùng mỗi khách',
            'scope' => 'phạm vi', 'category_id' => 'danh mục',
            'is_public' => 'hiển thị trong app khách',
            'min_tier' => 'hạng tối thiểu',
        ];
    }
}
