<script setup lang="ts">
// Đầu trang theo bộ mẫu: tiêu đề cỡ 20, một dòng mô tả cỡ 13 ngay dưới; nhãn trạng thái nằm cạnh tiêu đề,
// nút hành động của trang nằm bên phải.
defineProps<{
    title: string;
    description?: string;
}>();
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl leading-[1.3] font-semibold text-ink">
                    <slot name="title">{{ title }}</slot>
                </h1>
                <slot name="badge" />
            </div>
            <div
                v-if="description || $slots.description"
                class="text-[13px] text-ink-3"
            >
                <slot name="description">{{ description }}</slot>
            </div>
        </div>
        <div
            v-if="$slots.default"
            data-tour="page-actions"
            class="flex flex-wrap items-center gap-2"
        >
            <slot />
        </div>
    </div>
</template>
