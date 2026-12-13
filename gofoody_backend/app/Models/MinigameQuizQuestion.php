<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['question', 'options', 'correct_index', 'is_active'])]
class MinigameQuizQuestion extends Model
{
    protected function casts(): array
    {
        return ['options' => 'array', 'correct_index' => 'integer', 'is_active' => 'boolean'];
    }
}
