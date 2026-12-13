<?php

namespace App\Http\Requests\Admin\Minigame;

use App\Enums\CouponType;
use App\Enums\MinigameGame as GameSlug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Phần thưởng Minigame. coupon_type trống = ô "không trúng" (chỉ Vòng quay). Loại % bắt buộc có mức giảm tối đa
// vì chi phí ngân sách = mức giảm tối đa cam kết. Quiz không dùng trọng số.
class SavePrizeRequest extends FormRequest
{
    private const MONEY_MAX = 999999999;

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }

    public function rules(): array
    {
        $type = CouponType::tryFrom((string) $this->input('coupon_type'));
        $quiz = $this->route('game') === GameSlug::IngredientQuiz->value;

        return [
            'name' => ['required', 'string', 'max:100'],
            'coupon_type' => [$quiz ? 'required' : 'nullable', Rule::enum(CouponType::class)],
            'value' => $type ? ['required', 'integer', 'min:1', 'max:'.($type->isPercent() ? 100 : self::MONEY_MAX)] : ['nullable', 'integer', 'in:0'],
            'max_discount_amount' => $type?->isPercent() ? ['required', 'integer', 'min:1', 'max:'.self::MONEY_MAX] : ['nullable', 'prohibited'],
            'min_order_amount' => ['required', 'integer', 'min:0', 'max:'.self::MONEY_MAX],
            'valid_days' => ['required', 'integer', 'min:1', 'max:90'],
            'weight' => $quiz ? ['nullable', 'integer', 'in:0'] : ['required', 'integer', 'min:0', 'max:1000000'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['max_discount_amount.required' => __('api.minigame.percent_needs_max')];
    }

    public function attributes(): array
    {
        return ['name' => 'tên', 'coupon_type' => 'loại voucher', 'value' => 'mức giảm', 'max_discount_amount' => 'giảm tối đa',
            'min_order_amount' => 'đơn tối thiểu', 'valid_days' => 'số ngày hiệu lực', 'weight' => 'trọng số', 'stock' => 'số lượng'];
    }

    /** Dữ liệu sạch cho model: ô không trúng luôn value 0, không trần. */
    public function prize(): array
    {
        $d = $this->validated();

        return [
            ...$d,
            'coupon_type' => $d['coupon_type'] ?? null,
            'value' => (int) ($d['value'] ?? 0),
            'max_discount_amount' => $d['max_discount_amount'] ?? null,
            'weight' => (int) ($d['weight'] ?? 0),
            'stock' => $d['stock'] ?? null,
            'sort_order' => (int) ($d['sort_order'] ?? 0),
        ];
    }
}
