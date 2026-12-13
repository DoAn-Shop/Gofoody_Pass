{{-- Chi tiết bài cộng đồng (staff + admin): ảnh, nguyên liệu, các bước, bình luận; duyệt/từ chối/ẩn theo trạng thái.
     D163: chỉ đổi trình bày – hai cột (nội dung | kiểm duyệt + thông tin quản lý), ≤1099px một cột; route, method, payload, quyền giữ nguyên. --}}
@extends('admin.layout')

@section('title', 'Bài cộng đồng #'.$post->id)

@php
    use App\Enums\PostStatus;
    $authorName = $post->user?->name ?: null;
    $steps = $post->steps ?? [];
@endphp

@push('head')
<style>
    .post-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; margin: 0 0 6px; }
    .post-head h1 { margin: 0; min-width: 0; overflow-wrap: anywhere; }
    .post-sub { margin: 0 0 16px; color: var(--text-muted); font-size: 14px; overflow-wrap: anywhere; }
    .post-sub strong { color: var(--text); }
    .post-header .stats { grid-template-columns: repeat(auto-fit, minmax(min(100%, 130px), 1fr)); margin: 0; }
    .post-layout { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 20px; align-items: start; margin-top: 20px; }
    .post-main, .post-side { display: grid; gap: 20px; min-width: 0; }
    .post-text { margin: 0; white-space: pre-line; overflow-wrap: anywhere; line-height: 1.6; }
    .post-gallery { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 160px), 1fr)); gap: 12px; }
    .post-gallery a { display: block; overflow: hidden; border: 1px solid var(--border); border-radius: 8px; background: var(--image-placeholder); }
    .post-gallery a:hover { border-color: var(--border-control); }
    .post-gallery img { display: block; width: 100%; height: auto; aspect-ratio: 4 / 3; object-fit: cover; }
    .ing-list, .step-list, .comment-list { list-style: none; margin: 0; padding: 0; }
    .ing-list li { display: flex; justify-content: space-between; align-items: baseline; gap: 16px; padding: 10px 0; border-bottom: 1px solid var(--border); }
    .ing-list li:first-child { padding-top: 0; }
    .ing-list li:last-child { border-bottom: 0; padding-bottom: 0; }
    .ing-name { min-width: 0; overflow-wrap: anywhere; }
    .ing-name small { display: block; margin-top: 2px; font-size: 13px; }
    .ing-amount { flex: none; max-width: 50%; text-align: right; font-weight: 600; color: var(--text-strong); overflow-wrap: anywhere; }
    .step-list { display: grid; gap: 14px; }
    .step-list li { display: grid; grid-template-columns: 32px minmax(0, 1fr); gap: 12px; align-items: start; }
    .step-no { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 50%; background: var(--success-bg); color: var(--success-fg); font-weight: 700; font-size: 14px; }
    .step-list .post-text { padding-top: 5px; }
    .comment-list li { display: flex; gap: 12px; padding: 12px 0; border-bottom: 1px solid var(--border); }
    .comment-list li:first-child { padding-top: 0; }
    .comment-list li:last-child { border-bottom: 0; padding-bottom: 0; }
    .comment-body { min-width: 0; flex: 1; }
    .comment-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; margin: 0 0 4px; font-size: 14px; }
    .comment-meta strong { overflow-wrap: anywhere; }
    .mod-status { display: flex; align-items: center; gap: 8px; margin: 0 0 16px; }
    .mod-note { margin: 0 0 16px; font-size: 14px; }
    .post-side form button { width: 100%; }
    .mod-reject { margin-top: 16px; padding-top: 4px; border-top: 1px solid var(--border); }
    .mod-reject .muted { margin: 0 0 8px; font-size: 13px; }
    .mod-reject textarea { margin-bottom: 12px; }
    .meta-list { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 10px 16px; margin: 0; font-size: 14px; }
    .meta-list dt { color: var(--text-muted); }
    .meta-list dd { margin: 0; overflow-wrap: anywhere; }
    @media (max-width: 1099px) {
        .post-layout { grid-template-columns: minmax(0, 1fr); }
    }
    @media (max-width: 600px) {
        .post-page .card { padding: 18px; }
        .meta-list { grid-template-columns: minmax(0, 1fr); gap: 2px; }
        .meta-list dd + dt { margin-top: 10px; }
    }
</style>
@endpush

@section('content')
<div class="post-page">
<p class="back"><a href="{{ route('admin.posts.index') }}">Quay lại danh sách bài</a></p>

@error('post')
    <div class="flash flash-error" role="alert" data-testid="action-error"><p>{{ $message }}</p></div>
@enderror

<section class="card post-header" data-testid="post-header">
    <div class="post-head">
        <h1>{{ $post->title }}</h1>
        @include('admin._status-pill', ['status' => $post->status])
    </div>
    <p class="post-sub">Bài #{{ $post->id }} · Tác giả <strong>{{ $authorName ?? 'Không rõ' }}</strong> · Tạo lúc {{ $post->created_at->format('d/m/Y H:i') }}</p>
    <dl class="stats">
        <div><dt>Thời gian nấu</dt><dd>{{ $post->cook_minutes }} phút</dd></div>
        <div><dt>Khẩu phần</dt><dd>{{ $post->servings }} người</dd></div>
        <div><dt>Lượt thích</dt><dd>{{ $post->likes_count }}</dd></div>
        <div><dt>Ảnh</dt><dd>{{ $post->images->count() }}</dd></div>
    </dl>
</section>

<div class="post-layout">
    <div class="post-main">
        <section class="card">
            <h2>Mô tả</h2>
            @if (filled($post->description))
                <p class="post-text">{{ $post->description }}</p>
            @else
                <p class="empty">Bài không có mô tả.</p>
            @endif
        </section>

        <section class="card">
            <h2>Ảnh <span class="muted">({{ $post->images->count() }})</span></h2>
            @if ($post->images->isEmpty())
                <p class="empty" data-testid="post-images-empty">Bài không có ảnh.</p>
            @else
                <ul class="post-gallery" data-testid="post-images">
                    @foreach ($post->images as $image)
                        <li><a href="{{ $image->url }}" target="_blank" rel="noopener noreferrer"><img src="{{ $image->url }}" alt="Ảnh {{ $loop->iteration }} của bài #{{ $post->id }} (mở cỡ lớn trong thẻ mới)" width="320" height="240" loading="lazy"></a></li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card">
            <h2>Nguyên liệu <span class="muted">({{ $post->ingredients->count() }})</span></h2>
            @if ($post->ingredients->isEmpty())
                <p class="empty">Bài chưa có nguyên liệu.</p>
            @else
                <ul class="ing-list" data-testid="post-ingredients">
                    @foreach ($post->ingredients as $ingredient)
                        <li>
                            <span class="ing-name">{{ $ingredient->name }}
                                @if ($ingredient->product)<small class="muted">Sản phẩm liên kết: {{ $ingredient->product->name_vi }}</small>@endif
                            </span>
                            <span class="ing-amount">{{ $ingredient->amount ?: '—' }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card">
            <h2>Các bước <span class="muted">({{ count($steps) }})</span></h2>
            @if (! $steps)
                <p class="empty">Bài chưa có bước thực hiện.</p>
            @else
                <ol class="step-list" data-testid="post-steps">
                    @foreach ($steps as $step)
                        <li><span class="step-no">{{ $loop->iteration }}</span><p class="post-text">{{ $step }}</p></li>
                    @endforeach
                </ol>
            @endif
        </section>

        <section class="card">
            <h2>Bình luận gần nhất <span class="muted">({{ $post->comments->count() }})</span></h2>
            @if ($post->comments->isEmpty())
                <p class="empty" data-testid="post-comments-empty">Chưa có bình luận.</p>
            @else
                <ul class="comment-list" data-testid="post-comments">
                    @foreach ($post->comments as $comment)
                        @php $commenter = $comment->user?->name ?: null; @endphp
                        <li>
                            <span class="avatar" aria-hidden="true">{{ $commenter ? mb_strtoupper(mb_substr($commenter, 0, 1)) : '?' }}</span>
                            <div class="comment-body">
                                <p class="comment-meta">
                                    <strong>{{ $commenter ?? 'Không rõ' }}</strong>
                                    <span class="muted">{{ $comment->created_at->format('d/m/Y H:i') }}</span>
                                    @if ($comment->is_hidden)<span class="pill pill-muted">Đã ẩn</span>@endif
                                </p>
                                <p class="post-text">{{ $comment->content }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <aside class="post-side" aria-label="Kiểm duyệt và thông tin quản lý">
        <section class="card" data-testid="moderation">
            <h2>Kiểm duyệt</h2>
            <p class="mod-status"><span class="muted">Trạng thái:</span> @include('admin._status-pill', ['status' => $post->status])</p>

            @if ($post->status === PostStatus::Pending)
                <div data-testid="moderation-actions">
                    <form method="POST" action="{{ route('admin.posts.approve', $post->id) }}" onsubmit="return confirm('Duyệt và đăng bài này?')">
                        @csrf @method('PATCH')
                        <button type="submit" data-testid="approve">Duyệt và đăng bài</button>
                    </form>
                    <form method="POST" action="{{ route('admin.posts.reject', $post->id) }}" class="mod-reject" data-testid="reject-form">
                        @csrf @method('PATCH')
                        <label for="reject_reason">Lý do từ chối</label>
                        <p class="muted" id="reject_reason-hint">Bắt buộc khi từ chối, tối đa 500 ký tự.</p>
                        <textarea id="reject_reason" name="reject_reason" maxlength="500" required rows="3" @error('reject_reason') aria-invalid="true" aria-describedby="reject_reason-hint reject_reason-error" @else aria-describedby="reject_reason-hint" @enderror>{{ old('reject_reason') }}</textarea>
                        @error('reject_reason')<p class="error" id="reject_reason-error" style="margin: 0 0 12px;">{{ $message }}</p>@enderror
                        <button type="submit" class="outline danger" data-testid="reject">Từ chối bài</button>
                    </form>
                </div>
            @elseif ($post->status === PostStatus::Published)
                <p class="mod-note muted">Bài đang hiển thị trong cộng đồng. Ẩn bài nếu nội dung vi phạm.</p>
                <form method="POST" action="{{ route('admin.posts.hide', $post->id) }}" onsubmit="return confirm('Ẩn bài đã đăng này?')" data-testid="hide-form">
                    @csrf @method('PATCH')
                    <button type="submit" class="outline danger" data-testid="hide">Ẩn bài</button>
                </form>
            @else
                <p class="mod-note muted" style="margin: 0;" data-testid="no-actions">Bài ở trạng thái này không có thao tác kiểm duyệt.</p>
            @endif
        </section>

        <section class="card">
            <h2>Thông tin quản lý</h2>
            <dl class="meta-list" data-testid="post-meta">
                <dt>Mã bài</dt><dd>#{{ $post->id }}</dd>
                <dt>Tác giả</dt><dd>{{ $authorName ?? '—' }}</dd>
                <dt>Tạo lúc</dt><dd>{{ $post->created_at->format('d/m/Y H:i') }}</dd>
                <dt>Đăng lúc</dt><dd>{{ $post->published_at?->format('d/m/Y H:i') ?? '—' }}</dd>
                @if ($post->moderatedBy)
                    <dt>Kiểm duyệt bởi</dt><dd>{{ $post->moderatedBy->name }}@if ($post->moderated_at)<br><span class="muted">{{ $post->moderated_at->format('d/m/Y H:i') }}</span>@endif</dd>
                @endif
                @if ($post->reject_reason)
                    <dt>Lý do từ chối</dt><dd style="white-space: pre-line;">{{ $post->reject_reason }}</dd>
                @endif
            </dl>
        </section>
    </aside>
</div>
</div>
@endsection
