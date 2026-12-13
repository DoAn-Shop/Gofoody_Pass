<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;

// Cấp qr_token cho đơn cũ (tạo trước migration 2026_11_20_000001). Chạy tay, một lần, sau khi đã sao lưu.
// Idempotent: chỉ đụng đơn qr_token IS NULL, mỗi UPDATE còn kèm điều kiện đó nên chạy lại/chạy song song không ghi đè token đã có.
class BackfillOrderQrTokens extends Command
{
    protected $signature = 'orders:backfill-qr-tokens
        {--dry-run : Chỉ đếm đơn thiếu token, không ghi dữ liệu}';

    protected $description = 'Cấp qr_token ngẫu nhiên (128 bit) cho các đơn cũ chưa có (D112)';

    public function handle(): int
    {
        $missing = Order::whereNull('qr_token')->count();
        $this->line('Database: '.config('database.connections.'.config('database.default').'.database')." | Đơn thiếu qr_token: {$missing}");

        if ($this->option('dry-run') || $missing === 0) {
            $this->info($this->option('dry-run') ? '[dry-run] Không ghi dữ liệu.' : 'Không còn đơn nào cần cấp.');

            return self::SUCCESS;
        }

        $updated = 0;
        Order::whereNull('qr_token')->select('id')->chunkById(500, function ($orders) use (&$updated) {
            foreach ($orders as $order) {
                // toBase: chỉ ghi qr_token, không chạm updated_at/trạng thái/OTP, không bắn model event.
                $updated += Order::whereKey($order->id)->whereNull('qr_token')->toBase()->update(['qr_token' => Order::newQrToken()]);
            }
        });

        $this->info("Đã cấp: {$updated} đơn. Còn thiếu: ".Order::whereNull('qr_token')->count());

        return self::SUCCESS;
    }
}
