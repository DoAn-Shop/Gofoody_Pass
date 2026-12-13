<?php

namespace App\Http\Requests\Admin;

use App\Enums\SupportRequestStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// PATCH /admin/support-requests/{id}: không đổi trạng thái thì phải có phản hồi; đóng yêu cầu phải nêu kết quả.
class UpdateSupportRequestRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(SupportRequestStatus::class)],
            'note' => ['nullable', 'string', 'max:1000', 'required_without:status', 'required_if:status,resolved,rejected'],
        ];
    }

    public function attributes(): array
    {
        return ['status' => 'trạng thái', 'note' => 'phản hồi'];
    }
}
