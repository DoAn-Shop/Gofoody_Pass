<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Tên model trùng tên enum App\Enums\MinigameGame: khi dùng chung, import enum bằng alias GameSlug.
#[Fillable(['is_enabled', 'win_threshold'])]
class MinigameGame extends Model
{
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'win_threshold' => 'integer'];
    }

    public function prizes(): HasMany
    {
        return $this->hasMany(MinigamePrize::class, 'game_id');
    }
}
