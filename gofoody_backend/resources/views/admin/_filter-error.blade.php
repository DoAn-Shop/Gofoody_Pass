@if ($errors->hasAny($fields))
    <div class="flash flash-error" role="alert" data-testid="filter-error">
        @foreach ($fields as $field)
            @error($field)<p>{{ $message }}</p>@enderror
        @endforeach
    </div>
@endif
