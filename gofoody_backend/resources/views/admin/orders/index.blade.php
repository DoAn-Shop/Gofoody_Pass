@extends('admin.layout')

@section('title', 'Đơn hàng')

@section('content')
<div class="page">
    @include('admin._list-head', ['title' => 'Đơn hàng', 'count' => $orders->total(), 'unit' => 'đơn hàng'])
    @include('admin.orders._tabs', ['needsReview' => $needsReview])
    @include('admin._filter-error', ['fields' => ['q', 'status', 'page']])
    <div class="card list-card">
        <form method="GET" action="{{ route('admin.orders.index') }}" class="filter" data-testid="order-filter" role="search">
            <div>
                <label for="q">Tìm kiếm</label>
                <input type="search" id="q" name="q" value="{{ $q }}" maxlength="100" placeholder="Tên hoặc Mã" data-testid="order-search">
            </div>
            <div>
                <label for="status">Trạng thái đơn</label>
                <select id="status" name="status">
                    <option value="">Tất cả</option>
                    @foreach (\App\Enums\OrderStatus::cases() as $case)
                        <option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit">Tìm</button>
            @if ($status || $q !== '')
                <a href="{{ route('admin.orders.index') }}" data-testid="order-filter-clear">Bỏ lọc</a>
            @endif
        </form>

        @if ($orders->isEmpty())
            <div class="empty" data-testid="orders-empty">
                @if ($orders->currentPage() > 1)
                    <p>Trang này không có đơn.</p>
                    <p><a href="{{ $orders->url(1) }}">Về trang 1</a></p>
                @elseif ($q !== '')
                    <p>Không tìm thấy đơn khớp “{{ $q }}”@if ($status) ở trạng thái “{{ $status->label() }}”@endif.</p>
                    <p>Thử tên khác hoặc mã đơn đầy đủ (ví dụ GF2612040001).</p>
                @elseif ($status)
                    <p>Không có đơn ở trạng thái “{{ $status->label() }}”.</p>
                @else
                    <p>Chưa có đơn hàng.</p>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table data-testid="orders-table">
                    <thead>
                        <tr>
                            <th scope="col">Mã đơn</th>
                            <th scope="col">Khách hàng</th>
                            <th scope="col">Thời gian tạo</th>
                            <th scope="col" class="num">Tổng tiền</th>
                            <th scope="col">Thanh toán</th>
                            <th scope="col">Trạng thái đơn</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td class="nowrap"><a href="{{ route('admin.orders.show', $order->id) }}">{{ $order->code }}</a></td>
                                <td>{{ $order->user?->name ?? $order->receiver_name }}</td>
                                <td class="nowrap">{{ $order->created_at->format('d/m/Y H:i') }}</td>
                                <td class="num">{{ \App\Support\Money::vnd($order->total) }}</td>

                                <td>@include('admin._status-pill', ['status' => $order->payment_status])<span class="sub">{{ $order->payment_method->label() }}</span></td>
                                <td>@include('admin._status-pill', ['status' => $order->status])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @include('admin._pager', ['page' => $orders])
    </div>
</div>
@endsection
