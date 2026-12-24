<?php

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Notification\NotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SepayService
{
    // BIN Napas của ngân hàng nhận tiền thật; ngân hàng không có ở đây thì live coi như tắt.
    private const PREFIX = 'GFL';

    private const BINS = ['bidv' => '970418'];

    private const SAFE_DATABASE = '/(?:test|uat|isolated|_qa_)/i';

    public function __construct(
        private readonly PaymentSettlement $settlement,
        private readonly NotificationService $notifications,
    ) {}

    private static function settings(): array
    {
        return config('gofoody.sepay', []);
    }

    public static function issuedInCurrentMode(string $reference): bool
    {
        return preg_match('/\A'.self::PREFIX.'[0-9]{12}\z/', $reference) === 1;
    }

    /** @return array{account: string, token: string}|null */
    public static function pullConfig(): ?array
    {
        if (! self::webhookReady() || ! self::validSecret(self::settings()['api_token'] ?? null)) {
            return null;
        }

        return ['account' => self::settings()['account'], 'token' => self::settings()['api_token']];
    }

    public static function isOwnAccount(string $bank, string $account, mixed $sub): bool
    {
        $config = self::settings();

        return $account === $config['account'] && strcasecmp($bank, $config['bank']) === 0
            && is_string($sub) && strcasecmp($sub, $config['va']) === 0;
    }

    // Được tạo đơn và cấp mã mới hay không.
    public static function available(): bool
    {
        return self::webhookReady() && (self::settings()['enabled'] ?? false) === true;
    }

    // Live: tắt công tắc vẫn phải nhận webhook, vì khách có thể đã chuyển tiền vào mã cấp trước đó.
    public static function webhookReady(): bool
    {
        return self::liveConfigured();
    }

    private static function liveConfigured(): bool
    {
        $config = self::settings() + array_fill_keys(['account', 'va', 'bank', 'holder', 'secret', 'database'], null);
        $db = DB::connection()->getDatabaseName();

        return app()->environment('production', 'testing')
            && preg_match('/\A[0-9]{5,24}\z/', (string) $config['account'])
            && preg_match('/\A[A-Za-z0-9]{5,19}\z/', (string) $config['va'])
            // Điền nhầm tài khoản chính vào ô VA sẽ làm lộ nó cho khách.
            && $config['va'] !== $config['account']
            && isset(self::BINS[strtolower((string) $config['bank'])])
            && preg_match("/\A\p{L}[\p{L}\p{M} .'-]{1,69}\z/u", (string) $config['holder'])
            && self::validSecret($config['secret'])
            && $db === $config['database']
            && (app()->environment('production') || preg_match(self::SAFE_DATABASE, $db))
            && Schema::hasColumn('sepay_receipts', 'resolved_at');
    }

    private static function validSecret(mixed $secret): bool
    {
        return is_string($secret) && strlen(trim($secret)) >= 16 && ! preg_match('/[{}\s]/', $secret);
    }

    public static function assertCreationAllowed(): void
    {
        if (! self::available()) {
            throw new BusinessException('SERVICE_UNAVAILABLE', 503);
        }
    }

    public function createPayment(User $user, int $id): array
    {
        self::assertCreationAllowed();

        return DB::transaction(function () use ($user, $id) {
            $order = $user->orders()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->payment_method !== PaymentMethod::Sepay || $order->status !== OrderStatus::PendingPayment
                || $order->payment_status !== PaymentStatus::Pending || ! $order->reserved_until?->isFuture() || $order->total <= 0) {
                throw new BusinessException('PAYMENT_NOT_ALLOWED', 409);
            }

            // Mở lại màn hình hoặc thử lại sau mất mạng phải trả cùng mã.
            $payment = $order->payments()->where('method', PaymentMethod::Sepay)->lockForUpdate()->first();
            if (! $payment) {
                $payment = new Payment(['method' => PaymentMethod::Sepay, 'transaction_ref' => self::PREFIX.random_int(100000000000, 999999999999)]);
                $payment->forceFill(['order_id' => $id, 'amount' => $order->total, 'status' => PaymentAttemptStatus::Pending])->save();
            }
            if ($payment->status !== PaymentAttemptStatus::Pending || $payment->amount !== $order->total
                || ! self::issuedInCurrentMode($payment->transaction_ref)) {
                throw new BusinessException('PAYMENT_NOT_ALLOWED', 409);
            }

            $config = self::settings();

            return [
                'test_mode' => false,
                'order_id' => $order->id,
                'amount' => $order->total,
                'bank' => $config['bank'],
                'account' => $config['va'],
                'reference' => $payment->transaction_ref,
                'expires_at' => $order->reserved_until->toIso8601String(),
                'remaining_seconds' => max(0, $order->reserved_until->timestamp - now()->timestamp),
                'account_name' => $config['holder'],
                'qr_content' => self::qrContent(self::BINS[strtolower($config['bank'])], $config['va'], $order->total, $payment->transaction_ref),
            ];
        }, 3);
    }

    // Chuỗi VietQR (EMVCo): mỗi trường là mã + độ dài 2 chữ số + giá trị, kết thúc bằng CRC16-CCITT-FALSE.
    public static function qrContent(string $bin, string $account, int $amount, string $reference): string
    {
        $field = fn (string $id, string $value) => $id.sprintf('%02d', strlen($value)).$value;
        $qr = $field('00', '01').$field('01', '12')
            .$field('38', $field('00', 'A000000727').$field('01', $field('00', $bin).$field('01', $account)).$field('02', 'QRIBFTTA'))
            .$field('53', '704').$field('54', (string) $amount).$field('58', 'VN').$field('62', $field('08', $reference)).'6304';

        $crc = 0xFFFF;
        foreach (unpack('C*', $qr) as $byte) {
            $crc ^= $byte << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000 ? ($crc << 1) ^ 0x1021 : $crc << 1) & 0xFFFF;
            }
        }

        return $qr.sprintf('%04X', $crc);
    }

    public function authentic(string $body, string $timestamp, string $signature): bool
    {
        if (! preg_match('/\A\d{10}\z/', $timestamp) || abs(now()->timestamp - (int) $timestamp) > 300) {
            return false;
        }

        $mac = hash_hmac('sha256', $timestamp.'.'.$body, self::settings()['secret']);

        return hash_equals('sha256='.$mac, $signature);
    }

    // Chỉ xử lý tài khoản đã cấu hình. Không lưu toàn bộ nội dung chuyển khoản.
    // $fromApi: sepay:reconcile kéo về vì mất webhook, dùng chung mọi luật bên dưới.
    public function receive(array $data, bool $fromApi = false): bool
    {
        $id = $data['id'] ?? null;
        $amount = $data['transferAmount'] ?? null;
        if (! (is_int($id) || is_string($id)) || ! preg_match('/\A[1-9]\d{0,17}\z/', (string) $id)
            || ! is_int($amount) || $amount <= 0 || ! is_string($data['content'] ?? null)
            || ! is_string($data['accountNumber'] ?? null) || ! is_string($data['gateway'] ?? null)
            || ! in_array($data['transferType'] ?? null, ['in', 'out'], true)
            || (isset($data['code']) && ! is_string($data['code']))) {
            return false;
        }

        $account = $data['accountNumber'];
        $bank = strtolower($data['gateway']);
        $incoming = $data['transferType'] === 'in';
        $own = self::isOwnAccount($bank, $account, $data['subAccount'] ?? '');
        $code = strtoupper(trim($data['code'] ?? ''));
        preg_match_all('/(?<![A-Z0-9])'.self::PREFIX.'[0-9]{12}(?![A-Z0-9])/i', $data['content'], $matches);
        $ref = count($matches[0]) === 1 ? strtoupper($matches[0][0]) : null;
        if ($code !== '' && $code !== $ref) {
            $ref = null;
        }

        // API và webhook có thể viết cùng một nội dung hơi khác nhau: dòng kéo từ API chỉ so phần quyết định kết quả.
        $apiFingerprint = hash('sha256', json_encode(['api', $incoming, $own, $amount, $ref], JSON_THROW_ON_ERROR));
        $fingerprint = $fromApi ? $apiFingerprint
            : hash('sha256', json_encode([$bank, $account, $incoming, $own, $amount, $code, $data['content']], JSON_THROW_ON_ERROR));
        // Hai trường chỉ để tra soát, sai định dạng thì bỏ qua chứ không từ chối webhook.
        $bankRef = $data['referenceCode'] ?? null;
        $bankRef = is_string($bankRef) && preg_match('#\A[A-Za-z0-9._/-]{1,64}\z#', $bankRef) ? $bankRef : null;
        $time = $data['transactionDate'] ?? null;
        $time = is_string($time) && Carbon::hasFormat($time, 'Y-m-d H:i:s')
            ? Carbon::createFromFormat('Y-m-d H:i:s', $time, 'Asia/Ho_Chi_Minh')->setTimezone(config('app.timezone')) : null;

        DB::transaction(function () use ($id, $amount, $fingerprint, $apiFingerprint, $fromApi, $ref, $incoming, $own, $bankRef, $time) {
            $event = DB::table('sepay_receipts')->where('event_id', (string) $id);
            // ON DUPLICATE KEY UPDATE khóa đúng sự kiện, kể cả hai webhook đến cùng lúc.
            DB::table('sepay_receipts')->upsert([[
                'event_id' => (string) $id, 'reference' => $ref, 'amount' => $amount, 'fingerprint' => $fingerprint,
                'bank_reference' => $bankRef, 'transacted_at' => $time,
                'outcome' => 'received', 'created_at' => now(), 'updated_at' => now(),
            ]], ['event_id'], ['event_id']);
            $saved = $event->lockForUpdate()->first();
            if ($saved->fingerprint !== $fingerprint && $fromApi) {
                return; // webhook vừa ghi trước
            }
            if ($saved->fingerprint === $apiFingerprint && ! $fromApi) {
                // Webhook đến muộn sau khi đã kéo từ API: không xử lý lại, chỉ giữ dấu của webhook để so các lần gửi sau.
                $event->update(['fingerprint' => $fingerprint, 'updated_at' => now()]);

                return;
            }
            if ($saved->fingerprint !== $fingerprint) {
                // Mở lại đối soát kể cả khi đã kết luận; kết luận hoàn tiền cũ vẫn giữ để không hoàn lần hai.
                $event->update(['conflict' => true, 'resolved_at' => null, 'updated_at' => now()]);

                return;
            }
            if ($saved->outcome !== 'received') {
                return;
            }

            [$outcome, $paymentId] = match (true) {
                ! $incoming => ['ignored_outgoing', null],
                ! $own => ['wrong_receiver', null],
                ! $ref => ['invalid_reference', null],
                default => $this->process((string) $id, $ref, $amount),
            };
            $event->update(['outcome' => $outcome, 'payment_id' => $paymentId, 'updated_at' => now()]);
        }, 3);

        return true;
    }

    private function process(string $id, string $ref, int $amount): array
    {
        $match = Payment::onWriteConnection()->where('method', PaymentMethod::Sepay)->where('transaction_ref', $ref)->first();
        if (! $match) {
            return ['unknown_reference', null];
        }

        $order = Order::lockForUpdate()->findOrFail($match->order_id);
        $payment = Payment::lockForUpdate()->findOrFail($match->id);
        if ($order->payment_method !== PaymentMethod::Sepay || $payment->order_id !== $order->id
            || $payment->method !== PaymentMethod::Sepay || $payment->transaction_ref !== $ref) {
            return ['order_mismatch', null];
        }
        if ($payment->amount !== $amount || $order->total !== $amount) {
            $this->notifications->amountMismatch($order, $amount); // mỗi event_id chỉ tới đây một lần

            return ['amount_mismatch', $payment->id];
        }
        if (in_array($payment->status, [PaymentAttemptStatus::Paid, PaymentAttemptStatus::Refunded], true)) {
            // Một lần chuyển khác dùng lại QR cũ: ghi riêng khoản phải hoàn.
            if ($order->status === OrderStatus::PendingPayment) {
                return ['state_conflict', $payment->id];
            }
            $payment = new Payment(['method' => PaymentMethod::Sepay, 'transaction_ref' => $ref.'X'.$id]);
            $payment->forceFill(['order_id' => $order->id, 'amount' => $amount]);
        } elseif ($payment->gateway_transaction_no !== null || $payment->paid_at !== null
            || ($order->status === OrderStatus::PendingPayment
                && ($order->payment_status !== PaymentStatus::Pending || $payment->status !== PaymentAttemptStatus::Pending))) {
            return ['state_conflict', $payment->id];
        }

        $payment->forceFill([
            'gateway_transaction_no' => $id, 'status' => PaymentAttemptStatus::Paid,
            'paid_at' => now(), 'raw_response' => ['id' => $id, 'test_mode' => false],
        ])->save();
        $applied = $this->settlement->apply($order, $payment);

        return [$applied ? 'settled' : 'refund_pending', $payment->id];
    }
}
