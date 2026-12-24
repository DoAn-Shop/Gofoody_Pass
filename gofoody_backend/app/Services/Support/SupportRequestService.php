<?php

namespace App\Services\Support;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundMethod;
use App\Enums\SupportRequestStatus;
use App\Enums\SupportRequestType;
use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SupportRequest;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// hủy đơn và IPN nên mọi thao tác trên một đơn chạy tuần tự. Không gọi API hoàn tiền VNPay; chưa có đối soát cổng.
class SupportRequestService
{
    public function create(User $user, int $orderId, SupportRequestType $type, string $content): SupportRequest
    {
        return DB::transaction(function () use ($user, $orderId, $type, $content) {
            $order = Order::where('user_id', $user->id)->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if (in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::PaymentFailed], true)) {
                throw new BusinessException('SUPPORT_REQUEST_NOT_ALLOWED', 409, errors: ['status' => $order->status->value]);
            }
            // Trùng theo loại: khiếu nại đang mở không được chặn yêu cầu hoàn tiền của cùng đơn.
            $existing = $this->activeOfType($order, $type);
            if ($existing) {
                throw new BusinessException('SUPPORT_REQUEST_EXISTS', 409, errors: ['support_request_id' => $existing->id]);
            }

            return $this->store($order, $type, $content, $user);
        }, 3);
    }

    // Hệ thống mở hàng chờ hoàn tiền (hủy đơn đã trả, tiền về muộn). Phải gọi trong transaction đã khóa đơn.
    public function openRefundRequest(Order $order, string $content): SupportRequest
    {
        return $this->activeOfType($order, SupportRequestType::Refund) ?? $this->store($order, SupportRequestType::Refund, $content, null);
    }

    // Nút trên trang đơn: nghĩa vụ hoàn còn đó nhưng chưa có yêu cầu đang mở (dữ liệu cũ).
    public function openForPendingRefund(int $orderId): SupportRequest
    {
        return DB::transaction(function () use ($orderId) {
            $order = Order::lockForUpdate()->findOrFail($orderId);
            if (! $order->refundPending()) {
                throw new BusinessException('REFUND_NOT_ALLOWED', 409);
            }

            return $this->openRefundRequest($order, "Hoàn tiền {$order->payment_method->label()} cho đơn {$order->code}: khoản đang chờ hoàn thủ công.");
        }, 3);
    }

    public function listForUser(User $user): LengthAwarePaginator
    {
        return SupportRequest::with('order:id,code')->where('user_id', $user->id)->latest('id')->paginate(10);
    }

    // Yêu cầu của người khác → 404 (không tiết lộ tồn tại).
    public function detailForUser(User $user, int $id): SupportRequest
    {
        return SupportRequest::with(['order:id,code', 'histories'])->where('user_id', $user->id)->findOrFail($id);
    }

    public function adminList(?SupportRequestStatus $status, ?SupportRequestType $type, ?string $search): LengthAwarePaginator
    {
        $like = '%'.addcslashes((string) $search, '%_\\').'%';

        return SupportRequest::with(['order:id,code', 'user' => fn ($q) => $q->withTrashed()->select('id', 'name', 'phone')])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when(filled($search), fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('order', fn ($o) => $o->where('code', 'like', $like))
                ->orWhereHas('user', fn ($u) => $u->withTrashed()->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)))))
            ->latest('id')->paginate(20)->withQueryString();
    }

    public function adminDetail(int $id): SupportRequest
    {
        $users = fn ($q) => $q->withTrashed()->select('id', 'name', 'phone');

        return SupportRequest::with(['order.payments', 'user' => $users, 'handledBy' => $users, 'histories.changedBy' => $users, 'histories.payment:id,transaction_ref'])->findOrFail($id);
    }

    /** @return list<SupportRequestStatus> */
    public function allowedTransitions(SupportRequest $request): array
    {
        return match ($request->status) {
            SupportRequestStatus::Open => [SupportRequestStatus::Processing, SupportRequestStatus::Rejected],
            SupportRequestStatus::Processing => [SupportRequestStatus::Resolved, SupportRequestStatus::Rejected],
            default => [],
        };
    }

    // Còn khoản phải hoàn thì không được đóng tay: "đã giải quyết" không có nghĩa là tiền đã về, và từ chối không xóa nghĩa vụ.
    public function refundBlocksClosing(SupportRequest $request): bool
    {
        return $request->type === SupportRequestType::Refund && $request->order?->refundPending() === true;
    }

    // Yêu cầu hoàn của đơn còn lần VNPay đã trả chỉ được "đã giải quyết" qua confirmRefund(); không đủ điều kiện thì từ chối có lý do.
    public function refundBlocksResolving(SupportRequest $request): bool
    {
        return $request->type === SupportRequestType::Refund && $request->order
            && $request->order->payments()->where('status', PaymentAttemptStatus::Paid)->whereIn('method', [PaymentMethod::Vnpay, PaymentMethod::Sepay])->exists();
    }

    /**
     * Các lần trả có thể xác nhận hoàn: lần đã được đánh dấu cần hoàn; đơn đã hoàn thành mà không có lần nào được đánh dấu thì
     * là các lần VNPay đã trả. Đơn còn đang xử lý phải hủy trước; COD không có thao tác hoàn.
     *
     * @return Collection<int, Payment>
     */
    public function refundablePayments(Order $order, bool $lock = false): Collection
    {
        // Chỉ khóa khi gọi trong transaction (confirmRefund); trang xem chỉ đọc.
        $paid = $order->payments()->where('status', PaymentAttemptStatus::Paid)->whereIn('method', [PaymentMethod::Vnpay, PaymentMethod::Sepay])->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $flagged = $paid->whereNotNull('refund_note')->values();

        return $flagged->isEmpty() && $order->status === OrderStatus::Completed ? $paid : $flagged;
    }

    // $to null = chỉ gửi phản hồi, giữ nguyên trạng thái. Không đổi payment_status: hoàn tiền chỉ qua confirmRefund().
    public function update(int $id, ?SupportRequestStatus $to, ?string $note, User $by): SupportRequest
    {
        return DB::transaction(function () use ($id, $to, $note, $by) {
            $order = $this->lockOrderOf($id);
            $request = SupportRequest::lockForUpdate()->findOrFail($id);
            $request->setRelation('order', $order);
            $from = $request->status;
            $this->assertActive($request);

            if ($to !== null) {
                if (! in_array($to, $this->allowedTransitions($request), true)) {
                    throw new BusinessException('INVALID_TRANSITION', 409, errors: ['from' => $from->value, 'to' => $to->value]);
                }
                if (in_array($to, [SupportRequestStatus::Resolved, SupportRequestStatus::Rejected], true)) {
                    if ($this->refundBlocksClosing($request)) {
                        throw new BusinessException('REFUND_STILL_PENDING', 409);
                    }
                    if ($to === SupportRequestStatus::Resolved && $this->refundBlocksResolving($request)) {
                        throw new BusinessException('REFUND_NOT_CONFIRMED', 409);
                    }
                    $request->forceFill(['resolution_note' => $note, 'resolved_at' => now()]);
                }
                $request->status = $to;
            }
            $request->forceFill(['handled_by' => $by->id])->save();
            $request->histories()->create(['from_status' => $from, 'to_status' => $request->status, 'changed_by' => $by->id, 'note' => $note]);

            return $request;
        }, 3);
    }

    /**
     * Ghi nhận nhân viên ĐÃ tự chuyển tiền xong. Chỉ hoàn toàn phần từng lần trả; hoàn một phần hoãn vì sổ tính theo lần trả.
     *
     * @param  array{refund_amount: int|string, refund_method: string, refund_reference: string, note?: ?string}  $data
     */
    public function confirmRefund(int $id, int $paymentId, array $data, User $by): SupportRequest
    {
        try {
            return DB::transaction(function () use ($id, $paymentId, $data, $by) {
                $order = $this->lockOrderOf($id);
                $refundable = $order ? $this->refundablePayments($order, true) : new Collection;
                $request = SupportRequest::lockForUpdate()->findOrFail($id);
                $this->assertActive($request);
                $from = $request->status;

                $payment = $refundable->firstWhere('id', $paymentId);
                if ($request->type !== SupportRequestType::Refund || ! $payment
                    || ($payment->method === PaymentMethod::Sepay && $data['refund_method'] === RefundMethod::VnpayManual->value)) {
                    throw new BusinessException('REFUND_NOT_ALLOWED', 409);
                }
                if ((int) $data['refund_amount'] !== (int) $payment->amount) {
                    throw ValidationException::withMessages(['refund_amount' => __('api.support.refund_amount_mismatch', ['amount' => number_format($payment->amount, 0, ',', '.')])]);
                }

                $payment->forceFill(['status' => PaymentAttemptStatus::Refunded])->save(); // giữ refund_note để truy vết
                if (! $order->payments()->where('status', PaymentAttemptStatus::Paid)->exists()) {
                    $order->forceFill(['payment_status' => PaymentStatus::Refunded])->save();
                }

                // Hết khoản phải hoàn thì tự đóng; còn (trả trùng nhiều lần) thì để đang xử lý.
                $done = ! $order->refundPending();
                $request->status = $done ? SupportRequestStatus::Resolved : SupportRequestStatus::Processing;
                $history = $request->histories()->create([
                    'from_status' => $from,
                    'to_status' => $request->status,
                    'changed_by' => $by->id,
                    'note' => $data['note'] ?? null,
                    'payment_id' => $payment->id,
                    'refund_amount' => $payment->amount,
                    'refund_method' => RefundMethod::from($data['refund_method']),
                    'refund_reference' => $data['refund_reference'],
                ]);
                $request->forceFill([
                    'refund_amount' => $request->histories()->sum('refund_amount'),
                    'refund_method' => $history->refund_method,
                    'handled_by' => $by->id,
                    'resolved_at' => $done ? now() : null,
                    'resolution_note' => $done ? ($data['note'] ?? __('api.support.refund_resolved')) : null,
                ])->save();

                return $request;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException('REFUND_NOT_ALLOWED', 409);
        }
    }

    private function lockOrderOf(int $requestId): ?Order
    {
        $orderId = SupportRequest::whereKey($requestId)->value('order_id');

        return $orderId ? Order::lockForUpdate()->find($orderId) : null;
    }

    private function assertActive(SupportRequest $request): void
    {
        if (! $request->isActive()) {
            throw new BusinessException('SUPPORT_REQUEST_CLOSED', 409, errors: ['status' => $request->status->value]);
        }
    }

    private function activeOfType(Order $order, SupportRequestType $type): ?SupportRequest
    {
        return SupportRequest::where('order_id', $order->id)->where('type', $type)->whereIn('status', SupportRequest::ACTIVE)->first();
    }

    private function store(Order $order, SupportRequestType $type, string $content, ?User $by): SupportRequest
    {
        $request = new SupportRequest(['order_id' => $order->id, 'type' => $type, 'content' => $content]);
        $request->forceFill(['user_id' => $order->user_id, 'status' => SupportRequestStatus::Open])->save();
        $request->histories()->create(['to_status' => SupportRequestStatus::Open, 'changed_by' => $by?->id]);

        return $request;
    }
}
