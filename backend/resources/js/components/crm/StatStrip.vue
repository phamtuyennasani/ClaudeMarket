<script setup lang="ts">
// Dải chỉ số theo bộ mẫu: các ô trắng liền nhau ngăn bằng khe 1px; nhãn cỡ 13, số cỡ 18, dòng phụ cỡ 12.
export type Stat = {
    label: string;
    value: string;
    /** Dòng phụ dưới số. */
    sub?: string;
    /** Tô màu số khi cần chú ý. */
    tone?: 'default' | 'warn' | 'danger' | 'ok';
};

defineProps<{ items: Stat[] }>();
</script>

<template>
    <div class="crm-stats">
        <div v-for="item in items" :key="item.label" class="crm-stat">
            <div class="crm-stat-label">{{ item.label }}</div>
            <div
                class="crm-stat-value"
                :class="{
                    'text-amber-strong': item.tone === 'warn',
                    'text-danger-fg': item.tone === 'danger',
                    'text-brand-strong': item.tone === 'ok',
                }"
            >
                {{ item.value }}
            </div>
            <div v-if="item.sub" class="crm-stat-sub">{{ item.sub }}</div>
        </div>
    </div>
</template>
