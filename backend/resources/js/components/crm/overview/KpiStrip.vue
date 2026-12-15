<script setup lang="ts">
import type { Kpi } from '@/lib/overview';

// Hàng ô chỉ số của các trang Tổng quan: số của kỳ, ô màu so với kỳ trước, dòng phụ, đường nhỏ theo ngày.
defineProps<{ kpis: Kpi[] }>();
</script>

<template>
    <div v-if="kpis.length > 0" class="crm-stats">
        <div
            v-for="kpi in kpis"
            :key="kpi.key"
            class="flex min-w-0 flex-[1_1_200px] flex-col gap-2.5 bg-card p-4"
        >
            <div class="flex items-center gap-2.5">
                <span
                    class="flex size-[30px] flex-none items-center justify-center rounded-lg"
                    :class="kpi.box"
                >
                    <component :is="kpi.icon" />
                </span>
                <span class="text-[13px] font-medium text-ink-3">
                    {{ kpi.label }}
                </span>
            </div>
            <div class="flex items-end justify-between gap-2">
                <span
                    class="text-2xl leading-[1.2] font-semibold tracking-[-0.01em] whitespace-nowrap text-ink"
                >
                    {{ kpi.value }}
                </span>
                <svg
                    v-if="kpi.spark"
                    aria-hidden="true"
                    width="44"
                    height="24"
                    viewBox="0 0 44 24"
                    class="flex-none"
                >
                    <polyline
                        :points="kpi.spark"
                        fill="none"
                        :style="{ stroke: kpi.stroke }"
                        stroke-width="1.75"
                        stroke-linejoin="round"
                        stroke-linecap="round"
                    />
                </svg>
            </div>
            <div class="flex items-center gap-2 text-xs text-ink-3">
                <span
                    class="rounded-md px-1.5 py-px font-semibold whitespace-nowrap"
                    :class="kpi.chipClass"
                >
                    {{ kpi.chip }}
                </span>
                <span class="whitespace-nowrap">{{ kpi.sub }}</span>
            </div>
        </div>
    </div>
</template>
