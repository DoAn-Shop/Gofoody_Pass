<?php

// Nội dung email (resources/views/mail). Thư dịch theo users.locale của người nhận.
return [
    'password_reset' => [
        'subject' => '[GoFoody] Mã đặt lại mật khẩu',
        'heading' => 'Đặt lại mật khẩu',
        'intro' => 'Mã xác nhận đặt lại mật khẩu của bạn là:',
        'expiry' => 'Mã có hiệu lực :minutes phút và chỉ dùng được 1 lần.',
        'ignore' => 'Nếu bạn không yêu cầu đặt lại mật khẩu, hãy bỏ qua email này.',
        'warning' => 'Không chia sẻ mã này với bất kỳ ai, kể cả nhân viên GoFoody.',
    ],
    // Liên kết đặt lại mật khẩu web quản trị và lời mời nhân sự.
    'account_link' => [
        'reset' => [
            'subject' => '[GoFoody] Đặt lại mật khẩu quản trị',
            'heading' => 'Đặt lại mật khẩu',
            'intro' => 'Bấm nút bên dưới để đặt mật khẩu mới cho tài khoản quản trị GoFoody của bạn.',
            'action' => 'Đặt mật khẩu mới',
            'expiry' => 'Liên kết có hiệu lực :minutes phút và chỉ dùng được 1 lần.',
            'ignore' => 'Nếu bạn không yêu cầu đặt lại mật khẩu, hãy bỏ qua email này.',
        ],
        'invite' => [
            'subject' => '[GoFoody] Lời mời tham gia',
            'heading' => 'Bạn được mời tham gia GoFoody',
            'intro' => 'Quản trị viên đã cấp cho bạn tài khoản :role. Bấm nút bên dưới để tự đặt mật khẩu.',
            'action' => 'Thiết lập mật khẩu',
            'expiry' => 'Liên kết có hiệu lực :hours giờ và chỉ dùng được 1 lần.',
            'ignore' => 'Nếu bạn không biết về lời mời này, hãy bỏ qua email.',
        ],
    ],
];
