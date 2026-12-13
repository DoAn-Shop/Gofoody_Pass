<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

// DELETE /admin/batches/{id} = Lưu trữ lô. expected_disposal = số lượng Admin đã xác nhận trong hộp thoại;
// InventoryService so lại sau khi khóa lô, lệch → 409 BATCH_STATE_CHANGED.
class ArchiveBatchRequest extends FormRequest
{
    public function rules(): array
    {
        return ['expected_disposal' => ['required', 'integer', 'min:0']];
    }
}
