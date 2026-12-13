{{-- Danh sách danh mục: theo thứ tự hiển thị, 20 dòng/trang, lọc từ khóa, trạng thái. --}}
@extends('admin.layout')

@section('title', 'Danh mục')

@php
    $hasFilter = filled($filters['q'] ?? null) || filled($filters['status'] ?? null);
@endphp

@section('content')
<div class="card">
    <h1>Danh mục</h1>

    @if ($errors->hasAny(['q', 'status', 'page']))
        <div class="flash flash-error" role="alert" data-testid="filter-error">
            @foreach (['q', 'status', 'page'] as $field)
                @error($field)<p>{{ $message }}</p>@enderror
            @endforeach
        </div>
    @endif

    <p><a href="{{ route('admin.categories.create') }}" class="btn" data-testid="category-create-link">+ Thêm danh mục</a></p>

    <form method="GET" action="{{ route('admin.categories.index') }}" class="filter" data-testid="category-filter" data-reset-on-show>
        <div>
            <label for="q">Từ khóa</label>
            <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100">
        </div>
        <div>
            <label for="status">Trạng thái</label>
            <select id="status" name="status">
                <option value="">Đang hiển thị và đang ẩn</option>
                <option value="active" @selected(($filters['status'] ?? null) === 'active')>Đang hiển thị</option>
                <option value="hidden" @selected(($filters['status'] ?? null) === 'hidden')>Đang ẩn</option>
                <option value="deleted" @selected(($filters['status'] ?? null) === 'deleted')>Đã xóa</option>
            </select>
        </div>
        <button type="submit">Lọc</button>
        @if ($hasFilter)
            <a href="{{ route('admin.categories.index') }}">Bỏ lọc</a>
        @endif
    </form>
    {{-- Chrome khôi phục giá trị form khi bấm Back làm dropdown lệch danh sách: trả form về giá trị server render. --}}

    @if ($categories->isEmpty())
        <div class="empty" data-testid="categories-empty">
            @if ($categories->currentPage() > 1)
                <p>Trang này không có danh mục.</p>
                <p><a href="{{ $categories->url(1) }}">Về trang 1</a></p>
            @elseif ($hasFilter)
                <p>Không có danh mục phù hợp bộ lọc.</p>
            @else
                <p>Chưa có danh mục.</p>
            @endif
        </div>
    @else
        <div class="table-wrap">
            <table data-testid="categories-table">
                <thead>
                    <tr>
                        <th scope="col">Ảnh</th>
                        <th scope="col">Tên</th>
                        <th scope="col" class="num">Thứ tự</th>
                        <th scope="col" class="num">Sản phẩm</th>
                        <th scope="col">Trạng thái</th>
                        <th scope="col">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categories as $category)
                        <tr>
                            <td>
                                @if ($category->image_url)
                                    <img class="thumb" src="{{ $category->image_url }}" alt="" loading="lazy">
                                @else
                                    <span class="muted">Chưa có</span>
                                @endif
                            </td>
                            <td>
                                @if ($category->trashed())
                                    {{ $category->name_vi }}
                                @else
                                    <a href="{{ route('admin.categories.edit', $category->id) }}">{{ $category->name_vi }}</a>
                                @endif
                                @if ($category->name_en)
                                    <br><span class="muted">{{ $category->name_en }}</span>
                                @endif
                            </td>
                            <td class="num">{{ $category->sort_order }}</td>
                            <td class="num"><a href="{{ route('admin.products.index', ['category_id' => $category->id]) }}" aria-label="Xem {{ $category->products_count }} sản phẩm của {{ $category->name_vi }}, {{ $category->active_products_count }} đang bán">{{ $category->products_count }} ({{ $category->active_products_count }} đang bán)</a></td>
                            <td>@include('admin.categories._status')</td>
                            <td>
                                <div class="actions" style="margin: 0; flex-wrap: nowrap;">
                                    @if ($category->trashed())
                                        <form method="POST" action="{{ route('admin.categories.restore', $category->id) }}" data-testid="category-restore-form" onsubmit="return confirm('Khôi phục danh mục này? Danh mục sẽ ở trạng thái ẩn.')">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="outline" aria-label="Khôi phục {{ $category->name_vi }}">Khôi phục</button>
                                        </form>
                                    @else
                                        <a href="{{ route('admin.categories.edit', $category->id) }}" class="btn-outline" aria-label="Sửa {{ $category->name_vi }}">Sửa</a>
                                        <form method="POST" action="{{ route('admin.categories.visibility', $category->id) }}" data-testid="category-visibility-form" @if ($category->is_active) onsubmit="return confirm('Ẩn danh mục này? Sản phẩm trong danh mục sẽ không hiển thị trên app cho tới khi hiện lại.')" @endif>
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_active" value="{{ $category->is_active ? 0 : 1 }}">
                                            <button type="submit" class="outline" aria-label="{{ $category->is_active ? 'Ẩn' : 'Hiện' }} {{ $category->name_vi }}">{{ $category->is_active ? 'Ẩn' : 'Hiện' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.categories.destroy', $category->id) }}" data-testid="category-delete-form" onsubmit="return confirm('Xóa danh mục này? Bạn có thể khôi phục ở bộ lọc Đã xóa.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="outline danger" aria-label="Xóa {{ $category->name_vi }}">Xóa</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @include('admin._pager', ['page' => $categories])
</div>
@endsection
