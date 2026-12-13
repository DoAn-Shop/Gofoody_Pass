<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Services\Payment\VnpayService;
use Illuminate\Console\Command;

// Giả lập VNPay gọi IPN khi chưa có đường hầm: ký bằng secret trong config ngay trên server,
// không cần đưa secret vào Postman. Chỉ chạy ở APP_ENV=local.
class VnpaySimulateIpn extends Command
{
    protected $signature = 'vnpay:simulate-ipn {txnRef : vnp_TxnRef của lần thử, vd. GF2610160007P1} {--code=00 : vnp_ResponseCode (00 = thành công, 24 = khách hủy…)}';

    protected $description = 'Chỉ môi trường local: dựng IPN VNPay đã ký cho một payment rồi chạy đúng luồng xử lý IPN, in RspCode';

    public function handle(VnpayService $vnpay): int
    {
        if (! app()->environment('local')) {
            $this->error('Chỉ chạy được khi APP_ENV=local.');

            return self::FAILURE;
        }
        if ($vnpay->missingConfig()) {
            $this->error('Chưa cấu hình VNPay – chạy php artisan vnpay:check.');

            return self::FAILURE;
        }
        $payment = Payment::with('order')->where('method', PaymentMethod::Vnpay)->where('transaction_ref', $this->argument('txnRef'))->first();
        if (! $payment) {
            $this->error('Không có payment VNPay với vnp_TxnRef này.');

            return self::FAILURE;
        }

        $code = (string) $this->option('code');
        $params = [
            'vnp_Amount' => (string) ($payment->amount * 100),
            'vnp_BankCode' => 'NCB',
            'vnp_CardType' => 'ATM',
            'vnp_OrderInfo' => 'Thanh toan don hang '.$payment->order->code,
            'vnp_PayDate' => now('Asia/Ho_Chi_Minh')->format('YmdHis'),
            'vnp_ResponseCode' => $code,
            'vnp_TmnCode' => (string) config('gofoody.vnpay.tmn_code'),
            'vnp_TransactionNo' => (string) random_int(10000000, 99999999),
            'vnp_TransactionStatus' => $code === '00' ? '00' : '02',
            'vnp_TxnRef' => $payment->transaction_ref,
        ];
        $params['vnp_SecureHash'] = $vnpay->sign($params);

        $result = $vnpay->handleIpn($params);
        $this->info("RspCode={$result->value} Message={$result->message()}");

        return self::SUCCESS;
    }
}
