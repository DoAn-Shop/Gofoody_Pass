{{-- Dashboard. Staff: 4 KPI hôm nay + việc cần xử lý. Admin thêm biểu đồ 7 ngày (HTML/CSS, không thư viện), đơn theo trạng thái, top SP 30 ngày, lô sắp hết hạn.
     Doanh thu = tổng orders.total của đơn completed + paid theo ngày completed_at; không phải doanh thu thuần. --}}
@extends('admin.layout')

@section('title', 'Tổng quan')

@php
    $money = \App\Support\Money::vnd(...);
    // Nhãn cột gọn để 7 cột vừa màn 375px; số đầy đủ nằm trong phần chữ ẩn cho trình đọc màn hình.
    $compact = fn (int $v) => $v >= 1_000_000 ? rtrim(rtrim(number_format($v / 1_000_000, 1, ',', '.'), '0'), ',').'tr'
        : ($v >= 1000 ? number_format(intdiv($v, 1000), 0, ',', '.').'k' : (string) $v);
@endphp

@push('head')
<link rel="stylesheet" href="{{ asset('css/admin-dashboard.css') }}">
@endpush

@section('content')
<div class="dash">
    {{-- Tên người dùng đã có ở menu tài khoản; đầu trang chỉ còn ngày + vai trò (giữ testid admin-menu cho Admin). --}}
    <div class="dash-head">
        <h1>Tổng quan</h1>
        <p class="dash-sub">Hôm nay, {{ today()->format('d/m/Y') }} ·
            @can('admin')
                <span class="dash-role" data-testid="admin-menu">Quản trị viên</span>
            @else
                <span class="dash-role">Nhân viên</span>
            @endcan
        </p>
    </div>

    <section class="kpis-wrap" aria-labelledby="kpi-heading">
        <h2 id="kpi-heading" class="sr-only">Chỉ số hôm nay</h2>
        <div class="kpis">
            <div class="kpi" data-testid="kpi-revenue-today">
                <span class="kpi-label">Doanh thu hôm nay</span>
                <strong>{{ $money($revenueToday) }}</strong>
            </div>
            <a class="kpi" data-testid="kpi-pending" href="{{ route('admin.orders.index', ['status' => 'pending_confirmation']) }}" @if ($pendingConfirmation > 0) data-attention @endif>
                <span class="kpi-label">Chờ xác nhận</span>
                <strong>{{ $pendingConfirmation }}</strong>
                @include('admin._icon', ['name' => 'chevron', 'class' => 'kpi-go'])
            </a>
            <a class="kpi" data-testid="kpi-delivering" href="{{ route('admin.orders.index', ['status' => 'delivering']) }}">
                <span class="kpi-label">Đang giao</span>
                <strong>{{ $delivering }}</strong>
                @include('admin._icon', ['name' => 'chevron', 'class' => 'kpi-go'])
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
                    <span class="kpi-sub">Trong {{ $warningDays }} ngày</span>
                    @include('admin._icon', ['name' => 'chevron', 'class' => 'kpi-go'])
                </a>
            @endif
        </div>
    </section>

    <section class="card tasks-card" aria-labelledby="task-heading" data-testid="tasks">
        <div class="sec-head"><h2 id="task-heading">Việc cần xử lý</h2></div>
        <ul class="tasks">
            <li><a href="{{ route('admin.orders.index', ['status' => 'delivery_failed']) }}" data-testid="task-delivery-failed">
                <span>Đơn giao thất bại</span><span class="pill {{ $deliveryFailed ? 'pill-danger' : 'pill-muted' }}">{{ $deliveryFailed }}</span></a></li>
            <li><a href="{{ route('admin.support-requests.index', ['status' => 'open']) }}" data-testid="task-open-support">
                <span>Yêu cầu hỗ trợ mới</span><span class="pill {{ $openSupport ? 'pill-warn' : 'pill-muted' }}">{{ $openSupport }}</span></a></li>
            {{-- Chỉ Admin, render phía server; trang đích vốn chỉ Admin (review-reports) hoặc lọc sẵn (support-requests). --}}
            @if ($isAdmin)
                <li><a href="{{ route('admin.review-reports.index', ['status' => 'pending']) }}" data-testid="task-review-reports">
                    <span>Báo cáo đánh giá chờ xử lý</span><span class="pill {{ $pendingReviewReports ? 'pill-warn' : 'pill-muted' }}">{{ $pendingReviewReports }}</span></a></li>
                <li><a href="{{ route('admin.support-requests.index', ['type' => 'refund', 'status' => 'open']) }}" data-testid="task-open-refunds">
                    <span>Yêu cầu hỗ trợ hoàn tiền đang mở</span><span class="pill {{ $openRefundRequests ? 'pill-warn' : 'pill-muted' }}">{{ $openRefundRequests }}</span></a></li>
            @endif
        </ul>
    </section>

    @if ($isAdmin)
        @php($pct = fn (float $v) => str_replace('.', ',', (string) $v).'%')
        <section aria-labelledby="kpi7-heading" data-testid="kpi-7d">
            <div class="sec-head"><h2 id="kpi7-heading">Chỉ số 7 ngày</h2></div>
            <div class="strip">
                <div class="kpi" data-testid="kpi-cancel-rate-7d">
                    <span class="kpi-label">Tỷ lệ đơn hủy</span>
                    <strong>{{ $pct($cancelRate7d) }}</strong>
                </div>
                <div class="kpi" data-testid="kpi-delivery-failed-rate-7d">
                    <span class="kpi-label">Tỷ lệ đơn giao thất bại</span>
                    <strong>{{ $pct($deliveryFailedRate7d) }}</strong>
                </div>
                <div class="kpi" data-testid="kpi-new-customers-7d">
                    <span class="kpi-label">Khách hàng mới</span>
                    <strong>{{ $newCustomers7d }}</strong>
                </div>
            </div>
        </section>

        <section class="card" aria-labelledby="chart-heading" data-testid="revenue-chart">
            <div class="sec-head">
                <h2 id="chart-heading">Doanh thu 7 ngày</h2>
                <p>Tổng: <strong>{{ $money(array_sum(array_column($revenueByDay, 'revenue'))) }}</strong></p>
            </div>
            @if ($revenueMax === 0)
                <p class="chart-empty">Chưa có doanh thu trong 7 ngày gần nhất.</p>
            @endif
            <div class="chart">
            <ol class="bars {{ $revenueMax === 0 ? 'is-empty' : '' }}" aria-label="Doanh thu từng ngày, cũ đến mới">
                @foreach ($revenueByDay as $day)
                    <li data-testid="chart-day" @if ($day['date']->isToday()) data-today @endif>
                        <span class="val" aria-hidden="true">{{ $compact($day['revenue']) }}</span>
                        <span class="bar" aria-hidden="true" style="height: {{ $revenueMax > 0 ? round($day['revenue'] / $revenueMax * 100, 1) : 0 }}%;"></span>
                        <span class="day" aria-hidden="true">{{ $day['date']->isToday() ? 'Hôm nay' : $day['date']->format('d/m') }}</span>
                        <span class="sr-only">{{ $day['date']->format('d/m/Y') }}: {{ $money($day['revenue']) }}</span>
                    </li>
                @endforeach
            </ol>
            </div>
        </section>

        {{-- Cột trái Top 5 + lô sắp hết hạn, cột phải bảng trạng thái (14 dòng) để hai cột cân chiều cao; màn hẹp xếp dọc theo thứ tự này. --}}
        <div class="grid-2">
            <div class="col">
            <section class="card" aria-labelledby="top-heading" data-testid="top-products">
                <div class="sec-head"><h2 id="top-heading">Top 5 sản phẩm (30 ngày)</h2></div>
                @if (empty($topProducts))
                    <div class="empty"><p>Chưa có đơn hoàn tất trong 30 ngày gần nhất.</p></div>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th scope="col">#</th><th scope="col">Sản phẩm</th><th scope="col" class="num">SL bán</th><th scope="col" class="num">Thành tiền</th></tr></thead>
                            <tbody>
                                @foreach ($topProducts as $i => $p)
                                    <tr><td>{{ $i + 1 }}</td><td style="white-space: normal;">{{ $p['name'] }}</td><td class="num">{{ $p['quantity'] }}</td><td class="num">{{ $money($p['revenue']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
            <section class="card" aria-labelledby="lots-heading" data-testid="expiring-batches">
                <div class="sec-head">
                    <h2 id="lots-heading">Lô sắp hết hạn gần nhất</h2>
                    @if ($warningDays !== null && $expiringBatches->isNotEmpty())
                        <a class="link" href="{{ route('admin.batches.index', ['expiry' => 'soon']) }}">Xem tất cả lô sắp hết hạn</a>
                    @endif
                </div>
                @if ($warningDays === null)
                    <div class="empty"><p>Chưa cấu hình số ngày cảnh báo hết hạn.</p></div>
                @elseif ($expiringBatches->isEmpty())
                    <div class="empty"><p>Không có lô nào hết hạn trong {{ $warningDays }} ngày tới.</p></div>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th scope="col">Mã lô</th><th scope="col">Sản phẩm</th><th scope="col">HSD</th><th scope="col" class="num">Còn</th></tr></thead>
                            <tbody>
                                @foreach ($expiringBatches as $batch)
                                    <tr>
                                        <td><a href="{{ route('admin.batches.show', $batch) }}">{{ $batch->batch_code }}</a></td>
                                        <td style="white-space: normal;">{{ $batch->product?->name_vi ?? '—' }}</td>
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

            <section class="card" aria-labelledby="status-heading" data-testid="status-counts">
                <div class="sec-head"><h2 id="status-heading">Đơn theo trạng thái</h2></div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th scope="col">Trạng thái</th><th scope="col" class="num">Số đơn</th></tr></thead>
                        <tbody>
                            @foreach ($statusCounts as $row)
                                <tr><td><a href="{{ route('admin.orders.index', ['status' => $row['status']->value]) }}">{{ $row['status']->label() }}</a></td><td class="num">{{ $row['total'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

    @endif
</div>
@endsection
