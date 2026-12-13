<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['batch_id', 'order_id', 'user_id', 'type', 'quantity', 'available_after', 'note'])]
class StockMovement extends Model
{
    const UPDATED_AT = null; // bảng chỉ ghi thêm

    protected function casts(): array
    {
        return ['type' => StockMovementType::class];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
