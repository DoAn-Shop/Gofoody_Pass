@error('bulk')
    <div class="flash flash-error" role="alert" data-testid="bulk-error"><p>{{ $message }}</p></div>
@enderror
@if (session('bulk_kept'))
    <div class="flash {{ session('bulk_kept_notice') ? 'flash-notice' : 'flash-error' }}" role="{{ session('bulk_kept_notice') ? 'status' : 'alert' }}" data-testid="bulk-kept">
        <p>{{ count(session('bulk_kept')) }} mục {{ session('bulk_kept_label', 'được giữ lại') }}:</p>
        <ul>
            @foreach (session('bulk_kept') as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>
    </div>
@endif
