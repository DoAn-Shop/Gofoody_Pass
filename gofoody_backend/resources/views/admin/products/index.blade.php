{{-- Danh sách sản phẩm: mới nhất trước, 20 SP/trang, lọc từ khóa/SKU, danh mục, trạng thái. --}}
@extends('admin.layout')

@section('title', 'Sản phẩm')

@php
    $hasFilter = filled($filters['q'] ?? null) || filled($filters['category_id'] ?? null) || filled($filters['status'] ?? null);
@endphp

@push('head')
{{-- Tên sản phẩm dài xuống dòng thay vì kéo bảng cuộn ngang. --}}
<style>[data-testid=products-table] td:nth-child(3) { white-space: normal; min-width: 12rem; }</style>
@endpush

@section('content')
<div class="card">
    <h1>Sản phẩm</h1>

    @if ($errors->hasAny(['q', 'category_id', 'status', 'page']))
        <div class="flash flash-error" role="alert" data-testid="filter-error">
            @foreach (['q', 'category_id', 'status', 'page'] as $field)
                @error($field)<p>{{ $message }}</p>@enderror
            @endforeach
        </div>
    @endif

    @can('admin')
        <p><a href="{{ route('admin.products.create') }}" class="btn" data-testid="product-create-link">+ Thêm sản phẩm</a></p>
    @endcan

    <form method="GET" action="{{ route('admin.products.index') }}" class="filter" data-testid="product-filter" data-reset-on-show>
        <div>
            <label for="q">Từ khóa hoặc SKU</label>
            <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100">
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
        <div class="table-wrap">
            <table data-testid="products-table">
                <thead>
                    <tr>
                        <th scope="col">Ảnh</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Tên</th>
                        <th scope="col">Danh mục</th>
                        <th scope="col" class="num">Giá</th>
                        <th scope="col" class="num">Có thể bán</th>
                        <th scope="col">Đánh giá</th>
                        <th scope="col">Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr>
                            <td>
                                @if ($product->images->first())
                                    <img class="thumb" src="{{ $product->images->first()->url }}" alt="" loading="lazy">
                                @else
                                    <span class="muted">Chưa có</span>
                                @endif
                            </td>
                            <td>{{ $product->sku }}</td>
                            <td><a href="{{ route('admin.products.show', $product->id) }}">{{ $product->name_vi }}</a></td>
                            <td>{{ $product->category?->name_vi ?? '—' }}{{ $product->category?->trashed() ? ' (đã xóa)' : ($product->category?->is_active === false ? ' (đang ẩn)' : '') }}</td>
                            <td class="num">{{ \App\Support\Money::vnd($product->current_price) }}</td>
                            <td class="num">{{ (int) $product->stock }} {{ $product->unit?->name_vi }}</td>
                            {{-- Làm tròn 0,5 sao như ratingHalfSteps() của app (4,2 → 4; 4,3 → 4,5). --}}
                            @php $halfSteps = $product->review_count > 0 ? (int) round(min(max((float) $product->avg_rating, 0), 5) * 2) : 0; @endphp
                            <td class="rating-cell" data-testid="product-rating">
                                <span class="stars" role="img" aria-label="{{ $product->review_count > 0 ? 'Đánh giá '.number_format($product->avg_rating, 1, ',', '.').' trên 5 sao, '.$product->review_count.' lượt' : 'Chưa có đánh giá' }}"><span aria-hidden="true">★★★★★</span><span class="stars-on" style="width: {{ $halfSteps * 10 }}%;" aria-hidden="true">★★★★★</span></span>
                                <small>{{ $product->review_count > 0 ? number_format($product->avg_rating, 1, ',', '.').' · '.$product->review_count.' lượt' : 'Chưa có' }}</small>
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
@endsection
