@extends('admin.layout')

@section('title', 'Lịch sử Minigame')

@php $hasFilter = collect($filters)->except('page')->filter(fn ($v) => filled($v))->isNotEmpty(); @endphp

@section('content')
<div class="page">
    <p class="back"><a href="{{ route('admin.minigame.index') }}">Quay lại Minigame</a></p>
    @include('admin._list-head', ['title' => 'Lịch sử lượt chơi', 'count' => $attempts->total(), 'unit' => 'lượt chơi'])
    @include('admin.minigame._errors')
    <div class="card list-card">
        <form method="GET" action="{{ route('admin.minigame.attempts') }}" class="filter multi-filter" data-testid="attempt-filter">
            <div>
                <label for="game">Trò chơi</label>
                <select id="game" name="game">
                    <option value="">Tất cả</option>
                    @foreach (\App\Enums\MinigameGame::cases() as $g)
                        <option value="{{ $g->value }}" @selected(($filters['game'] ?? null) === $g->value)>{{ $g->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="status">Trạng thái</label>
                <select id="status" name="status">
                    <option value="">Tất cả</option>
                    @foreach (\App\Enums\MinigameAttemptStatus::cases() as $s)
                        <option value="{{ $s->value }}" @selected(($filters['status'] ?? null) === $s->value)>{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="q">Khách hàng</label>
                <input type="search" id="q" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Tên, email, SĐT">
            </div>
            <div>
                <label for="from">Từ ngày</label>
                <input type="date" id="from" name="from" value="{{ $filters['from'] ?? '' }}">
            </div>
            <div>
                <label for="to">Đến ngày</label>
                <input type="date" id="to" name="to" value="{{ $filters['to'] ?? '' }}">
            </div>
            <button type="submit">Lọc</button>
            @if ($hasFilter)
                <a href="{{ route('admin.minigame.attempts') }}">Bỏ lọc</a>
            @endif
        </form>

        @if ($attempts->isEmpty())
            <div class="empty" data-testid="attempts-empty"><p>{{ $hasFilter ? 'Không có lượt chơi phù hợp bộ lọc.' : 'Chưa có lượt chơi.' }}</p></div>
        @else
            <div class="table-wrap">
                <table class="wrap-text" data-testid="attempts-table">
                    <thead>
                        <tr>
                            <th scope="col">Ngày chơi</th>
                            <th scope="col">Khách hàng</th>
                            <th scope="col">Trò</th>
                            <th scope="col">Trạng thái</th>
                            <th scope="col" class="num">Điểm</th>
                            <th scope="col">Phần thưởng</th>
                            <th scope="col">Bắt đầu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attempts as $a)
                            <tr>
                                <td class="date">{{ $a->play_date?->format('d/m/Y') }}</td>
                                <td>{{ $a->user?->name }}<span class="sub">{{ $a->user?->email }}</span></td>
                                <td>{{ $a->game?->name }}</td>
                                <td>{{ $a->status->label() }}</td>
                                <td class="num">{{ $a->score ?? '–' }}</td>
                                <td>{{ $a->status === \App\Enums\MinigameAttemptStatus::Won ? $a->prize_name : '–' }}@if ($a->coupon)<span class="sub">{{ $a->coupon->code }}</span>@endif</td>
                                <td class="date">{{ $a->started_at?->format('d/m/Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @include('admin._pager', ['page' => $attempts])
    </div>
</div>
@endsection
