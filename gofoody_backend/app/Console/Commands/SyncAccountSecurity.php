<?php

namespace App\Console\Commands;

use App\Services\Account\AccountSecuritySync;
use Illuminate\Console\Command;

// Thử lại đồng bộ authz Firestore + thu hồi refresh token Firebase còn pending (lịch mỗi phút, routes/console.php).
// Việc `failed` (hết lượt) nằm trong account_security_sync_tasks + log integrations: Firestore CHƯA xác nhận chặn tài khoản đó.
class SyncAccountSecurity extends Command
{
    protected $signature = 'accounts:security-sync';

    protected $description = 'Đồng bộ quyền chat Firebase (authz) và thu hồi phiên Firebase sau sự kiện bảo mật tài khoản';

    public function handle(AccountSecuritySync $sync): int
    {
        $result = $sync->run();
        $this->info("Xong: {$result['done']}, chờ thử lại: {$result['pending']}, hết lượt: {$result['failed']}");

        return $result['pending'] + $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
