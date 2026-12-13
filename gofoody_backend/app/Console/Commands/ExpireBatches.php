<?php

namespace App\Console\Commands;

use App\Services\Inventory\InventoryService;
use Illuminate\Console\Command;

// Scheduler 00:05 hằng ngày (routes/console.php): lô exp_date <= hôm nay → expired, ghi movement expire.
class ExpireBatches extends Command
{
    protected $signature = 'batches:expire';

    protected $description = 'Chuyển lô hết hạn (exp_date <= hôm nay) sang expired, ghi lịch sử kho expire';

    public function handle(InventoryService $inventory): int
    {
        $result = $inventory->expireDueBatches();
        $this->info("Đã hết hạn: {$result['expired']}, bỏ qua: {$result['skipped']}, lỗi: {$result['failed']}");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
