{{-- Phân trang dùng chung cho danh sách Admin/Staff: $page là LengthAwarePaginator (URL giữ query lọc qua withQueryString). --}}
@if ($page->lastPage() > 1 && ! $page->isEmpty())
    <nav class="pager" aria-label="Phân trang" data-testid="pager">
        @if ($page->onFirstPage())
            <span aria-disabled="true">Trước</span>
        @else
            <a href="{{ $page->previousPageUrl() }}" rel="prev">Trước</a>
        @endif
        <span aria-current="page">Trang {{ $page->currentPage() }}/{{ $page->lastPage() }}</span>
        @if ($page->hasMorePages())
            <a href="{{ $page->nextPageUrl() }}" rel="next">Sau</a>
        @else
            <span aria-disabled="true">Sau</span>
        @endif
    </nav>
@endif
