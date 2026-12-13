<?php

namespace App\Models;

use App\Enums\ActorRole;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['from_status', 'to_status', 'changed_by', 'changed_by_role', 'note', 'failure_reason'])]
class OrderStatusHistory extends Model
{
    const UPDATED_AT = null; // bảng chỉ ghi thêm

    protected function casts(): array
    {
        return [
            'from_status' => OrderStatus::class,
            'to_status' => OrderStatus::class,
            'changed_by_role' => ActorRole::class,
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
