{{-- Lịch sử kho chỉ đọc: mới nhất trước, 20 dòng/trang, tìm mã lô/mã đơn, lọc loại, lọc theo lô (từ trang chi tiết lô). --}}
@extends('admin.layout')

@section('title', 'Lịch sử kho')

@php
    $hasFilter = filled($filters['q'] ?? null) || filled($filters['type'] ?? null) || filled($filters['batch_id'] ?? null);
@endphp

@section('content')
<div class="card">
    <h1>Lịch sử kho</h1>

    @if ($errors->hasAny(['q', 'type', 'batch_id', 'page']))
        <div class="flash flash-error" role="alert" data-testid="filter-error">
            @foreach (['q', 'type', 'batch_id', 'page'] as $field)
                @error($field)<p>{{ $message }}</p>@enderror
            @endforeach
        </div>
    @endif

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
                        <th scope="col">Lô</th>
                        <th scope="col">Sản phẩm</th>
                        <th scope="col">Loại</th>
                        <th scope="col" class="num">Số lượng</th>
                        <th scope="col" class="num">Còn sau</th>
                        <th scope="col">Đơn</th>
                        <th scope="col">Người thực hiện</th>
                        <th scope="col">Ghi chú</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($movements as $movement)
                        <tr>
                            <td>{{ $movement->created_at->format('d/m/Y H:i') }}</td>
                            <td><a href="{{ route('admin.batches.show', $movement->batch_id) }}">{{ $movement->batch->batch_code }}</a></td>
                            <td>{{ $movement->batch->product->name_vi }}</td>
                            <td>{{ $movement->type->label() }}</td>
                            <td class="num">{{ $movement->quantity }}</td>
                            <td class="num">{{ $movement->available_after }}</td>
                            <td>
                                @if ($movement->order)
                                    <a href="{{ route('admin.orders.show', $movement->order_id) }}">{{ $movement->order->code }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $movement->user?->name ?? 'Hệ thống' }}</td>
                            <td style="white-space: normal; min-width: 160px;">{{ $movement->note ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @include('admin._pager', ['page' => $movements])
</div>
@endsection
