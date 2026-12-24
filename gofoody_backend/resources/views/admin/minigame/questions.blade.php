@extends('admin.layout')

@section('title', 'Câu hỏi quiz')

@section('content')
<div class="page">
    <p class="back"><a href="{{ route('admin.minigame.index') }}">Quay lại Minigame</a></p>
    @include('admin._list-head', ['title' => 'Câu hỏi "Thử tài đầu bếp"', 'count' => $questions->total(), 'unit' => 'câu hỏi',
        'create' => [route('admin.minigame.questions.create'), 'Thêm câu hỏi', 'question-create-link']])
    @include('admin.minigame._errors')
    <div class="card list-card">
        @if ($questions->isEmpty())
            <div class="empty" data-testid="questions-empty"><p>Chưa có câu hỏi. Cần ít nhất {{ \App\Services\Minigame\IngredientQuizService::QUESTION_COUNT }} câu đang bật để mở trò.</p></div>
        @else
            <div class="table-wrap">
                <table class="wrap-text" data-testid="questions-table">
                    <thead><tr><th scope="col">Câu hỏi</th><th scope="col">Đáp án đúng</th><th scope="col">Trạng thái</th><th scope="col">Thao tác</th></tr></thead>
                    <tbody>
                        @foreach ($questions as $q)
                            <tr>
                                <td>{{ $q->question }}</td>
                                <td>{{ $q->options[$q->correct_index] ?? '' }}</td>
                                <td>@if ($q->is_active)<span class="pill">Bật</span>@else<span class="pill pill-muted">Tắt</span>@endif</td>
                                <td>
                                    <div class="actions">
                                        <a class="btn-outline" href="{{ route('admin.minigame.questions.edit', $q->id) }}">Sửa</a>
                                        <form method="POST" action="{{ route('admin.minigame.questions.destroy', $q->id) }}" onsubmit="return confirm('Xóa câu hỏi này?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="outline danger">Xóa</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @include('admin._pager', ['page' => $questions])
    </div>
</div>
@endsection
