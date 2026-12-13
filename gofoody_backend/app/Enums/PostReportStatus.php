<?php

namespace App\Enums;

// Báo cáo bài/bình luận; admin bỏ qua hoặc ẩn nội dung bị báo cáo.
enum PostReportStatus: string
{
    use HasLabel;

    case Pending = 'pending';
    case Dismissed = 'dismissed';
    case ContentHidden = 'content_hidden';
}
