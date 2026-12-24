@php
$class = match ($state) {
    \App\Enums\SepayReviewState::NeedsReview => 'pill-danger',
    \App\Enums\SepayReviewState::AwaitingRefund => 'pill-warn',
    \App\Enums\SepayReviewState::Matched => 'pill-muted',
    default => '',
};
@endphp
<span class="pill {{ $class }}" data-testid="review-state">{{ $state->label() }}</span>
