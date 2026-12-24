@extends('admin.layout')

@section('title', 'Lô hàng')

@php
    $hasFilter = filled($filters['product_id'] ?? null) || filled($filters['status'] ?? null) || filled($filters['expiry'] ?? null);
    $bulk = auth()->user()->can('admin') && $batches->isNotEmpty();
@endphp

@section('content')
<div class="page">
    @include('admin._list-head', ['title' => 'Lô hàng', 'count' => $batches->total(), 'unit' => 'lô',
        'create' => [route('admin.batches.create'), 'Nhập lô mới', 'batch-create-link']])
    @include('admin._filter-error', ['fields' => ['product_id', 'status', 'expiry', 'page']])
    @include('admin._bulk-result')
    <div class="card list-card">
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
            @if ($bulk)
                @include('admin._bulk', [
                    'action' => route('admin.batches.bulk-archive'), 'busy' => 'Đang lưu trữ…', 'unit' => 'lô', 'open' => 'Lưu trữ lô đã chọn', 'confirm' => 'Xác nhận lưu trữ',
                    'title' => 'Lưu trữ lô đã chọn', 'disposal' => true,
                    'notes' => ['Lô còn hạn mà còn hàng, lô đang giữ hàng hoặc thuộc đơn chưa hoàn tất sẽ được giữ lại kèm lý do.', 'Lô đã lưu trữ không khôi phục được.'],
                ])
            @endif
            <div class="table-wrap">
                <table data-testid="batches-table">
                    <thead>
                        <tr>
                            @includeWhen($bulk, 'admin._bulk-all')
                            <th scope="col">Lô và sản phẩm</th>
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
                                @if ($bulk)

                                    @php
                                        $disposal = $batch->isExpired() ? $batch->quantity_available : 0;
                                        $name = $batch->batch_code.' – '.$batch->product->name_vi;
                                    @endphp
                                    <td class="cell-check"><label class="check"><input type="checkbox" form="bulk" name="batches[{{ $batch->id }}]" value="{{ $batch->quantity_available }}" data-bulk-label="{{ $name }}{{ $disposal > 0 ? ': giảm tồn '.$disposal : ($batch->quantity_available > 0 ? ': còn hạn, còn '.$batch->quantity_available.' (sẽ được giữ lại)' : '') }}" data-bulk-disposal="{{ $disposal }}" aria-label="Chọn {{ $name }}"></label></td>
                                @endif
                                <td><a href="{{ route('admin.batches.show', $batch->id) }}">{{ $batch->batch_code }}</a><small>{{ $batch->product->name_vi }}{{ $batch->product->trashed() ? ' (đã xóa)' : ($batch->product->is_active ? '' : ' (đang ẩn)') }}</small></td>
                                <td class="nowrap">{{ $batch->exp_date->format('d/m/Y') }}</td>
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
</div>
@endsection
