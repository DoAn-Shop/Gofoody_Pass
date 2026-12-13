<?php

namespace App\Console\Commands;

use App\Services\Payment\VnpayService;
use Illuminate\Console\Command;

class VnpayCheck extends Command
{
    protected $signature = 'vnpay:check';

    protected $description = 'Kiểm tra VNPay: [1] cấu hình, [2] return/IPN URL, [3] tự ký và tự kiểm chữ ký (không in TmnCode, secret, chữ ký)';

    public function handle(VnpayService $vnpay): int
    {
        if ($missing = $vnpay->missingConfig()) {
            foreach ($missing as $name => $reason) {
                $this->error($reason === 'placeholder' ? "[1] $name còn placeholder – điền giá trị thật trong .env" : "[1] Thiếu $name trong .env");
            }
            $this->line('    Xem README.md mục "VNPay Sandbox", sau đó chạy php artisan config:clear.');

            return self::FAILURE;
        }
        $this->info('[1] OK – đã cấu hình đủ biến VNPAY_*.');

        $ok = true;
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        foreach (['return_url' => ['VNPAY_RETURN_URL', '/api/v1/payments/vnpay/return'], 'ipn_url' => ['VNPAY_IPN_URL', '/api/v1/payments/vnpay/ipn']] as $key => [$name, $path]) {
            $url = (string) config("gofoody.vnpay.$key");
            if (parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_PATH) !== $path) {
                $this->error("[2] $name phải là https://<tên miền>$path (hiện: ".($url ?: 'trống').')');
                $ok = false;

                continue;
            }
            if (parse_url($url, PHP_URL_HOST) !== $appHost) {
                $this->warn("[2] $name khác tên miền APP_URL – kiểm tra lại nếu vừa đổi đường hầm cloudflared.");
            }
            $this->info("[2] OK – $name = $url");
        }
        $this->line('    IPN URL phải được đăng ký trên portal sandbox VNPay, giống VNPAY_IPN_URL.');

        $params = ['vnp_Amount' => '1000000', 'vnp_OrderInfo' => 'Kiem tra chu ky', 'vnp_TxnRef' => 'CHECK1'];
        $params['vnp_SecureHash'] = $vnpay->sign($params);
        $tampered = ['vnp_Amount' => '2000000'] + $params;
        if (! $vnpay->verify($params) || $vnpay->verify($tampered)) {
            $this->error('[3] Ký/kiểm chữ ký không khớp.');

            return self::FAILURE;
        }
        $this->info('[3] OK – ký HMAC-SHA512 và kiểm chữ ký khớp; sửa tham số thì chữ ký bị từ chối.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
