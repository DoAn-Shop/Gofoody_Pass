<?php

// Menu web quản trị: nguồn duy nhất cho sidebar và breadcrumb trong admin/layout.blade.php.
// Chỉ trỏ tới route GET đã có. 'admin' => true: chỉ hiện cho Gate admin; route vẫn kiểm role:admin ở backend.
// 'active': mẫu routeIs() đánh dấu mục đang chọn (gồm trang con: xem, sửa, tạo). Không gọi route() ở đây vì config nạp trước routes.
return [
    ['label' => 'Tổng quan', 'icon' => 'home', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard'],
    ['label' => 'Đơn hàng', 'icon' => 'receipt', 'route' => 'admin.orders.index', 'active' => 'admin.orders.*'],
    ['key' => 'support', 'label' => 'Hỗ trợ khách hàng', 'icon' => 'headset', 'items' => [
        ['label' => 'Chat hỗ trợ', 'route' => 'admin.chat', 'active' => 'admin.chat'],
        ['label' => 'Yêu cầu hỗ trợ', 'route' => 'admin.support-requests.index', 'active' => 'admin.support-requests.*'],
    ]],
    ['key' => 'catalog', 'label' => 'Hàng hóa & kho', 'icon' => 'box', 'items' => [
        ['label' => 'Sản phẩm', 'route' => 'admin.products.index', 'active' => 'admin.products.*'],
        ['label' => 'Danh mục', 'route' => 'admin.categories.index', 'active' => 'admin.categories.*', 'admin' => true],
        ['label' => 'Lô hàng', 'route' => 'admin.batches.index', 'active' => 'admin.batches.*'],
        ['label' => 'Lịch sử kho', 'route' => 'admin.stock-movements.index', 'active' => 'admin.stock-movements.*'],
    ]],
    ['key' => 'community', 'label' => 'Cộng đồng & đánh giá', 'icon' => 'community', 'items' => [
        ['label' => 'Bài cộng đồng', 'route' => 'admin.posts.index', 'active' => 'admin.posts.*'],
        ['label' => 'Báo cáo cộng đồng', 'route' => 'admin.post-reports.index', 'active' => 'admin.post-reports.*'],
        ['label' => 'Báo cáo đánh giá', 'route' => 'admin.review-reports.index', 'active' => 'admin.review-reports.*', 'admin' => true],
    ]],
    ['key' => 'promo', 'label' => 'Khuyến mãi', 'icon' => 'tag', 'items' => [
        ['label' => 'Mã giảm giá', 'route' => 'admin.coupons.index', 'active' => 'admin.coupons.*', 'admin' => true],
        ['label' => 'Minigame', 'route' => 'admin.minigame.index', 'active' => 'admin.minigame.*', 'admin' => true],
        ['label' => 'Banner trang chủ', 'route' => 'admin.banners.index', 'active' => 'admin.banners.*', 'admin' => true],
    ]],
    ['key' => 'system', 'label' => 'Hệ thống', 'icon' => 'settings', 'items' => [
        ['label' => 'Tài khoản', 'route' => 'admin.users.index', 'active' => 'admin.users.*', 'admin' => true],
        ['label' => 'Cấu hình', 'route' => 'admin.settings.edit', 'active' => 'admin.settings.*', 'admin' => true],
        ['label' => 'Nhật ký thao tác', 'route' => 'admin.activity-logs.index', 'active' => 'admin.activity-logs.*', 'admin' => true],
    ]],
];
