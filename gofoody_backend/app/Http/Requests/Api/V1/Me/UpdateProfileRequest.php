<?php

namespace App\Http\Requests\Api\V1\Me;

use App\Enums\CustomerType;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// PUT /me: customer và shipper. Gửi trường nào sửa trường đó; email không đổi được.
// Shipper chỉ sửa name/phone/birth_date: gửi trường khác (kể cả null/"") bị 422 (missing) thay vì lặng lẽ bỏ qua.
// birth_date (mọi vai trò dùng /me) và personal_address (chỉ khách): không gửi key = giữ nguyên, gửi null/"" = xóa.
class UpdateProfileRequest extends FormRequest
{
    private const SHIPPER_PROHIBITED = ['email', 'role', 'status', 'customer_type', 'locale', 'avatar_url', 'avatar_public_id', 'password', 'personal_address'];

    // Dùng chung với form hồ sơ Admin/Staff (Admin\UpdateOwnProfileRequest). date_format kiểm khứ hồi nên 2023-02-29 bị từ chối.
    public const BIRTH_DATE_RULES = ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'];

    public const PERSONAL_ADDRESS_RULES = ['nullable', 'string', 'max:255'];

    public function rules(): array
    {
        $rules = [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'phone' => ['sometimes', 'required', 'string', 'regex:/^0\d{9}$/', Rule::unique('users', 'phone')->ignore($this->user()->id)],
            'birth_date' => ['sometimes', ...self::BIRTH_DATE_RULES],
        ];

        if ($this->user()->role === UserRole::Shipper) {
            // missing (không phải prohibited): prohibited cho null/"" lọt qua → locale null 500, customer_type/personal_address null xóa cột.
            return $rules + array_fill_keys(self::SHIPPER_PROHIBITED, ['missing']);
        }

        return $rules + [
            'customer_type' => ['sometimes', 'required', Rule::enum(CustomerType::class)],
            'locale' => ['sometimes', 'required', 'in:vi,en'],
            'personal_address' => ['sometimes', ...self::PERSONAL_ADDRESS_RULES],
        ];
    }
}
