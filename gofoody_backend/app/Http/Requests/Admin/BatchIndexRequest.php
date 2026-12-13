<?php

namespace App\Http\Requests\Admin;

use App\Enums\BatchStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/batches: giá trị lọc sai → về danh sách kèm lỗi, giống OrderIndexRequest.
class BatchIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.batches.index';

    public function rules(): array
    {
        return [
            'product_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(BatchStatus::class)->except(BatchStatus::Archived)],
            'expiry' => ['nullable', Rule::in(['soon', 'expired'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['product_id' => 'sản phẩm', 'status' => 'trạng thái', 'expiry' => 'hạn sử dụng', 'page' => 'trang'];
    }
}
