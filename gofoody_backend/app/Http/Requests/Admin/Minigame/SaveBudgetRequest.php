<?php

namespace App\Http\Requests\Admin\Minigame;

use App\Enums\MinigameGame as GameSlug;
use App\Models\MinigameBudget;
use App\Services\Minigame\AdminMinigameService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Trần ngân sách tháng này hoặc tháng sau, theo phạm vi tổng hoặc từng trò.
class SaveBudgetRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'scope' => ['required', Rule::in([MinigameBudget::GLOBAL, ...array_column(GameSlug::cases(), 'value')])],
            'period' => ['required', Rule::in(AdminMinigameService::editablePeriods())],
            'cap_amount' => ['required', 'integer', 'min:0', 'max:999999999'],
        ];
    }

    public function attributes(): array
    {
        return ['scope' => 'phạm vi', 'period' => 'tháng', 'cap_amount' => 'trần ngân sách'];
    }
}
