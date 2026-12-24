<form id="bulk" method="POST" action="{{ $action }}" data-bulk data-once data-busy-label="{{ $busy }}" data-testid="bulk-form">
    @csrf
    @method('DELETE')
    <span class="sr-only" role="status">Đã chọn <span data-bulk-count>0</span> {{ $unit }}</span>
    <div class="bulk-bar" data-bulk-bar data-testid="bulk-bar" hidden>
        <strong>Đã chọn <span data-bulk-count>0</span> {{ $unit }}</strong>
        <p>{{ $notes[0] }}</p>
        @if ($hide ?? false)
            <button type="button" class="outline" data-bulk-open-for="bulk-hide" aria-label="Ẩn sản phẩm đã chọn">@include('admin._icon', ['name' => 'eye-off', 'class' => ''])Ẩn</button>
        @endif
        <button type="button" class="outline danger" data-bulk-open>@include('admin._icon', ['name' => 'trash', 'class' => '']){{ $open }}</button>
        <button type="button" class="icon-btn" data-bulk-clear aria-label="Bỏ chọn tất cả">@include('admin._icon', ['name' => 'close', 'class' => ''])</button>
    </div>
    <dialog aria-labelledby="bulk-title" data-testid="bulk-dialog">
        <h3 id="bulk-title">{{ $title }} (<span data-bulk-count>0</span>)</h3>
        <ul data-bulk-list style="max-height: 40vh; overflow-y: auto;" tabindex="0" aria-label="Mục đã chọn"></ul>
        @if ($disposal)
            <p>Tổng số hàng bị giảm tồn: <strong data-bulk-disposal>0</strong></p>
        @endif
        @foreach ($notes as $note)<p>{{ $note }}</p>@endforeach
        <div class="actions">
            <button type="button" class="outline" data-bulk-cancel autofocus>Hủy</button>
            {{-- Khóa sẵn, JS mở sau khi gắn hộp xác nhận: không có JS thì Enter trên ô tích không gửi được form. --}}
            <button type="submit" class="outline danger" disabled>{{ $confirm }}</button>
        </div>
    </dialog>
</form>
@pushOnce('head', 'admin-forms')
    <script type="module" src="{{ asset('js/admin-forms.js') }}"></script>
@endPushOnce
