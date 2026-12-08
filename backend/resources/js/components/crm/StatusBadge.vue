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
            'bg-[#ddf4f1] text-[#0f766e]': tone === 'teal',
            'bg-[#e7effe] text-[#1d4ed8]': tone === 'info',
            'bg-[#ffefe2] text-[#9a3412]': tone === 'warn',
            'bg-[#fef3c7] text-[#92400e]': tone === 'amber',
            'bg-[#fdecec] text-[#b42318]': tone === 'danger',
            'bg-[#efeafd] text-[#5b34b8]': tone === 'violet',
            'bg-idle-bg text-idle-fg': tone === 'idle',
        }"
    >
        <span v-if="dot" class="size-1.5 rounded-full bg-current" />
        <slot />
    </span>
</template>
