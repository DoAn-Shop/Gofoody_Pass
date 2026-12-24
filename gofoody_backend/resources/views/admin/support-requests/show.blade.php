@extends('admin.layout')

@section('title', 'Yêu cầu #'.$request->id)

@php
    $money = \App\Support\Money::vnd(...);
    $verbs = ['processing' => 'Đang xử lý', 'resolved' => 'Đã giải quyết', 'rejected' => 'Từ chối'];
    $order = $request->order;
    // Form hoàn tiền vừa gửi bị lỗi: lỗi + giá trị cũ chỉ gắn vào đúng form đó (không lẫn sang form phản hồi cùng tên "note").
    $refundFor = (int) old('payment_id');
@endphp

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.support-requests.index'])</p>
            <div>
                <h1>Yêu cầu #{{ $request->id }} – {{ $request->type->label() }}</h1>
                <p>Tạo lúc {{ $request->created_at->format('d/m/Y H:i') }}</p>
            </div>
            @include('admin._status-pill', ['status' => $request->status, 'text' => $request->statusLabel(), 'testid' => 'support-status'])
        </div>
    </div>

    <div class="cols">
        <div>
            <section class="card" data-testid="support-info">
                <h2>Nội dung yêu cầu</h2>
                <dl class="info">
                    <div class="wide"><dt>Khách viết</dt><dd class="pre-line">{{ $request->content }}</dd></div>
                    @if ($request->resolution_note)<div class="wide"><dt>Kết quả</dt><dd class="pre-line">{{ $request->resolution_note }}</dd></div>@endif
                </dl>
            </section>

            @if ($order && $order->payments->isNotEmpty())
                <section class="card" data-testid="support-payments">
                    <h2>Tình trạng tiền thực tế</h2>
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
                                        <td>{{ $payment->status->label() }}</td>
                                        <td>
                                            @if ($payment->status === \App\Enums\PaymentAttemptStatus::Refunded)
                                                <strong>Đã xác nhận hoàn thủ công</strong>
                                            @elseif ($payment->refund_note)
                                                <strong style="color: var(--danger-text);">Cần hoàn tiền thủ công</strong><small>{{ $payment->refund_note }}</small>
                                            @else
                                                —
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($request->refund_amount !== null)
                        <p style="margin-top: 14px;" data-testid="refund-total"><strong>Tổng đã xác nhận hoàn trong yêu cầu này:</strong> {{ $money($request->refund_amount) }}</p>
                    @endif
                </section>
            @endif

            @if ($refundable->isNotEmpty())
                <section class="card" data-testid="refund-forms">
                    <h2>Xác nhận hoàn tiền</h2>
                    @can('admin')
                        <p role="note"><strong>Đây là xác nhận thủ công, không phải cổng thanh toán tự hoàn.</strong> Hệ thống không chuyển tiền. Chỉ gửi sau khi tiền đã thực sự được chuyển cho khách. Mỗi lần thanh toán hoàn toàn phần một lần; chưa hỗ trợ hoàn một phần.</p>
                        {{-- Lần gửi không còn form tương ứng (khoản đã hoàn/không còn hợp lệ): lỗi hiện chung ở đây. --}}
                        @unless ($refundable->contains('id', $refundFor))
                            @foreach (['refund_amount', 'refund_method', 'refund_reference', 'note', 'payment_id', 'confirmed'] as $field)
                                @error($field)<p class="error" role="alert">{{ $message }}</p>@enderror
                            @endforeach
                        @endunless
                        @foreach ($refundable as $payment)
                            @php($mine = $refundFor === $payment->id)
                            {{-- Giữ lại sau lỗi: phương thức, phản hồi cho khách. Không giữ: mã tham chiếu (dữ liệu giao dịch), ô xác nhận
                                 (phải tích lại có chủ đích); số tiền luôn lấy lại từ server. Lỗi gắn với từng ô của đúng form vừa gửi. --}}
                            <form method="POST" action="{{ route('admin.support-requests.confirm-refund', $request->id) }}" data-once data-testid="refund-form-{{ $payment->id }}">
                                @csrf
                                <input type="hidden" name="payment_id" value="{{ $payment->id }}">
                                <h3>{{ $payment->transaction_ref }} – {{ $money($payment->amount) }}</h3>
                                @if ($mine)
                                    @error('payment_id')<p class="error" role="alert">{{ $message }}</p>@enderror
                                @endif
                                <div class="form-grid">
                                    <div>
                                        <label for="amount-{{ $payment->id }}">Số tiền đã hoàn (₫)</label>
                                        <input type="number" id="amount-{{ $payment->id }}" name="refund_amount" min="1" step="1" required value="{{ $payment->amount }}"
                                               @if ($mine && $errors->has('refund_amount')) aria-invalid="true" aria-describedby="amount-{{ $payment->id }}-error" @endif>
                                        @if ($mine)
                                            @error('refund_amount')<p class="error" id="amount-{{ $payment->id }}-error" role="alert">{{ $message }}</p>@enderror
                                        @endif
                                    </div>
                                    <div>
                                        <label for="method-{{ $payment->id }}">Phương thức hoàn</label>
                                        <select id="method-{{ $payment->id }}" name="refund_method" required
                                                @if ($mine && $errors->has('refund_method')) aria-invalid="true" aria-describedby="method-{{ $payment->id }}-error" @endif>
                                            <option value="">Chọn phương thức</option>
                                            @foreach (\App\Enums\RefundMethod::cases() as $case)
                                                @continue($payment->method === \App\Enums\PaymentMethod::Sepay && $case === \App\Enums\RefundMethod::VnpayManual)
                                                <option value="{{ $case->value }}" @selected($mine && old('refund_method') === $case->value)>{{ $case->label() }}</option>
                                            @endforeach
                                        </select>
                                        @if ($mine)
                                            @error('refund_method')<p class="error" id="method-{{ $payment->id }}-error" role="alert">{{ $message }}</p>@enderror
                                        @endif
                                    </div>
                                    <div>
                                        <label for="reference-{{ $payment->id }}">Mã tham chiếu giao dịch hoàn (bắt buộc, không hiện cho khách)</label>
                                        <input type="text" id="reference-{{ $payment->id }}" name="refund_reference" maxlength="100" required
                                               @if ($mine && $errors->has('refund_reference')) aria-invalid="true" aria-describedby="reference-{{ $payment->id }}-error" @endif>
                                        @if ($mine)
                                            @error('refund_reference')<p class="error" id="reference-{{ $payment->id }}-error" role="alert">{{ $message }}</p>@enderror
                                        @endif
                                    </div>
                                    <div>
                                        <label for="refund-note-{{ $payment->id }}">Phản hồi cho khách (không bắt buộc, khách sẽ thấy)</label>
                                        <input type="text" id="refund-note-{{ $payment->id }}" name="note" maxlength="1000" value="{{ $mine ? old('note') : '' }}"
                                               @if ($mine && $errors->has('note')) aria-invalid="true" aria-describedby="refund-note-{{ $payment->id }}-error" @endif>
                                        @if ($mine)
                                            @error('note')<p class="error" id="refund-note-{{ $payment->id }}-error" role="alert">{{ $message }}</p>@enderror
                                        @endif
                                    </div>
                                </div>
                                <p><label class="check"><input type="checkbox" name="confirmed" value="1" required> Tôi xác nhận tiền đã thực sự được chuyển cho khách</label></p>
                                @if ($mine)
                                    @error('confirmed')<p class="error" role="alert">{{ $message }}</p>@enderror
                                @endif
                                <p><button type="submit">Xác nhận đã hoàn tiền</button></p>
                            </form>
                        @endforeach
                    @else
                        <p role="note" data-testid="refund-admin-only">Đơn còn khoản chờ hoàn tiền. Chỉ tài khoản Admin được xác nhận đã hoàn tiền.</p>
                    @endcan
                </section>
            @endif

            <section class="card" data-testid="support-history">
                <h2>Lịch sử</h2>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Thời điểm</th>
                                <th scope="col">Trạng thái</th>
                                <th scope="col">Phản hồi và xác nhận hoàn tiền</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($request->histories as $history)
                                <tr>
                                    <td>{{ $history->created_at->format('d/m/Y H:i') }}<small>{{ $history->changedBy?->name ?? 'Hệ thống' }}</small></td>
                                    @include('admin._status-change')
                                    <td>
                                        {{ $history->note ?? ($history->payment_id ? '' : '—') }}
                                        @if ($history->payment_id)
                                            <small>Đã hoàn {{ $money($history->refund_amount) }} · {{ $history->refund_method?->label() }} · Mã {{ $history->refund_reference }} · Giao dịch {{ $history->payment?->transaction_ref }}</small>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div>
            @if ($request->isActive())
                <section class="card" data-testid="support-update">
                    <h2>Phản hồi và xử lý</h2>
                    @if ($blocksClosing)
                        <p role="note" data-testid="closing-blocked">Đơn còn khoản chờ hoàn tiền nên chưa thể đóng yêu cầu. Yêu cầu tự đóng khi mọi khoản đã được xác nhận hoàn.</p>
                    @elseif ($blocksResolving)
                        <p role="note" data-testid="resolving-blocked">Đơn còn lần thanh toán trực tuyến chưa được xác nhận hoàn. Chỉ đánh dấu đã giải quyết bằng xác nhận hoàn tiền (Admin); nếu không đủ điều kiện hoàn, hãy từ chối và ghi rõ lý do.</p>
                    @endif
                    <form method="POST" action="{{ route('admin.support-requests.update', $request->id) }}" class="stack" data-once>
                        @csrf
                        @method('PATCH')
                        <div class="fields">
                            <div>
                                <label for="status">Chuyển trạng thái</label>
                                <select id="status" name="status">
                                    <option value="">Giữ nguyên, chỉ gửi phản hồi</option>
                                    @foreach ($transitions as $to)
                                        <option value="{{ $to->value }}" @selected(old('status') === $to->value)>{{ $verbs[$to->value] ?? $to->label() }}</option>
                                    @endforeach
                                </select>
                                @error('status')<p class="error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="note">Phản hồi (khách sẽ thấy; bắt buộc khi đóng yêu cầu hoặc chỉ gửi phản hồi)</label>
                                @php($noteError = $refundFor === 0 ? $errors->first('note') : null)
                                <textarea id="note" name="note" rows="3" maxlength="1000" @if ($noteError) aria-invalid="true" aria-describedby="note-error" @endif>{{ $refundFor === 0 ? old('note') : '' }}</textarea>
                                @if ($noteError)<p class="error" id="note-error" role="alert">{{ $noteError }}</p>@endif
                            </div>
                            <button type="submit">Lưu</button>
                        </div>
                    </form>
                </section>
            @endif

            <section class="card" data-testid="support-customer">
                <h2>Khách và đơn hàng</h2>
                <dl class="info">
                    <div><dt>Khách hàng</dt><dd>{{ $request->user?->name ?? '—' }}</dd></div>
                    @if ($request->user?->phone)<div><dt>Điện thoại</dt><dd>{{ $request->user->phone }}</dd></div>@endif
                    @if ($order)
                        <div><dt>Đơn hàng</dt><dd><a class="link" href="{{ route('admin.orders.show', [$order->id, 'list' => \App\Support\AdminList::source('admin.support-requests.index')]) }}">{{ $order->code }}</a></dd></div>
                        <div><dt>Trạng thái đơn</dt><dd>@include('admin._status-pill', ['status' => $order->status])</dd></div>
                        <div><dt>Phương thức</dt><dd>{{ $order->payment_method->label() }}</dd></div>
                        <div><dt>Thanh toán</dt><dd>@include('admin._status-pill', ['status' => $order->payment_status])</dd></div>
                    @endif
                    @if ($request->handledBy)<div class="wide"><dt>Người xử lý gần nhất</dt><dd>{{ $request->handledBy->name }}</dd></div>@endif
                </dl>
            </section>
        </div>
    </div>
</div>
{{-- data-once: admin-shell.js khóa nút gửi chống bấm lặp; backend vẫn trả 409 nếu gửi trùng. --}}
@endsection
