<?php

namespace App\Services\Account;

use App\Enums\UserRole;
use App\Models\AccountCleanupTask;
use App\Models\User;
use App\Services\Firebase\FirebaseAccountCleaner;
use App\Services\Firebase\FirebaseTokenService;
use App\Services\Media\CloudinaryService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use UnexpectedValueException;

// Dọn dữ liệu ngoài MariaDB của tài khoản đã xóa (outbox). queue() gọi TRONG transaction xóa; run() gọi SAU commit.
// Việc nào lỗi giữ trạng thái failed để thử lại (nút ở trang Tài khoản hoặc `php artisan accounts:cleanup-retry`); log chỉ có id việc + lớp lỗi.
class AccountCleanupService
{
    private const LOCK = 'account-cleanup-run';

    private const LOCK_SECONDS = 900; // tự hết hạn nếu tiến trình chết giữa chừng

    public function __construct(
        private readonly CloudinaryService $cloudinary,
        private readonly FirebaseAccountCleaner $firebase,
    ) {}

    /**
     * @param  list<string>  $postImagePublicIds  ảnh bài viết của tài khoản vừa bị xóa khỏi DB
     * @return list<int> id các việc vừa tạo
     */
    public function queue(User $user, array $postImagePublicIds = []): array
    {
        $uid = FirebaseTokenService::uidFor($user);
        $tasks = [[AccountCleanupTask::CLOUDINARY_FOLDER, 'avatars/'.$user->id]];
        if ($user->avatar_public_id) {
            $tasks[] = [AccountCleanupTask::CLOUDINARY_IMAGE, $user->avatar_public_id];
        }
        $tasks[] = [AccountCleanupTask::FIREBASE_AUTH_USER, $uid];
        // Phòng chat + ảnh chat chỉ thuộc khách (support_rooms/u_{id}). Tin nhân viên đã gửi trong phòng của khách khác giữ nguyên (chỉ chứa uid, không tên).
        if ($user->role === UserRole::Customer) {
            $tasks[] = [AccountCleanupTask::FIRESTORE_SUPPORT_ROOM, $uid];
            $tasks[] = [AccountCleanupTask::CLOUDINARY_FOLDER, 'chat/'.$uid];
        }
        // Ảnh bài viết: từng public_id (không xóa cả thư mục posts dùng chung).
        foreach ($postImagePublicIds as $publicId) {
            $tasks[] = [AccountCleanupTask::CLOUDINARY_IMAGE, $publicId];
        }

        return array_map(fn ($t) => AccountCleanupTask::create([
            'deleted_user_id' => $user->id, 'task' => $t[0], 'target' => $t[1], 'status' => 'pending',
        ])->id, $tasks);
    }

    /**
     * Chạy các việc chưa xong (theo id, hoặc tất cả khi null).
     * $auto = lịch mỗi giờ: chỉ lấy việc còn dưới MAX_AUTO_ATTEMPTS lần thử tự động; Admin thử tay ($auto=false) luôn được, không tốn lượt tự động.
     * Một khóa cache chung cho mọi nơi gọi (lịch, nút Admin, ngay sau khi xóa) → không xử lý trùng một việc; bận thì busy=true, việc giữ nguyên.
     *
     * @return array{done: int, failed: int, busy: bool}
     */
    public function run(?array $ids = null, bool $auto = false): array
    {
        $result = Cache::lock(self::LOCK, self::LOCK_SECONDS)->get(function () use ($ids, $auto) {
            $result = ['done' => 0, 'failed' => 0, 'busy' => false];
            $query = AccountCleanupTask::where('status', '!=', 'done')->orderBy('id');
            if ($ids !== null) {
                $query->whereIn('id', $ids);
            }
            if ($auto) {
                $query->where('auto_attempts', '<', AccountCleanupTask::MAX_AUTO_ATTEMPTS);
            }
            foreach ($query->get() as $task) {
                $task->attempts++;
                if ($auto) {
                    $task->auto_attempts++;
                }
                try {
                    $this->execute($task);
                    $task->fill(['status' => 'done', 'last_error' => null, 'done_at' => now()])->save();
                    $result['done']++;
                } catch (Throwable $e) {
                    $task->fill(['status' => 'failed', 'last_error' => class_basename($e)])->save();
                    Log::channel('integrations')->warning('dọn dữ liệu tài khoản đã xóa thất bại', [
                        'task_id' => $task->id, 'task' => $task->task, 'error' => class_basename($e),
                        'auto_exhausted' => $task->auto_attempts >= AccountCleanupTask::MAX_AUTO_ATTEMPTS,
                    ]);
                    $result['failed']++;
                }
            }

            return $result;
        });

        return $result === false ? ['done' => 0, 'failed' => 0, 'busy' => true] : $result;
    }

    // Việc đã hết lượt thử tự động: lịch không gọi nữa, chờ Admin bấm thử lại / xử lý tay.
    public function exhaustedCount(): int
    {
        return AccountCleanupTask::where('status', '!=', 'done')->where('auto_attempts', '>=', AccountCleanupTask::MAX_AUTO_ATTEMPTS)->count();
    }

    // Lưới an toàn ảnh dùng chung – public_id còn được dòng nào trong DB trỏ tới thì không xóa, việc thành failed để Admin xem.
    private function destroyUnreferenced(string $publicId): void
    {
        $referenced = DB::table('post_images')->where('public_id', $publicId)->exists()
            || DB::table('product_images')->where('public_id', $publicId)->exists()
            || DB::table('categories')->where('image_public_id', $publicId)->exists()
            || DB::table('users')->where('avatar_public_id', $publicId)->exists();
        if ($referenced) {
            throw new UnexpectedValueException('ảnh còn được tham chiếu');
        }
        $this->cloudinary->destroy($publicId);
    }

    private function execute(AccountCleanupTask $task): void
    {
        match ($task->task) {
            AccountCleanupTask::CLOUDINARY_IMAGE => $this->destroyUnreferenced($task->target),
            AccountCleanupTask::CLOUDINARY_FOLDER => $this->cloudinary->destroyFolder($task->target),
            AccountCleanupTask::FIREBASE_AUTH_USER => $this->firebase->deleteAuthUser($task->target),
            AccountCleanupTask::FIRESTORE_SUPPORT_ROOM => $this->firebase->deleteSupportRoom($task->target),
        };
    }
}
