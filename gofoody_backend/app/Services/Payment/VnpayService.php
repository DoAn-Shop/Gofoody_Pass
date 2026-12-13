<?php

namespace App\Services\Payment;

use App\Enums\ActorRole;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\VnpayIpnResult;
use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Coupon\CouponService;
use App\Services\Inventory\InventoryService;
use App\Services\Notification\NotificationService;
use App\Services\Support\SupportRequestService;
use App\Support\SafeLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

// VNPay 2.1.0: tạo URL, ký/kiểm chữ ký, xử lý IPN.
class VnpayService
{
    public const MAX_ATTEMPTS = 5; // số payment tối đa mỗi đơn

    // vnp_CreateDate, vnp_ExpireDate, vnp_PayDate đều là giờ GMT+7.
    private const TZ = 'Asia/Ho_Chi_Minh';

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly SupportRequestService $support,
        private readonly CouponService $coupons,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Biến .env chưa cấu hình: [tên biến => 'missing' | 'placeholder'] (rỗng = đủ). VNPAY_IPN_URL không gửi qua tham số nên không bắt buộc ở đây.
     *
     * @return array<string, 'missing'|'placeholder'>
     */
    public function missingConfig(): array
    {
        $env = ['tmn_code' => 'VNPAY_TMN_CODE', 'hash_secret' => 'VNPAY_HASH_SECRET', 'url' => 'VNPAY_URL', 'version' => 'VNPAY_VERSION', 'return_url' => 'VNPAY_RETURN_URL'];
        $missing = [];
        foreach ($env as $key => $name) {
            $value = config("gofoody.vnpay.$key");
            if (blank($value)) {
                $missing[$name] = 'missing';
            } elseif (preg_match('/^\{\{.*\}\}$/', trim((string) $value))) {
                $missing[$name] = 'placeholder';
            }
        }

        return $missing;
    }

    /**
     * Tạo một lần thử thanh toán mới (payment pending) + URL ký sẵn; hết hạn đúng lúc hết giữ hàng (reserved_until).
     *
     * @return array{payment_url: string, expires_at: string}
     */
    public function createPayment(User $user, int $orderId, string $ip): array
    {
        if ($missing = $this->missingConfig()) {
            Log::channel('integrations')->error('vnpay chưa cấu hình', ['missing' => $missing]);
            throw new BusinessException('SERVICE_UNAVAILABLE', 503);
        }

        [$order, $payment] = DB::transaction(function () use ($user, $orderId) {
            // Khóa dòng đơn: các lượt create cùng đơn đếm số lần thử tuần tự → transaction_ref không trùng.
            $order = Order::where('user_id', $user->id)->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $attempts = $order->payments()->count();
            $reason = match (true) {
                $order->payment_method !== PaymentMethod::Vnpay || $order->status !== OrderStatus::PendingPayment => 'not_pending',
                ! $order->vnpayPayable() => 'expired',
                $attempts >= self::MAX_ATTEMPTS => 'attempts_exceeded',
                default => null,
            };
            if ($reason) {
                throw new BusinessException('PAYMENT_NOT_ALLOWED', 409, errors: ['reason' => $reason, 'status' => $order->status->value]);
            }

            // Chỉ chữ + số, vd. GF2610160007P1.
            $payment = new Payment(['method' => PaymentMethod::Vnpay, 'transaction_ref' => $order->code.'P'.($attempts + 1)]);
            $payment->forceFill(['order_id' => $order->id, 'amount' => $order->total, 'status' => PaymentAttemptStatus::Pending])->save();

            return [$order, $payment];
        }, 3);

        return ['payment_url' => $this->paymentUrl($order, $payment, $ip), 'expires_at' => $order->reserved_until->toIso8601String()];
    }

    // Số tiền lấy từ payments.amount (= orders.total do backend tính), không từ app.
    private function paymentUrl(Order $order, Payment $payment, string $ip): string
    {
        $params = [
            'vnp_Version' => config('gofoody.vnpay.version'),
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => config('gofoody.vnpay.tmn_code'),
            'vnp_Amount' => $payment->amount * 100,
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => $payment->transaction_ref,
            'vnp_OrderInfo' => 'Thanh toan don hang '.$order->code,
            'vnp_OrderType' => 'other',
            'vnp_Locale' => app()->getLocale() === 'en' ? 'en' : 'vn',
            'vnp_ReturnUrl' => config('gofoody.vnpay.return_url'),
            'vnp_IpAddr' => $ip,
            'vnp_CreateDate' => now(self::TZ)->format('YmdHis'),
            'vnp_ExpireDate' => $order->reserved_until->copy()->setTimezone(self::TZ)->format('YmdHis'),
        ];

        return config('gofoody.vnpay.url').'?'.$this->hashData($params).'&vnp_SecureHash='.$this->sign($params);
    }

    // HMAC-SHA512 trên chuỗi tham số vnp_* (bỏ SecureHash/SecureHashType), sắp tên tăng dần, khóa và giá trị qua urlencode() – giống code mẫu PHP của VNPay.
    public function sign(array $params): string
    {
        return hash_hmac('sha512', $this->hashData($params), (string) config('gofoody.vnpay.hash_secret'));
    }

    public function verify(array $params): bool
    {
        $given = $params['vnp_SecureHash'] ?? null;

        return is_string($given) && hash_equals($this->sign($params), strtolower($given));
    }

    // Luôn trả một mã cho VNPay, không ném lỗi ra ngoài (luôn HTTP 200).
    public function handleIpn(array $params): VnpayIpnResult
    {
        try {
            $result = $this->processIpn($params);
        } catch (Throwable $e) {
            Log::channel('integrations')->error('vnpay ipn lỗi', ['txn_ref' => $params['vnp_TxnRef'] ?? null] + SafeLog::exception($e));
            $result = VnpayIpnResult::UnknownError;
        }
        Log::channel('integrations')->info('vnpay ipn', [
            'txn_ref' => $params['vnp_TxnRef'] ?? null,
            'response_code' => $params['vnp_ResponseCode'] ?? null,
            'rsp_code' => $result->value,
        ]);

        return $result;
    }

    // Thứ tự kiểm: chữ ký → đơn → số tiền → đã xử lý chưa.
    private function processIpn(array $params): VnpayIpnResult
    {
        if ($missing = $this->missingConfig()) {
            Log::channel('integrations')->critical('vnpay chưa cấu hình, không kiểm được IPN', ['missing' => $missing]);

            return VnpayIpnResult::UnknownError;
        }
        // Sai TmnCode cũng trả 97: IPN không ký cho merchant này.
        if (! $this->verify($params) || ($params['vnp_TmnCode'] ?? null) !== config('gofoody.vnpay.tmn_code')) {
            Log::channel('integrations')->warning('vnpay ipn sai chữ ký hoặc TmnCode', ['params' => $this->masked($params)]);

            return VnpayIpnResult::InvalidSignature;
        }

        $payment = Payment::where('method', PaymentMethod::Vnpay)->where('transaction_ref', (string) ($params['vnp_TxnRef'] ?? ''))->first();
        if (! $payment) {
            return VnpayIpnResult::OrderNotFound;
        }

        return DB::transaction(function () use ($payment, $params) {
            // Thứ tự khóa orders → payments → batches, giống hủy đơn: IPN gửi trùng / hủy / scheduler chạy tuần tự.
            $order = Order::lockForUpdate()->findOrFail($payment->order_id);
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);

            $amount = (string) ($params['vnp_Amount'] ?? '');
            if (! ctype_digit($amount) || (int) $amount !== $payment->amount * 100) {
                return VnpayIpnResult::InvalidAmount;
            }
            // Đã nhận IPN cho lần thử này (raw_response chỉ IPN ghi) → VNPay gửi lại. Không dựa vào status: lần thử bị
            // đánh failed vì lần khác đã trả (bổ sung 2) vẫn phải đi tiếp để ghi nhận tiền về muộn.
            if ($payment->raw_response !== null) {
                return VnpayIpnResult::AlreadyConfirmed;
            }

            $paid = ($params['vnp_ResponseCode'] ?? null) === '00' && ($params['vnp_TransactionStatus'] ?? null) === '00';
            $payment->forceFill([
                'status' => $paid ? PaymentAttemptStatus::Paid : PaymentAttemptStatus::Failed,
                'gateway_transaction_no' => $params['vnp_TransactionNo'] ?? null,
                'bank_code' => $params['vnp_BankCode'] ?? null,
                'response_code' => $params['vnp_ResponseCode'] ?? null,
                'raw_response' => Arr::except(Arr::where($params, fn ($v, $k) => str_starts_with((string) $k, 'vnp_')), ['vnp_SecureHash', 'vnp_SecureHashType']),
                'paid_at' => $paid ? $this->payDate($params['vnp_PayDate'] ?? null) : null,
            ])->save();

            if ($order->status !== OrderStatus::PendingPayment) {
                if ($paid) {
                    $this->flagLatePayment($order, $payment);
                }

                return VnpayIpnResult::AlreadyConfirmed;
            }

            // Hàng vẫn đang giữ (kể cả khi đã quá reserved_until mà scheduler chưa nhả) → chốt bán được.
            if (! $paid) {
                $this->coupons->releaseUsage($order); // orders → payments → coupons → batches
            }
            $paid ? $this->inventory->commit($order) : $this->inventory->release($order);
            $to = $paid ? OrderStatus::PendingConfirmation : OrderStatus::PaymentFailed;
            $order->forceFill(['status' => $to, 'payment_status' => $paid ? PaymentStatus::Paid : PaymentStatus::Failed])->save();
            $order->statusHistories()->create([
                'from_status' => OrderStatus::PendingPayment,
                'to_status' => $to,
                'changed_by' => null,
                'changed_by_role' => ActorRole::Vnpay,
                'note' => $paid ? null : 'VNPay mã '.($params['vnp_ResponseCode'] ?? '?'),
            ]);
            $this->notifications->orderStatusChanged($order, OrderStatus::PendingPayment); // chỉ payment_failed sinh thông báo
            // Các lần thử khác của đơn hết hiệu lực; nếu khách vẫn trả bằng URL cũ → nhánh tiền về muộn ở trên.
            $order->payments()->whereKeyNot($payment->id)->where('status', PaymentAttemptStatus::Pending)->update(['status' => PaymentAttemptStatus::Failed]);

            return VnpayIpnResult::Success;
        }, 3);
    }

    // Tiền đã bị trừ nhưng đơn không còn chờ thanh toán (đã hủy / hết hạn / đã trả bằng lần thử khác):
    // không bán lại hàng, ghi nhận tiền và đánh dấu cần hoàn tiền thủ công.
    private function flagLatePayment(Order $order, Payment $payment): void
    {
        $payment->forceFill(['refund_note' => 'IPN thành công tới muộn khi đơn ở trạng thái '.$order->status->value.' – cần hoàn tiền thủ công'])->save();
        $order->forceFill(['payment_status' => PaymentStatus::Paid])->save();
        $this->support->openRefundRequest($order, "Hoàn tiền VNPay cho đơn {$order->code}: tiền về muộn ở giao dịch {$payment->transaction_ref}.");
        $this->notifications->refundPending($order); // cùng transaction IPN; IPN gửi lại bị chặn bởi raw_response
        Log::channel('integrations')->critical('vnpay tiền về muộn, cần hoàn tiền', [
            'order_code' => $order->code, 'txn_ref' => $payment->transaction_ref, 'amount' => $payment->amount, 'order_status' => $order->status->value,
        ]);
    }

    // vnp_PayDate yyyyMMddHHmmss GMT+7 → giờ app (Eloquent ghi chuỗi theo múi giờ của đối tượng Carbon). Sai định dạng → giờ hiện tại.
    private function payDate(mixed $value): Carbon
    {
        $date = is_string($value) && preg_match('/^\d{14}$/', $value) ? Carbon::createFromFormat('YmdHis', $value, self::TZ) : null;

        return ($date ?: now())->setTimezone(config('app.timezone'));
    }

    // Log không bao giờ chứa HashSecret; chữ ký che bằng ***.
    private function masked(array $params): array
    {
        return array_key_exists('vnp_SecureHash', $params) ? ['vnp_SecureHash' => '***'] + $params : $params;
    }

    private function hashData(array $params): string
    {
        $params = Arr::except(Arr::where($params, fn ($v, $k) => str_starts_with((string) $k, 'vnp_')), ['vnp_SecureHash', 'vnp_SecureHashType']);
        ksort($params);

        return implode('&', array_map(fn ($k, $v) => urlencode($k).'='.urlencode((string) $v), array_keys($params), $params));
    }
}
