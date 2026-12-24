@extends('admin.layout')

@section('title', 'Minigame')

@php
    $money = \App\Support\Money::vnd(...);
    $scopes = ['global' => 'Toàn hệ thống'] + collect(\App\Enums\MinigameGame::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    $questionCount = \App\Services\Minigame\IngredientQuizService::QUESTION_COUNT;
@endphp

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <h1>Trung tâm Minigame</h1>
            <form class="page-title" method="POST" action="{{ route('admin.minigame.center') }}" data-testid="minigame-center-form">
                @csrf
                @method('PATCH')
                <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
                @if ($enabled)<span class="pill">Đang bật</span>@else<span class="pill pill-muted">Đang tắt</span>@endif
                <button type="submit" class="outline" data-testid="minigame-center-toggle">{{ $enabled ? 'Tắt Trung tâm' : 'Bật Trung tâm' }}</button>
            </form>
        </div>
        <div class="page-title">
            <a class="btn-outline" href="{{ route('admin.minigame.questions') }}">Câu hỏi quiz ({{ $activeQuestions }} đang bật)</a>
            <a class="btn-outline" href="{{ route('admin.minigame.attempts') }}">Lịch sử lượt chơi</a>
        </div>
    </div>
    @include('admin.minigame._errors')
    @foreach ($games as $game)
        @php $isSpin = $game->slug === 'lucky_spin'; $totalWeight = $game->prizes->where('is_active', true)->sum('weight'); @endphp
        <section class="card" data-testid="minigame-game-{{ $game->slug }}">
            <div class="page-head">
                <div class="page-title">
                    <h2 class="section-title">{{ $game->name }}</h2>
                    <form class="page-title" method="POST" action="{{ route('admin.minigame.games.update', $game->slug) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="is_enabled" value="{{ $game->is_enabled ? 0 : 1 }}">
                        @if ($game->is_enabled)<span class="pill">Đang bật</span>@else<span class="pill pill-muted">Đang tắt</span>@endif
                        <button type="submit" class="outline">{{ $game->is_enabled ? 'Tắt trò này' : 'Bật trò này' }}</button>
                    </form>
                </div>
                <a class="btn" href="{{ route('admin.minigame.prizes.create', $game->slug) }}">+ Thêm phần thưởng</a>
            </div>
            @if ($configErrors[$game->id])
                <p class="muted" data-testid="config-error-{{ $game->slug }}">⚠ {{ $configErrors[$game->id] }}</p>
            @endif

            @unless ($isSpin)
                <form method="POST" action="{{ route('admin.minigame.games.update', $game->slug) }}" class="filter compact-filter">
                    @csrf
                    @method('PATCH')
                    <div>
                        <label for="win_threshold">Số câu đúng tối thiểu để trúng (trên {{ $questionCount }})</label>
                        <input type="number" id="win_threshold" name="win_threshold" min="1" max="{{ $questionCount }}" value="{{ $game->win_threshold ?? \App\Services\Minigame\IngredientQuizService::DEFAULT_THRESHOLD }}">
                    </div>
                    <button type="submit">Lưu ngưỡng</button>
                </form>
            @endunless

            <h3>Phần thưởng</h3>
            @if ($game->prizes->isEmpty())
                <p class="empty">Chưa có phần thưởng.</p>
            @else
                <div class="table-wrap">
                    <table class="wrap-text">
                        <thead>
                            <tr>
                                {{-- Tên/Voucher/tiêu đề số được xuống dòng để bảng vừa khung 1366px, nút Sửa/Xóa không bị khuất. --}}
                                <th scope="col">Tên</th>
                                <th scope="col">Voucher</th>
                                @if ($isSpin)<th scope="col" class="num">Trọng số (%)</th>@endif
                                <th scope="col" class="num" style="white-space: normal;">Đã trúng / giữ chỗ / kho</th>
                                <th scope="col">Trạng thái</th>
                                <th scope="col">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($game->prizes as $prize)
                                <tr>
                                    <td>{{ $prize->name }}</td>
                                    <td>
                                        @if (! $prize->isReward())
                                            <span class="muted">Không trúng</span>
                                        @else
                                            {{ $prize->coupon_type->label() }}
                                            {{ $prize->coupon_type->isPercent() ? $prize->value.'%, tối đa '.$money($prize->max_discount_amount) : $money($prize->value) }}
                                            <span class="sub">Đơn từ {{ $money($prize->min_order_amount) }} · {{ $prize->valid_days }} ngày · chi phí {{ $money($prize->cost()) }}</span>
                                        @endif
                                    </td>
                                    @if ($isSpin)
                                        <td class="num">{{ $prize->weight }}@if ($prize->is_active && $totalWeight > 0) ({{ round($prize->weight * 100 / $totalWeight, 1) }}%)@endif</td>
                                    @endif
                                    <td class="num">{{ $prize->awarded_count }} / {{ $prize->reserved_count }} / {{ $prize->stock ?? '∞' }}</td>
                                    <td>@if ($prize->is_active)<span class="pill">Bật</span>@else<span class="pill pill-muted">Tắt</span>@endif</td>
                                    <td>
                                        <div class="actions">
                                            <a class="btn-outline" href="{{ route('admin.minigame.prizes.edit', [$game->slug, $prize->id]) }}">Sửa</a>
                                            <form method="POST" action="{{ route('admin.minigame.prizes.destroy', [$game->slug, $prize->id]) }}" onsubmit="return confirm('Xóa phần thưởng này?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="outline danger">Xóa</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endforeach

    <section class="card" data-testid="minigame-budgets">
        <h2>Ngân sách tháng</h2>
        <div class="table-wrap">
            <table class="wrap-text">
                <thead>
                    <tr>
                        <th scope="col">Tháng</th>
                        <th scope="col">Phạm vi</th>
                        <th scope="col" class="num">Đã phát</th>
                        <th scope="col" class="num">Giữ chỗ</th>
                        <th scope="col" class="num">Còn lại</th>
                        <th scope="col">Trần</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($periods as $period)
                        @foreach ($scopes as $scope => $label)
                            @php $b = $budgets->get($period.'|'.$scope); @endphp
                            <tr>
                                <td>{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $period)->format('m/Y') }}</td>
                                <td>{{ $label }}</td>
                                <td class="num">{{ $b ? $money($b->issued_amount) : '–' }}</td>
                                <td class="num">{{ $b ? $money($b->reserved_amount) : '–' }}</td>
                                <td class="num">{{ $b ? $money($b->remaining()) : 'Chưa cấu hình' }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.minigame.budgets.save') }}" class="actions">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="scope" value="{{ $scope }}">
                                        <input type="hidden" name="period" value="{{ $period }}">
                                        <input type="number" name="cap_amount" min="0" step="1000" required value="{{ $b?->cap_amount }}" aria-label="Trần {{ $label }} {{ $period }}" style="width:140px">
                                        <button type="submit">Lưu</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Nhật ký Minigame (20 mới nhất)</h2>
        @if ($logs->isEmpty())
            <p class="empty">Chưa có thao tác.</p>
        @else
            <div class="table-wrap">
                <table class="wrap-text">
                    <thead><tr><th scope="col">Thời gian</th><th scope="col">Người làm</th><th scope="col">Thao tác</th><th scope="col">Tóm tắt</th></tr></thead>
                    <tbody>

                        @foreach ($logs as $log)
                            @php($rows = $log->detailRows())
                            <tr data-testid="minigame-log-row">
                                <td>{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                <td>{{ $log->actor?->name ?? 'Hệ thống' }}</td>
                                <td><strong>{{ $log->actionLabel() }}</strong><br><span class="muted">{{ $log->subjectLabel() }}</span></td>
                                <td style="white-space:normal">
                                    {{ $log->summary() ?: '—' }}
                                    @if ($log->hasMoreDetail())
                                        <details class="log-details">
                                            <summary>Xem chi tiết</summary>
                                            <dl>
                                                @foreach ($rows as $label => $value)
                                                    <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
                                                @endforeach
                                            </dl>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
