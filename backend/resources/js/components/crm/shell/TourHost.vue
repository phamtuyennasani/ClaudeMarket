<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { onUnmounted, watch } from 'vue';
import {
    isTourActive,
    startMainTour,
    startPageTour,
    stopTour,
    syncTourState,
    tourState,
} from '@/lib/tourRunner';
import { MAIN_TOUR, PAGE_TOURS } from '@/lib/tours';

// Tự mở hướng dẫn từng bước cho người mới (nội dung ở lib/tours.ts):
// - Lần đầu vào CRM: phần giới thiệu, đi hết thì nối luôn hướng dẫn của trang đang mở.
// - Sau đó: hướng dẫn của mỗi trang ở lần đầu mở trang đó.
// Không tự mở khi người dùng tắt ở menu Trợ giúp, khi trang đang mở sẵn hộp thoại (đường dẫn có ?new=1)
// và ở trang không có hướng dẫn (trang lỗi, trang chưa được cấp quyền). Chuyển trang thì hướng dẫn đang mở tự đóng.
const page = usePage();
let timer: number | undefined;

watch(
    () => page.props.tour,
    (state) => syncTourState(state ?? null),
    { immediate: true },
);

watch(
    () => page.component,
    () => {
        stopTour();
        window.clearTimeout(timer);
        // Chờ trang vẽ xong và hết hiệu ứng hiện trang rồi mới đo vị trí các vùng.
        timer = window.setTimeout(autoStart, 700);
    },
    { immediate: true },
);

onUnmounted(() => {
    window.clearTimeout(timer);
    stopTour();
});

function autoStart() {
    const component = page.component;

    if (
        !page.props.tour ||
        !tourState.auto ||
        !PAGE_TOURS[component] ||
        isTourActive() ||
        document.querySelector('[role="dialog"], [role="alertdialog"]')
    ) {
        return;
    }

    if (!tourState.seen.has(MAIN_TOUR)) {
        startMainTour(page.props.auth, () => page.component);
    } else if (!tourState.seen.has(component)) {
        startPageTour(component, page.props.auth);
    }
}
</script>

<template>
    <span hidden />
</template>
