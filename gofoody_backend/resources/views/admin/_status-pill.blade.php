{{-- Badge trạng thái chỉ để trình bày: màu theo $status->value, chữ luôn hiện. Tham số: $status (enum), $text (tùy chọn), $testid (tùy chọn). --}}
@php
    $pillClass = match ($status->value) {
        'payment_failed', 'delivery_failed', 'cancelled', 'failed', 'rejected' => 'pill-danger',
        'pending_payment', 'pending_confirmation', 'redelivery_requested', 'pending', 'open' => 'pill-warn',
        'completed', 'delivered', 'paid', 'resolved', 'published' => '',
        default => 'pill-muted',
    };
@endphp
<span class="pill {{ $pillClass }}"@isset($testid) data-testid="{{ $testid }}"@endisset>{{ $text ?? $status->label() }}</span>
