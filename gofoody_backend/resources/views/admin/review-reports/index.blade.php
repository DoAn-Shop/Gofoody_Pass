@extends('admin.layout')

@section('title', 'Báo cáo đánh giá')

@section('content')
<div class="page">
    @include('admin._list-head', ['title' => 'Báo cáo đánh giá', 'count' => $reports->total(), 'unit' => 'báo cáo'])
    @include('admin._filter-error', ['fields' => ['status', 'page']])
    @error('action')
        <div class="flash flash-error" role="alert" data-testid="action-error"><p>{{ $message }}</p></div>
    @enderror
    <div class="card list-card">
        <form method="GET" action="{{ route('admin.review-reports.index') }}" class="filter" data-testid="report-filter">
            <div>
                <label for="status">Trạng thái</label>
                <select id="status" name="status">
                    <option value="">Tất cả</option>
                    @foreach (\App\Enums\ReviewReportStatus::cases() as $case)
                        <option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit">Lọc</button>
            @if ($status)
                <a href="{{ route('admin.review-reports.index') }}">Bỏ lọc</a>
            @endif
        </form>

        @if ($reports->isEmpty())
            <div class="empty" data-testid="report-empty">
                @if ($reports->currentPage() > 1)
                    <p>Trang này không có báo cáo.</p>
                    <p><a href="{{ $reports->url(1) }}">Về trang 1</a></p>
                @elseif ($status)
                    <p>Không có báo cáo phù hợp bộ lọc.</p>
                @else
                    <p>Chưa có báo cáo đánh giá.</p>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table class="wrap-text" data-testid="report-table">
                    <thead>
                        <tr>
                            <th scope="col">Sản phẩm</th>
                            <th scope="col">Đánh giá bị báo cáo</th>
                            <th scope="col">Người báo cáo</th>
                            <th scope="col">Lý do</th>
                            <th scope="col">Trạng thái</th>
                            <th scope="col">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reports as $report)
                            @php($review = $report->review)
                            <tr data-testid="report-row-{{ $report->id }}">
                                <td>
                                    {{ $review?->product?->name_vi ?? '—' }}
                                    @if ($review?->product?->trashed())<small>(đã xóa)</small>@endif
                                </td>
                                <td>
                                    @if ($review)
                                        <p>{{ $review->rating }}/5 sao – {{ $review->user?->name ?? '—' }}@if ($review->is_hidden) <strong>(đã ẩn)</strong>@endif</p>
                                        {{-- Nội dung do khách nhập: luôn escape bằng {{ }}, giữ xuống dòng bằng CSS (không dùng {!! !!}). --}}
                                        <p class="pre-line">{{ $review->comment ?? '(không có nhận xét)' }}</p>
                                    @else
                                        —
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
                                    @if ($report->status === \App\Enums\ReviewReportStatus::Pending)
                                        <div class="actions">
                                            <form method="POST" action="{{ route('admin.review-reports.update', $report->id) }}" data-testid="dismiss-form-{{ $report->id }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="action" value="dismiss">
                                                <button type="submit" class="outline" aria-label="Bỏ qua báo cáo #{{ $report->id }}">Bỏ qua</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.review-reports.update', $report->id) }}" data-testid="hide-form-{{ $report->id }}"
                                                  onsubmit="return confirm('Ẩn đánh giá này? Đánh giá sẽ không còn hiển thị, không tính vào điểm trung bình, và mọi báo cáo đang chờ của đánh giá này sẽ được đóng.')">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="action" value="hide">
                                                <button type="submit" aria-label="Ẩn đánh giá của báo cáo #{{ $report->id }}">Ẩn đánh giá</button>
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
