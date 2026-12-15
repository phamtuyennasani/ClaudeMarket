import type { ShiftSlot } from '@/types';

/** Lựa chọn của ô lọc loại ca, chỉ hiện khi có vựa bán 2 ca mỗi ngày. */
export const SLOT_OPTIONS: { id: ShiftSlot; name: string }[] = [
    { id: 'morning', name: 'Ca sáng' },
    { id: 'night', name: 'Ca tối' },
    { id: 'full', name: 'Ca cả ngày' },
];
