{{-- Bài cộng đồng (staff + admin): mới nhất trước, 20 dòng/trang, lọc theo trạng thái. --}}
@extends('admin.layout')

@section('title', 'Cộng đồng')

@section('content')
<div class="card">
    <h1>Bài cộng đồng</h1>

    @error('post')
        <div class="flash flash-error" role="alert" data-testid="action-error"><p>{{ $message }}</p></div>
    @enderror

    <form method="GET" action="{{ route('admin.posts.index') }}" class="filter" data-testid="post-filter">
        <div>
            <label for="status">Trạng thái</label>
            <select id="status" name="status">
                <option value="">Tất cả</option>
                @foreach (\App\Enums\PostStatus::cases() as $case)
                    <option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit">Lọc</button>
        @if ($status)
            <a href="{{ route('admin.posts.index') }}">Bỏ lọc</a>
        @endif
    </form>

    @if ($posts->isEmpty())
        <div class="empty" data-testid="post-empty">
            @if ($posts->currentPage() > 1)
                <p>Trang này không có bài.</p>
                <p><a href="{{ $posts->url(1) }}">Về trang 1</a></p>
            @elseif ($status)
                <p>Không có bài phù hợp bộ lọc.</p>
            @else
                <p>Chưa có bài cộng đồng.</p>
            @endif
        </div>
    @else
        <div class="table-wrap">
            <table data-testid="post-table">
                <thead>
                    <tr>
                        <th scope="col">Mã</th>
                        <th scope="col">Tiêu đề</th>
                        <th scope="col">Tác giả</th>
                        <th scope="col">Trạng thái</th>
                        <th scope="col">Báo cáo chờ</th>
                        <th scope="col">Thời gian tạo</th>
                        <th scope="col">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($posts as $post)
                        <tr data-testid="post-row-{{ $post->id }}">
                            <td>#{{ $post->id }}</td>
                            <td style="overflow-wrap: anywhere;">{{ $post->title }}</td>
                            <td>{{ $post->user?->name ?? '—' }}</td>
                            <td>@include('admin._status-pill', ['status' => $post->status])</td>
                            <td>{{ $post->pending_report_count }}</td>
                            <td>{{ $post->created_at->format('d/m/Y H:i') }}</td>
                            <td><a href="{{ route('admin.posts.show', $post->id) }}">Xem</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @include('admin._pager', ['page' => $posts])
</div>
@endsection
