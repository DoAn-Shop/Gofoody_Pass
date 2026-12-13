<?php

namespace App\Http\Requests\Admin;

use App\Enums\ReviewReportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/review-reports: giá trị lọc sai → về danh sách kèm lỗi, cùng cách với yêu cầu hỗ trợ.
class ReviewReportIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.review-reports.index';

    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(ReviewReportStatus::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['status' => 'trạng thái', 'page' => 'trang'];
    }
}
