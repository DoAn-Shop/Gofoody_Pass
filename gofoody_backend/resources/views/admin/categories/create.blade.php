{{-- Thêm danh mục. Danh mục mới luôn ẩn; lưu xong chuyển sang trang sửa để thêm ảnh. --}}
@extends('admin.layout')

@section('title', 'Thêm danh mục')

@section('content')
<p class="back"><a href="{{ route('admin.categories.index') }}">Quay lại danh sách danh mục</a></p>

<div class="card form-card">
    <h1>Thêm danh mục</h1>
    <p class="muted">Danh mục mới ở trạng thái ẩn. Sau khi lưu, bạn thêm ảnh ở trang sửa rồi bấm Hiện ở danh sách.</p>
    <form method="POST" action="{{ route('admin.categories.store') }}" data-testid="category-create-form" data-once>
        @csrf
        @include('admin.categories._form', ['category' => null])
        <div class="actions">
            <button type="submit">Lưu danh mục</button>
        </div>
    </form>
</div>
@endsection
