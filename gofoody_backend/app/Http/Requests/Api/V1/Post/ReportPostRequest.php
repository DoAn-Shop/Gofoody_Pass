<?php

namespace App\Http\Requests\Api\V1\Post;

use App\Enums\ReviewReportReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /posts/{id}/report và /posts/{id}/comments/{commentId}/report. Dùng chung bộ lý do với báo cáo đánh giá.
class ReportPostRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::enum(ReviewReportReason::class)],
            'detail' => ['nullable', 'string', 'max:500'],
        ];
    }
}
