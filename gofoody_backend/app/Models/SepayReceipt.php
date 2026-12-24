<?php

namespace App\Models;

use App\Enums\PaymentAttemptStatus;
use App\Enums\SepayOutcome;
use App\Enums\SepayResolution;
use App\Enums\SepayReviewState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Mỗi dòng là một sự kiện tiền do SePay báo. SepayService ghi khi nhận webhook, SepayReconciliationService ghi khi đối soát.
class SepayReceipt extends Model
{
    protected $primaryKey = 'event_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'outcome' => SepayOutcome::class,
            'resolution' => SepayResolution::class,
            'conflict' => 'boolean',
            'transacted_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    // Sai số tiền: đây là lần thanh toán mà khách định trả, không phải bằng chứng tiền đã được ghi nhận cho đơn.
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function linkedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function relatedOrder(): ?Order
    {
        return $this->payment?->order ?? $this->linkedOrder;
    }

    // Phải khớp từng nhánh với scopeInState.
    public function reviewState(): SepayReviewState
    {
        $payment = in_array($this->outcome, SepayOutcome::APPLIED, true) ? $this->payment : null;

        return match (true) {
            $this->resolved_at === null && ($this->conflict || $this->outcome->isUnmatched()) => SepayReviewState::NeedsReview,
            $payment?->status === PaymentAttemptStatus::Paid && $payment->refund_note !== null => SepayReviewState::AwaitingRefund,
            $this->resolved_at !== null || $payment?->status === PaymentAttemptStatus::Refunded => SepayReviewState::Resolved,
            default => SepayReviewState::Matched,
        };
    }

    public function outcomeLabel(): string
    {
        return $this->outcome === SepayOutcome::Settled && $this->resolution === SepayResolution::Confirmed
            ? 'Admin xác nhận tay' : $this->outcome->label();
    }

    // Chỉ khoản chưa gắn vào đơn mới ghi nhận hoàn tại đây, và chỉ một lần kể cả khi được mở lại vì xung đột.
    public function refundableHere(): bool
    {
        return $this->outcome->isUnmatched() && $this->resolution !== SepayResolution::Refunded;
    }

    public function scopeInState(Builder $query, SepayReviewState $state): void
    {
        $needs = fn (Builder $q) => $q->whereNull('resolved_at')
            ->where(fn (Builder $q) => $q->where('conflict', true)->orWhereIn('outcome', SepayOutcome::UNMATCHED));
        $awaiting = fn (Builder $q) => $q->whereIn('outcome', SepayOutcome::APPLIED)
            ->whereHas('payment', fn (Builder $p) => $p->where('status', PaymentAttemptStatus::Paid)->whereNotNull('refund_note'));
        $done = fn (Builder $q) => $q->whereNotNull('resolved_at')
            ->orWhere(fn (Builder $q) => $q->whereIn('outcome', SepayOutcome::APPLIED)
                ->whereHas('payment', fn (Builder $p) => $p->where('status', PaymentAttemptStatus::Refunded)));

        match ($state) {
            SepayReviewState::NeedsReview => $query->where($needs),
            SepayReviewState::AwaitingRefund => $query->whereNot($needs)->where($awaiting),
            SepayReviewState::Resolved => $query->whereNot($needs)->whereNot($awaiting)->where($done),
            SepayReviewState::Matched => $query->whereNot($needs)->whereNot($awaiting)->whereNot($done),
        };
    }
}
