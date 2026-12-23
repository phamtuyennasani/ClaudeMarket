import {
    IconAlert,
    IconBell,
    IconClock,
    IconSend,
    IconStore,
    IconTablet,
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
        schedule_id?: number;
        stall_id?: number;
        /** Số bản dựng của app vựa (thông báo `app.release`). */
        build?: number;
        receipt_id?: number;
        shift_id?: number;
        lot_id?: number;
        announcement_id?: number;
    };
    read_at: string | null;
    created_at: string;
};

/** Thông báo "Có bản app vựa mới" và tham số đường dẫn làm bảng tải app tự mở (shell/AppDownload.vue). */
export const APP_RELEASE_KIND = 'app.release';
export const APP_RELEASE_QUERY = 'app_release';

/** Nhóm của thông báo, dùng để ghi dòng "Hôm nay 09:00 · Ca và chốt ca". */
export function notificationGroup(item: NotificationItem): string {
    if (item.kind === 'mam.digest') return 'Bản tin Mầm';
    if (item.kind === APP_RELEASE_KIND) return 'App vựa';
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
    if (item.kind === APP_RELEASE_KIND) {
        return { icon: IconTablet, box: 'bg-brand-soft text-brand-strong' };
    }

    if (item.kind.startsWith('shift.')) {
        return { icon: IconStore, box: 'bg-warn-bg text-warn-fg' };
    }

    if (item.kind.includes('overdue') || item.kind.includes('reminder')) {
        return { icon: IconClock, box: 'bg-danger-bg text-danger-fg' };
    }

    if (item.kind.includes('short') || item.kind === 'receipt.over') {
        return { icon: IconAlert, box: 'bg-amber-bg text-amber-fg' };
    }

    if (item.kind.includes('price')) {
        return { icon: IconTag, box: 'bg-info-bg text-info-fg' };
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
    if (item.kind === 'mam.digest' && item.data.schedule_id)
        return '/?mam_schedule=' + item.data.schedule_id;

    // Có bản app vựa mới: mở trang Thông báo kèm bảng tải app trên thanh trên. Khớp với WebPush::target().
    if (item.kind === APP_RELEASE_KIND) {
        return `/notifications?${APP_RELEASE_QUERY}=1`;
    }

    if (item.data.receipt_id) {
        return `/receipts/${item.data.receipt_id}`;
    }

    // Vựa vừa chốt ca: mở thẳng ca đó để nhận tiền và xác nhận.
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
