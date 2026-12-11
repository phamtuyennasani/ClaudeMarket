import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { computed, getCurrentScope, onScopeDispose, reactive } from 'vue';

type FilterValue = string | number | boolean | null | undefined;

/**
 * Bộ lọc của một trang danh sách, lưu trên thanh địa chỉ để tải lại hay gửi đường dẫn vẫn giữ nguyên.
 * Đổi bộ lọc thì về trang 1. Ô trống, false và null không đưa lên đường dẫn.
 */
export function useFilters<T extends Record<string, FilterValue>>(
    initial: T,
    options: { path?: string; only?: string[]; keep?: string[] } = {},
) {
    const state = reactive({ ...initial }) as T;

    function query(extra: Record<string, FilterValue> = {}) {
        const out: Record<string, string | number> = {};
        const current = new URLSearchParams(window.location.search);

        // Tham số không thuộc bộ lọc nhưng cần giữ, ví dụ thẻ đang mở.
        for (const key of options.keep ?? []) {
            const value = current.get(key);

            if (value !== null && value !== '') {
                out[key] = value;
            }
        }

        for (const [key, value] of Object.entries({ ...state, ...extra })) {
            if (value === true) {
                out[key] = 1;
            } else if (
                value !== null &&
                value !== undefined &&
                value !== '' &&
                value !== false
            ) {
                out[key] = value;
            }
        }

        return out;
    }

    function apply(extra: Record<string, FilterValue> = {}) {
        router.get(options.path ?? window.location.pathname, query(extra), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: options.only,
        });
    }

    // Đang chuyển sang trang khác (bấm thanh bên, phím tắt Tạo mới lúc vừa gõ xong) hoặc trang đã đóng: bỏ lần lọc
    // đang chờ, để chữ vừa gõ không lọc nhầm trang sau và không chặn mất lần chuyển trang.
    let leaving = false;
    const stopStart = router.on('start', (event) => {
        if (
            event.detail.visit.url.pathname !==
            (options.path ?? window.location.pathname)
        ) {
            leaving = true;
        }
    });
    const stopFinish = router.on('finish', (event) => {
        if (!event.detail.visit.completed) {
            leaving = false;
        }
    });

    if (getCurrentScope()) {
        onScopeDispose(() => {
            leaving = true;
            stopStart();
            stopFinish();
        });
    }

    const applyLater = useDebounceFn(() => {
        if (!leaving) {
            apply();
        }
    }, 350);

    function set<K extends keyof T>(key: K, value: T[K]) {
        state[key] = value;
        apply();
    }

    function reset() {
        for (const key of Object.keys(state) as (keyof T)[]) {
            state[key] = (
                typeof state[key] === 'boolean' ? false : null
            ) as T[keyof T];
        }
        apply();
    }

    const active = computed(() =>
        Object.values(state).some(
            (value) =>
                value !== null &&
                value !== undefined &&
                value !== '' &&
                value !== false,
        ),
    );

    return { state, apply, applyLater, set, reset, active, query };
}

/** Mở hoặc đóng một ngăn kéo bằng tham số trên thanh địa chỉ, giữ nguyên bộ lọc đang chọn. */
export function visitWith(
    params: Record<string, string | number | null>,
    only?: string[],
) {
    const current = new URLSearchParams(window.location.search);

    for (const [key, value] of Object.entries(params)) {
        if (value === null) {
            current.delete(key);
        } else {
            current.set(key, String(value));
        }
    }

    router.get(window.location.pathname, Object.fromEntries(current), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only,
    });
}

/** Trang được mở từ menu Tạo mới với "?new=1": trả về true và gỡ tham số khỏi thanh địa chỉ. */
export function consumeNewFlag(): boolean {
    const url = new URL(window.location.href);

    if (url.searchParams.get('new') !== '1') {
        return false;
    }

    url.searchParams.delete('new');
    window.history.replaceState(window.history.state, '', url.toString());

    return true;
}
