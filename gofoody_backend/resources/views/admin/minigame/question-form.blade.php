@extends('admin.layout')

@section('title', ($question->exists ? 'Sửa' : 'Thêm').' câu hỏi')

@php $options = old('options', $question->options ?? ['', '', '', '']); @endphp

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.minigame.questions'])</p>
            <h1>{{ $question->exists ? 'Sửa' : 'Thêm' }} câu hỏi</h1>
        </div>
    </div>
    @include('admin.minigame._errors')
    <form method="POST" action="{{ $question->exists ? route('admin.minigame.questions.update', $question->id) : route('admin.minigame.questions.store') }}" data-testid="question-form">
        @csrf
        @if ($question->exists)
            @method('PUT')
        @endif
        <div class="cols cols-even">
            <div>
                <section class="card">
                    <h2>Nội dung</h2>
                    <label for="question">Câu hỏi</label>
                    <input type="text" id="question" name="question" maxlength="255" required value="{{ old('question', $question->question) }}">
                    <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $question->is_active))> Đang bật</label>
                </section>
            </div>
            <div>
                <fieldset class="card">
                    <legend><h2>Phương án (chọn đáp án đúng)</h2></legend>
                    @for ($i = 0; $i < 4; $i++)
                        <div class="actions" style="margin:8px 0 0;align-items:center">
                            <label class="check"><input type="radio" name="correct_index" value="{{ $i }}" @checked((int) old('correct_index', $question->correct_index) === $i) aria-label="Đáp án đúng là phương án {{ $i + 1 }}"></label>
                            <input type="text" name="options[]" maxlength="100" required value="{{ $options[$i] ?? '' }}" aria-label="Phương án {{ $i + 1 }}" style="flex:1">
                        </div>
                    @endfor
                </fieldset>
            </div>
        </div>
        @include('admin._save-bar', ['submit' => 'Lưu', 'cancel' => \App\Support\AdminList::url('admin.minigame.questions')])
    </form>
</div>
@endsection
