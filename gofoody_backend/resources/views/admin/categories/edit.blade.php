@extends('admin.layout')

@section('title', 'Sửa '.$category->name_vi)

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.categories.index'])</p>
            <h1>Sửa danh mục {{ $category->name_vi }}</h1>
            @include('admin.categories._status')
        </div>
    </div>
    <form method="POST" action="{{ route('admin.categories.update', $category->id) }}" enctype="multipart/form-data" data-testid="category-edit-form" data-once data-busy-label="Đang lưu…">
        @csrf
        @method('PUT')
        <div class="cols cols-form">
            @include('admin.categories._form')
            @include('admin.categories._image')
        </div>
        @include('admin._save-bar', ['submit' => 'Lưu thay đổi', 'cancel' => \App\Support\AdminList::url('admin.categories.index')])
    </form>
</div>
@endsection
