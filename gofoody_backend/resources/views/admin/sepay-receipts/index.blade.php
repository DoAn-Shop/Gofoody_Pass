{{-- Đối soát thanh toán (giao dịch SePay): mới nhất trước, 20 dòng/trang. Chỉ đọc; xử lý nằm ở trang chi tiết. --}}
@extends('admin.layout')

@section('title', 'Đối soát thanh toán')

@php($money = \App\Support\Money::vnd(...))

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <div>
                <h1>Đối soát thanh toán</h1>
                <p><span data-testid="result-count">{{ number_format($receipts->total(), 0, ',', '.') }} giao dịch</span>. Giao dịch chưa khớp không làm thay đổi đơn hàng, tồn kho hay doanh thu.</p>
            </div>
        </div>
        @if ($pull)
            <p class="note" data-testid="sepay-pull">Tự kiểm tra gần nhất: <strong>{{ $pull['at'] ?? 'chưa chạy lần nào' }}</strong>@if ($pull['at'] && ! $pull['error']), ghi nhận thêm {{ $pull['recorded'] }} giao dịch @endif
                @unless ($pull['configured'])<br>Chưa cấu hình API token nên không tự chạy @endunless
            </p>
        @endif
    </div>
    @include('admin.orders._tabs', ['needsReview' => $needsReview['count']])
    @include('admin._filter-error', ['fields' => ['state', 'outcome', 'q', 'page']])

    @if ($pull && ($pull['error'] || $pull['limited'] || $pull['suspects']))
        <div class="notice">
            @if ($pull && $pull['error'])
                <p role="alert" data-testid="sepay-pull-error"><strong style="color: var(--danger-text);">Tự kiểm tra lỗi:</strong> {{ $pull['error'] }}. Webhook vẫn hoạt động riêng.</p>
            @endif
            @if ($pull && $pull['limited'])
                <p role="alert"><strong>Danh sách SePay chạm giới hạn mỗi lần tải</strong>, có thể còn giao dịch chưa kiểm. Hãy so với lịch sử trên SePay.</p>
            @endif
            @if ($pull && $pull['suspects'])
                <p role="alert">Có {{ $pull['suspects'] }} giao dịch cần kiểm tay vì trùng mã ngân hàng và số tiền: {{ implode(', ', $pull['suspect_ids']) }}. So với lịch sử trên SePay.</p>
            @endif
        </div>
    @endif

    <div class="kpis kpis-2" data-testid="sepay-totals">
        <a class="kpi" href="{{ route('admin.sepay-receipts.index', ['state' => 'needs_review']) }}">
            <span class="kpi-label">Cần xử lý</span>
            <strong>{{ $needsReview['count'] }}</strong>
            <span class="kpi-sub{{ $needsReview['count'] > 0 ? ' is-warn' : '' }}">{{ $money($needsReview['amount']) }}</span>
        </a>
        <a class="kpi" href="{{ route('admin.sepay-receipts.index', ['state' => 'awaiting_refund']) }}">
            <span class="kpi-label">Chờ hoàn tiền</span>
            <strong>{{ $awaitingRefund['count'] }}</strong>
            <span class="kpi-sub{{ $awaitingRefund['count'] > 0 ? ' is-warn' : '' }}">{{ $money($awaitingRefund['amount']) }}</span>
        </a>
    </div>

    <div class="card list-card">
        <form method="GET" action="{{ route('admin.sepay-receipts.index') }}" class="filter" data-testid="sepay-filter">
            <div>
                <label for="q">Mã SePay, thanh toán, ngân hàng hoặc mã đơn</label>
                <input type="search" id="q" name="q" maxlength="64" value="{{ $search }}">
            </div>
            <div>
                <label for="state">Tình trạng</label>
                <select id="state" name="state">
                    <option value="">Tất cả</option>
                    @foreach (\App\Enums\SepayReviewState::cases() as $case)
                        <option value="{{ $case->value }}" @selected($state === $case)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="outcome">Kết quả tự động</label>
                <select id="outcome" name="outcome">
                    <option value="">Tất cả</option>
                    @foreach (\App\Enums\SepayOutcome::cases() as $case)
                        @continue($case === \App\Enums\SepayOutcome::Received)
                        <option value="{{ $case->value }}" @selected($outcome === $case)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit">Lọc</button>
            @if ($state || $outcome || $search !== '')
                <a href="{{ route('admin.sepay-receipts.index') }}">Bỏ lọc</a>
            @endif
        </form>

        @if ($receipts->isEmpty())
            <div class="empty" data-testid="sepay-empty">
                @if ($receipts->currentPage() > 1)
                    <p>Trang này không có giao dịch.</p>
                    <p><a href="{{ $receipts->url(1) }}">Về trang 1</a></p>
                @elseif ($state || $outcome || $search !== '')
                    <p>Không có giao dịch phù hợp bộ lọc.</p>
                @else
                    <p>Chưa nhận giao dịch SePay nào.</p>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table data-testid="sepay-table">
                    <thead>
                        <tr>
                            <th scope="col">Mã SePay</th>
                            <th scope="col">Nhận lúc</th>
                            <th scope="col" class="num">Số tiền</th>
                            <th scope="col">Đơn hàng</th>
                            <th scope="col">Kết quả</th>
                            <th scope="col">Tình trạng</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($receipts as $receipt)
                            @php($order = $receipt->relatedOrder())
                            <tr>
                                <td class="nowrap"><a href="{{ route('admin.sepay-receipts.show', $receipt->event_id) }}">#{{ $receipt->event_id }}</a></td>
                                <td class="nowrap">{{ $receipt->created_at->format('d/m/Y H:i') }}</td>
                                <td class="num">{{ $money($receipt->amount) }}</td>
                                <td>@if ($order)<a href="{{ route('admin.orders.show', [$order->id, 'list' => 'admin.sepay-receipts.index']) }}">{{ $order->code }}</a>@else — @endif<small>{{ $receipt->reference ?? 'Không có mã thanh toán' }}</small></td>
                                <td>{{ $receipt->outcomeLabel() }}@if ($receipt->conflict)<small style="color: var(--danger-text);">Xung đột dữ liệu</small>@endif</td>
                                <td>@include('admin.sepay-receipts._state', ['state' => $receipt->reviewState()])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @include('admin._pager', ['page' => $receipts])
    </div>
</div>
@endsection
