@if ($url)
    <img class="thumb" src="{{ $url }}" alt="" loading="lazy">
@else
    <span class="thumb">@include('admin._icon', ['name' => 'image', 'class' => ''])<span class="sr-only">Chưa có ảnh</span></span>
@endif
