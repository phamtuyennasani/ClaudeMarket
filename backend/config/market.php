<?php

return [

    // Múi giờ nghiệp vụ: ngày của ca, hạn giá báo và tuổi lô tính theo giờ này.
    'timezone' => env('MARKET_TIMEZONE', 'Asia/Ho_Chi_Minh'),

    // Số ngày sau ngày nhận hàng mà sạp còn được nhập giá báo.
    'bao_price_due_days' => (int) env('MARKET_BAO_PRICE_DUE_DAYS', 2),

    // Lô tồn quá số ngày này thì bị đánh dấu tồn lâu.
    'aging_days' => (int) env('MARKET_AGING_DAYS', 2),

    // Phiên đăng nhập không tích "ghi nhớ" hết hạn sau số giờ này.
    'session_hours' => (int) env('MARKET_SESSION_HOURS', 16),

    // Mật khẩu của các tài khoản mẫu do MarketDemoSeeder tạo, chỉ dùng ở máy phát triển.
    'demo_password' => env('MARKET_DEMO_PASSWORD'),

    'media' => [
        'disk' => env('MARKET_MEDIA_DISK', 'local'),
        'image_max_kb' => 15 * 1024,
        'video_max_kb' => 200 * 1024,
    ],

];
