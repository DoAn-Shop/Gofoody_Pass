<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\SettingType;
use App\Models\Order;
use App\Models\Setting;
use App\Services\Order\OrderService;
use Illuminate\Console\Command;

// Nơi duy nhất ghi auto_complete_enabled_at. Không gọi từ seeder/migration/scheduler: thời điểm kích hoạt do người vận hành quyết định.
class ActivateAutoComplete extends Command
{
    protected $signature = 'orders:auto-complete-activate';

    protected $description = 'Ghi mốc kích hoạt tự hoàn thành đơn; chạy lại không dời mốc';

    public function handle(OrderService $orders): int
    {
        $setting = Setting::firstOrCreate(['key' => 'auto_complete_enabled_at'], [
            'value' => now()->format('Y-m-d H:i:s'),
            'type' => SettingType::String,
            'is_public' => false,
        ]);

        if (! $orders->autoCompleteEnabledAt()) {
            $this->error('Mốc đang lưu không hợp lệ, job sẽ không chạy. Lệnh này không ghi đè mốc cũ; cần kiểm tra dòng settings.');

            return self::FAILURE;
        }

        $this->info(($setting->wasRecentlyCreated ? 'Đã kích hoạt, mốc: ' : 'Đã kích hoạt từ trước, giữ nguyên mốc: ').$setting->value);
        $protected = Order::where('status', OrderStatus::Delivered)
            ->where(fn ($q) => $q->whereNull('delivered_at')->orWhere('delivered_at', '<', $setting->value))
            ->count();
        $this->line("Đơn delivered cũ được bảo vệ (job không tác động): {$protected}");

        return self::SUCCESS;
    }
}
