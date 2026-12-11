<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { onClickOutside, useEventListener } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import ShortcutKeys from '@/components/crm/shell/ShortcutKeys.vue';
import { fold } from '@/lib/format';
import { IconSearch } from '@/lib/icons';
import { keys } from '@/lib/keys';
import { NAV, canOpen } from '@/lib/nav';
import { GO_PREFIX, keyCap } from '@/lib/shortcuts';

// Ô tìm chức năng trên thanh trên theo bộ mẫu. Ctrl K (⌘K trên máy Mac) để nhảy vào ô, gõ không dấu vẫn tìm được,
// mũi tên để chọn, Enter để mở, Esc để đóng. Mỗi dòng ghi phím tắt mở thẳng trang đó (G rồi phím của trang).
const page = usePage();
const root = ref<HTMLElement | null>(null);
const input = ref<HTMLInputElement | null>(null);
const open = ref(false);
const term = ref('');
const cursor = ref(0);

const entries = computed(() =>
    NAV.flatMap((group) => group.items).filter((item) =>
        canOpen(page.props.auth, item.feature),
    ),
);

const matches = computed(() => {
    const needle = fold(term.value);

    return needle === ''
        ? entries.value
        : entries.value.filter((item) =>
              fold(
                  `${item.title} ${item.hint} ${item.keywords ?? ''}`,
              ).includes(needle),
          );
});

watch(term, () => {
    cursor.value = 0;
});

onClickOutside(root, () => (open.value = false));

useEventListener(window, 'keydown', (event: KeyboardEvent) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        input.value?.focus();
        input.value?.select();
    }
});

function move(step: number) {
    open.value = true;

    if (matches.value.length > 0) {
        cursor.value =
            (cursor.value + step + matches.value.length) % matches.value.length;
    }
}

function dismiss() {
    open.value = false;
    input.value?.blur();
}

function go(href: string | undefined) {
    if (!href) {
        return;
    }

    open.value = false;
    term.value = '';
    input.value?.blur();
    router.visit(href);
}
</script>

<template>
    <div ref="root" class="relative min-w-0 flex-[0_1_340px]">
        <label
            class="flex h-9 items-center gap-2 rounded-lg border border-border bg-subtle pr-2 pl-3 text-ink-3 transition-[border-color,box-shadow,background-color] focus-within:border-brand focus-within:bg-card focus-within:shadow-[0_0_0_3px_var(--color-brand-ring)]"
        >
            <IconSearch />
            <input
                ref="input"
                v-model="term"
                type="text"
                aria-label="Tìm chức năng"
                :aria-keyshortcuts="keys.searchAria"
                placeholder="Tìm chức năng, ví dụ: tồn kho"
                class="min-w-0 flex-1 bg-transparent text-[13.5px] text-ink outline-none placeholder:text-ink-4"
                @focus="open = true"
                @keydown.down.prevent="move(1)"
                @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="go(matches[cursor]?.href)"
                @keydown.esc="dismiss"
            />
            <span
                class="hidden rounded-[5px] border border-border bg-card px-1.5 py-px text-[11px] font-medium whitespace-nowrap sm:block"
            >
                {{ keys.search }}
            </span>
        </label>

        <div
            v-if="open"
            class="crm-pop absolute top-[46px] right-0 z-50 w-[460px] max-w-[calc(100vw-32px)] overflow-hidden rounded-[14px] border border-border bg-card text-left shadow-[0_18px_44px_rgba(16,41,31,0.2)]"
        >
            <div
                class="flex items-center justify-between gap-3 border-b border-border bg-canvas px-4 py-2.5"
            >
                <span
                    class="text-[11.5px] font-bold tracking-[0.06em] text-ink-2"
                >
                    CHỨC NĂNG
                </span>
                <span class="text-xs text-ink-3">
                    Gõ không dấu vẫn tìm được
                </span>
            </div>
            <div
                class="flex max-h-[380px] flex-col gap-0.5 overflow-y-auto p-2"
            >
                <div
                    v-if="matches.length === 0"
                    class="px-3 py-6 text-center text-[13px] text-ink-3"
                >
                    Không có chức năng nào khớp với "{{ term }}".
                </div>
                <button
                    v-for="(item, index) in matches"
                    :key="item.href"
                    type="button"
                    class="flex flex-none items-center gap-3 rounded-[10px] px-3 py-[9px] text-left text-ink"
                    :class="
                        index === cursor
                            ? 'bg-pick shadow-[inset_3px_0_0_var(--color-brand)]'
                            : ''
                    "
                    @mouseenter="cursor = index"
                    @mousedown.prevent="go(item.href)"
                >
                    <span
                        class="flex size-[38px] flex-none items-center justify-center rounded-[10px] text-brand-strong"
                        :class="
                            index === cursor ? 'bg-pick-strong' : 'bg-idle-bg'
                        "
                    >
                        <component :is="item.icon" width="18" height="18" />
                    </span>
                    <span class="min-w-0 flex-1 leading-[1.35]">
                        <span class="block text-[14.5px] font-semibold">
                            {{ item.title }}
                        </span>
                        <span class="block truncate text-[12.5px] text-ink-3">
                            {{ item.hint }}
                        </span>
                    </span>
                    <span
                        v-if="index === cursor"
                        class="hidden rounded-xl bg-ok-bg px-2.5 py-[3px] text-xs font-semibold whitespace-nowrap text-ok-fg sm:block"
                    >
                        Đang chọn
                    </span>
                    <ShortcutKeys group="go" :shortcut="item.shortcut" />
                </button>
            </div>
            <div
                class="flex items-center justify-between gap-3 border-t border-border bg-subtle px-4 py-[9px] text-xs text-ink-3"
            >
                <span>
                    ↑↓ Chọn · ↵ Mở trang · Esc Đóng ·
                    {{ keyCap(GO_PREFIX) }} rồi phím: mở thẳng
                </span>
                <span>{{ matches.length }} kết quả</span>
            </div>
        </div>
    </div>
</template>
