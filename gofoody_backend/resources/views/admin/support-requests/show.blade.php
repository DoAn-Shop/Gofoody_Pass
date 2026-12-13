{{-- Chi tiết yêu cầu hỗ trợ. Nút lấy từ controller, backend kiểm lại khi gửi. Hoàn tiền là xác nhận thủ công của nhân viên, không phải VNPay tự hoàn. --}}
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
<p class="back"><a href="{{ route('admin.support-requests.index') }}">Quay lại danh sách yêu cầu</a></p>

<section class="card" style="margin-bottom: 20px;" data-testid="support-info">
    <h1>Yêu cầu #{{ $request->id }} – {{ $request->type->label() }}</h1>
    <p><strong>Trạng thái:</strong> @include('admin._status-pill', ['status' => $request->status, 'text' => $request->statusLabel(), 'testid' => 'support-status']) · <strong>Tạo lúc:</strong> {{ $request->created_at->format('d/m/Y H:i') }}</p>
    <p><strong>Khách hàng:</strong> {{ $request->user?->name ?? '—' }}{{ $request->user?->phone ? ' – '.$request->user->phone : '' }}</p>
    @if ($order)
        <p><strong>Đơn hàng:</strong> <a class="link" href="{{ route('admin.orders.show', $order->id) }}">{{ $order->code }}</a> · {{ $order->status->label() }} · {{ $order->payment_method->label() }} · {{ $order->payment_status->label() }}</p>
    @endif
    <p style="white-space: pre-line;"><strong>Nội dung:</strong> {{ $request->content }}</p>
    @if ($request->resolution_note)<p style="white-space: pre-line;"><strong>Kết quả:</strong> {{ $request->resolution_note }}</p>@endif
    @if ($request->handledBy)<p><strong>Người xử lý gần nhất:</strong> {{ $request->handledBy->name }}</p>@endif
</section>

@if ($order && $order->payments->isNotEmpty())
    <section class="card" style="margin-bottom: 20px;" data-testid="support-payments">
        <h2>Tình trạng tiền thực tế</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Mã giao dịch</th>
                        <th scope="col">Phương thức</th>
                        <th scope="col" class="num">Số tiền</th>
                        <th scope="col">Trạng thái</th>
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
                            <td style="white-space: normal;">
                                @if ($payment->status === \App\Enums\PaymentAttemptStatus::Refunded)
                                    <strong>Đã xác nhận hoàn thủ công</strong>
                                @elseif ($payment->refund_note)
                                    <strong style="color: var(--danger-text);">Cần hoàn tiền thủ công</strong><br>{{ $payment->refund_note }}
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
            <p data-testid="refund-total"><strong>Tổng đã xác nhận hoàn trong yêu cầu này:</strong> {{ $money($request->refund_amount) }}</p>
        @endif
    </section>
@endif

@if ($refundable->isNotEmpty())
    <section class="card" style="margin-bottom: 20px;" data-testid="refund-forms">
        <h2>Xác nhận hoàn tiền</h2>
        @can('admin')
        <p role="note"><strong>Đây là xác nhận thủ công, không phải VNPay tự hoàn.</strong> Hệ thống không chuyển tiền. Chỉ gửi sau khi tiền đã thực sự được chuyển cho khách. Mỗi lần thanh toán hoàn toàn phần một lần; chưa hỗ trợ hoàn một phần.</p>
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
            <form method="POST" action="{{ route('admin.support-requests.confirm-refund', $request->id) }}" data-once data-testid="refund-form-{{ $payment->id }}" style="margin-bottom: 20px;">
                @csrf
                <input type="hidden" name="payment_id" value="{{ $payment->id }}">
                <h3>{{ $payment->transaction_ref }} – {{ $money($payment->amount) }}</h3>
                @if ($mine)
                    @error('payment_id')<p class="error" role="alert">{{ $message }}</p>@enderror
                @endif
                <label for="amount-{{ $payment->id }}">Số tiền đã hoàn (₫)</label>
                <input type="number" id="amount-{{ $payment->id }}" name="refund_amount" min="1" step="1" required value="{{ $payment->amount }}"
                       @if ($mine && $errors->has('refund_amount')) aria-invalid="true" aria-describedby="amount-{{ $payment->id }}-error" @endif>
                @if ($mine)
                    @error('refund_amount')<p class="error" id="amount-{{ $payment->id }}-error" role="alert">{{ $message }}</p>@enderror
                @endif
                <label for="method-{{ $payment->id }}">Phương thức hoàn</label>
                <select id="method-{{ $payment->id }}" name="refund_method" required
                        @if ($mine && $errors->has('refund_method')) aria-invalid="true" aria-describedby="method-{{ $payment->id }}-error" @endif>
                    <option value="">Chọn phương thức</option>
                    @foreach (\App\Enums\RefundMethod::cases() as $case)
                        <option value="{{ $case->value }}" @selected($mine && old('refund_method') === $case->value)>{{ $case->label() }}</option>
                    @endforeach
                </select>
                @if ($mine)
                    @error('refund_method')<p class="error" id="method-{{ $payment->id }}-error" role="alert">{{ $message }}</p>@enderror
                @endif
                <label for="reference-{{ $payment->id }}">Mã tham chiếu giao dịch hoàn (bắt buộc, không hiện cho khách)</label>
                <input type="text" id="reference-{{ $payment->id }}" name="refund_reference" maxlength="100" required
                       @if ($mine && $errors->has('refund_reference')) aria-invalid="true" aria-describedby="reference-{{ $payment->id }}-error" @endif>
                @if ($mine)
                    @error('refund_reference')<p class="error" id="reference-{{ $payment->id }}-error" role="alert">{{ $message }}</p>@enderror
                @endif
                <label for="refund-note-{{ $payment->id }}">Phản hồi cho khách (không bắt buộc, khách sẽ thấy)</label>
                <input type="text" id="refund-note-{{ $payment->id }}" name="note" maxlength="1000" value="{{ $mine ? old('note') : '' }}"
                       @if ($mine && $errors->has('note')) aria-invalid="true" aria-describedby="refund-note-{{ $payment->id }}-error" @endif>
                @if ($mine)
                    @error('note')<p class="error" id="refund-note-{{ $payment->id }}-error" role="alert">{{ $message }}</p>@enderror
                @endif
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

@if ($request->isActive())
    <section class="card" style="margin-bottom: 20px;" data-testid="support-update">
        <h2>Phản hồi và xử lý</h2>
        @if ($blocksClosing)
            <p role="note" data-testid="closing-blocked">Đơn còn khoản chờ hoàn tiền nên chưa thể đóng yêu cầu. Yêu cầu tự đóng khi mọi khoản đã được xác nhận hoàn.</p>
        @elseif ($blocksResolving)
            <p role="note" data-testid="resolving-blocked">Đơn còn lần thanh toán VNPay chưa được xác nhận hoàn. Chỉ đánh dấu đã giải quyết bằng xác nhận hoàn tiền (Admin); nếu không đủ điều kiện hoàn, hãy từ chối và ghi rõ lý do.</p>
        @endif
        <form method="POST" action="{{ route('admin.support-requests.update', $request->id) }}" data-once>
            @csrf
            @method('PATCH')
            <label for="status">Chuyển trạng thái</label>
            <select id="status" name="status">
                <option value="">Giữ nguyên, chỉ gửi phản hồi</option>
                @foreach ($transitions as $to)
                    <option value="{{ $to->value }}" @selected(old('status') === $to->value)>{{ $verbs[$to->value] ?? $to->label() }}</option>
                @endforeach
            </select>
            @error('status')<p class="error" role="alert">{{ $message }}</p>@enderror
            <label for="note">Phản hồi (khách sẽ thấy; bắt buộc khi đóng yêu cầu hoặc chỉ gửi phản hồi)</label>
            @php($noteError = $refundFor === 0 ? $errors->first('note') : null)
            <textarea id="note" name="note" rows="3" maxlength="1000" style="width: 100%;" @if ($noteError) aria-invalid="true" aria-describedby="note-error" @endif>{{ $refundFor === 0 ? old('note') : '' }}</textarea>
            @if ($noteError)<p class="error" id="note-error" role="alert">{{ $noteError }}</p>@endif
            <p><button type="submit">Lưu</button></p>
        </form>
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
                    <th scope="col">Người thực hiện</th>
                    <th scope="col">Phản hồi</th>
                    <th scope="col">Xác nhận hoàn tiền</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($request->histories as $history)
                    <tr>
                        <td>{{ $history->created_at->format('d/m/Y H:i') }}</td>
                        {{-- Như lịch sử đơn: bản ghi tạo yêu cầu chỉ một pill; các bản ghi sau là cũ › mới. --}}
                        <td class="status-change">
                            @if ($history->from_status)
                                @include('admin._status-pill', ['status' => $history->from_status])
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg><span class="sr-only">sang</span>
                            @endif
                            @include('admin._status-pill', ['status' => $history->to_status])
                        </td>
                        <td>{{ $history->changedBy?->name ?? 'Hệ thống' }}</td>
                        <td style="white-space: normal;">{{ $history->note }}</td>
                        <td style="white-space: normal;">
                            @if ($history->payment_id)
                                {{ $money($history->refund_amount) }} · {{ $history->refund_method?->label() }} · Mã {{ $history->refund_reference }} · Giao dịch {{ $history->payment?->transaction_ref }}
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- data-once: admin-shell.js khóa nút gửi chống bấm lặp; backend vẫn trả 409 nếu gửi trùng. --}}
@endsection
