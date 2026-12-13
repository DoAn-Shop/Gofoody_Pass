<?php

namespace App\Enums;

// Bài mới/sửa → pending; admin duyệt → published, từ chối (kèm lý do) → rejected, ẩn bài đã đăng → hidden.
enum PostStatus: string
{
    use HasLabel;

    case Pending = 'pending';
    case Published = 'published';
    case Rejected = 'rejected';
    case Hidden = 'hidden';
}
