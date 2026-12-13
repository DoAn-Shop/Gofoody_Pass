<?php

namespace App\Enums;

enum ReviewReportReason: string
{
    use HasLabel;

    case Spam = 'spam';
    case Offensive = 'offensive';
    case FalseInfo = 'false_info';
    case Other = 'other';
}
