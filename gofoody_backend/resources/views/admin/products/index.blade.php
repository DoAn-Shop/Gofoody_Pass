@extends('admin.layout')

@section('title', 'Sản phẩm')

@php
    $hasFilter = filled($filters['q'] ?? null) || filled($filters['category_id'] ?? null) || filled($filters['status'] ?? null);

    $bulk = auth()->user()->can('admin') && ($filters['status'] ?? null) !== 'deleted' && $products->isNotEmpty();
    $bulkHide = $bulk && ($filters['status'] ?? null) !== 'hidden';
@endphp

@section('content')
<div class="page">
    @include('admin._list-head', ['title' => 'Sản phẩm', 'count' => $products->total(), 'unit' => 'sản phẩm',
        'create' => auth()->user()->can('admin') ? [route('admin.products.create'), 'Thêm sản phẩm', 'product-create-link'] : null])
    @include('admin._filter-error', ['fields' => ['q', 'category_id', 'status', 'page']])
    @include('admin._bulk-result')
    <div class="card list-card">
        <form method="GET" action="{{ route('admin.products.index') }}" class="filter" data-testid="product-filter" data-reset-on-show>
            <div>
                <label for="q">Từ khóa hoặc SKU</label>
                <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Nhập tên hoặc SKU">
            </div>
            <div>
                <label for="category_id">Danh mục</label>
                <select id="category_id" name="category_id">
                    <option value="">Tất cả</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>{{ $category->name_vi }}{{ $category->trashed() ? ' – đã xóa' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="status">Trạng thái</label>
                <select id="status" name="status">
                    <option value="">Đang bán và đang ẩn</option>
                    <option value="active" @selected(($filters['status'] ?? null) === 'active')>Đang bán</option>
                    <option value="hidden" @selected(($filters['status'] ?? null) === 'hidden')>Đang ẩn</option>
                    <option value="deleted" @selected(($filters['status'] ?? null) === 'deleted')>Đã xóa</option>
                </select>
            </div>
            <button type="submit">Lọc</button>
            @if ($hasFilter)
                <a href="{{ route('admin.products.index') }}">Bỏ lọc</a>
            @endif
        </form>
        {{-- Chrome khôi phục giá trị form khi bấm Back làm dropdown lệch danh sách: trả form về giá trị server render. --}}

        @if ($products->isEmpty())
            <div class="empty" data-testid="products-empty">
                @if ($products->currentPage() > 1)
                    <p>Trang này không có sản phẩm.</p>
                    <p><a href="{{ $products->url(1) }}">Về trang 1</a></p>
                @elseif ($hasFilter)
                    <p>Không có sản phẩm phù hợp bộ lọc.</p>
                @else
                    <p>Chưa có sản phẩm.</p>
                @endif
            </div>
        @else
            @if ($bulk)
                @include('admin._bulk', [
                    'action' => route('admin.products.bulk-destroy'), 'busy' => 'Đang xóa…', 'unit' => 'sản phẩm', 'open' => 'Xóa đã chọn', 'confirm' => 'Xác nhận xóa',
                    'title' => 'Xóa sản phẩm đã chọn', 'disposal' => false, 'hide' => $bulkHide,
                    'notes' => ['Khi xóa, sản phẩm còn hàng trong kho hoặc đang giữ cho đơn sẽ được giữ lại kèm lý do.', 'Đơn cũ vẫn giữ nguyên thông tin; có thể khôi phục sau.'],
                ])
                @includeWhen($bulkHide, 'admin.products._bulk-hide')
            @endif
            <div class="table-wrap">
                <table data-testid="products-table">
                    <thead>
                        <tr>
                            @includeWhen($bulk, 'admin._bulk-all')
                            <th scope="col">Sản phẩm</th>
                            <th scope="col" class="col-category">Danh mục</th>
                            <th scope="col" class="num">Giá</th>
                            <th scope="col" class="num">Có thể bán</th>
                            <th scope="col">Đánh giá</th>
                            <th scope="col">Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            <tr>
                                @if ($bulk)
                                    <td class="cell-check"><label class="check"><input type="checkbox" form="bulk" name="ids[]" value="{{ $product->id }}" data-bulk-label="{{ $product->sku }} – {{ $product->name_vi }}" aria-label="Chọn {{ $product->sku }} – {{ $product->name_vi }}"></label></td>
                                @endif
                                <td>
                                    <div class="cell-media">
                                        @include('admin._thumb', ['url' => $product->images->first()?->url])
                                        <div><a href="{{ route('admin.products.show', $product->id) }}">{{ $product->name_vi }}</a><small>{{ $product->sku }}</small></div>
                                    </div>
                                </td>
                                <td>{{ $product->category?->name_vi ?? '—' }}{{ $product->category?->trashed() ? ' (đã xóa)' : ($product->category?->is_active === false ? ' (đang ẩn)' : '') }}</td>
                                <td class="num">{{ \App\Support\Money::vnd($product->current_price) }}</td>
                                <td class="num">{{ (int) $product->stock }} {{ $product->unit?->name_vi }}</td>

                                @php $halfSteps = $product->review_count > 0 ? (int) round(min(max((float) $product->avg_rating, 0), 5) * 2) : 0; @endphp
                                <td class="rating-cell" data-testid="product-rating">
                                    <span class="stars" role="img" aria-label="{{ $product->review_count > 0 ? 'Đánh giá '.number_format($product->avg_rating, 1, ',', '.').' trên 5 sao, '.$product->review_count.' lượt' : 'Chưa có đánh giá' }}"><span aria-hidden="true">★★★★★</span><span class="stars-on" style="width: {{ $halfSteps * 10 }}%;" aria-hidden="true">★★★★★</span></span>
                                    <small class="nowrap">{{ $product->review_count > 0 ? number_format($product->avg_rating, 1, ',', '.').' · '.$product->review_count.' lượt' : 'Chưa có' }}</small>
                                </td>
                                <td>@include('admin.products._status')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @include('admin._pager', ['page' => $products])
    </div>
</div>
@endsection
