<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { IconLeft, IconRight } from '@/lib/icons';
import type { PageMeta } from '@/types';

// Phân trang ở chân bảng theo bộ mẫu: "Hiện 1–8 trong 24 phiếu" bên trái, các ô số trang 32px bên phải.
// Chuyển trang giữ nguyên bộ lọc đang có trên thanh địa chỉ. Danh sách đã tải hết về máy thì đặt `local`
// để chỉ báo số trang cho trang mẹ, không gọi máy chủ.
const props = defineProps<{ meta: PageMeta; unit?: string; local?: boolean }>();
const emit = defineEmits<{ page: [page: number] }>();

const from = computed(() =>
    props.meta.total === 0
        ? 0
        : (props.meta.current_page - 1) * props.meta.per_page + 1,
);
const to = computed(() =>
    Math.min(props.meta.current_page * props.meta.per_page, props.meta.total),
);

/** Các số trang cần hiện: đầu, cuối và hai trang quanh trang hiện tại. */
const pages = computed(() => {
    const { current_page: current, last_page: last } = props.meta;
    const wanted = new Set([1, last, current - 1, current, current + 1]);
    const list = [...wanted]
        .filter((n) => n >= 1 && n <= last)
        .sort((a, b) => a - b);
    const out: (number | null)[] = [];

    list.forEach((n, i) => {
        if (i > 0 && n - list[i - 1] > 1) {
            out.push(null);
        }
        out.push(n);
    });

    return out;
});

function go(page: number) {
    if (
        page < 1 ||
        page > props.meta.last_page ||
        page === props.meta.current_page
    ) {
        return;
    }

    if (props.local) {
        emit('page', page);

        return;
    }

    const params = new URLSearchParams(window.location.search);
    params.set('page', String(page));

    router.get(window.location.pathname, Object.fromEntries(params), {
        preserveState: true,
        preserveScroll: false,
    });
}
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-[13px] text-ink-3"
    >
        <span>
            <template v-if="meta.total > 0">
                Hiện {{ from }}–{{ to }} trong {{ meta.total }}
                {{ unit ?? 'dòng' }}
            </template>
            <template v-else>Không có {{ unit ?? 'dòng' }} nào</template>
        </span>

        <div v-if="meta.last_page > 1" class="flex gap-1.5">
            <button
                type="button"
                class="inline-flex size-8 items-center justify-center rounded-lg border border-field bg-white text-ink-2 hover:bg-hover disabled:cursor-not-allowed disabled:opacity-40"
                :disabled="meta.current_page <= 1"
                aria-label="Trang trước"
                @click="go(meta.current_page - 1)"
            >
                <IconLeft />
            </button>
            <template v-for="(page, i) in pages" :key="i">
                <span
                    v-if="page === null"
                    class="inline-flex w-4 items-end justify-center pb-1 text-ink-4"
                >
                    …
                </span>
                <button
                    v-else
                    type="button"
                    class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg border px-1"
                    :class="
                        page === meta.current_page
                            ? 'border-brand bg-brand-soft font-semibold text-brand-strong'
                            : 'border-field bg-white text-ink-2 hover:bg-hover'
                    "
                    :aria-current="
                        page === meta.current_page ? 'page' : undefined
                    "
                    @click="go(page)"
                >
                    {{ page }}
                </button>
            </template>
            <button
                type="button"
                class="inline-flex size-8 items-center justify-center rounded-lg border border-field bg-white text-ink-2 hover:bg-hover disabled:cursor-not-allowed disabled:opacity-40"
                :disabled="meta.current_page >= meta.last_page"
                aria-label="Trang sau"
                @click="go(meta.current_page + 1)"
            >
                <IconRight />
            </button>
        </div>
    </div>
</template>
