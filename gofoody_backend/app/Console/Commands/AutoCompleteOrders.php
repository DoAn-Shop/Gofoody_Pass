<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Order\OrderService;
use Illuminate\Console\Command;

// Scheduler mỗi 5 phút (routes/console.php): đơn delivered sau mốc kích hoạt, quá auto_complete_hours → completed.
class AutoCompleteOrders extends Command
{
    protected $signature = 'orders:auto-complete
        {--limit=100 : Số đơn tối đa xử lý mỗi lần chạy}
        {--dry-run : Chỉ liệt kê đơn sẽ bị tác động, không ghi dữ liệu}';

    protected $description = 'Tự hoàn thành đơn đã giao quá auto_complete_hours, chỉ với đơn giao sau mốc auto_complete_enabled_at';

    public function handle(OrderService $orders): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $enabledAt = $orders->autoCompleteEnabledAt();
        $this->line($enabledAt
            ? "Mốc kích hoạt: {$enabledAt->format('Y-m-d H:i:s')}"
            : 'Chưa kích hoạt hoặc mốc không hợp lệ: không tác động đơn nào.');

        if ($this->option('dry-run')) {
            $candidates = $orders->autoCompleteCandidates($limit);
            $candidates->each(fn (Order $o) => $this->line(
                "#{$o->id} {$o->code} delivered_at={$o->delivered_at->format('Y-m-d H:i:s')} payment_status={$o->payment_status->value}"
            ));
            $this->info("[dry-run] Sẽ hoàn thành: {$candidates->count()} đơn. Không ghi dữ liệu.");

            return self::SUCCESS;
        }

        $result = $orders->autoCompleteDelivered($limit);
        $this->info("Đã hoàn thành: {$result['completed']}, bỏ qua: {$result['skipped']}, lỗi: {$result['failed']}");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
