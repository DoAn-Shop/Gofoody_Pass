<?php

namespace App\Http\Requests\Api\V1\Shipper;

use Illuminate\Foundation\Http\FormRequest;

// GET /shipper/orders. Không gửi tab → active.
class ShipperOrderIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tab' => ['nullable', 'in:active,history'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
