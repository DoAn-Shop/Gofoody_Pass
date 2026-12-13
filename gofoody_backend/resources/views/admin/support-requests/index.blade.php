{{-- Danh sách yêu cầu hỗ trợ: mới nhất trước, 20 dòng/trang, lọc trạng thái + loại, tìm theo mã đơn/tên/SĐT khách. --}}
@extends('admin.layout')

@section('title', 'Yêu cầu hỗ trợ')

@section('content')
<div class="card">
    <h1>Yêu cầu hỗ trợ</h1>

    @if ($errors->hasAny(['status', 'type', 'q', 'page']))
        <div class="flash flash-error" role="alert" data-testid="filter-error">
            @foreach ($errors->only(['status', 'type', 'q', 'page']) as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif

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
                        <th scope="col">Mã</th>
                        <th scope="col">Đơn hàng</th>
                        <th scope="col">Khách hàng</th>
                        <th scope="col">Loại</th>
                        <th scope="col">Trạng thái</th>
                        <th scope="col" class="num">Đã xác nhận hoàn</th>
                        <th scope="col">Thời gian tạo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($requests as $item)
                        <tr>
                            <td><a href="{{ route('admin.support-requests.show', $item->id) }}">#{{ $item->id }}</a></td>
                            <td>
                                @if ($item->order)
                                    <a href="{{ route('admin.orders.show', $item->order->id) }}">{{ $item->order->code }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $item->user?->name ?? '—' }}</td>
                            <td>{{ $item->type->label() }}</td>
                            <td>@include('admin._status-pill', ['status' => $item->status, 'text' => $item->statusLabel()])</td>
                            <td class="num">{{ $item->refund_amount !== null ? \App\Support\Money::vnd($item->refund_amount) : '—' }}</td>
                            <td>{{ $item->created_at->format('d/m/Y H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @include('admin._pager', ['page' => $requests])
</div>
@endsection
