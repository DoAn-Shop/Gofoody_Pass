{{-- Chi tiết đối soát một giao dịch SePay. Backend kiểm lại quyền và tình trạng khi gửi form. --}}
@extends('admin.layout')

@section('title', 'Giao dịch SePay #'.$receipt->event_id)

@php
    use App\Enums\SepayResolution;
    use App\Enums\SepayReviewState;

    $money = \App\Support\Money::vnd(...);
    $state = $receipt->reviewState();
    $order = $receipt->relatedOrder();
    $payment = $receipt->payment;
    $applied = in_array($receipt->outcome, \App\Enums\SepayOutcome::APPLIED, true);
    $refundRequest = $applied ? $payment?->order?->supportRequests->where('type', \App\Enums\SupportRequestType::Refund)->sortByDesc('id')->first() : null;
    $noteErrors = $errors->getBag('note');
    $confirmErrors = $errors->getBag('confirm');
    // Ba form cùng có ô "note": nội dung đã gõ chỉ trả về form vừa gửi lỗi.
    $failed = match (true) { $noteErrors->any() => 'note', $confirmErrors->any() => 'confirm', $errors->any() => 'resolve', default => null };
    $formGone = ($failed === 'confirm' && ! $confirmable) || ($failed === 'resolve' && ($state !== SepayReviewState::NeedsReview || (old('refund_reference') && ! $receipt->refundableHere())));
    $confirmed = $receipt->resolution === SepayResolution::Confirmed;

    $same = fn (?string $a, ?string $b) => mb_strtolower(trim((string) $a, " .\n\r\t")) === mb_strtolower(trim((string) $b, " .\n\r\t"));
@endphp

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.sepay-receipts.index'])</p>
            <h1>Giao dịch SePay #{{ $receipt->event_id }}</h1>
            @include('admin.sepay-receipts._state', ['state' => $state])
        </div>
    </div>

    @if ($formGone)
        <section class="card" data-testid="sepay-draft">
            <h2>Nội dung bạn vừa nhập chưa được lưu</h2>
            <p>Form vừa gửi không còn dùng được. Nếu cần giữ lại, hãy chép vào ô ghi chú tra soát.</p>
            <p class="pre-line"><strong>Căn cứ:</strong> {{ old('note') }}</p>
            @if (old('refund_reference'))<p><strong>Mã tham chiếu giao dịch hoàn:</strong> {{ old('refund_reference') }}</p>@endif
        </section>
    @endif

    <div class="cols">
        <div>
            <section class="card" data-testid="sepay-info">
                <h2>Thông tin giao dịch</h2>
                @if ($receipt->conflict)
                    <p role="alert" data-testid="sepay-conflict"><strong style="color: var(--danger-text);">Xung đột dữ liệu:</strong> SePay gửi lại cùng mã sự kiện nhưng nội dung khác lần đầu. Hệ thống giữ dữ liệu lần đầu, cần so với lịch sử trên SePay.</p>
                @endif
                <dl class="info">
                    <div><dt>Số tiền nhận</dt><dd><strong>{{ $money($receipt->amount) }}</strong></dd></div>
                    <div><dt>Kết quả</dt><dd>{{ $receipt->outcomeLabel() }}</dd></div>
                    @if ($receipt->resolution)
                        <div data-testid="sepay-resolution"><dt>Kết luận</dt><dd>{{ $receipt->resolution->label() }}{{ $receipt->refund_reference ? ' · Mã hoàn '.$receipt->refund_reference : '' }}</dd></div>
                    @endif
                    <div class="wide" data-testid="sepay-reason"><dt>Lý do</dt><dd>{{ $confirmed ? 'Admin đã đối chiếu và xác nhận khoản này cho đơn. Mã trong nội dung chuyển khoản không khớp tự động.' : $receipt->outcome->reason() }}</dd></div>
                    <div><dt>Mã thanh toán</dt><dd>{{ $receipt->reference ?? 'Không nhận diện được' }}</dd></div>
                    <div><dt>Mã tham chiếu ngân hàng</dt><dd>{{ $receipt->bank_reference ?? '—' }}</dd></div>
                    <div><dt>Giao dịch lúc</dt><dd>{{ $receipt->transacted_at?->format('d/m/Y H:i:s') ?? '—' }}</dd></div>
                    <div><dt>Hệ thống nhận lúc</dt><dd>{{ $receipt->created_at->format('d/m/Y H:i:s') }}</dd></div>
                </dl>
            </section>

            <section class="card" data-testid="sepay-order">
                <h2>Đơn hàng liên quan</h2>
                @if ($order)
                    <dl class="info">
                        <div><dt>Mã đơn</dt><dd><a class="link" href="{{ route('admin.orders.show', [$order->id, 'list' => \App\Support\AdminList::source('admin.sepay-receipts.index')]) }}">{{ $order->code }}</a></dd></div>
                        <div><dt>Tổng đơn</dt><dd>{{ $money($order->total) }}</dd></div>
                        <div><dt>Trạng thái đơn</dt><dd>@include('admin._status-pill', ['status' => $order->status])</dd></div>
                        <div><dt>Thanh toán của đơn</dt><dd>@include('admin._status-pill', ['status' => $order->payment_status])</dd></div>
                    </dl>
                    @if (! $payment)
                        {{-- Khối xác nhận chỉ hiện với Admin nên Nhân viên không thấy chữ "bên dưới". --}}
                        <p role="note">Khoản này chưa được ghi nhận cho đơn.{{ $confirmable ? ' Admin có thể xác nhận thanh toán'.(auth()->user()->can('admin') ? ' bên dưới.' : '.') : '' }}</p>
                    @elseif (! $applied)
                        <p>Chênh lệch so với tổng đơn: <strong>{{ $receipt->amount < $order->total ? '−' : '+' }}{{ $money(abs($receipt->amount - $order->total)) }}</strong>. Khoản này chưa được ghi nhận cho đơn.</p>
                    @endif
                    @if ($state === SepayReviewState::AwaitingRefund)
                        <p role="note"><strong>Khoản này hoàn qua yêu cầu hoàn tiền của đơn</strong> để không ghi nhận hoàn hai lần.
                            @if ($refundRequest)<a class="link" href="{{ route('admin.support-requests.show', [$refundRequest->id, 'list' => \App\Support\AdminList::source('admin.sepay-receipts.index')]) }}">Mở yêu cầu #{{ $refundRequest->id }}</a>@else Mở trang đơn để tạo yêu cầu.@endif
                        </p>
                    @endif
                @else
                    <p class="muted">Chưa xác định được đơn hàng.</p>
                @endif
            </section>

            @can('admin')
                @if ($confirmable)
                    <section class="card" data-testid="sepay-confirm">
                        <h2>Xác nhận thanh toán cho đơn này</h2>
                        <dl class="info">
                            <div><dt>Đơn</dt><dd>{{ $order->code }}</dd></div>
                            <div><dt>Số tiền nhận</dt><dd>{{ $money($receipt->amount) }}</dd></div>
                            <div><dt>Tổng đơn</dt><dd>{{ $money($order->total) }}</dd></div>
                        </dl>
                        <p role="note">Đơn sẽ chuyển sang chờ xác nhận với thanh toán đã trả, hàng đang giữ được trừ kho. Chỉ bấm khi đã đối chiếu biên lai của khách với lịch sử SePay. Không hoàn tác được; muốn trả tiền thì hủy đơn và hoàn qua yêu cầu của đơn.</p>
                        <form method="POST" action="{{ route('admin.sepay-receipts.confirm', $receipt->event_id) }}" data-once>
                            @csrf
                            <input type="hidden" name="order_code" value="{{ $order->code }}">
                            <div class="fields">
                                <div>
                                    <label for="confirm-note">Căn cứ xác nhận (bắt buộc, chỉ nội bộ)</label>
                                    <textarea id="confirm-note" name="note" rows="3" maxlength="500" required @if ($confirmErrors->has('note')) aria-invalid="true" aria-describedby="confirm-note-error" @endif>{{ $failed === 'confirm' ? old('note') : '' }}</textarea>
                                    @if ($confirmErrors->has('note'))<p class="error" id="confirm-note-error" role="alert">{{ $confirmErrors->first('note') }}</p>@endif
                                </div>
                                <div>
                                    <label class="check"><input type="checkbox" name="confirmed" value="1" required @if ($confirmErrors->has('confirmed')) aria-invalid="true" aria-describedby="confirm-check-error" @endif> Tôi đã đối chiếu và xác nhận khách đã trả {{ $money($receipt->amount) }} cho đơn {{ $order->code }}</label>
                                    @if ($confirmErrors->has('confirmed'))<p class="error" id="confirm-check-error" role="alert">{{ $confirmErrors->first('confirmed') }}</p>@endif
                                </div>
                                <div><button type="submit">Xác nhận thanh toán</button></div>
                            </div>
                        </form>
                    </section>
                @endif
            @endcan

            <section class="card" data-testid="sepay-history">
                <h2>Lịch sử xử lý</h2>
                @if ($history->isEmpty())
                    <p class="muted">Chưa có thao tác thủ công.</p>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th scope="col">Thời điểm</th><th scope="col">Thao tác</th><th scope="col">Nội dung</th></tr></thead>
                            <tbody>
                                @foreach ($history as $log)
                                    @php
                                        $c = $log->changes ?? [];
                                        $action = isset($c['resolution']) ? SepayResolution::tryFrom($c['resolution'])?->label() : $log->action->label();
                                    @endphp
                                    <tr>
                                        <td><span class="nowrap">{{ $log->created_at->format('d/m/Y H:i') }}</span><small>{{ $log->actor?->name ?? \App\Services\Account\AdminUserService::DELETED_LABEL }}</small></td>
                                        <td>{{ $action }}</td>
                                        <td>@unless ($same($c['note'] ?? '', $action)){{ $c['note'] ?? '' }}@endunless
                                            @if ($log->action === \App\Enums\AdminAction::SepayConfirmed)<small>{{ $money($c['amount'] ?? 0) }}, đơn {{ $c['order_code'] ?? '' }}. Trước đó: {{ \App\Enums\SepayOutcome::tryFrom($c['outcome'] ?? '')?->label() }}</small>
                                            @elseif (isset($c['order_code']))<small>Liên kết đơn {{ $c['order_code'] }}</small>@endif
                                            @isset($c['refund_reference'])<small>{{ $money($c['amount'] ?? 0) }} · {{ \App\Enums\RefundMethod::tryFrom($c['refund_method'] ?? '')?->label() }} · Mã {{ $c['refund_reference'] }}</small>@endisset
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div>
            @if ($state === SepayReviewState::NeedsReview)
                @can('admin')
                    <section class="card" data-testid="sepay-resolve">
                        <h2>Kết luận đối soát</h2>
                        <p role="note"><strong>Hệ thống không chuyển tiền.</strong> Chỉ chọn "Đã hoàn tiền thủ công" sau khi đã chuyển trả đủ {{ $money($receipt->amount) }} cho khách. Kết luận không xác nhận thanh toán và không đổi trạng thái đơn.</p>
                        <form method="POST" action="{{ route('admin.sepay-receipts.resolve', $receipt->event_id) }}" class="stack" data-once>
                            @csrf
                            <div class="fields">
                                <div>
                                    <label for="resolution">Kết luận</label>
                                    <select id="resolution" name="resolution" required @if ($errors->has('resolution')) aria-invalid="true" aria-describedby="resolution-error" @endif>
                                        <option value="">Chọn kết luận</option>
                                        @foreach (SepayResolution::cases() as $case)
                                            @continue($case === SepayResolution::Confirmed || ($case === SepayResolution::Refunded && ! $receipt->refundableHere()))
                                            <option value="{{ $case->value }}" @selected(old('resolution') === $case->value)>{{ $case->label() }}</option>
                                        @endforeach
                                    </select>
                                    @error('resolution')<p class="error" id="resolution-error" role="alert">{{ $message }}</p>@enderror
                                </div>
                                @if ($receipt->refundableHere())
                                    <div>
                                        <label for="refund_method">Phương thức hoàn (khi đã hoàn tiền)</label>
                                        <select id="refund_method" name="refund_method" @if ($errors->has('refund_method')) aria-invalid="true" aria-describedby="refund_method-error" @endif>
                                            <option value="">Chọn phương thức</option>
                                            @foreach ([\App\Enums\RefundMethod::BankTransfer, \App\Enums\RefundMethod::Cash] as $case)
                                                <option value="{{ $case->value }}" @selected(old('refund_method') === $case->value)>{{ $case->label() }}</option>
                                            @endforeach
                                        </select>
                                        @error('refund_method')<p class="error" id="refund_method-error" role="alert">{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="refund_reference">Mã tham chiếu giao dịch hoàn (khi đã hoàn tiền)</label>
                                        <input type="text" id="refund_reference" name="refund_reference" maxlength="100" value="{{ old('refund_reference') }}" @if ($errors->has('refund_reference')) aria-invalid="true" aria-describedby="refund_reference-error" @endif>
                                        @error('refund_reference')<p class="error" id="refund_reference-error" role="alert">{{ $message }}</p>@enderror
                                    </div>
                                @endif
                                <div>
                                    <label for="resolve-note">Căn cứ xử lý (bắt buộc, chỉ nội bộ)</label>
                                    <textarea id="resolve-note" name="note" rows="3" maxlength="500" required @if ($errors->has('note')) aria-invalid="true" aria-describedby="resolve-note-error" @endif>{{ $failed === 'resolve' ? old('note') : '' }}</textarea>
                                    @error('note')<p class="error" id="resolve-note-error" role="alert">{{ $message }}</p>@enderror
                                </div>
                                @if ($receipt->refundableHere())
                                    <div>
                                        <label class="check"><input type="checkbox" name="confirmed" value="1" @if ($errors->has('confirmed')) aria-invalid="true" aria-describedby="confirmed-error" @endif> Tôi xác nhận tiền đã thực sự được chuyển cho khách (khi đã hoàn tiền)</label>
                                        @error('confirmed')<p class="error" id="confirmed-error" role="alert">{{ $message }}</p>@enderror
                                    </div>
                                @endif
                                <button type="submit">Lưu kết luận</button>
                            </div>
                        </form>
                    </section>
                @else
                    <div class="notice"><p role="note" data-testid="sepay-admin-only">Chỉ tài khoản Admin được kết luận đối soát hoặc xác nhận thanh toán. Nhân viên có thể ghi chú kết quả tra soát và liên kết mã đơn.</p></div>
                @endcan
            @endif

            <section class="card" data-testid="sepay-note">
                <h2>Ghi chú tra soát</h2>
                <form method="POST" action="{{ route('admin.sepay-receipts.note', $receipt->event_id) }}" class="stack" data-once>
                    @csrf
                    <div class="fields">
                        @if (! $payment)
                            <div>
                                <label for="order_code">Mã đơn liên quan (không bắt buộc; Admin dựa vào đây để xác nhận thanh toán)</label>
                                <input type="text" id="order_code" name="order_code" maxlength="30" value="{{ $failed === 'note' ? old('order_code') : '' }}" @if ($noteErrors->has('order_code')) aria-invalid="true" aria-describedby="order_code-error" @endif>
                                @if ($noteErrors->has('order_code'))<p class="error" id="order_code-error" role="alert">{{ $noteErrors->first('order_code') }}</p>@endif
                            </div>
                        @endif
                        <div>
                            <label for="note">Ghi chú (chỉ nội bộ)</label>
                            <textarea id="note" name="note" rows="2" maxlength="500" required @if ($noteErrors->has('note')) aria-invalid="true" aria-describedby="note-error" @endif>{{ $failed === 'note' ? old('note') : '' }}</textarea>
                            @if ($noteErrors->has('note'))<p class="error" id="note-error" role="alert">{{ $noteErrors->first('note') }}</p>@endif
                        </div>
                        <button type="submit" class="outline">Lưu ghi chú</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>
@endsection
