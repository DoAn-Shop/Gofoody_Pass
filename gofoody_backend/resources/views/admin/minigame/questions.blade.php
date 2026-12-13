{{-- Ngân hàng câu hỏi "Thử tài đầu bếp". Xóa an toàn vì lượt đã chơi giữ ảnh chụp câu hỏi. --}}
@extends('admin.layout')

@section('title', 'Câu hỏi quiz')

@section('content')
<p class="back"><a href="{{ route('admin.minigame.index') }}">Quay lại Minigame</a></p>
<div class="card">
    <h1>Câu hỏi "Thử tài đầu bếp"</h1>
    @include('admin.minigame._errors')
    <p><a class="btn" href="{{ route('admin.minigame.questions.create') }}">+ Thêm câu hỏi</a></p>
    @if ($questions->isEmpty())
        <div class="empty" data-testid="questions-empty"><p>Chưa có câu hỏi. Cần ít nhất {{ \App\Services\Minigame\IngredientQuizService::QUESTION_COUNT }} câu đang bật để mở trò.</p></div>
    @else
        <div class="table-wrap">
            <table data-testid="questions-table">
                <thead><tr><th scope="col">Câu hỏi</th><th scope="col">Đáp án đúng</th><th scope="col">Trạng thái</th><th scope="col">Thao tác</th></tr></thead>
                <tbody>
                    @foreach ($questions as $q)
                        <tr>
                            <td style="white-space:normal">{{ $q->question }}</td>
                            <td style="white-space:normal">{{ $q->options[$q->correct_index] ?? '' }}</td>
                            <td>@if ($q->is_active)<span class="pill">Bật</span>@else<span class="pill pill-muted">Tắt</span>@endif</td>
                            <td>
                                <div class="actions" style="margin:0">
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
@endsection
