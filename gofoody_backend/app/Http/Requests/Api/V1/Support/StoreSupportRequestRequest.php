<?php

namespace App\Http\Requests\Api\V1\Support;

use App\Enums\SupportRequestType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /orders/{id}/support-requests.
class StoreSupportRequestRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(SupportRequestType::class)],
            'content' => ['required', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        // Theo locale của request, tiếng Việt giữ nguyên câu cũ.
        return ['type' => __('validation.attributes.support_type'), 'content' => __('validation.attributes.content')];
    }
}
