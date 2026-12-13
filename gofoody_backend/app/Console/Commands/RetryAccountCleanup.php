<?php

namespace App\Console\Commands;

use App\Services\Account\AccountCleanupService;
use Illuminate\Console\Command;

// Thử lại việc dọn Cloudinary/Firebase của tài khoản đã xóa còn pending/failed.
// --auto: lịch mỗi giờ (routes/console.php), tối đa MAX_AUTO_ATTEMPTS lần/việc; không có --auto = thử tay, mọi việc chưa xong.
class RetryAccountCleanup extends Command
{
    protected $signature = 'accounts:cleanup-retry {--auto : Chạy theo lịch, bỏ qua việc đã hết lượt thử tự động}';

    protected $description = 'Thử lại dọn dữ liệu ngoài (Cloudinary, Firebase) của tài khoản đã xóa';

    public function handle(AccountCleanupService $cleanup): int
    {
        $result = $cleanup->run(null, (bool) $this->option('auto'));
        if ($result['busy']) {
            $this->warn('Đang có lượt dọn khác chạy, bỏ qua lần này.');

            return self::SUCCESS;
        }
        $this->info("Xong: {$result['done']}, còn lỗi: {$result['failed']}, hết lượt tự động: {$cleanup->exhaustedCount()}");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
