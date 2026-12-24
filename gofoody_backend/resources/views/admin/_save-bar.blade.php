<div class="card save-bar" @if ($hasUnsavedErrors ?? $errors->any()) data-unsaved="1" @endif>
    <span role="status" data-unsaved-note></span>
    @isset($cancel)
        <a href="{{ $cancel }}" class="btn-outline">Hủy</a>
    @endisset
    <button type="submit" @disabled($saveDisabled ?? false)>{{ $submit }}</button>
</div>
@pushOnce('head', 'admin-forms')
    <script type="module" src="{{ asset('js/admin-forms.js') }}"></script>
@endPushOnce
