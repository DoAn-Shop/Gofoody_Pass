@if ($imageErrors)
    <div class="flash flash-error" id="image-server-error" role="alert" data-testid="image-error">
        @foreach ($imageErrors as $message)<p>{{ $message }}</p>@endforeach
    </div>
@endif
@if ($errors->any())
    <p class="error" data-testid="image-reselect">Ảnh mới chưa được lưu. Nếu bạn vừa chọn ảnh, hãy chọn lại trước khi lưu.</p>
@endif
