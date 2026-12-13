{{-- Sửa danh mục và ảnh. Ẩn/hiện, xóa, khôi phục nằm ở danh sách. --}}
@extends('admin.layout')

@section('title', 'Sửa '.$category->name_vi)

@section('content')
<p class="back"><a href="{{ route('admin.categories.index') }}">Quay lại danh sách danh mục</a></p>

<section class="card form-card" style="margin-bottom: 20px;">
    <h1>Sửa danh mục {{ $category->name_vi }}</h1>
    <p>@include('admin.categories._status')</p>
    <form method="POST" action="{{ route('admin.categories.update', $category->id) }}" data-testid="category-edit-form" data-once>
        @csrf
        @method('PUT')
        @include('admin.categories._form')
        <div class="actions">
            <button type="submit">Lưu thay đổi</button>
        </div>
    </form>
</section>

@include('admin.categories._image')
@endsection
