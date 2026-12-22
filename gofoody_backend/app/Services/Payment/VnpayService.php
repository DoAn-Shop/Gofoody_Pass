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

    // Namespace duy nhất đã duyệt. Không cho phép Local dùng chung merchant.
    private const PREFIX = 'PRD';

    // Mã 07 có thể đã trừ tiền. Chỉ nhả tồn với thất bại rõ ràng.
    private const FAILED_CODES = ['09', '10', '11', '12', '13', '24', '51', '65', '75', '79'];

    private static function merchantReady(): bool
    {
        $secret = config('gofoody.vnpay.hash_secret');

        return app()->environment('production', 'testing')
            && preg_match('/\A[A-Za-z0-9]{8}\z/', (string) config('gofoody.vnpay.tmn_code'))
            && is_string($secret) && strlen($secret) >= 16
            && ! preg_match('/[\s{}]/', $secret);
    }

    public static function assertCreationAllowed(): void
    {
        $return = config('gofoody.vnpay.return_url');
        if (config('gofoody.vnpay.enabled') !== true
            || ! self::merchantReady()
            || config('gofoody.vnpay.txn_prefix') !== self::PREFIX
            || config('gofoody.vnpay.version') !== '2.1.0'
            || config('gofoody.vnpay.url') !== 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'
            || ! is_string($return)
            || ! preg_match('#\Ahttps://[a-z0-9.-]+/api/v1/payments/vnpay/return\z#', $return)
            || (app()->environment('production') && $return !== 'https://gofoody.id.vn/api/v1/payments/vnpay/return')) {
            throw new BusinessException('SERVICE_UNAVAILABLE', 503);
        }
    }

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
        self::assertCreationAllowed();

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

            $ref = config('gofoody.vnpay.txn_prefix').$order->code.'P'.($attempts + 1);
            if (! preg_match('/\AGF[0-9]{10,26}\z/', $order->code) || strlen($ref) > 50
                || Payment::where('transaction_ref', $ref)->exists()) {
                throw new BusinessException('SERVICE_UNAVAILABLE', 503);
            }
            $payment = new Payment(['method' => PaymentMethod::Vnpay, 'transaction_ref' => $ref]);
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

        foreach ($params as $key => $value) {
            if (str_starts_with((string) $key, 'vnp_') && ! is_string($value)) {
                return false;
            }
        }

        return is_string($given) && hash_equals($this->sign($params), strtolower($given));
    }

    // HTTP 200 với RspCode nghiệp vụ. Không đưa dữ liệu chưa xác thực vào log.
    public function handleIpn(array $params): VnpayIpnResult
    {
        try {
            $result = $this->processIpn($params);
        } catch (Throwable $e) {
            Log::channel('integrations')->error('vnpay ipn lỗi', ['exception_type' => $e::class]);

            return VnpayIpnResult::UnknownError;
        }

        Log::channel('integrations')->info('vnpay ipn', ['rsp_code' => $result->value]);

        return $result;
    }

    // Chỉ gọi sau khi xác thực merchant và chữ ký. Không xoay/xóa theo log hằng ngày.
    private function quarantine(array $params, string $reason, VnpayIpnResult $result = VnpayIpnResult::UnknownError): VnpayIpnResult
    {
        $fields = [
            'txn_ref' => ['vnp_TxnRef', '/\A[A-Za-z0-9]{1,100}\z/'],
            'amount_x100' => ['vnp_Amount', '/\A[0-9]{1,12}\z/'],
            'gateway_no' => ['vnp_TransactionNo', '/\A[0-9]{1,15}\z/'],
            'response_code' => ['vnp_ResponseCode', '/\A[0-9]{2}\z/'],
            'transaction_status' => ['vnp_TransactionStatus', '/\A[0-9]{2}\z/'],
        ];
        $record = ['at' => now()->toIso8601String(), 'reason' => $reason, 'signature_valid' => true, 'merchant_valid' => true];
        foreach ($fields as $name => [$key, $pattern]) {
            $record[$name] = preg_match($pattern, $params[$key] ?? '') ? $params[$key] : null;
        }

        $line = json_encode($record, JSON_THROW_ON_ERROR)."\n";
        $path = storage_path('app/private/vnpay-reconciliation.jsonl');
        $file = fopen($path, 'ab');
        try {
            if (! chmod($path, 0600) || ! flock($file, LOCK_EX)
                || fwrite($file, $line) !== strlen($line) || ! fflush($file) || ! fsync($file)) {
                throw new \RuntimeException('VNPay reconciliation write failed');
            }
        } finally {
            fclose($file);
        }

        Log::channel('integrations')->warning('vnpay cần đối soát', ['reason' => $reason]);

        return $result;
    }

    private function processIpn(array $params): VnpayIpnResult
    {
        if (! self::merchantReady()) {
            Log::channel('integrations')->critical('vnpay chưa cấu hình IPN');

            return VnpayIpnResult::UnknownError;
        }
        if (! $this->verify($params) || ($params['vnp_TmnCode'] ?? null) !== config('gofoody.vnpay.tmn_code')) {
            Log::channel('integrations')->warning('vnpay ipn sai chữ ký hoặc merchant');

            return VnpayIpnResult::InvalidSignature;
        }

        $ref = $params['vnp_TxnRef'] ?? '';
        if (! preg_match('/\A[A-Za-z0-9]{1,50}\z/', $ref)) {
            return $this->quarantine($params, 'invalid_reference', VnpayIpnResult::OrderNotFound);
        }
        $payment = Payment::onWriteConnection()->where('method', PaymentMethod::Vnpay)->where('transaction_ref', $ref)->first();
        if (! $payment) {
            return $this->quarantine($params, 'unknown_reference', VnpayIpnResult::OrderNotFound);
        }

        $number = null;
        if (($params['vnp_ResponseCode'] ?? '') === '00' && ($params['vnp_TransactionStatus'] ?? '') === '00') {
            $raw = $params['vnp_TransactionNo'] ?? '';
            if (! preg_match('/\A[0-9]{1,15}\z/', $raw) || ltrim($raw, '0') === '') {
                return $this->quarantine($params, 'invalid_gateway_number');
            }
            $number = ltrim($raw, '0');
        }

        return $this->gatewayTransaction($number, function () use ($payment, $params, $ref, $number) {
            // Giữ thứ tự khóa của luồng hủy và giải phóng tồn.
            $order = Order::lockForUpdate()->findOrFail($payment->order_id);
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->transaction_ref !== $ref || $payment->order_id !== $order->id
                || $payment->method !== PaymentMethod::Vnpay || $order->payment_method !== PaymentMethod::Vnpay) {
                return $this->quarantine($params, 'order_mismatch');
            }
            $amount = $params['vnp_Amount'] ?? '';
            if (! preg_match('/\A[0-9]{1,12}\z/', $amount) || (int) $amount !== $payment->amount * 100
                || $payment->amount !== $order->total) {
                return $this->quarantine($params, 'amount_mismatch', VnpayIpnResult::InvalidAmount);
            }
            $legacy = str_starts_with($ref, 'GF');
            $expected = ($legacy ? '' : self::PREFIX).$order->code.'P';
            if (! preg_match('/\AGF[0-9]{10,26}\z/', $order->code)
                || ! str_starts_with($ref, $expected) || ! preg_match('/\A[1-5]\z/', substr($ref, strlen($expected)))) {
                return $this->quarantine($params, 'namespace_or_order_mismatch');
            }

            $response = $params['vnp_ResponseCode'] ?? '';
            $status = $params['vnp_TransactionStatus'] ?? '';
            $paid = $response === '00' && $status === '00';
            if ((! $paid && ($status !== '02' || ! in_array($response, self::FAILED_CODES, true)))
                || ! preg_match('/\A[0-9]{1,15}\z/', $params['vnp_TransactionNo'] ?? '')
                || ($paid && ! Carbon::hasFormat($params['vnp_PayDate'] ?? '', 'YmdHis'))) {
                return $this->quarantine($params, 'ambiguous_result');
            }

            if ($payment->raw_response !== null) {
                foreach (['vnp_TxnRef', 'vnp_TmnCode', 'vnp_Amount', 'vnp_TransactionNo', 'vnp_ResponseCode',
                    'vnp_TransactionStatus', 'vnp_PayDate', 'vnp_BankCode', 'vnp_BankTranNo', 'vnp_CardType', 'vnp_OrderInfo'] as $key) {
                    if (($params[$key] ?? null) !== ($payment->raw_response[$key] ?? null)) {
                        return $this->quarantine($params, 'callback_conflict');
                    }
                }
                $consistent = $paid
                    ? in_array($payment->status, [PaymentAttemptStatus::Paid, PaymentAttemptStatus::Refunded], true)
                    : $payment->status === PaymentAttemptStatus::Failed;
                if (! $consistent || $payment->response_code !== $response || $payment->gateway_transaction_no !== $params['vnp_TransactionNo']) {
                    return $this->quarantine($params, 'record_conflict');
                }

                return VnpayIpnResult::AlreadyConfirmed;
            }
            if ($legacy) {
                return $this->quarantine($params, 'legacy_unresolved');
            }
            if ($paid && Payment::onWriteConnection()->where('method', PaymentMethod::Vnpay)
                ->whereIn('status', [PaymentAttemptStatus::Paid, PaymentAttemptStatus::Refunded])
                ->whereRaw("TRIM(LEADING '0' FROM gateway_transaction_no) = ?", [$number])
                ->whereKeyNot($payment->id)->exists()) {
                return $this->quarantine($params, 'gateway_number_conflict');
            }
            if (! in_array($payment->status, [PaymentAttemptStatus::Pending, PaymentAttemptStatus::Failed], true)
                || $payment->paid_at !== null || $payment->gateway_transaction_no !== null) {
                return $this->quarantine($params, 'record_conflict');
            }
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
        });
    }

    // GET_LOCK thuộc session, không tự nhả khi commit. Giữ đúng PDO qua cả các lần retry.
    private function gatewayTransaction(?string $number, \Closure $work): VnpayIpnResult
    {
        $db = DB::connection();
        if ($number === null) {
            return $db->transaction($work, 3);
        }

        $pdo = $db->getPdo();
        if ($db->transactionLevel() !== 0 || $pdo->inTransaction()) {
            throw new \LogicException('VNPay IPN requires a top-level transaction');
        }

        $key = 'gofoody:vnpay:'.$number;
        $lockQuery = static function (string $sql) use ($pdo, $key) {
            $statement = $pdo->prepare($sql);
            $statement->execute([$key]);

            return $statement->fetchColumn();
        };

        try {
            $acquired = $lockQuery('SELECT GET_LOCK(?, 2)');
        } catch (Throwable $e) {
            $db->disconnect();
            throw $e;
        }
        if ((string) $acquired !== '1') {
            Log::channel('integrations')->warning('vnpay lock unavailable', [
                'reason' => (string) $acquired === '0' ? 'timeout' : 'error',
            ]);

            return VnpayIpnResult::UnknownError;
        }

        try {
            return $db->transaction(static function () use ($db, $pdo, $lockQuery, $work) {
                // beginTransaction có thể reconnect. Không tiếp tục trên session khác.
                if ($db->getRawPdo() !== $pdo || ! $pdo->inTransaction()
                    || (int) $lockQuery('SELECT IS_USED_LOCK(?) = CONNECTION_ID()') !== 1) {
                    throw new \RuntimeException('VNPay lock lost');
                }

                return $work();
            }, 3);
        } finally {
            try {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ((int) $lockQuery('SELECT RELEASE_LOCK(?)') !== 1) {
                    throw new \RuntimeException('VNPay lock release failed');
                }
            } catch (Throwable $e) {
                $db->disconnect();
                throw $e;
            }
        }
    }

    // Tiền đã bị trừ nhưng đơn không còn chờ thanh toán (đã hủy / hết hạn / đã trả bằng lần thử khác):
    // không bán lại hàng, ghi nhận tiền và đánh dấu cần hoàn tiền thủ công.
    private function flagLatePayment(Order $order, Payment $payment): void
    {
        $payment->forceFill(['refund_note' => 'IPN thành công tới muộn khi đơn ở trạng thái '.$order->status->value.' – cần hoàn tiền thủ công'])->save();
        // Đơn hoàn thành đã hoàn tiền: đưa về paid sẽ tính lại doanh thu và hạng VIP. Khoản mới vẫn được theo dõi qua refund_note và yêu cầu hoàn tiền.
        if ($order->status !== OrderStatus::Completed || $order->payment_status !== PaymentStatus::Refunded) {
            $order->forceFill(['payment_status' => PaymentStatus::Paid])->save();
        }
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

    private function hashData(array $params): string
    {
        $params = Arr::except(Arr::where($params, fn ($v, $k) => str_starts_with((string) $k, 'vnp_')), ['vnp_SecureHash', 'vnp_SecureHashType']);
        ksort($params);

        return implode('&', array_map(fn ($k, $v) => urlencode($k).'='.urlencode((string) $v), array_keys($params), $params));
    }
}
