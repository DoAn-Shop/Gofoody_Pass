{{-- Sidebar nhóm cha/con. $nav do layout dựng từ config/admin_nav.php, đã lọc theo Gate admin và đánh dấu 'current'.
     Nhóm dùng <details>/<summary> (bàn phím có sẵn); nhóm chứa trang hiện tại mở sẵn. Thu gọn thành cột icon: admin-shell.js. --}}
<nav aria-label="Điều hướng quản trị" data-testid="admin-sidebar">
    <ul class="nav">
        @foreach ($nav as $entry)
            @if (isset($entry['items']))
                <li class="nav-group">
                    <details data-nav-group="{{ $entry['key'] }}" @if ($entry['open']) open data-has-current @endif>
                        <summary @class(['has-current' => $entry['open']])>
                            @include('admin._icon', ['name' => $entry['icon']])
                            <span class="nav-label">{{ $entry['label'] }}</span>
                            @include('admin._icon', ['name' => 'chevron', 'class' => 'nav-chevron'])
                        </summary>
                        <ul class="nav-sub">
                            <li class="nav-sub-title" aria-hidden="true">{{ $entry['label'] }}</li>
                            @foreach ($entry['items'] as $item)
                                <li><a href="{{ route($item['route']) }}"@if ($item['current']) aria-current="page"@endif><span class="nav-label">{{ $item['label'] }}</span></a></li>
                            @endforeach
                        </ul>
                    </details>
                </li>
            @else
                <li><a href="{{ route($entry['route']) }}"@if ($entry['current']) aria-current="page"@endif>@include('admin._icon', ['name' => $entry['icon']])<span class="nav-label">{{ $entry['label'] }}</span></a></li>
            @endif
        @endforeach
    </ul>
</nav>
