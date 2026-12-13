{{-- Nhãn trạng thái lô: đã lưu trữ > hết hạn > khóa > bán hết > sắp hết hạn (<= $warningDays ngày) > đang bán. --}}
@php
    [$pillClass, $pillText] = match (true) {
        $batch->status === \App\Enums\BatchStatus::Archived => ['pill-muted', $batch->status->label()],
        $batch->isExpired() => ['pill-danger', \App\Enums\BatchStatus::Expired->label()],
        $batch->status === \App\Enums\BatchStatus::Locked => ['pill-muted', $batch->status->label()],
        $batch->status === \App\Enums\BatchStatus::SoldOut => ['pill-muted', $batch->status->label()],
        $batch->exp_date->lte(today()->addDays($warningDays)) => ['pill-warn', 'Sắp hết hạn'],
        default => ['', $batch->status->label()],
    };
@endphp
<span class="pill {{ $pillClass }}" data-testid="batch-status">{{ $pillText }}</span>
@if ($batch->isExpired() && ! in_array($batch->status, [\App\Enums\BatchStatus::Expired, \App\Enums\BatchStatus::Archived], true))
    <small class="muted" data-testid="batch-db-status">Hệ thống ghi: {{ $batch->status->label() }}</small>
@endif
