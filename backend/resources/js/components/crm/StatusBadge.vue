<script setup lang="ts">
import type { Tone } from '@/types';

// Nhãn trạng thái theo bộ mẫu: chữ 12 đậm vừa, bo 6, nền nhạt cùng tông với chữ.
// Xanh lá: hoàn tất, hoạt động. Xanh ngọc: đã nhận, trả hàng. Xanh dương: đang chờ, đang mở.
// Cam: chưa trả, chưa chốt, nhận thiếu. Vàng: thiếu giá, trả một phần. Đỏ: đã khóa, quá hạn.
// Tím: liên quan giá vốn, điều chỉnh. Xám: nháp, đã ngừng.
withDefaults(defineProps<{ tone?: Tone; dot?: boolean }>(), {
    tone: 'idle',
    dot: false,
});
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
        :class="{
            'bg-brand-soft text-brand-strong': tone === 'ok',
            'bg-teal-bg text-teal-fg': tone === 'teal',
            'bg-info-bg text-info-fg': tone === 'info',
            'bg-warn-bg text-warn-fg': tone === 'warn',
            'bg-amber-bg text-amber-fg': tone === 'amber',
            'bg-danger-bg text-danger-fg': tone === 'danger',
            'bg-violet-bg text-violet-fg': tone === 'violet',
            'bg-idle-bg text-idle-fg': tone === 'idle',
        }"
    >
        <span v-if="dot" class="size-1.5 rounded-full bg-current" />
        <slot />
    </span>
</template>
