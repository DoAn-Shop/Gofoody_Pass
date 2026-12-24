<?php

namespace App\Services\Order;

use App\Enums\ActorRole;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SepayOutcome;
use App\Enums\SettingType;
use App\Exceptions\BusinessException;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SepayReceipt;
use App\Models\Setting;
use App\Models\User;
use App\Services\Cart\CartService;
use App\Services\Coupon\CouponService;
use App\Services\Inventory\InventoryService;
use App\Services\Notification\NotificationService;
use App\Services\Payment\SepayService;
use App\Services\Payment\VnpayService;
use App\Services\Settings\SettingService;
use App\Support\SafeLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private readonly CartService $cart,
        private readonly PricingService $pricing,
        private readonly InventoryService $inventory,
        private readonly SettingService $settings,
        private readonly CouponService $coupons,
        private readonly NotificationService $notifications,
    ) {}

    // Chỉ đọc: giỏ trống/SP ngừng bán/ngoài vùng/coupon trả trong issues (200), chỉ địa chỉ sai → 422.
    public function preview(User $user, array $data): array
    {
        $this->assertGateway(PaymentMethod::from($data['payment_method']));

        $quote = $this->pricing->quote($this->cart->items($user), $this->address($user, $data['address_id']), $data['coupon_code'] ?? null, $user, shippingCouponCode: self::shippingSlot($data));
        unset($quote['applied_coupons']); // model nội bộ, không trả ra API
        if ($this->onlineZeroTotal($data, $quote)) {
            $quote['issues'][] = ['code' => 'PAYMENT_NOT_ALLOWED', 'product_id' => null, 'message' => __('api.order.'.$data['payment_method'].'_zero_total')];
            $quote['can_place_order'] = false;
        }

        // Client mới chỉ hiện phương thức đang dùng được; client cũ bỏ qua khóa này.
        $sepay = SepayService::available();
        $quote['payment_methods'] = array_keys(array_filter([
            PaymentMethod::Cod->value => true,
            PaymentMethod::Vnpay->value => VnpayService::available(),
            PaymentMethod::Sepay->value => $sepay,
        ]));

        return $quote;
    }

    // Không có key = client cũ một ô (null); có key (null/"" sau ConvertEmptyStringsToNull) = client hai ô ("" = ô trống).
    private static function shippingSlot(array $data): ?string
    {
        return array_key_exists('shipping_coupon_code', $data) ? (string) $data['shipping_coupon_code'] : null;
    }

    /**
     * @return array{0: Order, 1: bool} [đơn, true nếu vừa tạo / false nếu trả lại đơn cũ cùng idempotency_key]
     */
    public function place(User $user, array $data): array
    {
        $key = $data['idempotency_key'];
        if ($existing = $this->findByKey($user, $key)) {
            return [$existing, false];
        }
        $this->assertGateway(PaymentMethod::from($data['payment_method']));

        try {
            return DB::transaction(function () use ($user, $data, $key) {
                // Khóa dòng carts: hai lần bấm của cùng user chạy lần lượt. Thứ tự khóa carts → orders → batches.
                $cart = Cart::where('user_id', $user->id)->lockForUpdate()->first();
                // Đọc lại sau khi có khóa: request đến sau thấy đơn request trước vừa commit.
                if ($existing = $this->findByKey($user, $key)) {
                    return [$existing, false];
                }

                $lines = $this->cart->items($user);
                if (! $cart || $lines->isEmpty()) {
                    throw ValidationException::withMessages(['cart' => __('api.order.cart_empty')]);
                }
                $address = $this->address($user, $data['address_id']);
                // Coupon khóa ở đây: carts → coupons → orders (mới) → batches. Không đường nào khóa batches rồi mới chờ coupon.
                $quote = $this->pricing->quote($lines, $address, $data['coupon_code'] ?? null, $user, lockCoupon: true, shippingCouponCode: self::shippingSlot($data));

                $unavailable = $lines->reject(fn (CartItem $l) => $l->product->isAvailable());
                if ($unavailable->isNotEmpty()) {
                    throw new BusinessException('PRODUCT_UNAVAILABLE', 409, errors: ['items' => $unavailable->map(fn (CartItem $l) => [
                        'product_id' => $l->product_id, 'name' => $l->product->localized('name'),
                    ])->values()->all()]);
                }
                if (! $quote['in_range']) {
                    throw new BusinessException('OUT_OF_DELIVERY_RANGE', 422, errors: [
                        'distance_km' => $quote['distance_km'], 'max_radius_km' => $quote['max_radius_km'],
                    ]);
                }
                // Mã sai ở ô nào thì báo đúng ô đó, không bao giờ bỏ mã âm thầm.
                foreach (['coupon_code' => 'coupon', 'shipping_coupon_code' => 'shipping_coupon'] as $field => $slot) {
                    if ($quote[$slot] !== null && ! $quote[$slot]['valid']) {
                        throw new BusinessException('COUPON_INVALID', 422, $quote[$slot]['message'], ['reason' => $quote[$slot]['reason'], 'field' => $field]);
                    }
                }
                if ($quote['total'] !== (int) $data['expected_total']) {
                    throw new BusinessException('PRICE_CHANGED', 409, errors: [
                        'expected_total' => (int) $data['expected_total'], 'total' => $quote['total'],
                    ]);
                }
                if ($this->onlineZeroTotal($data, $quote)) {
                    // Không tạo giao dịch VNPay 0đ; chặn trước khi tạo đơn nên không có đơn/lượt mã nào được ghi.
                    throw new BusinessException('PAYMENT_NOT_ALLOWED', 422, __('api.order.'.$data['payment_method'].'_zero_total'), ['reason' => 'zero_total']);
                }

                $order = $this->createOrder($user, $address, $quote, $data, $lines);
                // Tiêu theo id tăng dần (cùng thứ tự đã khóa); OUT_OF_STOCK bên dưới rollback cả hai lượt.
                collect([[$quote['applied_coupons']['subtotal'], $quote['subtotal_discount_amount']], [$quote['applied_coupons']['shipping'], $quote['shipping_discount_amount']]])
                    ->filter(fn ($pair) => $pair[0] !== null)->sortBy(fn ($pair) => $pair[0]->id)
                    ->each(fn ($pair) => $this->coupons->consume($order, $pair[0], $pair[1]));
                $this->inventory->reserve($order); // thiếu hàng → 409 OUT_OF_STOCK, rollback cả đơn (kể cả lượt coupon)
                $cart->items()->delete();

                return [$order, true];
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // Dự phòng khi trùng UNIQUE(user_id, idempotency_key) lọt qua khóa giỏ; trùng khác (vd. mã tạm) thì ném tiếp.
            return [$this->findByKey($user, $key) ?? throw $e, false];
        }
    }

    // GET /orders: số query cố định (count + select), item_count/ảnh đầu lấy bằng aggregate/subquery.
    // to_review: bộ lọc chồng lên nhóm trạng thái, khớp can_review; review bị ẩn vẫn tính là đã đánh giá.
    public function list(User $user, ?string $group, int $perPage): LengthAwarePaginator
    {
        return $user->orders()
            ->when($group === 'to_review',
                fn ($q) => $q->whereIn('status', Order::REVIEWABLE)->whereHas('items', fn ($i) => $i->whereDoesntHave('review')),
                fn ($q) => $q->when($group, fn ($q) => $q->whereIn('status', OrderStatus::group($group))))
            ->withSum('items', 'quantity')
            ->addSelect(['first_item_image' => OrderItem::select('product_image')
                ->whereColumn('order_items.order_id', 'orders.id')->orderBy('id')->limit(1)])
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    // GET /admin/orders: mọi đơn, chỉ cột của bảng danh sách (không địa chỉ/tọa độ/OTP).
    // User đã xóa mềm vẫn hiện tên (8.2 A); 1 query users cho cả trang.
    // $keyword khớp tiền tố mã đơn, hoặc một phần tên tài khoản (kể cả đã xóa mềm) / tên người nhận lúc đặt.
    // Nhóm OR trong where() riêng để không phá lọc trạng thái; %, _ và \ được escape, giá trị đi qua binding.
    public function adminList(?OrderStatus $status, string $keyword = ''): LengthAwarePaginator
    {
        $escaped = addcslashes($keyword, '%_\\');

        return Order::query()
            ->select(['id', 'code', 'user_id', 'receiver_name', 'total', 'payment_method', 'payment_status', 'status', 'created_at'])
            ->with(['user' => fn ($q) => $q->withTrashed()->select('id', 'name')])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($keyword !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('code', 'like', $escaped.'%')
                ->orWhere('receiver_name', 'like', "%{$escaped}%")
                ->orWhereHas('user', fn ($u) => $u->withTrashed()->where('name', 'like', "%{$escaped}%"))))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
    }

    // Trang chi tiết staff/admin: nạp sẵn mọi thứ trang cần; người dùng đã xóa mềm vẫn hiện tên. Không nạp OTP.
    public function adminDetail(int $id): Order
    {
        $users = fn ($q) => $q->withTrashed()->select('id', 'name', 'phone');

        return Order::with([
            'user' => $users,
            'cancelledBy' => $users,
            'items' => fn ($q) => $q->orderBy('id'),
            'items.batchAllocations' => fn ($q) => $q->orderBy('id'),
            'items.batchAllocations.batch:id,batch_code,exp_date,status',
            'payments' => fn ($q) => $q->select(['id', 'order_id', 'method', 'amount', 'status', 'transaction_ref', 'paid_at', 'refund_note', 'created_at'])->orderBy('id'),
            'supportRequests' => fn ($q) => $q->orderByDesc('id'),
            'statusHistories' => fn ($q) => $q->orderBy('id'),
            'statusHistories.changedBy' => $users,
            'deliveryAssignments' => fn ($q) => $q->orderBy('id'),
            'deliveryAssignments.shipper' => $users,
            'deliveryAssignments.assignedBy' => $users,
        ])->findOrFail($id);
    }

    // Đơn của người khác → 404 (không lộ sự tồn tại).
    public function detail(User $user, int $id): Order
    {
        return $user->orders()->with(['items', 'statusHistories', 'shipperAssignment.shipper', 'coupon:id,type'])->findOrFail($id);
    }

    // QR đơn: chỉ chủ đơn; token sai, không tồn tại hay của người khác đều 404 như nhau.
    public function resolveQr(User $user, string $token): Order
    {
        return $user->orders()->where('qr_token', $token)->firstOrFail(['id', 'code']);
    }

    // App poll sau khi quay lại từ VNPay. paid_at lấy từ lần thử đã trả (orders không có cột paid_at).
    public function paymentStatus(User $user, int $id): array
    {
        $order = $user->orders()->findOrFail($id);
        $paidAt = $order->payments()->where('status', PaymentAttemptStatus::Paid)->min('paid_at');

        return [
            'order_status' => $order->status->value,
            'payment_status' => $order->payment_status->value,
            'paid_at' => $paidAt ? Carbon::parse($paidAt)->toIso8601String() : null,
            'refund_pending' => $order->refundPending(),

            'mismatched_amount' => (int) SepayReceipt::where('outcome', SepayOutcome::AmountMismatch)->whereNull('resolution')
                ->whereHas('payment', fn ($q) => $q->where('order_id', $order->id))->sum('amount') ?: null,
        ];
    }

    // Khách hủy đơn: thứ tự khóa orders → payments → batches, giống IPN và scheduler;
    // đặt đơn là carts → orders → batches nên không vòng chờ.
    public function cancel(User $user, int $id, string $reason): Order
    {
        $order = DB::transaction(function () use ($user, $id, $reason) {
            $order = Order::where('user_id', $user->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if (! $order->customerCancellable()) {
                throw new BusinessException('CANCEL_NOT_ALLOWED', 409, errors: ['status' => $order->status->value]);
            }

            $from = $order->status;
            if ($from === OrderStatus::PendingPayment) {
                $this->failPendingPayments($order); // URL VNPay cũ mà khách vẫn trả → IPN đi nhánh tiền về muộn
            }
            $this->coupons->releaseUsage($order); // orders → payments → coupons → batches
            $this->inventory->release($order, $user);
            $order->forceFill([
                'status' => OrderStatus::Cancelled,
                'payment_status' => PaymentStatus::Failed, // COD / VNPay chưa trả bị khách hủy → failed
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason,
            ])->save();
            $order->statusHistories()->create([
                'from_status' => $from,
                'to_status' => OrderStatus::Cancelled,
                'changed_by' => $user->id,
                'changed_by_role' => ActorRole::Customer,
                'note' => $reason,
            ]);

            return $order;
        }, 3);

        return $order->load(['items', 'statusHistories', 'shipperAssignment.shipper']);
    }

    /**
     * @return array{released: int, skipped: int, failed: int}
     */
    public function releaseExpiredReservations(int $limit): array
    {
        $cutoff = now()->subMinutes((int) config('gofoody.vnpay.release_grace_minutes'));
        // reserved_until NULL (dữ liệu lỗi) coi như đã hết hạn; MariaDB xếp NULL đầu tiên khi sắp tăng dần.
        $ids = Order::where('status', OrderStatus::PendingPayment)->whereIn('payment_method', [PaymentMethod::Vnpay, PaymentMethod::Sepay])
            ->where(fn ($q) => $q->whereNull('reserved_until')->orWhere('reserved_until', '<', $cutoff))
            ->orderBy('reserved_until')->orderBy('id')->limit($limit)->pluck('id');

        $result = ['released' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($ids as $id) {
            try {
                $result[$this->expireReservation($id, $cutoff) ? 'released' : 'skipped']++;
            } catch (\Throwable $e) {
                $result['failed']++;
                Log::error('orders:release-expired lỗi', ['order_id' => $id] + SafeLog::exception($e));
            }
        }

        return $result;
    }

    // false = đơn đã đổi trạng thái (IPN / khách hủy commit trước) hoặc được gia hạn → bỏ qua.
    public function expireReservation(int $id, Carbon $cutoff): bool
    {
        return DB::transaction(function () use ($id, $cutoff) {
            // Kiểm lại sau khi khóa: danh sách id đọc ngoài transaction có thể đã cũ.
            $order = Order::whereKey($id)->lockForUpdate()->first();
            if (! $order || $order->status !== OrderStatus::PendingPayment || ! $order->payment_method->isOnline()
                || ($order->reserved_until !== null && ! $order->reserved_until->lt($cutoff))) {
                return false;
            }

            $this->failPendingPayments($order);
            $this->coupons->releaseUsage($order);
            $this->inventory->release($order);
            $order->forceFill(['status' => OrderStatus::PaymentFailed, 'payment_status' => PaymentStatus::Failed])->save();
            $order->statusHistories()->create([
                'from_status' => OrderStatus::PendingPayment,
                'to_status' => OrderStatus::PaymentFailed,
                'changed_by' => null,
                'changed_by_role' => ActorRole::System,
                'note' => 'Hết thời gian giữ hàng thanh toán '.$order->payment_method->label(),
            ]);
            $this->notifications->orderStatusChanged($order, OrderStatus::PendingPayment); // cùng transaction

            return true;
        }, 3);
    }

    // Khách tự xác nhận, không phụ thuộc mốc auto_complete_enabled_at. Bấm lần hai → 409, không cộng sold_count lần nữa.
    public function confirmReceived(User $user, int $id): Order
    {
        $order = DB::transaction(function () use ($user, $id) {
            $order = Order::where('user_id', $user->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->status !== OrderStatus::Delivered) {
                throw new BusinessException('INVALID_TRANSITION', 409, errors: ['from' => $order->status->value, 'to' => OrderStatus::Completed->value]);
            }
            $this->completeOrder($order, $user, ActorRole::Customer);

            return $order;
        }, 3);

        return $order->load(['items', 'statusHistories', 'shipperAssignment.shipper']);
    }

    // Mốc kích hoạt tự hoàn thành. Thiếu hoặc sai định dạng → null: job không tác động đơn nào, kể cả khi settings bị sửa tay.
    public function autoCompleteEnabledAt(): ?Carbon
    {
        $setting = Setting::find('auto_complete_enabled_at');
        if (! $setting) {
            Log::info('orders:auto-complete chưa kích hoạt');

            return null;
        }

        // '!' đưa phần không có trong định dạng về 0; so lại chuỗi để loại ngày tràn (13/45) và chuỗi có múi giờ riêng.
        $at = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $setting->value, new \DateTimeZone(config('app.timezone')));
        if ($setting->type !== SettingType::String || ! $at || $at->format('Y-m-d H:i:s') !== $setting->value) {
            Log::warning('orders:auto-complete bỏ qua: auto_complete_enabled_at không hợp lệ');

            return null;
        }

        return Carbon::instance($at);
    }

    // Dùng chung cho chạy thật và --dry-run. Đơn giao trước mốc hoặc delivered_at NULL không bao giờ lọt vào.
    public function autoCompleteCandidates(int $limit): Collection
    {
        $window = $this->autoCompleteWindow();
        if (! $window) {
            return collect();
        }

        return Order::where('status', OrderStatus::Delivered)
            ->whereBetween('delivered_at', $window)
            ->orderBy('delivered_at')->orderBy('id')->limit($limit)
            ->get(['id', 'code', 'delivered_at', 'payment_status']);
    }

    /**
     * Khoảng delivered_at đủ tư cách tự hoàn thành; null = chưa kích hoạt hoặc cấu hình không hợp lệ.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function autoCompleteWindow(): ?array
    {
        $enabledAt = $this->autoCompleteEnabledAt();
        if (! $enabledAt) {
            return null;
        }
        $hours = $this->settings->values(['auto_complete_hours'])['auto_complete_hours'];
        if ($hours < 1) {
            Log::warning('orders:auto-complete bỏ qua: auto_complete_hours phải >= 1', ['value' => $hours]);

            return null;
        }

        return [$enabledAt, now()->subHours($hours)];
    }

    /**
     * @return array{completed: int, skipped: int, failed: int}
     */
    public function autoCompleteDelivered(int $limit): array
    {
        $result = ['completed' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($this->autoCompleteCandidates($limit)->pluck('id') as $id) {
            try {
                $result[$this->autoCompleteOrder($id) ? 'completed' : 'skipped']++;
            } catch (\Throwable $e) {
                $result['failed']++;
                Log::error('orders:auto-complete lỗi', ['order_id' => $id] + SafeLog::exception($e));
            }
        }

        return $result;
    }

    // false = đơn hoặc cấu hình đã đổi trong lúc job chạy: danh sách id đọc ngoài transaction có thể đã cũ.
    private function autoCompleteOrder(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $order = Order::whereKey($id)->lockForUpdate()->first();
            if (! $order || $order->status !== OrderStatus::Delivered) {
                return false;
            }
            $window = $this->autoCompleteWindow();
            if (! $window || ! $order->delivered_at?->betweenIncluded(...$window)) {
                return false;
            }
            $this->completeOrder($order, null, ActorRole::System, 'Tự hoàn thành sau thời gian chờ khách xác nhận');

            return true;
        }, 3);
    }

    // Nơi duy nhất tăng sold_count; gọi trong transaction sau khi đã khóa đơn. Không đụng thanh toán, tồn kho.
    private function completeOrder(Order $order, ?User $actor, ActorRole $role, ?string $note = null): void
    {
        $order->forceFill(['status' => OrderStatus::Completed, 'completed_at' => now()])->save();
        $order->statusHistories()->create([
            'from_status' => OrderStatus::Delivered,
            'to_status' => OrderStatus::Completed,
            'changed_by' => $actor?->id,
            'changed_by_role' => $role,
            'note' => $note,
        ]);

        // Sản phẩm đã xóa mềm vẫn được tính; sắp theo id để hai transaction không khóa products ngược thứ tự.
        $order->items()->selectRaw('product_id, SUM(quantity) AS qty')->groupBy('product_id')->orderBy('product_id')
            ->pluck('qty', 'product_id')
            ->each(fn ($qty, $productId) => Product::withTrashed()->whereKey($productId)->increment('sold_count', (int) $qty));
    }

    // Lần thử VNPay còn pending hết hiệu lực. Khóa payments sau orders, trước batches (cùng thứ tự với IPN).
    private function failPendingPayments(Order $order): void
    {
        $order->payments()->where('status', PaymentAttemptStatus::Pending)->orderBy('id')->lockForUpdate()->get()
            ->each(fn ($p) => $p->forceFill(['status' => PaymentAttemptStatus::Failed])->save());
    }

    private function assertGateway(PaymentMethod $method): void
    {
        match ($method) {
            PaymentMethod::Cod => null,
            PaymentMethod::Vnpay => VnpayService::assertCreationAllowed(),
            PaymentMethod::Sepay => SepayService::assertCreationAllowed(),
        };
    }

    private function onlineZeroTotal(array $data, array $quote): bool
    {
        return PaymentMethod::from($data['payment_method'])->isOnline() && $quote['total'] <= 0;
    }

    private function createOrder(User $user, Address $address, array $quote, array $data, Collection $lines): Order
    {
        $method = PaymentMethod::from($data['payment_method']);
        $online = $method->isOnline();
        $status = $online ? OrderStatus::PendingPayment : OrderStatus::PendingConfirmation;
        $order = new Order([
            'code' => 'TMP'.Str::random(17), // 20 ký tự, đổi thành mã GF ngay bên dưới, trước commit
            'payment_method' => $method,
            // VNPay giữ hàng có hạn; quá hạn + grace thì orders:release-expired nhả.
            'reserved_until' => $online ? now()->addMinutes($this->settings->values(['reserve_minutes_vnpay'])['reserve_minutes_vnpay']) : null,
            'distance_km' => $quote['distance_km'],
            'receiver_name' => $address->receiver_name,
            'receiver_phone' => $address->receiver_phone,
            'shipping_address' => $address->formatted_address,
            'shipping_lat' => $address->lat,
            'shipping_lng' => $address->lng,
            'address_note' => $address->note,
            'note' => $data['note'] ?? null,
            'idempotency_key' => $data['idempotency_key'],
            // Snapshot: giữ lại cả khi lượt được hoàn hoặc coupon bị sửa sau này.
            // coupon_* chỉ giữ mã món, shipping_coupon_* giữ mã phí giao (kể cả khi client cũ gửi mã ship ở coupon_code).
            'coupon_id' => $quote['applied_coupons']['subtotal']?->id,
            'coupon_code' => $quote['applied_coupons']['subtotal']?->code,
            'shipping_coupon_id' => $quote['applied_coupons']['shipping']?->id,
            'shipping_coupon_code' => $quote['applied_coupons']['shipping']?->code,
        ]);
        $order->forceFill([
            'user_id' => $user->id,
            'status' => $status,
            'payment_status' => $online ? PaymentStatus::Pending : PaymentStatus::CodPending,
            'subtotal' => $quote['subtotal'],
            'shipping_fee' => $quote['shipping_fee'],
            'discount_amount' => $quote['discount_amount'], // tổng giảm (món + phí giao)
            'shipping_discount_amount' => $quote['shipping_discount_amount'],
            'total' => $quote['total'],
            'qr_token' => Order::newQrToken(), // cấp lúc tạo, không bao giờ trong GET
        ])->save();
        // GF + yymmdd (giờ app.timezone) + id đệm 4 số: id duy nhất nên mã không trùng, không cần khóa đếm.
        $order->update(['code' => 'GF'.$order->created_at->format('ymd').str_pad((string) $order->id, 4, '0', STR_PAD_LEFT)]);

        // Snapshot tiếng Việt để admin/hóa đơn ổn định dù SP đổi tên sau này.
        $order->items()->createMany($lines->map(fn (CartItem $l) => [
            'product_id' => $l->product_id,
            'product_name' => $l->product->name_vi,
            'product_image' => $l->product->images->first()?->url,
            'unit_name' => $l->product->unit?->name_vi ?? '',
            'unit_price' => $l->product->current_price,
            'quantity' => $l->quantity,
            'line_total' => $l->product->current_price * $l->quantity,
        ])->all());

        $order->statusHistories()->create([
            'from_status' => null,
            'to_status' => $status,
            'changed_by' => $user->id,
            'changed_by_role' => ActorRole::Customer,
        ]);

        return $order;
    }

    // Địa chỉ của người khác hoặc đã xóa mềm → 422, không phải 404 như /addresses.
    private function address(User $user, int $id): Address
    {
        return $user->addresses()->find($id)
            ?? throw ValidationException::withMessages(['address_id' => __('api.order.address_invalid')]);
    }

    private function findByKey(User $user, string $key): ?Order
    {
        return Order::where('user_id', $user->id)->where('idempotency_key', $key)->first();
    }
}
