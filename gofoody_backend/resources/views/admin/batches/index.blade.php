{{-- Danh sách lô: HSD gần nhất trước, 20 lô/trang, lọc sản phẩm/trạng thái/hạn sử dụng. --}}
@extends('admin.layout')

@section('title', 'Lô hàng')

@php
    $hasFilter = filled($filters['product_id'] ?? null) || filled($filters['status'] ?? null) || filled($filters['expiry'] ?? null);
@endphp

@section('content')
<div class="card">
    <h1>Lô hàng</h1>

    @if ($errors->hasAny(['product_id', 'status', 'expiry', 'page']))
        <div class="flash flash-error" role="alert" data-testid="filter-error">
            @foreach (['product_id', 'status', 'expiry', 'page'] as $field)
                @error($field)<p>{{ $message }}</p>@enderror
            @endforeach
        </div>
    @endif

    <p><a href="{{ route('admin.batches.create') }}" class="btn" data-testid="batch-create-link">+ Nhập lô mới</a></p>

    <form method="GET" action="{{ route('admin.batches.index') }}" class="filter" data-testid="batch-filter" data-reset-on-show>
        <div>
            <label for="product_id">Sản phẩm</label>
            <select id="product_id" name="product_id">
                <option value="">Tất cả</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected((string) ($filters['product_id'] ?? '') === (string) $product->id)>{{ $product->name_vi }} ({{ $product->sku }}){{ $product->trashed() ? ' – đã xóa' : '' }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="status">Trạng thái</label>
            <select id="status" name="status">
                <option value="">Tất cả</option>
                @foreach (array_filter(\App\Enums\BatchStatus::cases(), fn ($c) => $c !== \App\Enums\BatchStatus::Archived) as $case)
                    <option value="{{ $case->value }}" @selected(($filters['status'] ?? null) === $case->value)>{{ $case->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="expiry">Hạn sử dụng</label>
            <select id="expiry" name="expiry">
                <option value="">Tất cả</option>
                <option value="soon" @selected(($filters['expiry'] ?? null) === 'soon')>Sắp hết hạn (≤ {{ $warningDays }} ngày)</option>
                <option value="expired" @selected(($filters['expiry'] ?? null) === 'expired')>Đã hết hạn</option>
            </select>
        </div>
        <button type="submit">Lọc</button>
        @if ($hasFilter)
            <a href="{{ route('admin.batches.index') }}">Bỏ lọc</a>
        @endif
    </form>
    {{-- Chrome khôi phục giá trị form khi bấm Back làm dropdown lệch danh sách: trả form về giá trị server render. --}}

    @if ($batches->isEmpty())
        <div class="empty" data-testid="batches-empty">
            @if ($batches->currentPage() > 1)
                <p>Trang này không có lô.</p>
                <p><a href="{{ $batches->url(1) }}">Về trang 1</a></p>
            @elseif ($hasFilter)
                <p>Không có lô phù hợp bộ lọc.</p>
            @else
                <p>Chưa có lô hàng.</p>
            @endif
        </div>
    @else
        <div class="table-wrap">
            <table data-testid="batches-table">
                <thead>
                    <tr>
                        <th scope="col">Mã lô</th>
                        <th scope="col">Sản phẩm</th>
                        <th scope="col">HSD</th>
                        <th scope="col" class="num">Nhập</th>
                        <th scope="col" class="num">Còn</th>
                        <th scope="col" class="num">Đang giữ</th>
                        <th scope="col" class="num">Đã bán</th>
                        <th scope="col">Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($batches as $batch)
                        <tr>
                            <td><a href="{{ route('admin.batches.show', $batch->id) }}">{{ $batch->batch_code }}</a></td>
                            <td>{{ $batch->product->name_vi }}{{ $batch->product->trashed() ? ' (đã xóa)' : ($batch->product->is_active ? '' : ' (đang ẩn)') }}</td>
                            <td>{{ $batch->exp_date->format('d/m/Y') }}</td>
                            <td class="num">{{ $batch->quantity_imported }}</td>
                            <td class="num">{{ $batch->quantity_available }}</td>
                            <td class="num">{{ $batch->quantity_reserved }}</td>
                            <td class="num">{{ $batch->quantity_sold }}</td>
                            <td>@include('admin.batches._status')</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @include('admin._pager', ['page' => $batches])
</div>
@endsection
