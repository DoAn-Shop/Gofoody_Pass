<div class="fields">
    @if ($archiveBlocker !== null)
        <button type="button" class="outline danger wide-btn" disabled>Lưu trữ lô</button>
        <p class="muted" data-testid="batch-delete-blocked">{{ __('api.errors.'.$archiveBlocker) }}</p>
    @else
        <button type="button" class="outline danger wide-btn" data-testid="batch-archive-open" aria-haspopup="dialog"
            onclick="document.getElementById('batch-archive-dialog').showModal()">Lưu trữ lô</button>
    @endif
</div>
