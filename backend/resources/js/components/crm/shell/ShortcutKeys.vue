<script setup lang="ts">
import { computed } from 'vue';
import { shortcutCaps, shortcutText } from '@/lib/shortcuts';
import type { ShortcutGroup } from '@/lib/shortcuts';

// Phím tắt của một mục: [G] [K] cho Đi tới trang, [⌘I] hoặc [Ctrl I] cho Tạo mới.
// Rê chuột thì hiện "Phím tắt: G rồi K"; trình đọc màn hình đọc cùng câu đó.
const props = defineProps<{ group: ShortcutGroup; shortcut: string }>();

const caps = computed(() => shortcutCaps(props.group, props.shortcut));
const text = computed(
    () => `Phím tắt: ${shortcutText(props.group, props.shortcut)}`,
);
</script>

<template>
    <span class="flex flex-none items-center gap-1" :title="text">
        <span class="sr-only">{{ text }}</span>
        <kbd
            v-for="(cap, index) in caps"
            :key="index"
            aria-hidden="true"
            class="min-w-5 rounded-[5px] border border-border bg-card px-1 text-center font-sans text-[11px] leading-[18px] font-semibold whitespace-nowrap text-ink-3 shadow-[0_1px_0_var(--color-border)]"
        >
            {{ cap }}
        </kbd>
    </span>
</template>
