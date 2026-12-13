{{-- Lỗi kiểm tra cấu hình Minigame (validation + nghiệp vụ); layout chỉ hiện một số khóa lỗi cố định. --}}
@if ($errors->any())
    <div class="flash flash-error" role="alert" data-testid="minigame-errors">
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
