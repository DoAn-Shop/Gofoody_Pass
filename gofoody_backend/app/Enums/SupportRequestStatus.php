<?php

namespace App\Enums;

enum SupportRequestStatus: string
{
    use HasLabel;

    case Open = 'open';
    case Processing = 'processing';
    case Resolved = 'resolved';
    case Rejected = 'rejected';
}
