<?php

return [
    // Mật khẩu chung cho tài khoản demo do DatabaseSeeder tạo; điền trong .env
    'seed_default_password' => env('SEED_DEFAULT_PASSWORD'),

    // Cloudinary qua HTTP client của Laravel; secret chỉ dùng để ký, không gửi đi, không ghi log.
    'cloudinary' => [
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'api_key' => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
        'folder' => env('CLOUDINARY_FOLDER', 'gofoody'),
    ],

    'android_apk_url' => env('ANDROID_APK_URL'),

    'sepay' => [
        'enabled' => env('SEPAY_LIVE_ENABLED', false),
        'account' => env('SEPAY_LIVE_ACCOUNT'), // tài khoản chính: chỉ để đối chiếu webhook, không trả ra API
        'va' => env('SEPAY_LIVE_VA'),
        'bank' => env('SEPAY_LIVE_BANK'),
        'holder' => env('SEPAY_LIVE_HOLDER'),
        'secret' => env('SEPAY_LIVE_WEBHOOK_SECRET'),
        'database' => env('SEPAY_LIVE_DATABASE'),
        'api_token' => env('SEPAY_LIVE_API_TOKEN'),
    ],

    // VNPay 2.1.0; hash_secret chỉ dùng để ký/kiểm chữ ký, không gửi đi, không ghi log.
    // ipn_url đăng ký trên portal VNPay (không gửi qua tham số), ở đây chỉ để vnpay:check hiển thị.
    'vnpay' => [
        // Chỉ bật tạo mới. IPN vẫn cần xử lý khi ngừng nhận đơn.
        'enabled' => env('VNPAY_ENABLED', false),
        'txn_prefix' => env('VNPAY_TXN_PREFIX'),
        'tmn_code' => env('VNPAY_TMN_CODE'),
        'hash_secret' => env('VNPAY_HASH_SECRET'),
        'url' => env('VNPAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'),
        'version' => env('VNPAY_VERSION', '2.1.0'),
        'return_url' => env('VNPAY_RETURN_URL'),
        'ipn_url' => env('VNPAY_IPN_URL'),
        // Chờ thêm sau reserved_until rồi scheduler mới nhả hàng: IPN của lần trả sát giờ kịp về.
        'release_grace_minutes' => 5,
    ],

    // OTP giao hàng: số lần khách tạo lại mã trong một lượt giao. TTL/số lần sai/thời gian khóa ở settings (otp_*).
    'otp' => [
        'max_regenerations' => 3,
    ],

    // QR đơn: host HTTPS cố định của Firebase Hosting (assetlinks.json + trang dự phòng /o/<token>), không phải backend.
    // Đổi host thì đổi cùng android:host trong AndroidManifest.xml của app.
    'qr' => [
        'base_url' => env('QR_BASE_URL', 'https://gofoody-f6336.web.app'),
    ],

    // Chatbot: một lớp OpenAI-compatible, chọn provider bằng AI_PROVIDER; không tự chuyển provider khi lỗi.
    // extra: tham số riêng từng provider, gộp vào body (DeepSeek tắt thinking; OpenAI không nhận khóa này).
    'ai' => [
        'provider' => env('AI_PROVIDER', 'deepseek'),
        'timeout' => (int) env('AI_TIMEOUT_SECONDS', 20),
        'max_tokens' => 1500,
        // Khi tắt bộ nhớ, Bếp AI chỉ dùng 6 tin nhắn gần nhất trong hội thoại.
        'memory' => (bool) env('AI_MEMORY', true),
        'providers' => [
            'deepseek' => [
                'api_key' => env('DEEPSEEK_API_KEY'),
                'base_url' => env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'),
                'model' => env('DEEPSEEK_MODEL', 'deepseek-flash'),
                'extra' => ['thinking' => ['type' => 'disabled']],
            ],
            'openai' => [
                'api_key' => env('OPENAI_API_KEY'),
                'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
                'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
                'extra' => [],
            ],
        ],
    ],
];
