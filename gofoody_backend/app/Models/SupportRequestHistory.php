<?php

namespace App\Models;

use App\Enums\RefundMethod;
use App\Enums\SupportRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['from_status', 'to_status', 'changed_by', 'note', 'payment_id', 'refund_amount', 'refund_method', 'refund_reference'])]
class SupportRequestHistory extends Model
{
    const UPDATED_AT = null; // bảng chỉ ghi thêm

    protected function casts(): array
    {
        return [
            'from_status' => SupportRequestStatus::class,
            'to_status' => SupportRequestStatus::class,
            'refund_method' => RefundMethod::class,
            'refund_amount' => 'integer',
        ];
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
