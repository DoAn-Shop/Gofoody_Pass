<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

// POST /admin/orders/{id}/assign {shipper_id}. Shipper hợp lệ (role, active) do DeliveryService kiểm.
class AssignShipperRequest extends FormRequest
{
    public function rules(): array
    {
        return ['shipper_id' => ['required', 'integer', 'min:1']];
    }
}
