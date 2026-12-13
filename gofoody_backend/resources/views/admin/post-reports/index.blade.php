{{-- Báo cáo cộng đồng (staff + admin): báo cáo bài và bình luận, mới nhất trước, 20 dòng/trang. Mẫu theo review-reports. --}}
@extends('admin.layout')

@section('title', 'Báo cáo cộng đồng')

@php use App\Enums\PostReportStatus; @endphp

@push('head')
{{-- Tiêu đề bài và trích nội dung xuống dòng để bảng 8 cột vừa màn hình 1440px. --}}
<style>[data-testid=report-table] td:nth-child(2), [data-testid=report-table] td:nth-child(3) { white-space: normal; min-width: 10rem; }</style>
@endpush

@section('content')
<div class="card">
    <h1>Báo cáo cộng đồng</h1>

    @error('report')
        <div class="flash flash-error" role="alert" data-testid="action-error"><p>{{ $message }}</p></div>
    @enderror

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
            <table data-testid="report-table">
                <thead>
                    <tr>
                        <th scope="col">Mã</th>
                        <th scope="col">Bài</th>
                        <th scope="col">Nội dung bị báo cáo</th>
                        <th scope="col">Người báo cáo</th>
                        <th scope="col">Lý do</th>
                        <th scope="col">Trạng thái</th>
                        <th scope="col">Thời gian tạo</th>
                        <th scope="col">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reports as $report)
                        @php($comment = $report->comment)
                        <tr data-testid="report-row-{{ $report->id }}">
                            <td>#{{ $report->id }}</td>
                            <td style="overflow-wrap: anywhere;">
                                @if ($report->post)
                                    <a href="{{ route('admin.posts.show', $report->post_id) }}">#{{ $report->post_id }} {{ $report->post->title }}</a>
                                    <br>@include('admin._status-pill', ['status' => $report->post->status])
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                {{-- Nội dung do khách nhập: luôn escape bằng {{ }}, không dùng {!! !!}. --}}
                                @if ($comment)
                                    <p>Bình luận của {{ $comment->user?->name ?? '—' }}@if ($comment->is_hidden) <strong>(đã ẩn)</strong>@endif</p>
                                    <p style="white-space: pre-line; overflow-wrap: anywhere;">{{ $comment->content }}</p>
                                @else
                                    <p>Bài của {{ $report->post?->user?->name ?? '—' }}</p>
                                @endif
                            </td>
                            <td>{{ $report->reporter?->name ?? '—' }}</td>
                            <td>
                                {{ $report->reason->label() }}
                                @if (filled($report->detail))
                                    <p style="white-space: pre-line; overflow-wrap: anywhere;"><small>{{ $report->detail }}</small></p>
                                @endif
                            </td>
                            <td>
                                @include('admin._status-pill', ['status' => $report->status])
                                @if ($report->handled_at)
                                    <br><small>{{ $report->handledBy?->name ?? '—' }}, {{ $report->handled_at->format('d/m/Y H:i') }}</small>
                                @endif
                            </td>
                            <td>{{ $report->created_at->format('d/m/Y H:i') }}</td>
                            <td>
                                @if ($report->status === PostReportStatus::Pending)
                                    <div class="actions" style="margin: 0;">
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
@endsection
