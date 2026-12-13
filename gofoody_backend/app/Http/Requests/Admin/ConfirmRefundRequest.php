<?php

namespace App\Http\Requests\Admin;

use App\Enums\RefundMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /admin/support-requests/{id}/confirm-refund: bắt buộc thông tin đối chiếu và lời xác nhận tiền đã thực sự chuyển.
class ConfirmRefundRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'payment_id' => ['required', 'integer', 'min:1'],
            'refund_amount' => ['required', 'integer', 'min:1'],
            'refund_method' => ['required', Rule::enum(RefundMethod::class)],
            'refund_reference' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
            'confirmed' => ['accepted'],
        ];
    }

    public function attributes(): array
    {
        return [
            'payment_id' => 'lần thanh toán',
            'refund_amount' => 'số tiền hoàn',
            'refund_method' => 'phương thức hoàn',
            'refund_reference' => 'mã tham chiếu',
            'note' => 'ghi chú',
            'confirmed' => 'xác nhận đã chuyển tiền',
        ];
    }
}
