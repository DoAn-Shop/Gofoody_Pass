<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// issued_amount / reserved_amount chỉ đổi trong MinigameBudgetService (khóa dòng), không fillable.
#[Fillable(['scope', 'period', 'cap_amount'])]
class MinigameBudget extends Model
{
    public const GLOBAL = 'global';

    protected function casts(): array
    {
        return ['cap_amount' => 'integer', 'issued_amount' => 'integer', 'reserved_amount' => 'integer'];
    }

    public function remaining(): int
    {
        return max(0, $this->cap_amount - $this->issued_amount - $this->reserved_amount);
    }
}
