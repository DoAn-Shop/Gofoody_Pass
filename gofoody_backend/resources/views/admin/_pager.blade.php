@if ($page->lastPage() > 1 && ! $page->isEmpty())
    @php
        [$current, $last, $previous] = [$page->currentPage(), $page->lastPage(), 0];
        $numbers = array_filter(range(1, $last), fn ($n) => $n === 1 || $n === $last || abs($n - $current) <= 1
            || ($n === 2 && $current === 4) || ($n === $last - 1 && $current === $last - 3));
    @endphp
    <nav class="pager" aria-label="Phân trang" data-testid="pager">
        <span class="pager-info">Trang {{ $current }} / {{ $last }}</span>
        <div class="pager-pages">
            @if ($page->onFirstPage())
                <span aria-disabled="true">Trước</span>
            @else
                <a href="{{ $page->previousPageUrl() }}" rel="prev">Trước</a>
            @endif
            @foreach ($numbers as $n)
                @if ($n - $previous > 1)<span class="pager-gap" aria-hidden="true">…</span>@endif
                @if ($n === $current)
                    <span aria-current="page">{{ $n }}</span>
                @else
                    <a href="{{ $page->url($n) }}" aria-label="Trang {{ $n }}">{{ $n }}</a>
                @endif
                @php($previous = $n)
            @endforeach
            @if ($page->hasMorePages())
                <a href="{{ $page->nextPageUrl() }}" rel="next">Sau</a>
            @else
                <span aria-disabled="true">Sau</span>
            @endif
        </div>
    </nav>
@endif
