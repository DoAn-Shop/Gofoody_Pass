<?php

namespace App\Models;

use App\Enums\RefundMethod;
use App\Enums\SupportRequestStatus;
use App\Enums\SupportRequestType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Trạng thái, tiền và người xử lý không fillable: chỉ SupportRequestService gán bằng forceFill.
#[Fillable(['order_id', 'type', 'content'])]
class SupportRequest extends Model
{
    public const ACTIVE = [SupportRequestStatus::Open, SupportRequestStatus::Processing];

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    // Yêu cầu hoàn đã đóng mà không có xác nhận hoàn nào thì không được hiện như đã hoàn xong.
    public function statusLabel(): string
    {
        return $this->type === SupportRequestType::Refund && $this->status === SupportRequestStatus::Resolved && $this->refund_amount === null
            ? __('api.support.resolved_without_refund')
            : $this->status->label();
    }

    public function histories(): HasMany
    {
        return $this->hasMany(SupportRequestHistory::class)->orderBy('id');
    }

    protected function casts(): array
    {
        return [
            'type' => SupportRequestType::class,
            'status' => SupportRequestStatus::class,
            'refund_method' => RefundMethod::class,
            'refund_amount' => 'integer',
            'resolved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
