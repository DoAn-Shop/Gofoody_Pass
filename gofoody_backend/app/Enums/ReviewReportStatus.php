<?php

namespace App\Enums;

enum ReviewReportStatus: string
{
    use HasLabel;

    case Pending = 'pending';
    case Reviewed = 'reviewed';
    case Dismissed = 'dismissed';
    case CommentHidden = 'comment_hidden';
}
