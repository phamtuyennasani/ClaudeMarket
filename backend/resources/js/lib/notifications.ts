import {
    IconAlert,
    IconBell,
    IconClock,
    IconSend,
    IconStore,
    IconTag,
    IconTruck,
} from '@/lib/icons';
import type { CrmIcon } from '@/lib/icons';

// Thông báo gửi tới người dùng CRM và trang cần mở khi bấm vào.

export type NotificationItem = {
    id: string;
    kind: string;
    title: string;
    body: string;
    data: {
        stall_id?: number;
        receipt_id?: number;
        shift_id?: number;
        lot_id?: number;
        announcement_id?: number;
    };
    read_at: string | null;
    created_at: string;
};

/** Nhóm của thông báo, dùng để ghi dòng "Hôm nay 09:00 · Ca và chốt ca". */
export function notificationGroup(item: NotificationItem): string {
    if (item.kind.startsWith('shift.')) {
        return 'Ca và chốt ca';
    }

    if (item.kind.startsWith('receipt.') || item.kind.startsWith('lot.')) {
        return 'Nhập hàng';
    }

    if (item.kind === 'announcement') {
        return 'Thông báo chung';
    }

    return 'Hệ thống';
}

/** Biểu tượng và màu ô biểu tượng của thông báo, theo bảng thông báo của bộ mẫu. */
export function notificationLook(item: NotificationItem): {
    icon: CrmIcon;
    box: string;
} {
    if (item.kind.startsWith('shift.')) {
        return { icon: IconStore, box: 'bg-[#ffefe2] text-[#9a3412]' };
    }

    if (item.kind.includes('overdue') || item.kind.includes('reminder')) {
        return { icon: IconClock, box: 'bg-[#fdecec] text-[#b42318]' };
    }

    if (item.kind.includes('short')) {
        return { icon: IconAlert, box: 'bg-[#fef3c7] text-[#92400e]' };
    }

    if (item.kind.includes('price')) {
        return { icon: IconTag, box: 'bg-[#e7effe] text-[#1d4ed8]' };
    }

    if (item.kind.startsWith('receipt.')) {
        return { icon: IconTruck, box: 'bg-brand-soft text-brand-strong' };
    }

    if (item.kind === 'announcement') {
        return { icon: IconSend, box: 'bg-brand-soft text-brand-strong' };
    }

    return { icon: IconBell, box: 'bg-idle-bg text-ink-2' };
}

/** Đường dẫn của chứng từ mà thông báo nhắc tới; không có thì về trang Thông báo. */
export function notificationTarget(item: NotificationItem): string {
    if (item.data.receipt_id) {
        return `/receipts/${item.data.receipt_id}`;
    }

    // Sạp vừa chốt ca: mở thẳng ca đó để nhận tiền và xác nhận.
    if (item.kind === 'shift.closed' && item.data.shift_id) {
        return `/shifts/${item.data.shift_id}`;
    }

    if (item.kind.startsWith('shift.')) {
        return item.data.stall_id
            ? `/shifts?stall_id=${item.data.stall_id}`
            : '/shifts';
    }

    return '/notifications';
}
