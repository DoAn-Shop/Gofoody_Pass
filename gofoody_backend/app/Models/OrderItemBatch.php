<?php

namespace App\Models;

use App\Enums\AllocationState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['batch_id', 'quantity', 'state'])]
class OrderItemBatch extends Model
{
    protected function casts(): array
    {
        return ['state' => AllocationState::class];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}
