<?php

namespace App\Http\Requests\Admin;

use App\Enums\AdminAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/activity-logs: lọc theo thao tác.
class ActivityLogIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.activity-logs.index';

    public function rules(): array
    {
        return [
            'action' => ['nullable', Rule::enum(AdminAction::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['action' => 'thao tác', 'page' => 'trang'];
    }
}
