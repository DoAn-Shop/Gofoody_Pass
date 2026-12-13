<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_vi', 'name_en'])]
class Unit extends Model
{
    use HasLocalizedFields;

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
