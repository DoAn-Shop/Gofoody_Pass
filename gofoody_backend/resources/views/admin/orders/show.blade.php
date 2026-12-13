{{-- Chi tiết đơn + thao tác staff/admin. Nút lấy từ controller (allowedTransitions), backend kiểm lại khi POST.
     Chỉ địa chỉ chữ (Q2), không tọa độ/OTP/raw_response. Lỗi nghiệp vụ (vd. BATCH_EXPIRED) hiện ở layout. --}}
@extends('admin.layout')

@section('title', 'Đơn '.$order->code)

@php
    $money = \App\Support\Money::vnd(...);
    $verbs = ['confirmed' => 'Xác nhận đơn', 'preparing' => 'Bắt đầu chuẩn bị', 'ready_for_delivery' => 'Sẵn sàng giao', 'redelivery_requested' => 'Giao lại'];
@endphp

@section('content')
<p class="back back-split"><a href="{{ route('admin.orders.index') }}">Quay lại đơn hàng</a><a href="{{ route('admin.orders.print', $order->id) }}" target="_blank" rel="noopener" data-testid="print-link">In phiếu xác nhận</a></p>

<section class="card" style="margin-bottom: 20px;" data-testid="order-info">
    <h1>Đơn {{ $order->code }}</h1>
    <p><strong>Trạng thái:</strong> @include('admin._status-pill', ['status' => $order->status]) · <strong>Tạo lúc:</strong> {{ $order->created_at->format('d/m/Y H:i') }}</p>
    <p><strong>Khách hàng:</strong> {{ $order->user?->name ?? '—' }}</p>
    <p><strong>Người nhận:</strong> {{ $order->receiver_name }} – {{ $order->receiver_phone }}</p>
    <p><strong>Địa chỉ giao:</strong> {{ $order->shipping_address }} ({{ number_format($order->distance_km, 1, ',', '.') }} km)</p>
    @if ($order->address_note)<p><strong>Ghi chú địa chỉ:</strong> {{ $order->address_note }}</p>@endif
    @if ($order->note)<p><strong>Ghi chú đơn:</strong> {{ $order->note }}</p>@endif
    @if ($order->cancelled_at)
        <p><strong>Đã hủy:</strong> {{ $order->cancelled_at->format('d/m/Y H:i') }}{{ $order->cancelledBy ? ' bởi '.$order->cancelledBy->name : '' }} – {{ $order->cancel_reason }}</p>
    @endif
</section>

<section class="card" style="margin-bottom: 20px;" data-testid="order-items">
    <h2>Sản phẩm và lô xuất (FEFO)</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Sản phẩm</th>
                    <th scope="col" class="num">Đơn giá</th>
                    <th scope="col" class="num">SL</th>
                    <th scope="col" class="num">Thành tiền</th>
                    <th scope="col">Lô · HSD · SL · trạng thái</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>{{ $item->product_name }} ({{ $item->unit_name }})</td>
                        <td class="num">{{ $money($item->unit_price) }}</td>
                        <td class="num">{{ $item->quantity }}</td>
                        <td class="num">{{ $money($item->line_total) }}</td>
                        <td>
                            @forelse ($item->batchAllocations as $alloc)
                                Lô {{ $alloc->batch->batch_code }} · HSD {{ $alloc->batch->exp_date->format('d/m/Y') }} · SL {{ $alloc->quantity }} · {{ $alloc->state->label() }}
                                @if (in_array($alloc->batch_id, $expiredBatchIds, true))
                                    <strong style="color: var(--danger-text);" data-testid="batch-expired">Hết hạn</strong>
                                @endif
                                @if (! $loop->last)<br>@endif
                            @empty
                                <span class="muted">Chưa phân bổ lô</span>
                            @endforelse
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p><strong>Tạm tính:</strong> {{ $money($order->subtotal) }} · <strong>Phí giao:</strong> {{ $money($order->shipping_fee) }}
        {{-- Giảm món và giảm phí giao là hai dòng riêng, mỗi dòng kèm mã của nó --}}
        @if ($order->subtotalDiscount() > 0) · <strong data-testid="discount-subtotal">Giảm giá{{ $order->productCouponCode() ? ' ('.$order->productCouponCode().')' : '' }}:</strong> −{{ $money($order->subtotalDiscount()) }}@endif
        @if ($order->shippingDiscount() > 0) · <strong data-testid="discount-shipping">Giảm phí giao{{ $order->shippingCouponCode() ? ' ('.$order->shippingCouponCode().')' : '' }}:</strong> −{{ $money($order->shippingDiscount()) }}@endif
        · <strong>Tổng:</strong> {{ $money($order->total) }}</p>
</section>

<section class="card" style="margin-bottom: 20px;" data-testid="order-payments">
    <h2>Thanh toán</h2>
    <p><strong>Phương thức:</strong> {{ $order->payment_method->label() }} · <strong>Trạng thái:</strong> @include('admin._status-pill', ['status' => $order->payment_status])</p>
    @if ($order->payments->isEmpty())
        <p class="muted">Chưa có giao dịch.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Mã giao dịch</th>
                        <th scope="col">Phương thức</th>
                        <th scope="col" class="num">Số tiền</th>
                        <th scope="col">Trạng thái</th>
                        <th scope="col">Thanh toán lúc</th>
                        <th scope="col">Hoàn tiền</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->payments as $payment)
                        <tr>
                            <td>{{ $payment->transaction_ref }}</td>
                            <td>{{ $payment->method->label() }}</td>
                            <td class="num">{{ $money($payment->amount) }}</td>
                            <td>{{ $payment->status->label() }}</td>
                            <td>{{ $payment->paid_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td style="white-space: normal;">
                                @if ($payment->status === \App\Enums\PaymentAttemptStatus::Refunded)
                                    <strong data-testid="refund-confirmed">Đã xác nhận hoàn thủ công</strong> (nhân viên xác nhận, chưa đối soát cổng VNPay)@if ($payment->refund_note)<br>{{ $payment->refund_note }}@endif
                                @elseif ($payment->refund_note)
                                    <strong style="color: var(--danger-text);" data-testid="refund-pending">Cần hoàn tiền thủ công</strong><br>{{ $payment->refund_note }}
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="card" style="margin-bottom: 20px;" data-testid="order-support-requests">
    <h2>Yêu cầu hỗ trợ</h2>
    @forelse ($order->supportRequests as $supportRequest)
        <p><a class="link" href="{{ route('admin.support-requests.show', $supportRequest->id) }}">#{{ $supportRequest->id }} – {{ $supportRequest->type->label() }}</a> · @include('admin._status-pill', ['status' => $supportRequest->status, 'text' => $supportRequest->statusLabel()]) · {{ $supportRequest->created_at->format('d/m/Y H:i') }}</p>
    @empty
        <p class="muted">Chưa có yêu cầu hỗ trợ.</p>
    @endforelse
    {{-- Dữ liệu cũ: còn khoản phải hoàn mà không có yêu cầu đang mở. --}}
    @if ($order->refundPending() && ! $order->supportRequests->contains(fn ($r) => $r->type === \App\Enums\SupportRequestType::Refund && $r->isActive()))
        <form method="POST" action="{{ route('admin.orders.refund-request', $order->id) }}">
            @csrf
            <button type="submit" data-testid="open-refund-request">Mở yêu cầu hoàn tiền</button>
        </form>
    @endif
</section>

<section class="card" style="margin-bottom: 20px;" data-testid="order-delivery">
    <h2>Giao hàng</h2>
    @if ($activeAssignment)
        <p><strong>Shipper đang giữ đơn:</strong> {{ $activeAssignment->shipper?->name }} – {{ $activeAssignment->shipper?->phone }}</p>
    @endif
    @if ($order->deliveryAssignments->isEmpty())
        <p class="muted">Chưa phân công shipper.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Phân công lúc</th>
                        <th scope="col">Shipper</th>
                        <th scope="col">Người phân công</th>
                        <th scope="col">Trạng thái</th>
                        <th scope="col">Thất bại</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->deliveryAssignments as $assignment)
                        <tr>
                            <td>{{ $assignment->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $assignment->shipper?->name }}</td>
                            <td>{{ $assignment->assignedBy?->name }}</td>
                            <td>{{ $assignment->status->label() }}</td>
                            <td>{{ $assignment->failure_reason?->label() ?? '—' }}{{ $assignment->failure_note ? ' – '.$assignment->failure_note : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="card" style="margin-bottom: 20px;" data-testid="order-history">
    <h2>Lịch sử trạng thái</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Thời điểm</th>
                    <th scope="col">Trạng thái</th>
                    <th scope="col">Người thực hiện</th>
                    <th scope="col">Ghi chú</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->statusHistories as $history)
                    <tr>
                        <td>{{ $history->created_at->format('d/m/Y H:i') }}</td>
                        {{-- Bản ghi đầu (from_status null) chỉ có trạng thái khởi tạo; các bản ghi sau là cũ › mới. --}}
                        <td class="status-change">
                            @if ($history->from_status)
                                @include('admin._status-pill', ['status' => $history->from_status])
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg><span class="sr-only">sang</span>
                            @endif
                            @include('admin._status-pill', ['status' => $history->to_status])
                        </td>
                        <td>{{ $history->changedBy?->name ?? '—' }} ({{ $history->changed_by_role->label() }})</td>
                        <td style="white-space: normal;">{{ $history->note ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="card" data-testid="order-actions">
    <h2>Thao tác</h2>
    @if (! $transitions && ! $canCancel && ! $canAssign)
        <p class="muted" data-testid="no-actions">Đơn ở trạng thái này không có thao tác.</p>
    @endif

    @if ($transitions)
        <div class="filter">
            @foreach ($transitions as $to)
                <form method="POST" action="{{ route('admin.orders.transition', $order->id) }}">
                    @csrf
                    <input type="hidden" name="to" value="{{ $to->value }}">
                    <button type="submit" data-testid="transition-{{ $to->value }}">{{ $verbs[$to->value] ?? $to->label() }}</button>
                </form>
            @endforeach
        </div>
        @error('to')<p class="error" role="alert" data-testid="to-error">{{ $message }}</p>@enderror
    @endif

    @if ($canAssign)
        <form method="POST" action="{{ route('admin.orders.assign', $order->id) }}" data-testid="assign-form" style="margin-bottom: 20px;">
            @csrf
            <label for="shipper_id">{{ $activeAssignment ? 'Đổi sang shipper' : 'Phân công shipper' }}</label>
            @if ($shippers->isEmpty())
                <p class="muted">Không có shipper đang hoạt động{{ $activeAssignment ? ' khác' : '' }}.</p>
            @else
                <div class="filter">
                    <select id="shipper_id" name="shipper_id" required @error('shipper_id') aria-invalid="true" aria-describedby="shipper_id-error" @enderror>
                        <option value="">Chọn shipper</option>
                        @foreach ($shippers as $shipper)
                            <option value="{{ $shipper->id }}" @selected((string) old('shipper_id') === (string) $shipper->id)>{{ $shipper->name }} – {{ $shipper->phone }}</option>
                        @endforeach
                    </select>
                    <button type="submit">{{ $activeAssignment ? 'Đổi shipper' : 'Phân công' }}</button>
                </div>
            @endif
            @error('shipper_id')<p class="error" id="shipper_id-error">{{ $message }}</p>@enderror
        </form>
    @endif

    @if ($canCancel)
        <form method="POST" action="{{ route('admin.orders.transition', $order->id) }}" data-testid="cancel-form">
            @csrf
            <input type="hidden" name="to" value="cancelled">
            <label for="reason">Lý do hủy (bắt buộc)</label>
            <input type="text" id="reason" name="reason" maxlength="255" required value="{{ old('reason') }}" @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror>
            @error('reason')<p class="error" id="reason-error">{{ $message }}</p>@enderror
            <label for="note">Ghi chú nội bộ (không bắt buộc)</label>
            <input type="text" id="note" name="note" maxlength="255" value="{{ old('note') }}" @error('note') aria-invalid="true" aria-describedby="note-error" @enderror>
            @error('note')<p class="error" id="note-error">{{ $message }}</p>@enderror
            <p><button type="submit" class="outline danger">Hủy đơn</button></p>
        </form>
    @endif
</section>
@endsection
