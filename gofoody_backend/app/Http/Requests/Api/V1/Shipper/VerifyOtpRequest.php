<?php

namespace App\Http\Requests\Api\V1\Shipper;

use Illuminate\Foundation\Http\FormRequest;

// POST /shipper/orders/{id}/verify-otp {otp}. Sai định dạng → 422 VALIDATION_ERROR, không tính lần sai.
class VerifyOtpRequest extends FormRequest
{
    public function rules(): array
    {
        return ['otp' => ['required', 'string', 'regex:/^\d{6}$/']];
    }

    public function attributes(): array
    {
        return ['otp' => __('validation.attributes.otp')];
    }
}
