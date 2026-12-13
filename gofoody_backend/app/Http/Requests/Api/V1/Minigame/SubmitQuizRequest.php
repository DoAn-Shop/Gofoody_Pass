<?php

namespace App\Http\Requests\Api\V1\Minigame;

use App\Services\Minigame\IngredientQuizService;
use Illuminate\Foundation\Http\FormRequest;

// Client chỉ gửi lựa chọn theo thứ tự câu đã nhận (null = bỏ trống); server chấm điểm.
class SubmitQuizRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'answers' => ['present', 'array', 'list', 'size:'.IngredientQuizService::QUESTION_COUNT],
            'answers.*' => ['nullable', 'integer', 'min:0', 'max:'.(IngredientQuizService::OPTION_COUNT - 1)],
        ];
    }

    /** @return list<?int> */
    public function answers(): array
    {
        return array_map(fn ($a) => $a === null ? null : (int) $a, $this->validated('answers'));
    }
}
