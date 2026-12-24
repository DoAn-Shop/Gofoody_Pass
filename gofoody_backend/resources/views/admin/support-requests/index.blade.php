@extends('admin.layout')

@section('title', 'Yêu cầu hỗ trợ')

@section('content')
<div class="page">
    @include('admin._list-head', ['title' => 'Yêu cầu hỗ trợ', 'count' => $requests->total(), 'unit' => 'yêu cầu'])
    @include('admin._filter-error', ['fields' => ['status', 'type', 'q', 'page']])
    <div class="card list-card">
        <form method="GET" action="{{ route('admin.support-requests.index') }}" class="filter" data-testid="support-filter">
            <div>
                <label for="q">Mã đơn, tên hoặc SĐT khách</label>
                <input type="text" id="q" name="q" maxlength="100" value="{{ $search }}">
            </div>
            <div>
                <label for="status">Trạng thái</label>
                <select id="status" name="status">
                    <option value="">Tất cả</option>
                    @foreach (\App\Enums\SupportRequestStatus::cases() as $case)
                        <option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="type">Loại</label>
                <select id="type" name="type">
                    <option value="">Tất cả</option>
                    @foreach (\App\Enums\SupportRequestType::cases() as $case)
                        <option value="{{ $case->value }}" @selected($type === $case)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit">Lọc</button>
            @if ($status || $type || filled($search))
                <a href="{{ route('admin.support-requests.index') }}">Bỏ lọc</a>
            @endif
        </form>

        @if ($requests->isEmpty())
            <div class="empty" data-testid="support-empty">
                @if ($requests->currentPage() > 1)
                    <p>Trang này không có yêu cầu.</p>
                    <p><a href="{{ $requests->url(1) }}">Về trang 1</a></p>
                @elseif ($status || $type || filled($search))
                    <p>Không có yêu cầu phù hợp bộ lọc.</p>
                @else
                    <p>Chưa có yêu cầu hỗ trợ.</p>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table data-testid="support-table">
                    <thead>
                        <tr>
                            <th scope="col">Yêu cầu</th>
                            <th scope="col">Khách hàng</th>
                            <th scope="col">Đơn hàng</th>
                            <th scope="col">Trạng thái</th>
                            <th scope="col" class="num">Đã xác nhận hoàn</th>
                            <th scope="col">Thời gian tạo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($requests as $item)
                            <tr>
                                <td><a href="{{ route('admin.support-requests.show', $item->id) }}">#{{ $item->id }}</a><small>{{ $item->type->label() }}</small></td>
                                <td>{{ $item->user?->name ?? '—' }}</td>
                                <td class="nowrap">
                                    @if ($item->order)
                                        <a href="{{ route('admin.orders.show', [$item->order->id, 'list' => 'admin.support-requests.index']) }}">{{ $item->order->code }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>@include('admin._status-pill', ['status' => $item->status, 'text' => $item->statusLabel()])</td>
                                <td class="num">{{ $item->refund_amount !== null ? \App\Support\Money::vnd($item->refund_amount) : '—' }}</td>
                                <td class="nowrap">{{ $item->created_at->format('d/m/Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @include('admin._pager', ['page' => $requests])
    </div>
</div>
@endsection
