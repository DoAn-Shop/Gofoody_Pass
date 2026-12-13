<?php

namespace App\Http\Requests\Admin;

use App\Enums\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /admin/orders/{id}/transition {to, note, reason}. Cạnh hợp lệ do OrderStatusService kiểm (409).
class OrderTransitionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'to' => ['required', Rule::enum(OrderStatus::class)],
            'reason' => ['nullable', 'required_if:to,cancelled', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    // Câu mặc định của required_if lộ "khi to là cancelled"; dùng câu của required giống khách hủy.
    public function messages(): array
    {
        return ['reason.required_if' => __('validation.required')];
    }

    public function attributes(): array
    {
        return ['reason' => __('validation.attributes.cancel_reason')];
    }
}
