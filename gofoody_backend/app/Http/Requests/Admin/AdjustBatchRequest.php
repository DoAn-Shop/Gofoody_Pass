<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

// POST /admin/batches/{id}/adjust. Giới hạn trên theo tồn thực tế do InventoryService kiểm sau khi khóa lô.
class AdjustBatchRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
