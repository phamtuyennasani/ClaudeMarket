<script setup lang="ts">
import type { StallRef } from '@/types';

// Ô mã sạp (A1, B5) 26px dùng thống nhất ở mọi bảng; kèm tên sạp khi cần. Danh mục sạp dùng ô 30px.
withDefaults(
    defineProps<{
        stall: StallRef | null | undefined;
        withName?: boolean;
        large?: boolean;
    }>(),
    { withName: false, large: false },
);
</script>

<template>
    <span v-if="stall" class="flex items-center gap-2 whitespace-nowrap">
        <span
            class="flex flex-none items-center justify-center rounded-[7px] bg-brand-soft px-1 text-[11px] font-bold text-brand-strong"
            :class="large ? 'h-[30px] min-w-[30px]' : 'h-[26px] min-w-[26px]'"
            :title="stall.name"
        >
            {{ stall.code }}
        </span>
        <template v-if="withName">{{ stall.name }}</template>
    </span>
    <span v-else class="text-ink-3">–</span>
</template>
