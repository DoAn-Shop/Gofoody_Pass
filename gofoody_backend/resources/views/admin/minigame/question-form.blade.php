{{-- Thêm/sửa câu hỏi quiz: 4 phương án, chọn 1 đáp án đúng. --}}
@extends('admin.layout')

@section('title', ($question->exists ? 'Sửa' : 'Thêm').' câu hỏi')

@php $options = old('options', $question->options ?? ['', '', '', '']); @endphp

@section('content')
<p class="back"><a href="{{ route('admin.minigame.questions') }}">Quay lại câu hỏi quiz</a></p>
<section class="card form-card">
    <h1>{{ $question->exists ? 'Sửa' : 'Thêm' }} câu hỏi</h1>
    @include('admin.minigame._errors')
    <form method="POST" action="{{ $question->exists ? route('admin.minigame.questions.update', $question->id) : route('admin.minigame.questions.store') }}" data-testid="question-form">
        @csrf
        @if ($question->exists)
            @method('PUT')
        @endif
        <label for="question">Câu hỏi</label>
        <input type="text" id="question" name="question" maxlength="255" required value="{{ old('question', $question->question) }}">
        <fieldset style="border:0;padding:0;margin:12px 0 0">
            <legend>Phương án (chọn đáp án đúng)</legend>
            @for ($i = 0; $i < 4; $i++)
                <div class="actions" style="margin:8px 0 0;align-items:center">
                    <input type="radio" name="correct_index" value="{{ $i }}" @checked((int) old('correct_index', $question->correct_index) === $i) aria-label="Đáp án đúng là phương án {{ $i + 1 }}">
                    <input type="text" name="options[]" maxlength="100" required value="{{ $options[$i] ?? '' }}" aria-label="Phương án {{ $i + 1 }}" style="flex:1">
                </div>
            @endfor
        </fieldset>
        <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $question->is_active))> Đang bật</label>
        <div class="actions"><button type="submit">Lưu</button></div>
    </form>
</section>
@endsection
