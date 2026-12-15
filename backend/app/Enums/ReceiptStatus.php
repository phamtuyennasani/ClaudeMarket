<?php

namespace App\Enums;

enum ReceiptStatus: string
{
    // Thương lái đang soạn, vựa chưa thấy.
    case Draft = 'draft';
    // Thương lái đã gửi, chờ vựa nhận hàng.
    case Waiting = 'waiting';
    // Vựa đã nhận nhưng có dòng thiếu, chờ thương lái xác nhận phần thiếu.
    case Short = 'short';
    // Vựa đã nhận đủ.
    case Received = 'received';
    // Thương lái đã hoàn tất phiếu.
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Lưu nháp',
            self::Waiting => 'Chờ nhận hàng',
            self::Short => 'Chờ thương lái xác nhận phần thiếu',
            self::Received => 'Đã nhận hàng',
            self::Completed => 'Hoàn tất',
            self::Cancelled => 'Đã hủy',
        };
    }

    /** Tên trạng thái trên CRM. */
    public function crmLabel(): string
    {
        return match ($this) {
            self::Draft => 'Lưu nháp',
            self::Waiting => 'Chờ vựa nhận hàng',
            self::Short => 'Nhận thiếu hàng',
            self::Received => 'Đã nhận hàng',
            self::Completed => 'Hoàn tất',
            self::Cancelled => 'Hủy',
        };
    }

    /** Thương lái còn sửa được toàn bộ phiếu. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Waiting], true);
    }

    /** Đã nhận hàng và chưa hoàn tất: còn nhập giá và điều chỉnh tồn được. */
    public function isPricing(): bool
    {
        return in_array($this, [self::Short, self::Received], true);
    }

    public function isReceived(): bool
    {
        return in_array($this, [self::Short, self::Received, self::Completed], true);
    }
}
