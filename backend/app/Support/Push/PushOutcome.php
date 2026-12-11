<?php

namespace App\Support\Push;

/** Kết quả gửi thông báo đẩy tới một máy. */
enum PushOutcome: string
{
    case Sent = 'sent';

    /** Token không còn dùng được (gỡ app, hết hạn, sai dự án): xóa máy này khỏi danh sách nhận. */
    case InvalidToken = 'invalid_token';

    /** Lỗi tạm thời hoặc chưa cấu hình: giữ máy, lần sau gửi tiếp. */
    case Failed = 'failed';
}
