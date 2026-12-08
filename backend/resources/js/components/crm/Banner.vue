<script setup lang="ts">
import { computed } from 'vue';
import { IconAlert, IconInfo, IconLock } from '@/lib/icons';

// Dải thông báo trong trang theo bộ mẫu: nền màu nhạt bo 12, câu đầu in đậm, nút hành động nằm bên phải.
// Xanh lá nhạt: thông tin. Xanh dương: việc đang chờ bên kia. Vàng: cần xử lý. Đỏ: lỗi. Xám: đã khóa.
const props = withDefaults(
    defineProps<{
        tone?: 'info' | 'blue' | 'warn' | 'error' | 'locked';
        title?: string;
    }>(),
    { tone: 'info', title: undefined },
);

const look = computed(
    () =>
        ({
            info: { icon: IconInfo, box: 'bg-[#f1f8f4] text-[#2f4a3d]' },
            blue: { icon: IconInfo, box: 'bg-[#e7effe] text-[#1e3a8a]' },
            warn: { icon: IconAlert, box: 'bg-[#fff4e0] text-[#7a4a00]' },
            error: { icon: IconAlert, box: 'bg-[#fdecec] text-[#8f1d14]' },
            locked: { icon: IconLock, box: 'bg-idle-bg text-idle-fg' },
        })[props.tone],
);
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl px-4 py-3.5"
        :class="look.box"
        :role="tone === 'error' ? 'alert' : 'status'"
    >
        <span class="flex flex-[1_1_480px] gap-2.5 leading-[1.45]">
            <span class="flex pt-0.5">
                <component :is="look.icon" />
            </span>
            <span>
                <span v-if="title" class="font-semibold">
                    {{ title }}{{ ' ' }}
                </span>
                <slot />
            </span>
        </span>
        <slot name="action" />
    </div>
</template>
