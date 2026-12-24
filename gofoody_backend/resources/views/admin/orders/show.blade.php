@extends('admin.layout')

@section('title', 'Đơn '.$order->code)

@php
    $money = \App\Support\Money::vnd(...);
    $verbs = ['confirmed' => 'Xác nhận đơn', 'preparing' => 'Bắt đầu chuẩn bị', 'ready_for_delivery' => 'Sẵn sàng giao', 'redelivery_requested' => 'Giao lại'];
@endphp

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.orders.index'])</p>
            <div>
                <h1>Đơn {{ $order->code }}</h1>
                <p>Tạo lúc {{ $order->created_at->format('d/m/Y H:i') }}</p>
            </div>
            @include('admin._status-pill', ['status' => $order->status])
        </div>
        <a href="{{ route('admin.orders.print', $order->id) }}" class="btn-outline" target="_blank" rel="noopener" data-testid="print-link">@include('admin._icon', ['name' => 'print', 'class' => ''])In phiếu xác nhận</a>
    </div>

    <div class="cols">
        <div>
            <section class="card" data-testid="order-items">
                <h2>Sản phẩm và lô xuất (FEFO)</h2>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Sản phẩm và lô</th>
                                <th scope="col" class="num">Đơn giá</th>
                                <th scope="col" class="num">SL</th>
                                <th scope="col" class="num">Thành tiền</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($order->items as $item)
                                <tr>
                                    <td>
                                        <strong>{{ $item->product_name }}</strong> ({{ $item->unit_name }})
                                        @forelse ($item->batchAllocations as $alloc)
                                            <span class="sub">Lô {{ $alloc->batch->batch_code }} · HSD {{ $alloc->batch->exp_date->format('d/m/Y') }} · SL {{ $alloc->quantity }} · {{ $alloc->state->label() }}
                                                @if (in_array($alloc->batch_id, $expiredBatchIds, true))
                                                    <strong style="color: var(--danger-text);" data-testid="batch-expired">Hết hạn</strong>
                                                @endif
                                            </span>
                                        @empty
                                            <span class="sub">Chưa phân bổ lô</span>
                                        @endforelse
                                    </td>
                                    <td class="num">{{ $money($item->unit_price) }}</td>
                                    <td class="num">{{ $item->quantity }}</td>
                                    <td class="num">{{ $money($item->line_total) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <dl class="rows rows-total">
                    <div><dt>Tạm tính</dt><dd>{{ $money($order->subtotal) }}</dd></div>
                    <div><dt>Phí giao</dt><dd>{{ $money($order->shipping_fee) }}</dd></div>

                    @if ($order->subtotalDiscount() > 0)
                        <div><dt data-testid="discount-subtotal">Giảm giá{{ $order->productCouponCode() ? ' ('.$order->productCouponCode().')' : '' }}</dt><dd>−{{ $money($order->subtotalDiscount()) }}</dd></div>
                    @endif
                    @if ($order->shippingDiscount() > 0)
                        <div><dt data-testid="discount-shipping">Giảm phí giao{{ $order->shippingCouponCode() ? ' ('.$order->shippingCouponCode().')' : '' }}</dt><dd>−{{ $money($order->shippingDiscount()) }}</dd></div>
                    @endif
                    <div class="total"><dt>Tổng</dt><dd>{{ $money($order->total) }}</dd></div>
                </dl>
            </section>

            <section class="card" data-testid="order-payments">
                <h2>Thanh toán</h2>
                <dl class="info">
                    <div><dt>Phương thức</dt><dd>{{ $order->payment_method->label() }}</dd></div>
                    <div><dt>Trạng thái</dt><dd>@include('admin._status-pill', ['status' => $order->payment_status])</dd></div>
                </dl>
                @if ($order->payment_method === \App\Enums\PaymentMethod::Sepay)
                    <p><a class="link" href="{{ route('admin.sepay-receipts.index', ['q' => $order->code]) }}" data-testid="sepay-receipts-link">Xem mọi giao dịch SePay của đơn, gồm cả khoản chưa khớp</a></p>
                @endif
                @if ($order->payments->isEmpty())
                    <p class="muted">Chưa có giao dịch.</p>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">Giao dịch</th>
                                    <th scope="col" class="num">Số tiền</th>
                                    <th scope="col">Trạng thái</th>
                                    <th scope="col">Hoàn tiền</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($order->payments as $payment)
                                    <tr>
                                        <td>{{ $payment->transaction_ref }}<small>{{ $payment->method->label() }}</small></td>
                                        <td class="num">{{ $money($payment->amount) }}</td>
                                        <td>{{ $payment->status->label() }}<small>{{ $payment->paid_at ? 'Lúc '.$payment->paid_at->format('d/m/Y H:i') : 'Chưa thanh toán' }}</small></td>
                                        <td>
                                            @if ($payment->status === \App\Enums\PaymentAttemptStatus::Refunded)
                                                <strong data-testid="refund-confirmed">Đã xác nhận hoàn thủ công</strong> (nhân viên xác nhận, chưa đối soát cổng thanh toán)@if ($payment->refund_note)<small>{{ $payment->refund_note }}</small>@endif
                                            @elseif ($payment->refund_note)
                                                <strong style="color: var(--danger-text);" data-testid="refund-pending">Cần hoàn tiền thủ công</strong><small>{{ $payment->refund_note }}</small>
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

            <section class="card" data-testid="order-delivery">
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
                                    <th scope="col">Shipper</th>
                                    <th scope="col">Phân công</th>
                                    <th scope="col">Trạng thái</th>
                                    <th scope="col">Thất bại</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($order->deliveryAssignments as $assignment)
                                    <tr>
                                        <td>{{ $assignment->shipper?->name }}</td>
                                        <td class="nowrap">{{ $assignment->created_at->format('d/m/Y H:i') }}@if ($assignment->assignedBy)<small>{{ $assignment->assignedBy->name }}</small>@endif</td>
                                        <td>{{ $assignment->status->label() }}</td>
                                        <td>{{ $assignment->failure_reason?->label() ?? '—' }}@if ($assignment->failure_note)<small>{{ $assignment->failure_note }}</small>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="card" data-testid="order-history">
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
                                    <td class="nowrap">{{ $history->created_at->format('d/m/Y H:i') }}</td>
                                    @include('admin._status-change')
                                    <td>{{ $history->changedBy?->name ?? '—' }}<small>{{ $history->changed_by_role->label() }}</small></td>
                                    <td>{{ $history->note ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div>
            <section class="card" data-testid="order-actions">
                <h2>Thao tác</h2>
                @if (! $transitions && ! $canCancel && ! $canAssign)
                    <p class="muted" data-testid="no-actions">Đơn ở trạng thái này không có thao tác.</p>
                @endif

                <div class="stack">
                    @if ($transitions)
                        <div class="fields">
                            @foreach ($transitions as $to)
                                <form method="POST" action="{{ route('admin.orders.transition', $order->id) }}">
                                    @csrf
                                    <input type="hidden" name="to" value="{{ $to->value }}">
                                    <button type="submit" data-testid="transition-{{ $to->value }}">{{ $verbs[$to->value] ?? $to->label() }}</button>
                                </form>
                            @endforeach
                            @error('to')<p class="error" role="alert" data-testid="to-error">{{ $message }}</p>@enderror
                        </div>
                    @endif

                    @if ($canAssign)
                        <form method="POST" action="{{ route('admin.orders.assign', $order->id) }}" data-testid="assign-form">
                            @csrf
                            <div class="fields">
                                <div>
                                    <label for="shipper_id">{{ $activeAssignment ? 'Đổi sang shipper' : 'Phân công shipper' }}</label>
                                    @if ($shippers->isEmpty())
                                        <p class="muted">Không có shipper đang hoạt động{{ $activeAssignment ? ' khác' : '' }}.</p>
                                    @else
                                        <select id="shipper_id" name="shipper_id" required @error('shipper_id') aria-invalid="true" aria-describedby="shipper_id-error" @enderror>
                                            <option value="">Chọn shipper</option>
                                            @foreach ($shippers as $shipper)
                                                <option value="{{ $shipper->id }}" @selected((string) old('shipper_id') === (string) $shipper->id)>{{ $shipper->name }} – {{ $shipper->phone }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                    @error('shipper_id')<p class="error" id="shipper_id-error">{{ $message }}</p>@enderror
                                </div>
                                @if ($shippers->isNotEmpty())
                                    <button type="submit">{{ $activeAssignment ? 'Đổi shipper' : 'Phân công' }}</button>
                                @endif
                            </div>
                        </form>
                    @endif

                    @if ($canCancel)
                        <form method="POST" action="{{ route('admin.orders.transition', $order->id) }}" data-testid="cancel-form">
                            @csrf
                            <input type="hidden" name="to" value="cancelled">
                            <div class="fields">
                                <div>
                                    <label for="reason">Lý do hủy (bắt buộc)</label>
                                    <input type="text" id="reason" name="reason" maxlength="255" required value="{{ old('reason') }}" @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror>
                                    @error('reason')<p class="error" id="reason-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="note">Ghi chú nội bộ (không bắt buộc)</label>
                                    <input type="text" id="note" name="note" maxlength="255" value="{{ old('note') }}" @error('note') aria-invalid="true" aria-describedby="note-error" @enderror>
                                    @error('note')<p class="error" id="note-error">{{ $message }}</p>@enderror
                                </div>
                                <button type="submit" class="outline danger">Hủy đơn</button>
                            </div>
                        </form>
                    @endif
                </div>
            </section>

            <section class="card" data-testid="order-info">
                <h2>Khách và địa chỉ</h2>
                <dl class="info">
                    <div><dt>Khách hàng</dt><dd>{{ $order->user?->name ?? '—' }}</dd></div>
                    <div><dt>Người nhận</dt><dd>{{ $order->receiver_name }}</dd></div>
                    <div><dt>Điện thoại</dt><dd>{{ $order->receiver_phone }}</dd></div>
                    <div><dt>Khoảng cách</dt><dd>{{ number_format($order->distance_km, 1, ',', '.') }} km</dd></div>
                    <div class="wide"><dt>Địa chỉ giao</dt><dd>{{ $order->shipping_address }}</dd></div>
                    @if ($order->address_note)<div class="wide"><dt>Ghi chú địa chỉ</dt><dd>{{ $order->address_note }}</dd></div>@endif
                    @if ($order->note)<div class="wide"><dt>Ghi chú đơn</dt><dd>{{ $order->note }}</dd></div>@endif
                    @if ($order->cancelled_at)
                        <div class="wide"><dt>Đã hủy</dt><dd>{{ $order->cancelled_at->format('d/m/Y H:i') }}{{ $order->cancelledBy ? ' bởi '.$order->cancelledBy->name : '' }}</dd></div>
                        <div class="wide"><dt>Lý do hủy</dt><dd>{{ $order->cancel_reason }}</dd></div>
                    @endif
                </dl>
            </section>

            <section class="card" data-testid="order-support-requests">
                <h2>Yêu cầu hỗ trợ</h2>
                @if ($order->supportRequests->isEmpty())
                    <p class="muted">Chưa có yêu cầu hỗ trợ.</p>
                @else
                    <div class="stack">
                        @foreach ($order->supportRequests as $supportRequest)
                            <div>
                                <a class="link" href="{{ route('admin.support-requests.show', [$supportRequest->id, 'list' => \App\Support\AdminList::source('admin.orders.index')]) }}">#{{ $supportRequest->id }} – {{ $supportRequest->type->label() }}</a>
                                <p class="note" style="margin: 6px 0 0;">@include('admin._status-pill', ['status' => $supportRequest->status, 'text' => $supportRequest->statusLabel()]) {{ $supportRequest->created_at->format('d/m/Y H:i') }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
                {{-- Dữ liệu cũ: còn khoản phải hoàn mà không có yêu cầu đang mở. --}}
                @if ($order->refundPending() && ! $order->supportRequests->contains(fn ($r) => $r->type === \App\Enums\SupportRequestType::Refund && $r->isActive()))
                    <form method="POST" action="{{ route('admin.orders.refund-request', $order->id) }}">
                        @csrf
                        <button type="submit" style="margin-top: 12px;" data-testid="open-refund-request">Mở yêu cầu hoàn tiền</button>
                    </form>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
