{{-- Danh sách đơn: mới nhất trước, 20 đơn/trang, lọc 1 trạng thái. Mã đơn mở trang chi tiết.
     D204: ô q tìm theo tên khách (tài khoản/người nhận) hoặc mã đơn, kết hợp lọc trạng thái; form GET không gửi page nên tìm mới về trang 1.
     D204 UI polish: ô tìm giãn rộng bên trái, Trạng thái + nút bên phải; một nút "Bỏ lọc" (xóa q + status + page). --}}
@extends('admin.layout')

@section('title', 'Đơn hàng')

@push('head')
{{-- "Thanh toán khi nhận hàng" xuống dòng để bảng 7 cột vừa màn hình 1440px. --}}
<style>[data-testid=orders-table] td:nth-child(4) { white-space: normal; min-width: 8rem; }
/* Chỉ trang này; ô tìm chiếm phần trống còn lại, hẹp thì xuống dòng (không tràn ngang). */
.order-toolbar .order-search { flex: 1 1 18rem; }</style>
@endpush

@section('content')
<div class="card">
    <h1>Đơn hàng</h1>

    @if ($errors->hasAny(['q', 'status', 'page']))
        <div class="flash flash-error" role="alert" data-testid="filter-error">
            @error('q')<p>{{ $message }}</p>@enderror
            @error('status')<p>{{ $message }}</p>@enderror
            @error('page')<p>{{ $message }}</p>@enderror
        </div>
    @endif

    <form method="GET" action="{{ route('admin.orders.index') }}" class="filter order-toolbar" data-testid="order-filter" role="search">
        <div class="order-search">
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
                        <th scope="col" class="num">Tổng tiền</th>
                        <th scope="col">Phương thức TT</th>
                        <th scope="col">Thanh toán</th>
                        <th scope="col">Trạng thái đơn</th>
                        <th scope="col">Thời gian tạo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td><a href="{{ route('admin.orders.show', $order->id) }}">{{ $order->code }}</a></td>
                            <td>{{ $order->user?->name ?? $order->receiver_name }}</td>
                            <td class="num">{{ \App\Support\Money::vnd($order->total) }}</td>
                            <td>{{ $order->payment_method->label() }}</td>
                            {{-- Cùng badge với trang chi tiết đơn để quét danh sách nhanh; chữ vẫn hiện đầy đủ. --}}
                            <td>@include('admin._status-pill', ['status' => $order->payment_status])</td>
                            <td>@include('admin._status-pill', ['status' => $order->status])</td>
                            <td>{{ $order->created_at->format('d/m/Y H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @include('admin._pager', ['page' => $orders])
</div>
@endsection
