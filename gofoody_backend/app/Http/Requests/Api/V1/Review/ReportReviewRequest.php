<?php

namespace App\Http\Requests\Api\V1\Review;

use App\Enums\ReviewReportReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /reviews/{id}/report.
class ReportReviewRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::enum(ReviewReportReason::class)],
            'detail' => ['nullable', 'string', 'max:500'],
        ];
    }
}
