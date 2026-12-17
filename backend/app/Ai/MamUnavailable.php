<?php

namespace App\Ai;

use Illuminate\Http\Exceptions\HttpResponseException;

/** Chỉ trả thông báo CRM. Không hiển thị lỗi gốc có thể chứa khóa, ảnh hoặc lời nhắc. */
final class MamUnavailable extends HttpResponseException
{
    public function __construct(string $message = 'Phản hồi của dịch vụ AI không hợp lệ. Hãy thử lại.', int $status = 502)
    {
        parent::__construct(response()->json(['message' => $message], $status)->header('Cache-Control', 'private, no-store'));
    }

    public static function fromStatus(int $status, bool $image): self
    {
        return new self(match ($status) {
            401, 403 => 'API key không hợp lệ hoặc không được phép sử dụng mô hình này.',
            402 => 'Tài khoản dịch vụ AI không đủ hạn mức.',
            429 => 'Dịch vụ AI đang giới hạn lượt gọi. Vui lòng thử lại sau.',
            400, 404, 422 => $image ? 'Dịch vụ AI không nhận ảnh này. Hãy thử dán tin nhắn hoặc dùng model hỗ trợ ảnh và gọi công cụ.' : 'Dịch vụ AI từ chối cấu hình. Kiểm tra tên mô hình và khả năng gọi công cụ.',
            default => 'Dịch vụ AI tạm thời chưa phản hồi. Hãy thử lại sau.',
        });
    }
}
