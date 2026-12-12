<script setup lang="ts" generic="T extends string | null">
// Thẻ tab ở đầu khối danh sách: cao 44, thẻ đang chọn có gạch xanh 2px ở chân và số đếm nền xanh nhạt.
export type Tab<V> = {
    value: V;
    label: string;
    count?: number | string | null;
};

defineProps<{
    tabs: Tab<T>[];
    modelValue: T;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: T] }>();
</script>

<template>
    <div
        data-tour="tabs"
        class="flex flex-wrap gap-1 border-b border-line px-2.5"
        role="tablist"
    >
        <button
            v-for="tab in tabs"
            :key="String(tab.value)"
            type="button"
            role="tab"
            :aria-selected="tab.value === modelValue"
            class="flex h-11 flex-none items-center gap-2 px-2.5 text-[13.5px] whitespace-nowrap"
            :class="
                tab.value === modelValue
                    ? 'font-semibold text-brand-strong shadow-[inset_0_-2px_0_var(--color-brand)]'
                    : 'font-medium text-ink-3 hover:text-ink'
            "
            @click="emit('update:modelValue', tab.value)"
        >
            {{ tab.label }}
            <span
                v-if="tab.count !== undefined && tab.count !== null"
                class="rounded-[9px] px-[7px] py-px text-[11px] font-semibold"
                :class="
                    tab.value === modelValue
                        ? 'bg-brand-soft text-brand-strong'
                        : 'bg-idle-bg text-idle-fg'
                "
            >
                {{ tab.count }}
            </span>
        </button>
    </div>
</template>
