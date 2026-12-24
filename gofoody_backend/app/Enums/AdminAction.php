<?php

namespace App\Enums;

enum AdminAction: string
{
    use HasLabel;

    case UserCreated = 'user.created';
    case UserLocked = 'user.locked';
    case UserUnlocked = 'user.unlocked';
    case UserUpdated = 'user.updated'; // sửa họ tên/SĐT/vai trò Staff↔Shipper
    case UserInvited = 'user.invited'; // tạo tài khoản qua lời mời email hoặc gửi lại lời mời (changes: role, resent)
    case UserDeleted = 'user.deleted'; // xóa vật lý tài khoản (changes: role, result, cleanup_pending)
    case UserDeleteBlocked = 'user.delete_blocked'; // xóa bị chặn vì nghĩa vụ chưa xong (changes: role, reasons) – không PII
    case SettingsUpdated = 'settings.updated';
    case ReviewHidden = 'review.hidden';
    case OrderAssigned = 'order.assigned';
    case PostApproved = 'post.approved';
    case PostRejected = 'post.rejected';
    case PostHidden = 'post.hidden';
    case PostCommentHidden = 'post_comment.hidden';
    case BatchArchived = 'batch.archived'; // Lưu trữ lô (hiển thị "Lưu trữ lô"; không phải xóa vật lý)
    case SepayNoted = 'sepay_receipt.noted';
    case SepayResolved = 'sepay_receipt.resolved';
    case SepayConfirmed = 'sepay_receipt.confirmed';
}
