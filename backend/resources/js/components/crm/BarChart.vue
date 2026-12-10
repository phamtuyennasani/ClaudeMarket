<script setup lang="ts">
import { computed } from 'vue';

// Biểu đồ cột theo bộ mẫu: cao 190, cột rộng 60% (tối đa 40px), mọc ra từ gốc.
// Số chỉ ghi sẵn trên cột cao nhất và cột cuối, các cột khác hiện số khi rê chuột.
// Cột có giá trị null là "thiếu giá": vẽ ô gạch, không coi là 0.
const props = withDefaults(
    defineProps<{
        items: {
            label: string;
            value: number | null;
            /** Nhãn đầy đủ cho chú thích khi rê chuột, ví dụ ngày có cả năm. */
            title?: string;
            note?: string;
        }[];
        format?: (value: number) => string;
        height?: number;
    }>(),
    { format: (value: number) => String(value), height: 190 },
);

const max = computed(() => {
    const top = Math.max(0, ...props.items.map((i) => Math.abs(i.value ?? 0)));

    return top === 0 ? 1 : top;
});

const peak = computed(() => {
    let best = -1;

    props.items.forEach((item, index) => {
        if (
            item.value !== null &&
            (best < 0 || item.value > (props.items[best].value ?? 0))
        ) {
            best = index;
        }
    });

    return best;
});

/** Nhiều cột thì chỉ ghi một phần nhãn để không chồng chữ. */
const labelStep = computed(() =>
    Math.max(1, Math.ceil(props.items.length / 12)),
);

function hint(item: (typeof props.items)[number]): string {
    const value = item.value === null ? 'thiếu giá' : props.format(item.value);

    return `${item.title ?? item.label}: ${value}${item.note ? `, ${item.note}` : ''}`;
}
</script>

<template>
    <div role="img" aria-label="Biểu đồ cột">
        <div
            class="flex items-end border-b border-field"
            :style="{ height: `${height}px` }"
        >
            <div
                v-for="(item, index) in items"
                :key="item.label"
                class="group flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1"
                :title="hint(item)"
            >
                <span
                    class="text-xs font-semibold whitespace-nowrap text-ink"
                    :class="{
                        'invisible group-hover:visible':
                            index !== peak && index !== items.length - 1,
                    }"
                >
                    {{ item.value === null ? '' : format(item.value) }}
                </span>
                <div
                    v-if="item.value === null"
                    class="h-3 w-[60%] max-w-10 flex-none rounded-t-[4px] border border-b-0 border-dashed border-caution-line bg-caution-bg"
                />
                <div
                    v-else
                    class="crm-grow-y w-[60%] max-w-10 flex-none rounded-t-[4px]"
                    :class="item.value < 0 ? 'bg-danger-bar' : 'bg-chart-green'"
                    :style="{
                        height: `${Math.max((Math.abs(item.value) / max) * 82, item.value === 0 ? 0 : 1.5)}%`,
                    }"
                />
            </div>
        </div>
        <div class="mt-1.5 flex text-xs text-ink-3">
            <span
                v-for="(item, index) in items"
                :key="item.label"
                class="min-w-0 flex-1 text-center whitespace-nowrap"
            >
                {{
                    index % labelStep === 0 || index === items.length - 1
                        ? item.label
                        : ''
                }}
            </span>
        </div>
    </div>
</template>
