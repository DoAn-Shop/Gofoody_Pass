<?php

namespace App\Console\Commands;

use App\Services\Order\OrderService;
use Illuminate\Console\Command;

// Scheduler mỗi phút (routes/console.php): đơn VNPay quá reserved_until + grace → payment_failed, nhả hàng.
class ReleaseExpiredOrders extends Command
{
    protected $signature = 'orders:release-expired {--limit=100 : Số đơn tối đa xử lý mỗi lần chạy}';

    protected $description = 'Nhả hàng giữ của đơn VNPay chờ thanh toán đã quá hạn (reserved_until + vnpay.release_grace_minutes)';

    public function handle(OrderService $orders): int
    {
        $result = $orders->releaseExpiredReservations(max(1, (int) $this->option('limit')));
        $this->info("Đã nhả: {$result['released']}, bỏ qua: {$result['skipped']}, lỗi: {$result['failed']}");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
