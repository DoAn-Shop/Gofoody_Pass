@php
    $title = $banner['title_vi'] ?? '';
    $subtitle = $banner['subtitle_vi'] ?? null;
    $image = $banner['image_url'] ?? null;
@endphp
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
