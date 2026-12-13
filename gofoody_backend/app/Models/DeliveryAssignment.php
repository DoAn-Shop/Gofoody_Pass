<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\DeliveryFailureReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['shipper_id', 'assigned_by', 'status', 'picked_up_at', 'started_at', 'finished_at', 'failure_reason', 'failure_note'])]
class DeliveryAssignment extends Model
{
    protected function casts(): array
    {
        return [
            'status' => AssignmentStatus::class,
            'failure_reason' => DeliveryFailureReason::class,
            'picked_up_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function shipper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shipper_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
