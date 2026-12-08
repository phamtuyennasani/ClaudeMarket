import { usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, ref, toValue, watchEffect } from 'vue';
import type { MaybeRefOrGetter } from 'vue';
import type { BreadcrumbItem } from '@/types';

/**
 * Đường dẫn ở thanh trên của trang có tên riêng (mã phiếu, tên khách, tên nhân viên).
 * Trang thường khai báo đường dẫn cố định trong defineOptions; trang cần tên lấy từ dữ liệu thì gọi useCrumbs.
 */
export const pageCrumbs = ref<{
    owner: string;
    items: BreadcrumbItem[];
} | null>(null);

export function useCrumbs(items: MaybeRefOrGetter<BreadcrumbItem[]>): void {
    const owner = usePage().component;

    watchEffect(() => {
        pageCrumbs.value = { owner, items: toValue(items) };
    });

    onBeforeUnmount(() => {
        if (pageCrumbs.value?.owner === owner) {
            pageCrumbs.value = null;
        }
    });
}
