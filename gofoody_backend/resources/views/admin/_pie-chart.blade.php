@php
    use App\Support\SvgChart;

    $percent = fn (array $row) => $row['quantity'] > 0 && $row['percent'] < 0.1 ? '<0,1%' : number_format($row['percent'], 1, ',', '.').'%';
    $count = fn (array $row) => number_format($row['quantity'], 0, ',', '.');
    $colour = fn (array $row) => 'cat-'.($row['slot'] ?? 'other');
    $slices = [];
    $from = 0;
    foreach ($sales['rows'] as $row) {
        if ($row['quantity'] > 0) {
            $to = $from + $row['quantity'];
            $slices[] = [$row, SvgChart::slice($from / $sales['total'], $to / $sales['total']), SvgChart::point(($from + $to) / 2 / $sales['total'], 58)];
            $from = $to;
        }
    }
@endphp
<div class="pie">
    <svg class="pie-chart" viewBox="0 0 200 200" role="group" aria-label="Biểu đồ tròn số lượng bán theo danh mục">
        <g class="slices" aria-hidden="true">
            @foreach ($slices as [$row, $path])<path class="{{ $colour($row) }}" d="{{ $path }}"/>@endforeach
            <circle class="pie-ring" cx="100" cy="100" r="96.5"/>
        </g>
        {{-- Lớp rê chuột/focus trong suốt nằm trên cùng để hộp số liệu không bị lát khác che. --}}
        @foreach ($slices as [$row, $path, [$cx, $cy]])
            @php($left = min(max($cx, 72), 128) - 92) {{-- hộp số liệu rộng 184, giữ trong thẻ --}}
            <g class="slice" tabindex="0" role="img" aria-label="{{ $row['name'] }}: {{ $count($row) }} sản phẩm, {{ $percent($row) }}" data-testid="category-slice">
                <path class="hit-area" d="{{ $path }}"/>
                <g class="tip" transform="translate({{ round($left, 1) }} {{ round($cy - 24, 1) }})" aria-hidden="true">
                    <rect class="tip-box" width="184" height="48" rx="4"/>
                    <text class="tip-muted" x="12" y="19">{{ Str::limit($row['name'], 20, '…') }}</text>
                    <text class="tip-strong" x="12" y="37">{{ $count($row) }} sản phẩm · {{ $percent($row) }}</text>
                </g>
            </g>
        @endforeach
    </svg>
    <table class="legend">
        <caption class="sr-only">Số lượng bán theo danh mục trong 30 ngày</caption>
        <thead class="sr-only"><tr><th scope="col">Danh mục</th><th scope="col">Số lượng</th><th scope="col">Tỷ lệ</th></tr></thead>
        <tbody>
            @foreach ($sales['rows'] as $row)
                <tr><th scope="row"><span class="swatch {{ $colour($row) }}" aria-hidden="true"></span>{{ $row['name'] }}</th><td>{{ $count($row) }}</td><td><strong>{{ $percent($row) }}</strong></td></tr>
            @endforeach
        </tbody>
    </table>
</div>
