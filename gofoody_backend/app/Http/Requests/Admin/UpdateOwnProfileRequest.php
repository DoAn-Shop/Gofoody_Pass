<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Api\V1\Me\UpdateProfileRequest;
use Illuminate\Foundation\Http\FormRequest;

// Admin/Staff chỉ tự sửa ngày sinh và địa chỉ cá nhân; tên/email/SĐT chỉ đọc nên gửi lên bị từ chối.
// Form luôn gửi cả hai ô; ô để trống thành null (ConvertEmptyStringsToNull) nghĩa là xóa.
class UpdateOwnProfileRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'birth_date' => UpdateProfileRequest::BIRTH_DATE_RULES,
            'personal_address' => UpdateProfileRequest::PERSONAL_ADDRESS_RULES,
            'name' => ['prohibited'],
            'email' => ['prohibited'],
            'phone' => ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return ['birth_date' => 'ngày sinh', 'personal_address' => 'địa chỉ cá nhân'];
    }
}
