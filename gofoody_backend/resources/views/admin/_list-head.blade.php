<div class="page-head">
    <div class="page-title">
        <div>
            <h1>{{ $title }}</h1>
            <p data-testid="result-count">{{ number_format($count, 0, ',', '.') }} {{ $unit }}</p>
        </div>
    </div>
    @isset($create)
        <a href="{{ $create[0] }}" class="btn" data-testid="{{ $create[2] }}">@include('admin._icon', ['name' => 'plus', 'class' => '']){{ $create[1] }}</a>
    @endisset
</div>
