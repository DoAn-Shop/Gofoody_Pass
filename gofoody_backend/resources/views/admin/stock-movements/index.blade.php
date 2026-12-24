@extends('admin.layout')

@section('title', 'Lịch sử kho')

@php
    $hasFilter = filled($filters['q'] ?? null) || filled($filters['type'] ?? null) || filled($filters['batch_id'] ?? null);
@endphp

@section('content')
<div class="page">
    @include('admin._list-head', ['title' => 'Lịch sử kho', 'count' => $movements->total(), 'unit' => 'biến động'])
    @include('admin._filter-error', ['fields' => ['q', 'type', 'batch_id', 'page']])
    <div class="card list-card">
        <form method="GET" action="{{ route('admin.stock-movements.index') }}" class="filter" data-testid="movement-filter" data-reset-on-show>
            <div>
                <label for="q">Mã lô hoặc mã đơn</label>
                <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="50">
            </div>
            <div>
                <label for="type">Loại biến động</label>
                <select id="type" name="type">
                    <option value="">Tất cả</option>
                    @foreach (\App\Enums\StockMovementType::cases() as $case)
                        <option value="{{ $case->value }}" @selected(($filters['type'] ?? null) === $case->value)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            @if (filled($filters['batch_id'] ?? null))
                <input type="hidden" name="batch_id" value="{{ $filters['batch_id'] }}">
            @endif
            <button type="submit">Lọc</button>
            @if ($hasFilter)
                <a href="{{ route('admin.stock-movements.index') }}">Bỏ lọc</a>
            @endif
        </form>
        {{-- Chrome khôi phục giá trị form khi bấm Back làm bộ lọc lệch danh sách: trả form về giá trị server render. --}}

        @if ($movements->isEmpty())
            <div class="empty" data-testid="movements-empty">
                @if ($movements->currentPage() > 1)
                    <p>Trang này không có dữ liệu.</p>
                    <p><a href="{{ $movements->url(1) }}">Về trang 1</a></p>
                @elseif ($hasFilter)
                    <p>Không có biến động phù hợp bộ lọc.</p>
                @else
                    <p>Chưa có biến động kho.</p>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table data-testid="movements-table">
                    <thead>
                        <tr>
                            <th scope="col">Thời gian</th>
                            <th scope="col">Lô và sản phẩm</th>
                            <th scope="col">Loại và ghi chú</th>
                            <th scope="col" class="num">Số lượng</th>
                            <th scope="col" class="num">Còn sau</th>
                            <th scope="col">Đơn</th>
                            <th scope="col">Người thực hiện</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($movements as $movement)
                            <tr>
                                <td class="nowrap">{{ $movement->created_at->format('d/m/Y H:i') }}</td>
                                <td><a href="{{ route('admin.batches.show', [$movement->batch_id, 'list' => 'admin.stock-movements.index']) }}">{{ $movement->batch->batch_code }}</a><small>{{ $movement->batch->product->name_vi }}</small></td>
                                <td>{{ $movement->type->label() }}@if ($movement->note)<small>{{ $movement->note }}</small>@endif</td>
                                <td class="num">{{ $movement->quantity }}</td>
                                <td class="num">{{ $movement->available_after }}</td>
                                <td class="nowrap">
                                    @if ($movement->order)
                                        <a href="{{ route('admin.orders.show', [$movement->order_id, 'list' => 'admin.stock-movements.index']) }}">{{ $movement->order->code }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>{{ $movement->user?->name ?? 'Hệ thống' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @include('admin._pager', ['page' => $movements])
    </div>
</div>
@endsection
