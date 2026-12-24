@extends('admin.layout')

@section('title', 'Banner trang chủ')

@php
    $targetLabel = function (array $b) use ($categories, $products) {
        $id = $b['target']['id'] ?? null;
        return match ($b['target']['type'] ?? null) {
            'category' => 'Danh mục: '.($categories[$id] ?? "#{$id}"),
            'product' => 'Sản phẩm: '.($products[$id] ?? "#{$id}"),
            'on_sale' => 'Sản phẩm đang giảm giá',
            'none' => 'Không mở trang nào',
            default => 'Không hợp lệ',
        };
    };
    $issueText = [
        'invalid' => 'Dữ liệu không hợp lệ: app bỏ qua banner này. Hãy mở Sửa để lưu lại.',
        'category_hidden' => 'Danh mục đích đang ẩn hoặc đã xóa: app không hiện banner này.',
        'product_hidden' => 'Sản phẩm đích đang ẩn, đã xóa, không tồn tại hoặc thuộc danh mục ẩn: app không hiện banner này.',
    ];
    $full = count($items) >= $max;
@endphp

@section('content')
<div class="page">
    @include('admin._list-head', ['title' => 'Banner trang chủ', 'count' => count($items), 'unit' => 'banner',
        'create' => ! $malformed && ! $full ? [route('admin.banners.create'), 'Thêm banner', 'banner-create-link'] : null])
    @error('banner')
        <div class="flash flash-error" role="alert" data-testid="banner-error"><p>{{ $message }}</p></div>
    @enderror
    @if ($errors->hasAny(['version', 'direction']))
        <div class="flash flash-error" role="alert"><p>Thao tác không hợp lệ. Hãy tải lại trang rồi thử lại.</p></div>
    @endif

    @if ($malformed)
        <div class="flash flash-error" role="alert" data-testid="banner-malformed">
            <p>{{ __('api.banner.malformed') }}</p>
        </div>
    @else
        @if ($full)
            <p class="muted" data-testid="banner-limit">Đã đủ {{ $max }} banner. Xóa bớt một banner để thêm mới.</p>
        @endif
        <div class="card list-card">
            @if ($items === [])
                <div class="empty" data-testid="banners-empty">
                    <p>Chưa có banner. Trang chủ app sẽ ẩn khu vực banner.</p>
                </div>
            @else
                <div class="table-wrap">
                    <table class="wrap-text" data-testid="banners-table">
                        <thead>
                            <tr>
                                <th scope="col" class="num">#</th>
                                <th scope="col">Xem trước</th>
                                <th scope="col">Đích khi bấm</th>
                                <th scope="col">Trạng thái</th>
                                <th scope="col">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $i => $b)
                                @php $b = is_array($b) ? $b : []; $issue = $issues[$i]; $title = $b['title_vi'] ?? 'Banner '.($i + 1); @endphp
                                <tr data-testid="banner-row">
                                    <td class="num">{{ $i + 1 }}</td>
                                    <td>
                                        @include('admin.banners._preview', ['banner' => $b])
                                        @if (filled($b['title_en'] ?? null))
                                            <span class="sub">EN: {{ $b['title_en'] }}</span>
                                        @else
                                            <span class="sub">EN: dùng tiêu đề tiếng Việt</span>
                                        @endif
                                    </td>
                                    <td>{{ $targetLabel($b) }}</td>
                                    <td>
                                        @if ($issue === 'inactive')
                                            <span class="pill pill-muted">Đã tắt</span>
                                        @elseif ($issue)
                                            <span class="pill pill-warn">Không hiển thị</span>
                                            <br><span class="muted" data-testid="banner-issue">{{ $issueText[$issue] }}</span>
                                        @else
                                            <span class="pill">Đang hiện</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="actions">
                                            <a href="{{ route('admin.banners.edit', $i) }}" class="btn-outline" aria-label="Sửa {{ $title }}">Sửa</a>
                                            @if ($issue !== 'invalid')
                                                <form method="POST" action="{{ route('admin.banners.toggle', $i) }}" data-testid="banner-toggle-form">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="version" value="{{ $version }}">
                                                    <button type="submit" class="outline" aria-label="{{ $issue === 'inactive' ? 'Bật' : 'Tắt' }} {{ $title }}">{{ $issue === 'inactive' ? 'Bật' : 'Tắt' }}</button>
                                                </form>
                                            @endif
                                            @foreach (['up' => 'Lên', 'down' => 'Xuống'] as $dir => $word)
                                                @if (($dir === 'up' && $i > 0) || ($dir === 'down' && $i < count($items) - 1))
                                                    <form method="POST" action="{{ route('admin.banners.move', $i) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="version" value="{{ $version }}">
                                                        <input type="hidden" name="direction" value="{{ $dir }}">
                                                        <button type="submit" class="outline icon-btn" title="{{ $word }}" aria-label="Đưa {{ $title }} {{ mb_strtolower($word) }}">@include('admin._icon', ['name' => 'chevron', 'class' => $dir === 'up' ? 'turn-up' : ''])</button>
                                                    </form>
                                                @endif
                                            @endforeach
                                            <form method="POST" action="{{ route('admin.banners.destroy', $i) }}" data-testid="banner-delete-form" onsubmit="return confirm('Xóa banner này khỏi trang chủ app? Ảnh vẫn được giữ trên Cloudinary.')">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="version" value="{{ $version }}">
                                                <button type="submit" class="outline danger" aria-label="Xóa {{ $title }}">Xóa</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
