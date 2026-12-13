<?php

namespace App\Http\Requests\Api\V1\Order;

use Illuminate\Foundation\Http\FormRequest;

// GET /orders. Không gửi status → mọi đơn; to_review là bộ lọc, không phải nhóm trạng thái.
class OrderIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'in:active,completed,cancelled,pending_payment,processing,shipping,to_review'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
