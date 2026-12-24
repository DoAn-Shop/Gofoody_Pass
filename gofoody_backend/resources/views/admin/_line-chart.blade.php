@php
    use App\Support\Money;
    use App\Support\SvgChart;

    $values = array_column($months, 'revenue');
    $axis = SvgChart::axis(max($values));
    [$plotTop, $plotBottom, $count] = [24, 208, count($values)];
    $x = fn (int $i) => round(($i + 0.5) / $count * 100, 3).'%';
    $y = fn (int $v) => round($plotBottom - $v / $axis['top'] * ($plotBottom - $plotTop), 1);
    // Ghi số ngay trên tháng cao nhất và tháng này; đỉnh là tháng liền trước thì số của nó lệch sang trái.
    $last = $count - 1;
    $peak = array_search(max($values), $values, true);
@endphp
<div class="line-plot">
    <svg class="line-chart" width="100%" height="236" role="group" aria-label="Biểu đồ doanh thu từng tháng">
        <g aria-hidden="true">
            @foreach ($axis['ticks'] as $tick)
                <line class="grid-line" x1="0" x2="100%" y1="{{ $y($tick) }}" y2="{{ $y($tick) }}"/>
                <text class="axis-text" x="-10" y="{{ $y($tick) + 4 }}" text-anchor="end">{{ SvgChart::scaled($tick, $axis['unit']) }}</text>
            @endforeach
            @foreach ($values as $i => $value)
                @if ($i > 0)<line class="line-seg" x1="{{ $x($i - 1) }}" y1="{{ $y($values[$i - 1]) }}" x2="{{ $x($i) }}" y2="{{ $y($value) }}"/>@endif
                <text @class(['axis-text', 'is-alt' => ($last - $i) % 2]) x="{{ $x($i) }}" y="230" text-anchor="middle">T{{ $months[$i]['month']->month }}</text>
            @endforeach
            @foreach ($values as $i => $value)<circle class="line-dot" cx="{{ $x($i) }}" cy="{{ $y($value) }}" r="4"/>@endforeach
            @foreach (array_unique([$peak, $last]) as $i)<text class="point-label" x="{{ $x($i) }}" y="{{ $y($values[$i]) - 12 }}" text-anchor="{{ $i === $last - 1 ? 'end' : 'middle' }}">{{ SvgChart::scaled($values[$i], $axis['unit']) }}</text>@endforeach
        </g>
        @foreach ($months as $i => $row)
            @php
                $label = 'Tháng '.$row['month']->format('n/Y');
                $left = $i < 3 ? -12 : ($i > $last - 3 ? -128 : -70); // hộp số liệu không tràn khỏi thẻ ở hai đầu
                $top = $y($row['revenue']) < 80 ? 14 : -62;
            @endphp
            <g class="hit" tabindex="0" role="img" aria-label="{{ $label }}: {{ Money::vnd($row['revenue']) }}" data-testid="month-point">
                <rect class="hit-area" x="{{ round($i / $count * 100, 3) }}%" y="4" width="{{ round(100 / $count, 3) }}%" height="230"/>
                <svg class="tip" x="{{ $x($i) }}" y="{{ $y($row['revenue']) }}" overflow="visible" aria-hidden="true">
                    <circle class="line-dot" r="6"/>
                    <rect class="tip-box" x="{{ $left }}" y="{{ $top }}" width="140" height="48" rx="4"/>
                    <text class="tip-muted" x="{{ $left + 12 }}" y="{{ $top + 19 }}">{{ $label }}</text>
                    <text class="tip-strong" x="{{ $left + 12 }}" y="{{ $top + 37 }}">{{ Money::vnd($row['revenue']) }}</text>
                </svg>
            </g>
        @endforeach
    </svg>
</div>
<div class="sr-only">
    <table>
        <caption>Doanh thu từng tháng</caption>
        <thead><tr><th scope="col">Tháng</th><th scope="col">Doanh thu</th></tr></thead>
        <tbody>
            @foreach ($months as $row)
                <tr><th scope="row">Tháng {{ $row['month']->format('n/Y') }}</th><td>{{ Money::vnd($row['revenue']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
