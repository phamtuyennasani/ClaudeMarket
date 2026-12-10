<script setup lang="ts">
import { computed, ref, watch } from 'vue';

// Ảnh nhỏ của sản phẩm (T21). Chưa có ảnh, hoặc ảnh không tải được, thì là ô màu có chữ cái đầu
// của tên như ghi chú ở N03. Màu chọn theo tên, cùng cách với app sạp (ProductPhoto), nên một sản phẩm
// mang cùng màu ở cả hai nơi. Cỡ, bo góc và cỡ chữ do nơi dùng đặt qua class.
const props = defineProps<{ name: string; url: string | null }>();

// Cặp nền và chữ lấy từ nhãn trạng thái, bỏ màu đỏ để không lẫn với báo lỗi. Dùng biến màu để
// giao diện tối tự đổi sang cặp tối.
const TONES = [
    ['var(--color-brand-soft)', 'var(--color-brand-strong)'],
    ['var(--color-teal-bg)', 'var(--color-teal-fg)'],
    ['var(--color-info-bg)', 'var(--color-info-fg)'],
    ['var(--color-warn-bg)', 'var(--color-warn-fg)'],
    ['var(--color-amber-bg)', 'var(--color-amber-fg)'],
    ['var(--color-violet-bg)', 'var(--color-violet-fg)'],
] as const;

const failed = ref(false);
watch(
    () => props.url,
    () => (failed.value = false),
);

const letter = computed(() => {
    const chars = Array.from(props.name.trim());

    return chars.length === 0 ? '' : chars[0].toLocaleUpperCase('vi');
});

const tone = computed(() => {
    let sum = 0;

    for (const ch of props.name.trim()) {
        sum += ch.codePointAt(0) ?? 0;
    }

    const [bg, fg] = TONES[sum % TONES.length];

    return { backgroundColor: bg, color: fg };
});
</script>

<template>
    <span
        class="flex flex-none items-center justify-center overflow-hidden font-semibold select-none"
        :class="url && !failed ? 'bg-idle-bg' : undefined"
        :style="url && !failed ? undefined : tone"
    >
        <img
            v-if="url && !failed"
            :src="url"
            :alt="`Ảnh ${name}`"
            loading="lazy"
            class="size-full object-cover"
            @error="failed = true"
        />
        <span v-else aria-hidden="true">{{ letter }}</span>
    </span>
</template>
