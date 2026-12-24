@extends('admin.layout')

@section('title', 'Tổng quan')

@php
    $money = \App\Support\Money::vnd(...);
    // Nhãn cột gọn để 7 cột vừa màn 375px; số đầy đủ nằm trong phần chữ ẩn cho trình đọc màn hình.
    $compact = fn (int $v) => $v >= 1_000_000 ? rtrim(rtrim(number_format($v / 1_000_000, $v >= 10_000_000 ? 1 : 2, ',', '.'), '0'), ',').' tr'
        : ($v >= 1000 ? number_format(intdiv($v, 1000), 0, ',', '.').'k' : (string) $v);
@endphp

@push('head')
<link rel="stylesheet" href="{{ asset('css/admin-dashboard.css') }}">
@endpush

@section('content')
<div class="dash">

    <div class="dash-head">
        <h1>Tổng quan</h1>
        <p @if ($isAdmin) data-testid="admin-menu" @endif>Hôm nay, {{ today()->format('d/m/Y') }}</p>
    </div>

    <section aria-labelledby="kpi-heading">
        <h2 id="kpi-heading" class="sr-only">Chỉ số hôm nay</h2>
        <div class="kpis">
            <div class="kpi" data-testid="kpi-revenue-today">
                <span class="kpi-label">Doanh thu hôm nay</span>
                <strong>{{ $money($revenueToday) }}</strong>
                <span class="kpi-sub">{{ $ordersToday }} đơn hoàn tất</span>
            </div>
            <a class="kpi" data-testid="kpi-pending" href="{{ route('admin.orders.index', ['status' => 'pending_confirmation']) }}">
                <span class="kpi-label">Chờ xác nhận</span>
                <strong>{{ $pendingConfirmation }}</strong>
                @if ($pendingConfirmation > 0)<span class="kpi-sub is-warn">Bấm để duyệt đơn</span>@else<span class="kpi-sub">Không có đơn chờ duyệt</span>@endif
            </a>
            <a class="kpi" data-testid="kpi-delivering" href="{{ route('admin.orders.index', ['status' => 'delivering']) }}">
                <span class="kpi-label">Đang giao</span>
                <strong>{{ $delivering }}</strong>
                @if ($delivering > 0)<span class="kpi-sub is-good">Đã giao cho shipper</span>@else<span class="kpi-sub">Không có đơn đang giao</span>@endif
            </a>
            @if ($expiringCount === null)
                <div class="kpi" data-testid="kpi-expiring">
                    <span class="kpi-label">Lô sắp hết hạn</span>
                    <strong>—</strong>
                    <span class="kpi-sub">Chưa cấu hình số ngày cảnh báo</span>
                </div>
            @else
                <a class="kpi" data-testid="kpi-expiring" href="{{ route('admin.batches.index', ['expiry' => 'soon']) }}">
                    <span class="kpi-label">Lô sắp hết hạn</span>
                    <strong>{{ $expiringCount }}</strong>
                    <span @class(['kpi-sub', 'is-warn' => $expiringCount > 0])>Trong {{ $warningDays }} ngày tới</span>
                </a>
            @endif
        </div>
    </section>

    @if ($isAdmin)
        <div class="row row-wide">
            <section class="card" aria-labelledby="month-heading" data-testid="revenue-12m">
                <div class="sec-head">
                    <h2 id="month-heading">Doanh thu 12 tháng ({{ $revenueByMonth[0]['month']->format('m/Y') }} – {{ end($revenueByMonth)['month']->format('m/Y') }})</h2>
                    @if ($monthMax = max(array_column($revenueByMonth, 'revenue')))<p>Đơn vị: {{ \App\Support\SvgChart::axis($monthMax)['label'] }}</p>@endif
                </div>
                @if ($monthMax)
                    @include('admin._line-chart', ['months' => $revenueByMonth])
                @else
                    <p class="chart-empty">Chưa có doanh thu trong 12 tháng gần nhất.</p>
                @endif
            </section>
            <section class="card" aria-labelledby="category-heading" data-testid="category-sales">
                <div class="sec-head">
                    <h2 id="category-heading">Sản phẩm bán ra theo danh mục</h2>
                    <p>30 ngày, {{ number_format($categorySales['total'], 0, ',', '.') }} sản phẩm</p>
                </div>
                @if ($categorySales['total'] > 0)
                    @include('admin._pie-chart', ['sales' => $categorySales])
                @else
                    <p class="chart-empty">Chưa bán được sản phẩm nào trong 30 ngày gần nhất.</p>
                @endif
            </section>
        </div>
    @endif

    <div @class(['row row-wide' => $isAdmin])>
        @if ($isAdmin)
            <section class="card" aria-labelledby="chart-heading" data-testid="revenue-chart">
                <div class="sec-head">
                    <h2 id="chart-heading">Doanh thu 7 ngày</h2>
                    <p>Tổng: <strong>{{ $money(array_sum(array_column($revenueByDay, 'revenue'))) }}</strong></p>
                </div>
                @if ($revenueMax === 0)
                    <p class="chart-empty">Chưa có doanh thu trong 7 ngày gần nhất.</p>
                @endif
                <ol class="bars {{ $revenueMax === 0 ? 'is-empty' : '' }}" aria-label="Doanh thu từng ngày, cũ đến mới">
                    @foreach ($revenueByDay as $day)
                        <li data-testid="chart-day" title="{{ $day['date']->format('d/m/Y') }}: {{ $money($day['revenue']) }}" @if ($day['date']->isToday()) data-today @endif>
                            <span class="val" aria-hidden="true">{{ $compact($day['revenue']) }}</span>
                            {{-- 24px chừa cho nhãn số phía trên cột cao nhất, để các cột đúng tỷ lệ với nhau. --}}
                            <span class="bar" aria-hidden="true" style="height: calc((100% - 24px) * {{ $revenueMax > 0 ? round($day['revenue'] / $revenueMax, 4) : 0 }});"></span>
                            <span class="day" aria-hidden="true">{{ $day['date']->isToday() ? 'Hôm nay' : $day['date']->format('d/m') }}</span>
                            <span class="sr-only">{{ $day['date']->format('d/m/Y') }}: {{ $money($day['revenue']) }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        <section class="card" aria-labelledby="task-heading" data-testid="tasks">
            <div class="sec-head"><h2 id="task-heading">Việc cần xử lý</h2></div>
            <ul @class(['tasks', 'is-staff' => ! $isAdmin])>
                <li><a href="{{ route('admin.orders.index', ['status' => 'delivery_failed']) }}" data-testid="task-delivery-failed">
                    <span>Đơn giao thất bại</span><span class="pill {{ $deliveryFailed ? 'pill-danger' : 'pill-muted' }}">{{ $deliveryFailed }}</span>@include('admin._icon', ['name' => 'chevron', 'class' => 'task-go'])</a></li>
                <li><a href="{{ route('admin.support-requests.index', ['status' => 'open']) }}" data-testid="task-open-support">
                    <span>Yêu cầu hỗ trợ mới</span><span class="pill {{ $openSupport ? 'pill-warn' : 'pill-muted' }}">{{ $openSupport }}</span>@include('admin._icon', ['name' => 'chevron', 'class' => 'task-go'])</a></li>
                <li><a href="{{ route('admin.sepay-receipts.index', ['state' => 'needs_review']) }}" data-testid="task-sepay-review">
                    <span>Giao dịch SePay cần đối soát</span><span class="pill {{ $sepayReview ? 'pill-warn' : 'pill-muted' }}">{{ $sepayReview }}</span>@include('admin._icon', ['name' => 'chevron', 'class' => 'task-go'])</a></li>

                @if ($isAdmin)
                    <li><a href="{{ route('admin.review-reports.index', ['status' => 'pending']) }}" data-testid="task-review-reports">
                        <span>Báo cáo đánh giá chờ xử lý</span><span class="pill {{ $pendingReviewReports ? 'pill-warn' : 'pill-muted' }}">{{ $pendingReviewReports }}</span>@include('admin._icon', ['name' => 'chevron', 'class' => 'task-go'])</a></li>
                    <li><a href="{{ route('admin.support-requests.index', ['type' => 'refund', 'status' => 'open']) }}" data-testid="task-open-refunds">
                        <span>Yêu cầu hỗ trợ hoàn tiền đang mở</span><span class="pill {{ $openRefundRequests ? 'pill-warn' : 'pill-muted' }}">{{ $openRefundRequests }}</span>@include('admin._icon', ['name' => 'chevron', 'class' => 'task-go'])</a></li>
                @endif
            </ul>
        </section>
    </div>

    @if ($isAdmin)
        <div class="row row-even">
            <section class="card" aria-labelledby="top-heading" data-testid="top-products">
                <div class="sec-head"><h2 id="top-heading">Top 5 sản phẩm</h2><p>30 ngày</p></div>
                @if (empty($topProducts))
                    <p class="chart-empty">Chưa có đơn hoàn tất trong 30 ngày gần nhất.</p>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th scope="col">Sản phẩm</th><th scope="col" class="num">Đã bán</th><th scope="col" class="num">Thành tiền</th></tr></thead>
                            <tbody>
                                @foreach ($topProducts as $p)
                                    <tr><td class="wrap">{{ $p['name'] }}</td><td class="num">{{ $p['quantity'] }}</td><td class="num">{{ $money($p['revenue']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
            <section class="card" aria-labelledby="lots-heading" data-testid="expiring-batches">
                <div class="sec-head">
                    <h2 id="lots-heading">Lô sắp hết hạn</h2>
                    @if ($warningDays !== null && $expiringBatches->isNotEmpty())
                        <p><a href="{{ route('admin.batches.index', ['expiry' => 'soon']) }}">Xem tất cả<span class="sr-only"> lô sắp hết hạn</span></a></p>
                    @endif
                </div>
                @if ($warningDays === null)
                    <p class="chart-empty">Chưa cấu hình số ngày cảnh báo hết hạn.</p>
                @elseif ($expiringBatches->isEmpty())
                    <p class="chart-empty">Không có lô nào hết hạn trong {{ $warningDays }} ngày tới.</p>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th scope="col">Mã lô</th><th scope="col">Sản phẩm</th><th scope="col">Hạn dùng</th><th scope="col" class="num">Còn</th></tr></thead>
                            <tbody>
                                @foreach ($expiringBatches as $batch)
                                    <tr>
                                        <td><a href="{{ route('admin.batches.show', $batch) }}">{{ $batch->batch_code }}</a></td>
                                        <td class="wrap">{{ $batch->product?->name_vi ?? '—' }}</td>
                                        <td>{{ $batch->exp_date->format('d/m/Y') }}</td>
                                        <td class="num">{{ $batch->quantity_available }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        @php($pct = fn (float $v) => str_replace('.', ',', (string) $v).'%')
        <section class="card" aria-labelledby="kpi7-heading" data-testid="kpi-7d">
            <div class="sec-head"><h2 id="kpi7-heading">Chỉ số 7 ngày</h2></div>
            <div class="strip">
                <div class="cell" data-testid="kpi-cancel-rate-7d">
                    <span>Tỷ lệ đơn hủy</span>
                    <strong>{{ $pct($cancelRate7d) }}</strong>
                </div>
                <div class="cell" data-testid="kpi-delivery-failed-rate-7d">
                    <span>Tỷ lệ đơn giao thất bại</span>
                    <strong>{{ $pct($deliveryFailedRate7d) }}</strong>
                </div>
                <div class="cell" data-testid="kpi-new-customers-7d">
                    <span>Khách hàng mới</span>
                    <strong>{{ $newCustomers7d }}</strong>
                </div>
            </div>
        </section>

        <section class="card" aria-labelledby="status-heading" data-testid="status-counts">
            <div class="sec-head"><h2 id="status-heading">Đơn theo trạng thái</h2></div>
            <ul class="statuses">
                @foreach ($statusCounts as $row)
                    <li><a class="cell" href="{{ route('admin.orders.index', ['status' => $row['status']->value]) }}"><span>{{ $row['status']->label() }}</span><strong>{{ $row['total'] }}</strong></a></li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
