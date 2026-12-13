<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /admin/batches. SP đang ẩn được nhập, SP đã xóa mềm thì không. Mã lô trùng do InventoryService báo.
class StoreBatchRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'batch_code' => ['nullable', 'string', 'max:50'],
            'mfg_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'exp_date' => ['required', 'date_format:Y-m-d', 'after:today', 'after:mfg_date'],
            'imported_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:mfg_date'],
            'quantity_imported' => ['required', 'integer', 'min:1', 'max:1000000'],
            'import_price' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['mfg_date' => 'ngày sản xuất', 'import_price' => 'giá nhập'];
    }
}
