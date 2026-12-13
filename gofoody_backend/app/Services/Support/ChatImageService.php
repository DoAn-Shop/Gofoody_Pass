<?php

namespace App\Services\Support;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Media\CloudinaryService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\File\File;

// Ảnh trong chat hỗ trợ: Laravel upload Cloudinary, client chỉ ghi URL vào tin Firestore.
// URL công khai với tên ngẫu nhiên 24 ký tự; Rules chỉ nhận URL nằm trong thư mục chat/{roomId}/ của cloud GoFoody.
class ChatImageService
{
    public const MAX_MB = 5;

    private const NAME_LENGTH = 24;

    public function __construct(private CloudinaryService $cloudinary) {}

    // Khách: luôn là phòng của chính mình, id phòng = uid Firebase.
    public function roomOf(User $customer): string
    {
        return 'u_'.$customer->id;
    }

    // Nhân viên: phòng phải ứng với một tài khoản khách có thật (Rules cho staff/admin vào mọi phòng hỗ trợ).
    public function assertCustomerRoom(string $roomId): void
    {
        $valid = preg_match('/^u_([1-9][0-9]{0,17})$/', $roomId, $m)
            && User::whereKey($m[1])->where('role', UserRole::Customer)->exists();
        if (! $valid) {
            throw ValidationException::withMessages(['room_id' => __('api.chat.room_invalid')]);
        }
    }

    // Không tự thử lại: client giữ URL đã nhận và chỉ gửi lại tin Firestore (ảnh mồ côi chấp nhận được).
    public function upload(string $roomId, File $file): string
    {
        return $this->cloudinary->upload($file, 'chat/'.$roomId, self::MAX_MB, Str::random(self::NAME_LENGTH))['url'];
    }
}
