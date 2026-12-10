<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import { computed, ref } from 'vue';
import { IconDown, IconPlus } from '@/lib/icons';
import { CREATE, canAct } from '@/lib/nav';

// Menu Tạo mới trên thanh trên theo bộ mẫu: tám loại, chỉ hiện loại người dùng được thao tác.
const page = usePage();
const root = ref<HTMLElement | null>(null);
const open = ref(false);
const cursor = ref(0);

const entries = computed(() =>
    CREATE.filter((entry) => canAct(page.props.auth, entry.feature)),
);

onClickOutside(root, () => (open.value = false));

function toggle() {
    open.value = !open.value;
    cursor.value = 0;
}
</script>

<template>
    <div v-if="entries.length > 0" ref="root" class="relative flex-none">
        <button
            type="button"
            class="flex h-9 items-center gap-1.5 rounded-lg bg-brand px-2.5 text-[13.5px] font-semibold text-white hover:brightness-95 active:translate-y-px"
            aria-label="Tạo mới"
            :aria-expanded="open"
            aria-haspopup="menu"
            @click="toggle"
            @keydown.esc="open = false"
        >
            <IconPlus />
            <span class="hidden sm:inline">Tạo mới</span>
            <IconDown width="14" height="14" />
        </button>

        <div
            v-if="open"
            class="crm-pop absolute top-[46px] right-0 z-50 w-[300px] max-w-[calc(100vw-32px)] overflow-hidden rounded-[14px] border border-border bg-card text-left shadow-[0_18px_44px_rgba(16,41,31,0.2)]"
            role="menu"
        >
            <div
                class="flex items-center justify-between border-b border-border bg-canvas px-4 py-2.5"
            >
                <span
                    class="text-[11.5px] font-bold tracking-[0.06em] text-ink-2"
                >
                    TẠO MỚI
                </span>
                <span class="text-xs text-ink-3">
                    {{ entries.length }} loại
                </span>
            </div>
            <div class="flex flex-col gap-0.5 p-2">
                <Link
                    v-for="(entry, index) in entries"
                    :key="entry.href"
                    :href="entry.href"
                    role="menuitem"
                    class="flex items-center gap-3 rounded-[10px] px-3 py-[9px] text-ink"
                    :class="
                        index === cursor
                            ? 'bg-pick shadow-[inset_3px_0_0_var(--color-brand)]'
                            : ''
                    "
                    @mouseenter="cursor = index"
                    @focus="cursor = index"
                    @click="open = false"
                >
                    <span class="flex flex-none text-brand-strong">
                        <component :is="entry.icon" width="18" height="18" />
                    </span>
                    <span class="min-w-0 leading-[1.35]">
                        <span class="block text-[14.5px] font-semibold">
                            {{ entry.title }}
                        </span>
                        <span class="block truncate text-[12.5px] text-ink-3">
                            {{ entry.hint }}
                        </span>
                    </span>
                </Link>
            </div>
        </div>
    </div>
</template>
