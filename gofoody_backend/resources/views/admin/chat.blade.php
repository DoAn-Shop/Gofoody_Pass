{{-- Chat hỗ trợ khách hàng. Dữ liệu tin nằm ở Firestore: Blade không in nội dung chat, JS tải sau khi có phiên Firebase. --}}
@extends('admin.layout')

@section('title', 'Chat hỗ trợ')

@push('head')
<style>
    .chat-notice { max-width: 560px; }
    .chat-notice p { margin: 0 0 12px; }
    .chat-banner { background: var(--surface); border: 1px solid var(--warn-border); border-left-width: 4px; border-radius: 8px; padding: 10px 14px; margin: 0 0 12px; }
    .chat-layout { display: grid; grid-template-columns: 320px minmax(0, 1fr); height: calc(100vh - 166px); min-height: 480px; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
    @media (min-width: 769px) { .chat-banner:not([hidden]) + .chat-layout { height: calc(100vh - 232px); } } /* +56px topbar */
    .chat-layout[hidden], .chat-pane[hidden] { display: none; }
    .chat-list { border-right: 1px solid var(--border); overflow-y: auto; min-height: 0; }
    .chat-list ul { list-style: none; margin: 0; padding: 0; }
    .chat-state { padding: 20px 16px; margin: 0; color: var(--text-muted); }
    .chat-room { display: block; width: 100%; min-height: 64px; padding: 10px 14px; background: transparent; color: var(--text); border-radius: 0; border-bottom: 1px solid var(--border); border-left: 4px solid transparent; text-align: left; font-weight: 400; }
    .chat-room:hover { background: var(--surface-hover); }
    .chat-room[aria-current] { background: var(--surface-hover); border-left-color: var(--accent); }
    .chat-room:focus-visible { outline-offset: -3px; }
    .chat-room-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .chat-room-name { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .chat-room.has-unread .chat-room-name, .chat-room.has-unread .chat-room-preview { font-weight: 700; color: var(--text); }
    .chat-room-time { flex: none; font-size: 12px; }
    .chat-room-preview { font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .chat-badge { flex: none; min-width: 22px; padding: 1px 7px; border-radius: 11px; background: var(--badge-bg); color: var(--on-badge); font-size: 12px; font-weight: 700; text-align: center; }
    .chat-pane { display: flex; flex-direction: column; min-width: 0; min-height: 0; }
    .chat-head { padding: 12px 18px; border-bottom: 1px solid var(--border); }
    .chat-head h2 { margin: 0; font-size: 17px; color: var(--text-strong); overflow-wrap: anywhere; }
    .chat-head p { margin: 0; font-size: 13px; }
    .chat-messages { flex: 1; list-style: none; margin: 0; padding: 16px 18px; overflow-y: auto; min-height: 0; }
    .chat-msg { display: flex; flex-direction: column; align-items: flex-start; margin-bottom: 12px; }
    .chat-msg.mine { align-items: flex-end; }
    .chat-bubble { max-width: min(70%, 560px); padding: 9px 13px; border-radius: 12px; background: var(--bubble-bg); white-space: pre-wrap; overflow-wrap: anywhere; }
    .chat-msg.mine .chat-bubble { background: var(--accent); color: var(--on-accent); }
    .chat-meta { font-size: 12px; margin-top: 3px; }
    .chat-img-link { display: block; max-width: min(70%, 360px); margin-bottom: 4px; border-radius: 12px; overflow: hidden; border: 1px solid var(--border); }
    /* Khung cố định trước khi ảnh tải: chiều cao không đổi → không đẩy tin mới khỏi đáy khung cuộn. */
    .chat-img { display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: contain; background: var(--bubble-bg); }
    .chat-img-error { font-size: 13px; font-style: italic; }
    .chat-image-status { display: flex; align-items: center; gap: 10px; margin: 0 18px 8px; font-size: 14px; }
    .chat-image-status[hidden] { display: none; }
    .chat-actions { display: flex; gap: 8px; }
    .chat-warn { margin: 0 18px 8px; }
    .chat-form { padding: 12px 18px; border-top: 1px solid var(--border); }
    .chat-form textarea { width: 100%; min-height: 64px; max-height: 180px; padding: 10px 12px; border: 1px solid var(--border-control); border-radius: 8px; font: inherit; background: var(--surface); color: var(--text); resize: vertical; }
    .chat-form textarea:focus-visible { outline: 3px solid var(--focus); outline-offset: 2px; }
    .chat-form-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-top: 8px; font-size: 13px; }
    .chat-form button:disabled { opacity: .55; cursor: not-allowed; }
    .chat-placeholder { margin: auto; padding: 24px; color: var(--text-muted); text-align: center; }
    .chat-more { display: block; flex: none; margin: 10px auto; }
    .chat-more[hidden] { display: none; }
    @media (max-width: 768px) {
        .chat-layout { grid-template-columns: minmax(0, 1fr); height: auto; }
        .chat-list { border-right: 0; border-bottom: 1px solid var(--border); max-height: 240px; }
        .chat-messages { max-height: 55vh; }
        .chat-bubble { max-width: 90%; }
    }
</style>
@endpush

@section('content')
<h1>Chat hỗ trợ</h1>

@php($firebaseWeb = config('services.firebase_web'))
@if (collect($firebaseWeb)->contains(fn ($value) => blank($value)))
    <div class="card chat-notice" role="alert" data-testid="chat-not-configured">
        <p>Chat hỗ trợ chưa được cấu hình Firebase Web.</p>
        <p class="muted">Quản trị hệ thống cần điền các biến <code>FIREBASE_PROJECT_ID</code>, <code>FIREBASE_WEB_API_KEY</code>, <code>FIREBASE_WEB_APP_ID</code>, <code>FIREBASE_MESSAGING_SENDER_ID</code>.</p>
    </div>
@else
    {{-- Cloud/thư mục chỉ để JS kiểm URL ảnh trước khi hiện (cùng mẫu với Rules); đều là phần công khai của URL ảnh. --}}
    <div id="admin-chat" data-config="{{ json_encode($firebaseWeb) }}" data-token-url="{{ route('admin.firebase-token') }}"
        data-image-url="{{ route('admin.chat.images') }}" data-csrf="{{ csrf_token() }}"
        data-image-cloud="{{ config('gofoody.cloudinary.cloud_name') }}" data-image-root="{{ config('gofoody.cloudinary.folder') }}">
        <div class="card chat-notice" data-chat="notice" role="status" data-testid="chat-notice">
            <p data-chat="notice-text">Đang kết nối chat…</p>
            <button type="button" data-chat="retry" hidden>Thử lại</button>
            <a data-chat="login" href="{{ route('admin.login') }}" hidden>Đăng nhập lại</a>
            <noscript><p class="error">Chat hỗ trợ cần bật JavaScript.</p></noscript>
        </div>

        <p class="chat-banner" data-chat="banner" role="status" hidden>Mất kết nối, đang thử kết nối lại. Tin nhắn mới sẽ hiện khi có mạng.</p>

        <div class="chat-layout" data-chat="layout" hidden>
            <nav class="chat-list" aria-label="Danh sách phòng hỗ trợ">
                <p class="chat-state" data-chat="rooms-state">Đang tải danh sách…</p>
                <ul data-chat="rooms" data-testid="chat-rooms"></ul>
                <button type="button" class="chat-more" data-chat="load-rooms" hidden>Tải thêm phòng</button>
            </nav>

            <p class="chat-placeholder" data-chat="placeholder">Chọn một phòng để xem hội thoại.</p>

            <section class="chat-pane" data-chat="room" aria-label="Hội thoại" hidden>
                <header class="chat-head">
                    <h2 data-chat="room-name"></h2>
                    <p class="muted" data-chat="room-id"></p>
                </header>
                <p class="chat-state" data-chat="messages-state" hidden></p>
                <button type="button" class="chat-more" data-chat="load-older" hidden>Tải tin cũ hơn</button>
                <ul class="chat-messages" data-chat="messages" role="log" aria-live="polite" aria-label="Tin nhắn" tabindex="0" data-testid="chat-messages"></ul>
                <p class="error chat-warn" data-chat="warn" role="alert" hidden></p>
                <div class="chat-image-status" data-chat="image" role="status" data-testid="chat-image-status" hidden>
                    <span data-chat="image-text"></span>
                    <button type="button" class="outline" data-chat="image-cancel" hidden>Bỏ ảnh</button>
                    <button type="button" data-chat="image-retry" hidden>Thử lại</button>
                </div>
                <form class="chat-form" data-chat="form" data-testid="chat-form">
                    <label for="chat-input" style="margin-top: 0;">Trả lời khách</label>
                    <textarea id="chat-input" data-chat="input" maxlength="1000" placeholder="Nhập tin nhắn…"></textarea>
                    <div class="chat-form-row">
                        <span class="muted"><span data-chat="counter">0/1000</span> · Enter để gửi, Shift+Enter xuống dòng</span>
                        <span class="chat-actions">
                            <input type="file" data-chat="file" accept="image/jpeg,image/png,image/webp" hidden>
                            <button type="button" class="outline" data-chat="attach" aria-label="Gửi ảnh (JPG, PNG, WebP, tối đa 5 MB)" disabled>Gửi ảnh</button>
                            <button type="submit" data-chat="send" disabled>Gửi</button>
                        </span>
                    </div>
                </form>
            </section>
        </div>
    </div>
    <script type="module" src="{{ asset('js/admin-chat.js') }}"></script>
@endif
@endsection
