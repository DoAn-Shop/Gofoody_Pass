<ul data-image-preview role="list" aria-label="Ảnh mới, chưa lưu" data-testid="image-preview" hidden></ul>
<label class="tile-add" for="{{ $id }}">
    @include('admin._icon', ['name' => 'plus', 'class' => '']){{ $label }}
    <input type="file" id="{{ $id }}" name="{{ $name }}" accept="image/jpeg,image/png,image/webp" @if ($multiple) multiple @endif
        data-max-count="{{ $maxCount }}" data-max-file="{{ \App\Services\Media\CloudinaryService::MAX_MB * 1024 * 1024 }}" data-max-total="{{ ini_parse_quantity(ini_get('post_max_size')) ?: '' }}"
        aria-invalid="{{ $imageErrors ? 'true' : 'false' }}" aria-describedby="{{ $imageErrors ? 'image-server-error ' : '' }}images-hint {{ $id }}-problem">
</label>
@pushOnce('head', 'admin-forms')
    <script type="module" src="{{ asset('js/admin-forms.js') }}"></script>
@endPushOnce
