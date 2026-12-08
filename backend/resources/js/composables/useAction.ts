import { router } from '@inertiajs/vue3';
import type { RequestPayload } from '@inertiajs/core';
import { computed, ref } from 'vue';

/**
 * Gửi một thao tác (lưu, khóa, đánh dấu) rồi ở lại trang hiện tại. Lỗi nghiệp vụ máy chủ trả về
 * nằm ở `errors.domain`, lỗi từng ô theo tên ô; `message` là câu đầu tiên để hiện trong hộp thoại.
 */
export function useAction() {
    const busy = ref(false);
    const errors = ref<Record<string, string>>({});

    function run(
        method: 'post' | 'put' | 'delete',
        url: string,
        data: RequestPayload = {},
        onSuccess?: () => void,
    ) {
        router.visit(url, {
            method,
            data,
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                busy.value = true;
                errors.value = {};
            },
            onError: (bag) => {
                errors.value = bag;
            },
            onSuccess: () => onSuccess?.(),
            onFinish: () => {
                busy.value = false;
            },
        });
    }

    function clear() {
        errors.value = {};
    }

    const message = computed(
        () => errors.value.domain ?? Object.values(errors.value)[0],
    );

    return { busy, errors, message, run, clear };
}
