<form id="bulk-hide" method="POST" action="{{ route('admin.products.bulk-visibility') }}" data-bulk-copy="bulk" data-once data-busy-label="Đang ẩn…" data-testid="bulk-hide-form">
    @csrf
    @method('PATCH')
    <input type="hidden" name="is_active" value="0">
    <div data-bulk-ids hidden></div>
    <dialog aria-labelledby="bulk-hide-title" data-testid="bulk-hide-dialog">
        <h3 id="bulk-hide-title">Ẩn sản phẩm đã chọn (<span data-bulk-count>0</span>)</h3>
        <ul data-bulk-list style="max-height: 40vh; overflow-y: auto;" tabindex="0" aria-label="Mục đã chọn"></ul>
        <p>Khách sẽ không thấy các sản phẩm này trong app. Bạn có thể hiện lại từng sản phẩm bất cứ lúc nào.</p>
        <div class="actions">
            <button type="button" class="outline" data-bulk-cancel autofocus>Hủy</button>
            {{-- Khóa sẵn, JS mở như ở _bulk. --}}
            <button type="submit" disabled>Xác nhận ẩn</button>
        </div>
    </dialog>
</form>
