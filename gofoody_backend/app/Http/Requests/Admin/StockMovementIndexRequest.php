<?php

namespace App\Http\Requests\Admin;

use App\Enums\StockMovementType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/stock-movements: tìm theo mã lô/mã đơn, lọc loại, lọc theo lô.
class StockMovementIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.stock-movements.index';

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', Rule::enum(StockMovementType::class)],
            'batch_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['q' => 'từ khóa', 'type' => 'loại biến động', 'batch_id' => 'lô', 'page' => 'trang'];
    }
}
