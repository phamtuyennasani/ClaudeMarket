<script setup lang="ts">
// Một ô của hàng bộ lọc: nhãn cỡ 13 nằm trên, ô nhập hoặc ô chọn nằm dưới, cách nhau 4px.
// Bề rộng theo bộ mẫu: co giãn quanh "basis", không vượt "max".
withDefaults(
    defineProps<{
        label: string;
        basis?: number;
        max?: number;
    }>(),
    { basis: 200, max: 240 },
);
</script>

<template>
    <div
        class="crm-field"
        :style="{ flex: `1 1 ${basis}px`, maxWidth: `${max}px` }"
    >
        <span>{{ label }}</span>
        <slot />
    </div>
</template>
