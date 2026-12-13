<?php

namespace App\Services\Delivery;

use App\Enums\ActorRole;
use App\Enums\AdminAction;
use App\Enums\AssignmentStatus;
use App\Enums\DeliveryFailureReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\BusinessException;
use App\Models\AdminActivityLog;
use App\Models\DeliveryAssignment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Notification\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

// Phân công shipper, các bước của shipper (nhận, bắt đầu giao, báo thất bại) và xác nhận giao bằng OTP.
// Khóa đơn trước (lockForUpdate) rồi mới đọc/ghi assignment, OTP, payment, cùng thứ tự với OrderStatusService.
class DeliveryService
{
    // Shipper thấy đơn khi có assignment của mình đang mở, đã giao xong hoặc thất bại; bị đổi ra (reassigned) → 404.
    private const VISIBLE = [AssignmentStatus::Active, AssignmentStatus::Completed, AssignmentStatus::Failed];

    public function __construct(private readonly DeliveryOtpService $otp, private readonly NotificationService $notifications) {}

    // Ô chọn shipper trên trang chi tiết đơn.
    public function activeShippers(): Collection
    {
        return User::where('role', UserRole::Shipper)->where('status', UserStatus::Active)->orderBy('name')->get(['id', 'name', 'phone']);
    }

    // ready_for_delivery | redelivery_requested → assigned_to_shipper; đơn đã assigned_to_shipper → đổi shipper.
    // Hai staff bấm cùng lúc: người sau chờ khóa, thấy đơn đã phân công nên thành đổi shipper ("người sau thắng").
    public function assign(int $orderId, int $shipperId, User $by): Order
    {
        if (! in_array($by->role, [UserRole::Staff, UserRole::Admin], true)) {
            throw new AuthorizationException;
        }
        $shipper = User::whereKey($shipperId)->where('role', UserRole::Shipper)->where('status', UserStatus::Active)->first();
        if (! $shipper) {
            throw ValidationException::withMessages(['shipper_id' => __('api.delivery.shipper_invalid')]);
        }

        return DB::transaction(function () use ($orderId, $shipper, $by) {
            $order = Order::lockForUpdate()->findOrFail($orderId);
            // Khóa lại dòng shipper để không phân công chen vào lúc admin đang khóa shipper này.
            // Kiểm cả role: admin có thể vừa đổi shipper này sang nhân viên (AdminUserService::update).
            if (! User::whereKey($shipper->id)->where('role', UserRole::Shipper)->where('status', UserStatus::Active)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['shipper_id' => __('api.delivery.shipper_invalid')]);
            }
            $from = $order->status;
            $current = null;
            if ($from === OrderStatus::AssignedToShipper) {
                $current = $order->deliveryAssignments()->where('status', AssignmentStatus::Active)->with('shipper')->first();
                if ($current?->shipper_id === $shipper->id) {
                    throw ValidationException::withMessages(['shipper_id' => __('api.delivery.shipper_same')]);
                }
                $current?->update(['status' => AssignmentStatus::Reassigned, 'finished_at' => now()]);
            } elseif (! in_array($from, [OrderStatus::ReadyForDelivery, OrderStatus::RedeliveryRequested], true)) {
                throw new BusinessException('INVALID_TRANSITION', 409, errors: ['from' => $from->value, 'to' => OrderStatus::AssignedToShipper->value]);
            }

            $order->deliveryAssignments()->create(['shipper_id' => $shipper->id, 'assigned_by' => $by->id, 'status' => AssignmentStatus::Active]);
            $order->status = OrderStatus::AssignedToShipper;
            $order->save();
            // Ghi chú nội bộ viết cứng, giống refund_note.
            $this->history($order, $from, $by, $current ? "Đổi shipper: {$current->shipper?->name} → {$shipper->name}" : "Shipper: {$shipper->name}");
            // Staff và admin đều được ghi; from_shipper_id = null khi phân công lần đầu.
            AdminActivityLog::record($by, AdminAction::OrderAssigned, 'order', $order->id, ['from_shipper_id' => $current?->shipper_id, 'to_shipper_id' => $shipper->id]);

            return $order;
        }, 3);
    }

    /** @param 'active'|'history' $tab */
    public function listForShipper(User $shipper, string $tab, int $perPage): LengthAwarePaginator
    {
        $statuses = $tab === 'active' ? [AssignmentStatus::Active] : [AssignmentStatus::Completed, AssignmentStatus::Failed];
        $mine = fn ($q) => $q->where('shipper_id', $shipper->id)->whereIn('status', $statuses);

        return CashCollection::eagerLoad(Order::query(), $shipper)
            ->whereHas('deliveryAssignments', $mine)
            // Từng thất bại rồi được giao lại cho chính mình: chỉ hiện ở tab active.
            ->when($tab === 'history', fn ($q) => $q->whereDoesntHave('deliveryAssignments',
                fn ($a) => $a->where('shipper_id', $shipper->id)->where('status', AssignmentStatus::Active)))
            ->withSum('items', 'quantity')
            ->addSelect(['assigned_at' => DeliveryAssignment::selectRaw('max(created_at)')
                ->whereColumn('delivery_assignments.order_id', 'orders.id')->where($mine)])
            ->orderByDesc('assigned_at')->orderByDesc('id')
            ->paginate($perPage);
    }

    // Đơn không thuộc shipper → 404.
    public function findForShipper(User $shipper, int $id): Order
    {
        return $this->withMine($this->visibleTo($shipper), $shipper)->findOrFail($id);
    }

    // QR đơn: chỉ đơn shipper này ĐANG được phân công (assignment active); đã giao xong/bị đổi ra → 404.
    public function resolveQr(User $shipper, string $token): Order
    {
        return Order::where('qr_token', $token)
            ->whereHas('deliveryAssignments', fn ($q) => $q->where('shipper_id', $shipper->id)->where('status', AssignmentStatus::Active))
            ->firstOrFail(['id', 'code']);
    }

    // assigned_to_shipper → shipper_received. Staff hủy cùng lúc: ai khóa đơn trước thắng, bên sau 409.
    public function pickUp(User $shipper, int $id): Order
    {
        return $this->shipperStep($shipper, $id, [OrderStatus::AssignedToShipper], OrderStatus::ShipperReceived,
            function (DeliveryAssignment $a) {
                $a->update(['picked_up_at' => now()]);

                return [null, null];
            });
    }

    // shipper_received | delivering → delivery_failed; staff quyết định giao lại hoặc hủy.
    public function fail(User $shipper, int $id, DeliveryFailureReason $reason, ?string $note): Order
    {
        return $this->shipperStep($shipper, $id, [OrderStatus::ShipperReceived, OrderStatus::Delivering], OrderStatus::DeliveryFailed,
            function (DeliveryAssignment $a, Order $order) use ($reason, $note) {
                $a->update(['status' => AssignmentStatus::Failed, 'failure_reason' => $reason, 'failure_note' => $note, 'finished_at' => now()]);
                $this->otp->revoke($order); // vô hiệu OTP

                return [implode(' – ', array_filter([$reason->label(), $note], 'filled')), $reason];
            });
    }

    // shipper_received → delivering, sinh OTP.
    public function startDelivery(User $shipper, int $id): Order
    {
        $order = $this->shipperStep($shipper, $id, [OrderStatus::ShipperReceived], OrderStatus::Delivering,
            function (DeliveryAssignment $a, Order $order) {
                $a->update(['started_at' => now()]);
                $this->otp->generate($order);

                return [null, null];
            });
        Log::info('Đơn bắt đầu giao', ['order_id' => $order->id]);

        return $order;
    }

    // delivering → delivered khi OTP đúng. Lỗi OTP ném sau commit để giữ attempts/locked_until.
    public function verifyOtp(User $shipper, int $id, string $code): Order
    {
        $error = DB::transaction(function () use ($shipper, $id, $code) {
            $order = $this->visibleTo($shipper)->lockForUpdate()->findOrFail($id);
            $assignment = $order->deliveryAssignments()->where('shipper_id', $shipper->id)->where('status', AssignmentStatus::Active)->first();
            if (! $assignment || $order->status !== OrderStatus::Delivering) {
                throw new BusinessException('INVALID_TRANSITION', 409, errors: ['from' => $order->status->value, 'to' => OrderStatus::Delivered->value]);
            }
            if ($error = $this->otp->verify($order, $code)) {
                return $error;
            }

            $assignment->update(['status' => AssignmentStatus::Completed, 'finished_at' => now()]);
            if ($order->payment_method === PaymentMethod::Cod) {
                // Payment COD chỉ tạo lúc thu tiền.
                $payment = new Payment(['method' => PaymentMethod::Cod, 'transaction_ref' => $order->code.'COD']);
                $payment->forceFill(['order_id' => $order->id, 'amount' => $order->total, 'status' => PaymentAttemptStatus::Paid, 'paid_at' => now()])->save();
                $order->payment_status = PaymentStatus::Paid;
            }
            $order->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => now()])->save();
            $this->history($order, OrderStatus::Delivering, $shipper, null);

            return null;
        }, 3);

        if ($error) {
            throw $error;
        }
        Log::info('Đơn đã giao bằng OTP', ['order_id' => $id]);

        return $this->withMine(Order::query(), $shipper)->findOrFail($id);
    }

    // GET /orders/{id}/delivery-otp: chỉ chủ đơn (lọc trong truy vấn → 404), đơn phải đang giao.
    public function revealOtp(User $customer, int $id): array
    {
        $order = $customer->orders()->findOrFail($id);
        $this->ensureDelivering($order);

        return $this->otp->reveal($order);
    }

    // Khách tạo lại mã bất cứ lúc nào đơn đang giao, kể cả khi đang khóa, tối đa config otp.max_regenerations/lượt giao.
    public function regenerateOtp(User $customer, int $id): array
    {
        return DB::transaction(function () use ($customer, $id) {
            $order = $customer->orders()->lockForUpdate()->findOrFail($id);
            $this->ensureDelivering($order);
            if ($this->otp->regenerationsLeft($order) <= 0) {
                throw new BusinessException('OTP_REGENERATE_LIMIT', 409, errors: ['max' => config('gofoody.otp.max_regenerations')]);
            }
            $this->otp->generate($order);

            return $this->otp->reveal($order);
        }, 3);
    }

    // Endpoint của khách dùng errors.status; endpoint shipper dùng {from, to}.
    private function ensureDelivering(Order $order): void
    {
        if ($order->status !== OrderStatus::Delivering) {
            throw new BusinessException('INVALID_TRANSITION', 409, errors: ['status' => $order->status->value]);
        }
    }

    /**
     * @param  list<OrderStatus>  $from
     * @param  callable(DeliveryAssignment, Order): array{?string, ?DeliveryFailureReason}  $apply  cập nhật assignment (đơn đã khóa), trả [ghi chú, lý do thất bại] cho lịch sử
     */
    private function shipperStep(User $shipper, int $id, array $from, OrderStatus $to, callable $apply): Order
    {
        $order = DB::transaction(function () use ($shipper, $id, $from, $to, $apply) {
            // Kiểm lại sau khi khóa: staff vừa hủy/đổi shipper thì assignment không còn active → 409.
            $order = $this->visibleTo($shipper)->lockForUpdate()->findOrFail($id);
            $assignment = $order->deliveryAssignments()->where('shipper_id', $shipper->id)->where('status', AssignmentStatus::Active)->first();
            if (! $assignment || ! in_array($order->status, $from, true)) {
                throw new BusinessException('INVALID_TRANSITION', 409, errors: ['from' => $order->status->value, 'to' => $to->value]);
            }

            [$note, $failure] = $apply($assignment, $order);
            $old = $order->status;
            $order->status = $to;
            $order->save();
            $this->history($order, $old, $shipper, $note, $failure);

            return $order;
        }, 3);

        return $this->withMine(Order::query(), $shipper)->findOrFail($order->id);
    }

    private function visibleTo(User $shipper): Builder
    {
        return Order::whereHas('deliveryAssignments', fn ($q) => $q->where('shipper_id', $shipper->id)->whereIn('status', self::VISIBLE));
    }

    // Chi tiết cho shipper: chỉ nạp assignment đang mở của chính shipper để tính actions; cash_collection nạp riêng.
    private function withMine(Builder $query, User $shipper): Builder
    {
        return CashCollection::eagerLoad($query->with(['items', 'statusHistories', 'deliveryAssignments' => fn ($q) => $q
            ->where('shipper_id', $shipper->id)->where('status', AssignmentStatus::Active)]), $shipper);
    }

    private function history(Order $order, OrderStatus $from, User $by, ?string $note, ?DeliveryFailureReason $failure = null): void
    {
        $order->statusHistories()->create([
            'from_status' => $from,
            'to_status' => $order->status,
            'changed_by' => $by->id,
            'changed_by_role' => ActorRole::from($by->role->value),
            'note' => $note === null ? null : mb_substr($note, 0, 500),
            'failure_reason' => $failure?->value, // chỉ khi shipper báo thất bại
        ]);
        // Cùng transaction của nơi gọi; chỉ delivering/delivered/delivery_failed sinh thông báo, đổi shipper (cùng trạng thái) bỏ qua.
        $this->notifications->orderStatusChanged($order, $from);
    }
}
