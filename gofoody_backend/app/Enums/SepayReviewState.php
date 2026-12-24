<?php

namespace App\Enums;

// Tình trạng đối soát, luôn suy ra từ dữ liệu (SepayReceipt::reviewState và scopeInState), không lưu thành cột.
enum SepayReviewState: string
{
    use HasLabel;

    case NeedsReview = 'needs_review';
    case AwaitingRefund = 'awaiting_refund';
    case Resolved = 'resolved';
    case Matched = 'matched';
}
