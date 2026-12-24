<?php

namespace App\Http\Requests\Admin;

use App\Enums\SepayOutcome;
use App\Enums\SepayReviewState;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/sepay-receipts: giá trị lọc sai → về danh sách kèm lỗi.
class SepayReceiptIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.sepay-receipts.index';

    public function rules(): array
    {
        return [
            'state' => ['nullable', Rule::enum(SepayReviewState::class)],
            'outcome' => ['nullable', Rule::enum(SepayOutcome::class)],
            'q' => ['nullable', 'string', 'max:64'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['state' => 'tình trạng', 'outcome' => 'kết quả', 'q' => 'từ khóa', 'page' => 'trang'];
    }
}
