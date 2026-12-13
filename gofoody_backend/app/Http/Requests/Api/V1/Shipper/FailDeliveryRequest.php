<?php

namespace App\Http\Requests\Api\V1\Shipper;

use App\Enums\DeliveryFailureReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /shipper/orders/{id}/fail {reason, note}. note bắt buộc khi reason=other.
class FailDeliveryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::enum(DeliveryFailureReason::class)],
            'note' => ['nullable', 'required_if:reason,other', 'string', 'max:255'],
        ];
    }

    // Câu mặc định của required_if lộ "khi reason là other"; dùng câu của required (giống OrderTransitionRequest).
    public function messages(): array
    {
        return ['note.required_if' => __('validation.required')];
    }

    public function attributes(): array
    {
        return ['reason' => __('validation.attributes.failure_reason')];
    }
}
