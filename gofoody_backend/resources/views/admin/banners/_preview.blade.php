{{-- Xem trước gần giống thẻ banner trên app: chữ bên trái, toàn ảnh bên phải (contain, không cắt). --}}
@php
    $title = $banner['title_vi'] ?? '';
    $subtitle = $banner['subtitle_vi'] ?? null;
    $image = $banner['image_url'] ?? null;
@endphp
@once
    @push('head')
        <style>
            .banner-preview { display: flex; width: 320px; max-width: 100%; height: 96px; border: 1px solid var(--border); border-radius: 12px; overflow: hidden; background: var(--surface); }
            .banner-preview-text { flex: 1; min-width: 0; padding: 10px 12px; display: flex; flex-direction: column; justify-content: center; gap: 2px; }
            .banner-preview-text strong { color: var(--text-strong); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
            .banner-preview-text span { font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .banner-preview-media { width: 38%; flex: none; display: flex; align-items: center; justify-content: center; background: var(--image-placeholder); color: var(--text-muted); font-size: 12px; }
            /* Như app: có ảnh thì nửa thẻ; lớp chính contain = toàn ảnh, không cắt/méo. Khoảng trống do khác tỷ lệ
               lấp bằng nền phụ: chính ảnh đó cover, mờ nhẹ, phủ màu nền (chỉ nằm trong khối ảnh). */
            .banner-preview-media.has-image { width: 50%; position: relative; isolation: isolate; overflow: hidden; }
            .banner-preview-media img { width: 100%; height: 100%; object-fit: contain; display: block; }
            .banner-preview-media .banner-preview-bg { position: absolute; inset: 0; z-index: -2; object-fit: cover; filter: blur(6px); transform: scale(1.1); }
            .banner-preview-dim { position: absolute; inset: 0; z-index: -1; background: var(--surface); opacity: .6; }
        </style>
    @endpush
@endonce
<div class="banner-preview" data-testid="banner-preview">
    <div class="banner-preview-text">
        <strong>{{ $title }}</strong>
        @if ($subtitle)<span class="muted">{{ $subtitle }}</span>@endif
    </div>
    <div class="banner-preview-media{{ $image ? ' has-image' : '' }}">
        @if ($image)
            <img class="banner-preview-bg" src="{{ $image }}" alt="" aria-hidden="true" loading="lazy"><span class="banner-preview-dim" aria-hidden="true"></span>
            <img src="{{ $image }}" alt="" loading="lazy">
        @else
            <span aria-hidden="true">Không ảnh</span>
        @endif
    </div>
</div>
