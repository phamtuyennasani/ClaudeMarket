import type { ReceiptStatus, Tone } from '@/types';

// Tên và màu của các trạng thái, dùng thống nhất ở mọi trang.

export const RECEIPT_STATUS: Record<
    ReceiptStatus,
    { label: string; short: string; tone: Tone }
> = {
    draft: { label: 'Lưu nháp', short: 'Lưu nháp', tone: 'idle' },
    waiting: {
        label: 'Chờ vựa nhận hàng',
        short: 'Chờ vựa nhận',
        tone: 'info',
    },
    short: { label: 'Nhận thiếu hàng', short: 'Nhận thiếu hàng', tone: 'warn' },
    received: { label: 'Đã nhận hàng', short: 'Đã nhận hàng', tone: 'teal' },
    completed: { label: 'Hoàn tất', short: 'Hoàn tất', tone: 'ok' },
    cancelled: { label: 'Hủy', short: 'Hủy', tone: 'danger' },
};

/**
 * Nhãn "Nhận dư hàng": vựa nhận nhiều hơn phiếu mà thương lái chưa xử lý phần dư. Đi kèm trạng thái
 * Nhận thiếu hàng hoặc Đã nhận hàng, không phải một trạng thái riêng của phiếu.
 */
export const RECEIPT_OVER: { value: string; label: string; tone: Tone } = {
    value: 'over',
    label: 'Nhận dư hàng',
    tone: 'amber',
};

export const RECEIPT_ORDER: ReceiptStatus[] = [
    'draft',
    'waiting',
    'short',
    'received',
    'completed',
    'cancelled',
];

export const PAYMENT_STATUS: Record<string, { label: string; tone: Tone }> = {
    paid: { label: 'Trả đủ', tone: 'ok' },
    partial: { label: 'Trả một phần', tone: 'amber' },
    debt: { label: 'Ghi nợ', tone: 'warn' },
};

export const PAYABLE_STATUS: Record<string, { label: string; tone: Tone }> = {
    paid: { label: 'Đã trả', tone: 'ok' },
    unpaid: { label: 'Chưa trả', tone: 'warn' },
    waiting: { label: 'Thiếu giá vốn', tone: 'amber' },
};

/** Nhóm việc cần xử lý ở Tổng quan và thanh bên. */
export const TODO_GROUPS: Record<
    string,
    { label: string; tone: Tone; href: string }
> = {
    waiting: {
        label: 'Chờ vựa nhận hàng',
        tone: 'info',
        href: '/receipts?status=waiting',
    },
    short: {
        label: 'Nhận thiếu, chờ xác nhận',
        tone: 'warn',
        href: '/receipts?status=short',
    },
    over: {
        label: 'Nhận dư, chờ lập phiếu cho phần dư',
        tone: 'amber',
        href: '/receipts?status=over',
    },
    bao_overdue: {
        label: 'Quá hạn chưa có giá cho lái',
        tone: 'danger',
        href: '/receipts?overdue=1',
    },
    missing_cost: {
        label: 'Có giá cho lái, chờ nhập giá vốn',
        tone: 'amber',
        href: '/receipts?status=received',
    },
    unclosed_shifts: {
        label: 'Vựa chưa chốt ca',
        tone: 'warn',
        href: '/shifts?status=open',
    },
    unconfirmed_shifts: {
        label: 'Ca chờ xác nhận',
        tone: 'amber',
        href: '/shifts?status=pending',
    },
};
