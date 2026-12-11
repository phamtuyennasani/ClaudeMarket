<?php

return [

    /*
    | Proxy được tin để đọc địa chỉ mạng thật của người dùng từ header X-Forwarded-*.
    | Giới hạn đăng nhập và giới hạn tần suất tính theo địa chỉ này: đặt sai thì mọi người dùng
    | sau proxy chung một địa chỉ (cùng bị chặn), hoặc kẻ tấn công tự khai địa chỉ giả.
    |
    | Để trống (mặc định): không tin proxy nào, máy chủ chạy thẳng không qua proxy.
    | Sau Cloudflare hay bộ cân bằng tải: liệt kê dải IP của proxy, cách nhau bằng dấu phẩy.
    | Chỉ dùng "*" khi máy chủ chỉ nhận kết nối từ proxy (tường lửa chặn truy cập thẳng).
    */
    'proxies' => env('TRUSTED_PROXIES'),

];
