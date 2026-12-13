<?php

namespace App\Http\Requests\Admin\Minigame;

use App\Enums\MinigameAttemptStatus;
use App\Enums\MinigameGame as GameSlug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/minigame/attempts: lọc sai → về danh sách kèm lỗi.
class AttemptIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.minigame.attempts';

    public function rules(): array
    {
        return [
            'game' => ['nullable', Rule::enum(GameSlug::class)],
            'status' => ['nullable', Rule::enum(MinigameAttemptStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['game' => 'trò chơi', 'status' => 'trạng thái', 'q' => 'khách hàng', 'from' => 'từ ngày', 'to' => 'đến ngày', 'page' => 'trang'];
    }
}
