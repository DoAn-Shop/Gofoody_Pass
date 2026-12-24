@extends('admin.layout')

@section('title', 'Thêm danh mục')

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.categories.index'])</p>
            <div>
                <h1>Thêm danh mục</h1>
                <p>Danh mục mới ở trạng thái ẩn. Sau khi lưu, bạn thêm ảnh ở trang sửa rồi bấm Hiện ở danh sách.</p>
            </div>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.categories.store') }}" data-testid="category-create-form" data-once>
        @csrf
        @include('admin.categories._form', ['category' => null])
        @include('admin._save-bar', ['submit' => 'Lưu danh mục', 'cancel' => \App\Support\AdminList::url('admin.categories.index')])
    </form>
</div>
@endsection
