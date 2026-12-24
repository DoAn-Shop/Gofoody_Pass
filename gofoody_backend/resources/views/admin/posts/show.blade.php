@extends('admin.layout')

@section('title', 'Bài cộng đồng #'.$post->id)

@php
    use App\Enums\PostStatus;
    $authorName = $post->user?->name ?: null;
    $steps = $post->steps ?? [];
@endphp

@section('content')
<div class="page">
    <section class="page-head" data-testid="post-header">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.posts.index'])</p>
            <div>
                <div class="page-title">
                    <h1>{{ $post->title }}</h1>
                    @include('admin._status-pill', ['status' => $post->status])
                </div>
                <p class="wrap-text">Bài #{{ $post->id }} · Tác giả <strong>{{ $authorName ?? 'Không rõ' }}</strong> · Tạo lúc {{ $post->created_at->format('d/m/Y H:i') }}</p>
            </div>
        </div>
    </section>
    @error('post')
        <div class="flash flash-error" role="alert" data-testid="action-error"><p>{{ $message }}</p></div>
    @enderror
    <div class="cols">
        <div>
            <section class="card">
                <dl class="info">
                    <div><dt>Thời gian nấu</dt><dd>{{ $post->cook_minutes }} phút</dd></div>
                    <div><dt>Khẩu phần</dt><dd>{{ $post->servings }} người</dd></div>
                    <div><dt>Lượt thích</dt><dd>{{ $post->likes_count }}</dd></div>
                    <div><dt>Ảnh</dt><dd>{{ $post->images->count() }}</dd></div>
                </dl>
            </section>
            <section class="card">
                <h2>Mô tả</h2>
                @if (filled($post->description))
                    <p class="pre-line">{{ $post->description }}</p>
                @else
                    <p class="empty">Bài không có mô tả.</p>
                @endif
            </section>

            <section class="card">
                <h2>Ảnh <span class="muted">({{ $post->images->count() }})</span></h2>
                @if ($post->images->isEmpty())
                    <p class="empty" data-testid="post-images-empty">Bài không có ảnh.</p>
                @else
                    <ul class="image-grid" data-testid="post-images">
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
                    <dl class="rows ingredients" data-testid="post-ingredients">
                        @foreach ($post->ingredients as $ingredient)
                            <div>
                                <dt>{{ $ingredient->name }}
                                    @if ($ingredient->product)<br><small class="muted">Sản phẩm liên kết: {{ $ingredient->product->name_vi }}</small>@endif
                                </dt>
                                <dd>{{ $ingredient->amount ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </section>

            <section class="card">
                <h2>Các bước <span class="muted">({{ count($steps) }})</span></h2>
                @if (! $steps)
                    <p class="empty">Bài chưa có bước thực hiện.</p>
                @else
                    <ol class="fields" data-testid="post-steps">
                        @foreach ($steps as $step)
                            <li class="pre-line">{{ $step }}</li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <section class="card">
                <h2>Bình luận gần nhất <span class="muted">({{ $post->comments->count() }})</span></h2>
                @if ($post->comments->isEmpty())
                    <p class="empty" data-testid="post-comments-empty">Chưa có bình luận.</p>
                @else
                    <ul class="stack" role="list" data-testid="post-comments">
                        @foreach ($post->comments as $comment)
                            @php $commenter = $comment->user?->name ?: null; @endphp
                            <li class="cell-media">
                                <span class="avatar" aria-hidden="true">{{ $commenter ? mb_strtoupper(mb_substr($commenter, 0, 1)) : '?' }}</span>
                                <div class="fields">
                                    <p class="page-title">
                                        <strong>{{ $commenter ?? 'Không rõ' }}</strong>
                                        <span class="muted">{{ $comment->created_at->format('d/m/Y H:i') }}</span>
                                        @if ($comment->is_hidden)<span class="pill pill-muted">Đã ẩn</span>@endif
                                    </p>
                                    <p class="pre-line">{{ $comment->content }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div role="complementary" aria-label="Kiểm duyệt và thông tin quản lý">
            <section class="card" data-testid="moderation">
                <h2>Kiểm duyệt</h2>
                <p class="page-title"><span class="muted">Trạng thái:</span> @include('admin._status-pill', ['status' => $post->status])</p>

                @if ($post->status === PostStatus::Pending)
                    <div class="stack" data-testid="moderation-actions">
                        <form method="POST" action="{{ route('admin.posts.approve', $post->id) }}" onsubmit="return confirm('Duyệt và đăng bài này?')">
                            @csrf @method('PATCH')
                            <button type="submit" data-testid="approve">Duyệt và đăng bài</button>
                        </form>
                        <form method="POST" action="{{ route('admin.posts.reject', $post->id) }}" class="fields" data-testid="reject-form">
                            @csrf @method('PATCH')
                            <label for="reject_reason">Lý do từ chối</label>
                            <p class="muted" id="reject_reason-hint">Bắt buộc khi từ chối, tối đa 500 ký tự.</p>
                            <textarea id="reject_reason" name="reject_reason" maxlength="500" required rows="3" @error('reject_reason') aria-invalid="true" aria-describedby="reject_reason-hint reject_reason-error" @else aria-describedby="reject_reason-hint" @enderror>{{ old('reject_reason') }}</textarea>
                            @error('reject_reason')<p class="error" id="reject_reason-error" style="margin: 0 0 12px;">{{ $message }}</p>@enderror
                            <button type="submit" class="outline danger" data-testid="reject">Từ chối bài</button>
                        </form>
                    </div>
                @elseif ($post->status === PostStatus::Published)
                    <p class="muted">Bài đang hiển thị trong cộng đồng. Ẩn bài nếu nội dung vi phạm.</p>
                    <form method="POST" action="{{ route('admin.posts.hide', $post->id) }}" onsubmit="return confirm('Ẩn bài đã đăng này?')" data-testid="hide-form">
                        @csrf @method('PATCH')
                        <button type="submit" class="outline danger" data-testid="hide">Ẩn bài</button>
                    </form>
                @else
                    <p class="muted" style="margin: 0;" data-testid="no-actions">Bài ở trạng thái này không có thao tác kiểm duyệt.</p>
                @endif
            </section>

            <section class="card">
                <h2>Thông tin quản lý</h2>
                <dl class="info" data-testid="post-meta">
                    <div><dt>Mã bài</dt><dd>#{{ $post->id }}</dd></div>
                    <div><dt>Tác giả</dt><dd>{{ $authorName ?? '—' }}</dd></div>
                    <div><dt>Tạo lúc</dt><dd>{{ $post->created_at->format('d/m/Y H:i') }}</dd></div>
                    <div><dt>Đăng lúc</dt><dd>{{ $post->published_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
                    @if ($post->moderatedBy)
                        <div><dt>Kiểm duyệt bởi</dt><dd>{{ $post->moderatedBy->name }}@if ($post->moderated_at)<br><span class="muted">{{ $post->moderated_at->format('d/m/Y H:i') }}</span>@endif</dd></div>
                    @endif
                    @if ($post->reject_reason)
                        <div><dt>Lý do từ chối</dt><dd class="pre-line">{{ $post->reject_reason }}</dd></div>
                    @endif
                </dl>
            </section>
        </div>
    </div>
</div>
@endsection
