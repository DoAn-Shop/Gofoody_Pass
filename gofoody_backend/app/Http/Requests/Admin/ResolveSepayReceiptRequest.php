<?php

namespace App\Http\Requests\Admin;

use App\Enums\RefundMethod;
use App\Enums\SepayResolution;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Kết luận đối soát. Ghi nhận đã hoàn phải có cách hoàn, mã tham chiếu và lời xác nhận tiền đã thực sự chuyển.
class ResolveSepayReceiptRequest extends FormRequest
{
    public function rules(): array
    {
        $refunded = SepayResolution::Refunded->value;

        return [
            'resolution' => ['required', Rule::enum(SepayResolution::class)->except([SepayResolution::Confirmed])],
            'refund_method' => ['nullable', "required_if:resolution,$refunded", Rule::enum(RefundMethod::class)->except([RefundMethod::VnpayManual])],
            'refund_reference' => ['nullable', "required_if:resolution,$refunded", 'string', 'max:100'],
            'note' => ['required', 'string', 'max:500'],
            'confirmed' => ["accepted_if:resolution,$refunded"],
        ];
    }

    public function attributes(): array
    {
        return [
            'resolution' => 'kết luận',
            'refund_method' => 'phương thức hoàn',
            'refund_reference' => 'mã tham chiếu hoàn',
            'note' => 'căn cứ xử lý',
            'confirmed' => 'xác nhận đã chuyển tiền',
        ];
    }

    public function messages(): array
    {
        $needed = 'Cần nhập :attribute khi ghi nhận đã hoàn tiền.';

        return ['refund_method.required_if' => $needed, 'refund_reference.required_if' => $needed, 'confirmed.accepted_if' => 'Cần xác nhận tiền đã thực sự được chuyển cho khách.'];
    }
}
