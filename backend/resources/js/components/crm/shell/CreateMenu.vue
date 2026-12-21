<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import { computed, nextTick, ref, watch } from 'vue';
import ShortcutKeys from '@/components/crm/shell/ShortcutKeys.vue';
import { IconDown, IconPlus } from '@/lib/icons';
import { CREATE, canAct } from '@/lib/nav';
import { keys } from '@/lib/keys';
import { cancelPending, pressedKey } from '@/lib/shortcuts';

// Menu Tạo mới trên thanh trên theo bộ mẫu: tám loại, chỉ hiện loại người dùng được thao tác.
// Mỗi loại ghi phím tắt Ctrl + chữ (⌘ + chữ trên máy Mac), bấm ở bất kỳ trang nào. Lúc menu đang mở thì bấm riêng
// chữ đó là đủ, mũi tên lên xuống để chọn, Enter để mở.
const page = usePage();
const root = ref<HTMLElement | null>(null);
const list = ref<HTMLElement | null>(null);
const open = ref(false);
const cursor = ref(0);

const entries = computed(() =>
    CREATE.filter((entry) => canAct(page.props.auth, entry.feature)),
);

onClickOutside(root, () => (open.value = false));

// Phím tắt mở trang khác lúc menu đang mở: đóng menu theo.
watch(
    () => page.url,
    () => (open.value = false),
);

function toggle() {
    open.value = !open.value;
    cursor.value = 0;
}

async function focusCursor() {
    await nextTick();
    list.value
        ?.querySelectorAll<HTMLElement>('[role="menuitem"]')
        [cursor.value]?.focus();
}

function onKeydown(event: KeyboardEvent) {
    if (!open.value || event.ctrlKey || event.metaKey || event.altKey) {
        return;
    }

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        const step = event.key === 'ArrowDown' ? 1 : -1;
        cursor.value =
            (cursor.value + step + entries.value.length) % entries.value.length;
        void focusCursor();

        return;
    }

    const entry = entries.value.find(
        (item) => item.shortcut === pressedKey(event),
    );

    if (entry) {
        // Không để phím này tới bộ phím tắt chung của trang.
        event.preventDefault();
        event.stopPropagation();
        cancelPending();
        open.value = false;
        router.visit(entry.href);
    }
}
</script>

<template>
    <div
        v-if="entries.length > 0"
        ref="root"
        class="relative flex-none"
        @keydown="onKeydown"
    >
        <button
            type="button"
            class="flex h-9 items-center gap-1.5 rounded-lg bg-brand px-2.5 text-[13.5px] font-semibold text-white hover:brightness-95 active:translate-y-px max-sm:w-9 max-sm:justify-center max-sm:px-0"
            aria-label="Tạo mới"
            :title="`Tạo mới (mỗi loại có phím tắt ${keys.mod} + chữ)`"
            :aria-expanded="open"
            aria-haspopup="menu"
            @click="toggle"
            @keydown.esc="open = false"
        >
            <IconPlus />
            <span class="hidden sm:inline">Tạo mới</span>
            <IconDown width="14" height="14" class="max-sm:hidden" />
        </button>

        <div
            v-if="open"
            class="crm-pop absolute top-[46px] right-0 z-50 w-[320px] max-w-[calc(100vw-24px)] overflow-hidden rounded-[14px] border border-border bg-card text-left shadow-[0_18px_44px_rgba(16,41,31,0.2)] max-md:fixed max-md:top-14 max-md:right-3 max-sm:left-3 max-sm:w-auto"
            role="menu"
            @keydown.esc="open = false"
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
            <div ref="list" class="flex flex-col gap-0.5 p-2">
                <Link
                    v-for="(entry, index) in entries"
                    :key="entry.href"
                    :href="entry.href"
                    role="menuitem"
                    class="flex items-center gap-3 rounded-[10px] px-3 py-[9px] text-ink outline-none"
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
                    <span class="min-w-0 flex-1 leading-[1.35]">
                        <span class="block text-[14.5px] font-semibold">
                            {{ entry.title }}
                        </span>
                        <span class="block truncate text-[12.5px] text-ink-3">
                            {{ entry.hint }}
                        </span>
                    </span>
                    <ShortcutKeys group="create" :shortcut="entry.shortcut" />
                </Link>
            </div>
            <div
                class="border-t border-border bg-subtle px-4 py-[9px] text-xs text-ink-3"
            >
                Bấm được ở mọi trang, cả khi đang gõ trong ô nhập. Menu đang mở
                thì chỉ cần bấm chữ.
            </div>
        </div>
    </div>
</template>
