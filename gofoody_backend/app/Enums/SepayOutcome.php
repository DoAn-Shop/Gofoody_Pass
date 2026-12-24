<?php

namespace App\Enums;

// Kết quả tự động khi nhận webhook SePay (sepay_receipts.outcome).
enum SepayOutcome: string
{
    use HasLabel;

    case Received = 'received';
    case Settled = 'settled';
    case RefundPending = 'refund_pending';
    case AmountMismatch = 'amount_mismatch';
    case InvalidReference = 'invalid_reference';
    case UnknownReference = 'unknown_reference';
    case WrongReceiver = 'wrong_receiver';
    case OrderMismatch = 'order_mismatch';
    case StateConflict = 'state_conflict';
    case IgnoredOutgoing = 'ignored_outgoing';

    // Tiền đã gắn vào một lần thanh toán của đơn; hoàn tiền đi qua yêu cầu hỗ trợ của đơn.
    public const APPLIED = [self::Settled, self::RefundPending];

    // Tiền vào nhưng chưa gắn được vào đơn nào, nhân viên phải đối soát tay.
    public const UNMATCHED = [
        self::Received, self::AmountMismatch, self::InvalidReference, self::UnknownReference,
        self::WrongReceiver, self::OrderMismatch, self::StateConflict,
    ];

    public function isUnmatched(): bool
    {
        return in_array($this, self::UNMATCHED, true);
    }

    public function reason(): string
    {
        return __('enums.sepay_outcome_reason.'.$this->value);
    }
}
