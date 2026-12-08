<script setup lang="ts">
import { onClickOutside } from '@vueuse/core';
import { computed, ref } from 'vue';
import { date, today } from '@/lib/format';
import { IconCalendar, IconLeft, IconRight } from '@/lib/icons';

// Ô chọn một ngày theo bộ mẫu: trông như ô nhập, ghi ngày kiểu 08/12/2026 và có biểu tượng lịch bên phải.
// Bấm vào thì mở lịch một tháng, tuần bắt đầu từ thứ Hai. Giá trị là "năm-tháng-ngày".
const props = withDefaults(
    defineProps<{
        modelValue: string | null | undefined;
        placeholder?: string;
        /** Ngày muộn nhất được chọn; bỏ trống thì chọn được cả ngày sắp tới. */
        max?: string | null;
        invalid?: boolean;
        disabled?: boolean;
        label?: string;
    }>(),
    {
        placeholder: 'Chọn ngày',
        max: null,
        invalid: false,
        disabled: false,
        label: 'Chọn ngày',
    },
);

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const root = ref<HTMLElement | null>(null);
const open = ref(false);
const view = ref(today().slice(0, 7));

onClickOutside(root, () => (open.value = false));

function shiftMonth(month: string, amount: number): string {
    const at = new Date(`${month}-01T00:00:00Z`);
    at.setUTCMonth(at.getUTCMonth() + amount);

    return at.toISOString().slice(0, 7);
}

const cells = computed(() => {
    const first = new Date(`${view.value}-01T00:00:00Z`);
    const lead = (first.getUTCDay() + 6) % 7;
    const count = new Date(
        Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0),
    ).getUTCDate();
    const out: (string | null)[] = Array.from({ length: lead }, () => null);

    for (let d = 1; d <= count; d++) {
        out.push(`${view.value}-${String(d).padStart(2, '0')}`);
    }

    return out;
});

function toggle() {
    if (props.disabled) {
        return;
    }

    open.value = !open.value;

    if (open.value) {
        view.value = (props.modelValue || today()).slice(0, 7);
    }
}

function blocked(day: string): boolean {
    return props.max !== null && day > props.max;
}

function pick(day: string) {
    if (blocked(day)) {
        return;
    }

    emit('update:modelValue', day);
    open.value = false;
}

function dayClass(day: string): string {
    if (blocked(day)) {
        return 'cursor-default text-[#a9b4ae]';
    }

    if (day === props.modelValue) {
        return 'bg-brand font-semibold text-white';
    }

    return day === today()
        ? 'font-semibold text-brand-strong hover:bg-hover'
        : 'text-ink hover:bg-hover';
}
</script>

<template>
    <div ref="root" class="relative">
        <button
            type="button"
            class="crm-input flex items-center justify-between gap-1.5 pr-2 text-left whitespace-nowrap"
            :aria-label="label"
            :data-open="open"
            :aria-expanded="open"
            :aria-invalid="invalid ? 'true' : undefined"
            :disabled="disabled"
            @click="toggle"
            @keydown.esc="open = false"
        >
            <span class="truncate" :class="{ 'text-ink-4': !modelValue }">
                {{ modelValue ? date(modelValue) : placeholder }}
            </span>
            <IconCalendar class="text-ink-3" />
        </button>

        <div
            v-if="open"
            class="crm-pop absolute top-[calc(100%+6px)] left-0 z-40 rounded-xl border border-border bg-white px-4 pt-3.5 pb-3 font-normal text-ink shadow-[0_16px_40px_rgba(16,41,31,0.18)]"
        >
            <div class="relative mb-2 text-center">
                <button
                    type="button"
                    class="absolute top-1/2 left-0 flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-ink-3 hover:bg-hover hover:text-ink"
                    aria-label="Tháng trước"
                    @click="view = shiftMonth(view, -1)"
                >
                    <IconLeft width="14" height="14" />
                </button>
                <span class="text-[13px] font-semibold">
                    Tháng {{ Number(view.slice(5)) }}, {{ view.slice(0, 4) }}
                </span>
                <button
                    type="button"
                    class="absolute top-1/2 right-0 flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-ink-3 hover:bg-hover hover:text-ink disabled:invisible"
                    aria-label="Tháng sau"
                    :disabled="max !== null && view >= max.slice(0, 7)"
                    @click="view = shiftMonth(view, 1)"
                >
                    <IconRight width="14" height="14" />
                </button>
            </div>
            <div class="mb-1 flex gap-0.5 text-[11px] text-ink-3">
                <span
                    v-for="name in ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN']"
                    :key="name"
                    class="w-8 text-center"
                >
                    {{ name }}
                </span>
            </div>
            <div class="grid grid-cols-[repeat(7,32px)] gap-0.5">
                <template v-for="(day, i) in cells" :key="i">
                    <span v-if="day === null" />
                    <button
                        v-else
                        type="button"
                        class="h-[30px] w-8 rounded-md text-[13px]"
                        :class="dayClass(day)"
                        :disabled="blocked(day)"
                        @click="pick(day)"
                    >
                        {{ Number(day.slice(8)) }}
                    </button>
                </template>
            </div>
        </div>
    </div>
</template>
