<?php

namespace App\Console\Commands;

use App\Services\Payment\SepayPullService;
use App\Support\Money;
use Illuminate\Console\Command;

class SepayReconcile extends Command
{
    protected $signature = 'sepay:reconcile
        {--hours=24 : Xem lại bao nhiêu giờ gần nhất (1–720)}
        {--dry-run : Chỉ liệt kê, không ghi gì}';

    protected $description = 'Kéo giao dịch SePay live để ghi nhận khoản bị mất webhook';

    public function handle(SepayPullService $puller): int
    {
        $hours = filter_var($this->option('hours'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 720]]);
        if ($hours === false) {
            $this->error('LỖI: --hours phải là số nguyên từ 1 đến 720');

            return self::FAILURE;
        }
        $result = $puller->run($hours, (bool) $this->option('dry-run'));
        if ($result === null) {
            $this->line('Không chạy: cần đủ cấu hình SEPAY_LIVE_* và SEPAY_LIVE_API_TOKEN.');

            return self::SUCCESS;
        }

        foreach ($result['items'] as $item) {
            $this->line(sprintf('%s | %s | %s | %s', $item['id'] ?: '?', $item['amount'] === null ? '?' : Money::vnd($item['amount']), $item['time'] ?: '?', $item['result']));
        }
        if ($result['limited']) {
            $this->warn('CẢNH BÁO: danh sách chạm giới hạn mỗi lần tải, có thể còn giao dịch chưa kiểm. Hãy so với lịch sử trên SePay.');
        }
        if ($result['error'] !== null) {
            $this->error('LỖI: '.$result['error']);

            return self::FAILURE;
        }
        $this->info('Đã kiểm '.count($result['items']).' giao dịch.');

        return self::SUCCESS;
    }
}
