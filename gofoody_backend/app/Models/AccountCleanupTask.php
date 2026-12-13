<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// Một việc dọn dữ liệu ngoài MariaDB sau khi xóa tài khoản (outbox). Ghi cùng transaction xóa; chạy sau commit; lỗi thì thử lại.
#[Fillable(['deleted_user_id', 'task', 'target', 'status', 'attempts', 'auto_attempts', 'last_error', 'done_at'])]
class AccountCleanupTask extends Model
{
    public const MAX_AUTO_ATTEMPTS = 10; // lịch mỗi giờ thử tối đa 10 lần/việc, sau đó chờ Admin

    public const CLOUDINARY_IMAGE = 'cloudinary_image';
    public const CLOUDINARY_FOLDER = 'cloudinary_folder';
    public const FIREBASE_AUTH_USER = 'firebase_auth_user';
    public const FIRESTORE_SUPPORT_ROOM = 'firestore_support_room';

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }
}
