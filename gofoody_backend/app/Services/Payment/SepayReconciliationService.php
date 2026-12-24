<?php

namespace App\Services\Payment;

use App\Enums\AdminAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundMethod;
use App\Enums\SepayOutcome;
use App\Enums\SepayResolution;
use App\Enums\SepayReviewState;
use App\Enums\UserRole;
use App\Exceptions\BusinessException;
use App\Models\AdminActivityLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SepayReceipt;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Ghi chú và kết luận không đổi đơn, lần thanh toán, tồn kho hay doanh thu; khoản đã gắn vào đơn được hoàn qua SupportRequestService.
final class SepayReconciliationService
{
    public const SUBJECT = 'sepay_receipt';

    // Chừa lệch giờ giữa ngân hàng và máy chủ; tiền chuyển sớm hơn nữa không thể là để trả đơn này.
    private const EARLY_MINUTES = 5;

    public function __construct(private readonly PaymentSettlement $settlement) {}

    public function list(?SepayReviewState $state, ?SepayOutcome $outcome, string $search): LengthAwarePaginator
    {
        $like = addcslashes($search, '%_\\').'%';
        $byCode = fn ($q) => $q->where('code', 'like', $like);

        return SepayReceipt::with(['payment.order:id,code', 'linkedOrder:id,code'])
            ->when($state, fn ($q) => $q->inState($state))
            ->when($outcome, fn ($q) => $q->where('outcome', $outcome))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('event_id', 'like', $like)
                ->orWhere('reference', 'like', $like)
                ->orWhere('bank_reference', 'like', $like)
                ->orWhereHas('payment.order', $byCode)
                ->orWhereHas('linkedOrder', $byCode)))
            ->orderByDesc('created_at')->orderByDesc('event_id')
            ->paginate(20)->withQueryString();
    }

    /** @return array{count: int, amount: int} */
    public function totals(SepayReviewState $state): array
    {
        $row = SepayReceipt::query()->inState($state)->toBase()->selectRaw('COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount')->first();

        return ['count' => (int) $row->total, 'amount' => (int) $row->amount];
    }

    public function detail(string $eventId): SepayReceipt
    {
        return SepayReceipt::with(['payment.order.supportRequests', 'linkedOrder.payments'])->findOrFail($eventId);
    }

    /** @return Collection<int, AdminActivityLog> */
    public function history(SepayReceipt $receipt): Collection
    {
        return AdminActivityLog::with('actor')->where('subject_type', self::SUBJECT)
            ->where('subject_id', (int) $receipt->event_id)->orderBy('id')->get();
    }

    // Staff và Admin: ghi lại kết quả tra soát, kèm đơn liên quan nếu tìm ra. Không kết thúc đối soát.
    public function note(string $eventId, string $note, ?string $orderCode, User $by): void
    {
        DB::transaction(function () use ($eventId, $note, $orderCode, $by) {
            $receipt = $this->lock($eventId, $by);
            $changes = ['note' => $note];
            if (filled($orderCode)) {
                $order = $receipt->payment_id === null
                    ? Order::where('code', $orderCode)->where('payment_method', PaymentMethod::Sepay)->first(['id', 'code'])
                    : null;
                if (! $order) {
                    throw ValidationException::withMessages(['order_code' => __('api.sepay.order_not_linkable')]);
                }
                $receipt->forceFill(['order_id' => $order->id])->save();
                $changes['order_code'] = $order->code;
            }
            AdminActivityLog::record($by, AdminAction::SepayNoted, self::SUBJECT, (int) $eventId, $changes);
        }, 3);
    }

    /**
     * Chỉ Admin. "refunded" ghi nhận tiền ĐÃ được chuyển trả bên ngoài hệ thống, luôn là toàn bộ số tiền của giao dịch.
     *
     * @param  array{resolution: string, note: string, refund_method?: ?string, refund_reference?: ?string}  $data
     */
    public function resolve(string $eventId, array $data, User $by): void
    {
        if ($by->role !== UserRole::Admin) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($eventId, $data, $by) {
            $receipt = $this->lock($eventId, $by);
            // Đọc lại sau khi khóa: Admin thứ hai bấm cùng lúc thấy kết luận vừa lưu nên không ghi nhận hoàn lần hai.
            if ($receipt->reviewState() !== SepayReviewState::NeedsReview) {
                throw new BusinessException('SEPAY_RECEIPT_CLOSED', 409);
            }

            $resolution = SepayResolution::from($data['resolution']);
            if ($resolution === SepayResolution::Confirmed) {
                throw new BusinessException('SEPAY_CONFIRM_NOT_ALLOWED', 409); // chỉ qua confirm()
            }
            $changes = ['resolution' => $resolution->value, 'note' => $data['note']];
            if ($resolution === SepayResolution::Refunded) {
                if (! $receipt->refundableHere()) {
                    throw new BusinessException('SEPAY_REFUND_NOT_ALLOWED', 409);
                }
                $method = RefundMethod::tryFrom((string) ($data['refund_method'] ?? ''));
                if (blank($data['refund_reference'] ?? null) || ! in_array($method, [RefundMethod::BankTransfer, RefundMethod::Cash], true)) {
                    throw new BusinessException('SEPAY_REFUND_NOT_ALLOWED', 409);
                }
                $receipt->refund_reference = $data['refund_reference'];
                $changes += ['amount' => $receipt->amount, 'refund_method' => $method->value, 'refund_reference' => $data['refund_reference']];
            }
            // Khoản đã hoàn hoặc đã xác nhận rồi mới có xung đột: giữ nguyên kết luận cũ, chỉ đóng phần xung đột.
            if (! $receipt->resolution?->isFinal()) {
                $receipt->resolution = $resolution;
            }
            $receipt->resolved_at = now();
            $receipt->save();
            AdminActivityLog::record($by, AdminAction::SepayResolved, self::SUBJECT, (int) $eventId, $changes);
        }, 3);
    }

    public function confirmablePayment(SepayReceipt $receipt, ?Order $order): ?Payment
    {
        if (! $order || $receipt->order_id !== $order->id || $receipt->reviewState() !== SepayReviewState::NeedsReview
            || $receipt->conflict || ! in_array($receipt->outcome, [SepayOutcome::InvalidReference, SepayOutcome::UnknownReference], true)
            || $order->payment_method !== PaymentMethod::Sepay || $order->status !== OrderStatus::PendingPayment
            || $order->payment_status !== PaymentStatus::Pending
            || $receipt->transacted_at?->lt($order->created_at->copy()->subMinutes(self::EARLY_MINUTES))) {
            return null;
        }
        $pending = $order->payments->filter(fn (Payment $p) => $p->method === PaymentMethod::Sepay && $p->status === PaymentAttemptStatus::Pending);
        $payment = $pending->first();

        return $pending->count() === 1 && $payment->gateway_transaction_no === null
            && $receipt->amount === $payment->amount && $payment->amount === $order->total

            && SepayService::issuedInCurrentMode($payment->transaction_ref)
            && ($receipt->reference === null || SepayService::issuedInCurrentMode($receipt->reference)) ? $payment : null;
    }

    // Khóa receipt → orders → payments như webhook nên webhook, hết hạn, khách hủy hay Admin khác đến cùng lúc chỉ một bên thắng.
    public function confirm(string $eventId, string $orderCode, string $note, User $by): void
    {
        if ($by->role !== UserRole::Admin) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($eventId, $orderCode, $note, $by) {
            $receipt = $this->lock($eventId, $by);
            if ($receipt->reviewState() !== SepayReviewState::NeedsReview) {
                throw new BusinessException('SEPAY_RECEIPT_CLOSED', 409);
            }
            $order = $receipt->order_id === null ? null : Order::lockForUpdate()->find($receipt->order_id);
            $order?->setRelation('payments', $order->payments()->orderBy('id')->lockForUpdate()->get());
            $payment = $this->confirmablePayment($receipt, $order);
            if (! $payment || $order->code !== $orderCode) {
                throw new BusinessException('SEPAY_CONFIRM_NOT_ALLOWED', 409);
            }

            $payment->forceFill([
                'gateway_transaction_no' => $receipt->event_id, 'status' => PaymentAttemptStatus::Paid,
                'paid_at' => now(), 'raw_response' => ['id' => $receipt->event_id, 'test_mode' => false],
            ])->save();
            $this->settlement->apply($order, $payment);

            $outcome = $receipt->outcome;
            $receipt->forceFill([
                'payment_id' => $payment->id, 'outcome' => SepayOutcome::Settled,
                'resolution' => SepayResolution::Confirmed, 'resolved_at' => now(),
            ])->save();
            AdminActivityLog::record($by, AdminAction::SepayConfirmed, self::SUBJECT, (int) $eventId, [
                'outcome' => $outcome->value, 'order_code' => $order->code, 'amount' => $receipt->amount, 'note' => $note,
            ]);
        }, 3);
    }

    private function lock(string $eventId, User $by): SepayReceipt
    {
        if (! in_array($by->role, [UserRole::Staff, UserRole::Admin], true)) {
            throw new AuthorizationException;
        }

        return SepayReceipt::lockForUpdate()->findOrFail($eventId);
    }
}
