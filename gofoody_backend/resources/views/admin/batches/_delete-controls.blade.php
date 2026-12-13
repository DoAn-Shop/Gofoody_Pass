{{-- Nút Lưu trữ lô: mở hộp #batch-archive-dialog trên trang chi tiết; bị chặn thì nút mờ + lý do ngắn. --}}
<div class="actions" style="margin: 0; align-items: center;">
    @if ($archiveBlocker !== null)
        <span class="muted" data-testid="batch-delete-blocked">{{ __('api.errors.'.$archiveBlocker) }}</span>
        <button type="button" class="outline danger" disabled>Lưu trữ lô</button>
    @else
        <button type="button" class="outline danger" data-testid="batch-archive-open" aria-haspopup="dialog"
            onclick="document.getElementById('batch-archive-dialog').showModal()">Lưu trữ lô</button>
    @endif
</div>
