@extends('admin.layout')

@section('title', 'Báo cáo cộng đồng')

@php use App\Enums\PostReportStatus; @endphp

@section('content')
<div class="page">
    @include('admin._list-head', ['title' => 'Báo cáo cộng đồng', 'count' => $reports->total(), 'unit' => 'báo cáo'])
    @include('admin._filter-error', ['fields' => ['status', 'target', 'page']])
    @error('report')
        <div class="flash flash-error" role="alert" data-testid="action-error"><p>{{ $message }}</p></div>
    @enderror
    <div class="card list-card">
        <form method="GET" action="{{ route('admin.post-reports.index') }}" class="filter" data-testid="report-filter">
            <div>
                <label for="status">Trạng thái</label>
                <select id="status" name="status">
                    <option value="">Tất cả</option>
                    @foreach (PostReportStatus::cases() as $case)
                        <option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="target">Loại</label>
                <select id="target" name="target">
                    <option value="">Tất cả</option>
                    <option value="post" @selected($target === 'post')>Bài</option>
                    <option value="comment" @selected($target === 'comment')>Bình luận</option>
                </select>
            </div>
            <button type="submit">Lọc</button>
            @if ($status || $target)
                <a href="{{ route('admin.post-reports.index') }}">Bỏ lọc</a>
            @endif
        </form>

        @if ($reports->isEmpty())
            <div class="empty" data-testid="report-empty">
                @if ($reports->currentPage() > 1)
                    <p>Trang này không có báo cáo.</p>
                    <p><a href="{{ $reports->url(1) }}">Về trang 1</a></p>
                @elseif ($status || $target)
                    <p>Không có báo cáo phù hợp bộ lọc.</p>
                @else
                    <p>Chưa có báo cáo cộng đồng.</p>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table class="wrap-text" data-testid="report-table">
                    <thead>
                        <tr>
                            <th scope="col">Bài</th>
                            <th scope="col">Nội dung bị báo cáo</th>
                            <th scope="col">Người báo cáo</th>
                            <th scope="col">Lý do</th>
                            <th scope="col">Trạng thái</th>
                            <th scope="col">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reports as $report)
                            @php($comment = $report->comment)
                            <tr data-testid="report-row-{{ $report->id }}">
                                <td>
                                    @if ($report->post)
                                        <a href="{{ route('admin.posts.show', [$report->post_id, 'list' => 'admin.post-reports.index']) }}">#{{ $report->post_id }} {{ $report->post->title }}</a>
                                        <br>@include('admin._status-pill', ['status' => $report->post->status])
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>
                                    {{-- Nội dung do khách nhập: luôn escape bằng {{ }}, không dùng {!! !!}. --}}
                                    @if ($comment)
                                        <p>Bình luận của {{ $comment->user?->name ?? '—' }}@if ($comment->is_hidden) <strong>(đã ẩn)</strong>@endif</p>
                                        <p class="pre-line">{{ $comment->content }}</p>
                                    @else
                                        <p>Bài của {{ $report->post?->user?->name ?? '—' }}</p>
                                    @endif
                                </td>
                                <td>
                                    {{ $report->reporter?->name ?? '—' }}
                                    <small>Mã báo cáo #{{ $report->id }} · {{ $report->created_at->format('d/m/Y H:i') }}</small>
                                </td>
                                <td class="reason">
                                    {{ $report->reason->label() }}
                                    @if (filled($report->detail))
                                        <p class="pre-line"><small>{{ $report->detail }}</small></p>
                                    @endif
                                </td>
                                <td>
                                    @include('admin._status-pill', ['status' => $report->status])
                                    @if ($report->handled_at)
                                        <small>{{ $report->handledBy?->name ?? '—' }}, {{ $report->handled_at->format('d/m/Y H:i') }}</small>
                                    @endif
                                </td>
                                <td>
                                    @if ($report->status === PostReportStatus::Pending)
                                        <div class="actions">
                                            <form method="POST" action="{{ route('admin.post-reports.update', $report->id) }}" data-testid="dismiss-form-{{ $report->id }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="action" value="dismiss">
                                                <button type="submit" class="outline" aria-label="Bỏ qua báo cáo #{{ $report->id }}">Bỏ qua</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.post-reports.update', $report->id) }}" data-testid="hide-form-{{ $report->id }}"
                                                  onsubmit="return confirm('{{ $comment ? 'Ẩn bình luận này? Mọi báo cáo đang chờ của bình luận sẽ được đóng.' : 'Ẩn bài này? Bài sẽ không còn hiển thị công khai và mọi báo cáo đang chờ của bài sẽ được đóng.' }}')">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="action" value="hide">
                                                <button type="submit" aria-label="Ẩn nội dung của báo cáo #{{ $report->id }}">{{ $comment ? 'Ẩn bình luận' : 'Ẩn bài' }}</button>
                                            </form>
                                        </div>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @include('admin._pager', ['page' => $reports])
    </div>
</div>
@endsection
