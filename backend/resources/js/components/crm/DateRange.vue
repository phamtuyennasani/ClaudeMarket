<script setup lang="ts">
import { onClickOutside } from '@vueuse/core';
import { computed, ref } from 'vue';
import { date as formatDate, dayMonth, shiftDay, today } from '@/lib/format';
import { IconCalendar, IconDown, IconLeft, IconRight } from '@/lib/icons';

// Ô chọn khoảng ngày theo bộ mẫu: danh sách kỳ có sẵn bên trái, lịch hai tháng bên phải.
// Bấm một ngày để bắt đầu, bấm ngày thứ hai để chốt khoảng. Ngày sau hôm nay không chọn được.
const props = withDefaults(
    defineProps<{
        from: string | null | undefined;
        to: string | null | undefined;
        /** Báo cáo luôn có khoảng ngày nên không cho xóa. */
        clearable?: boolean;
        placeholder?: string;
        /** "field": ô trong hàng bộ lọc. "pill": nút ở đầu trang, kèm số ngày của kỳ. */
        look?: 'field' | 'pill';
        /** Bảng lịch mở lệch về bên nào của ô. */
        align?: 'left' | 'right';
    }>(),
    { clearable: true, placeholder: 'Tất cả', look: 'field', align: 'left' },
);

const emit = defineEmits<{
    change: [range: { from: string | null; to: string | null }];
}>();

const root = ref<HTMLElement | null>(null);
const open = ref(false);
const picking = ref(false);
const start = ref<string | null>(null);
const end = ref<string | null>(null);
/** Tháng bên trái của lịch, dạng "năm-tháng". */
const view = ref(monthBefore(today().slice(0, 7)));

onClickOutside(root, () => close());

function monthBefore(month: string): string {
    return shiftDay(`${month}-01`, -1).slice(0, 7);
}

function monthAfter(month: string): string {
    return shiftDay(`${month}-28`, 4).slice(0, 7);
}

function daysBetween(from: string, to: string): number {
    return (
        Math.round(
            (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) /
                864e5,
        ) + 1
    );
}

const label = computed(() => {
    const { from, to } = props;

    if (from && to) {
        if (from === to) {
            return formatDate(from);
        }

        // Cùng năm thì ngày đầu chỉ ghi ngày và tháng: "02/12 – 08/12/2026".
        return props.look === 'field' && from.slice(0, 4) === to.slice(0, 4)
            ? `${dayMonth(from)} – ${formatDate(to)}`
            : `${formatDate(from)} – ${formatDate(to)}`;
    }

    if (from) {
        return `Từ ${formatDate(from)}`;
    }

    if (to) {
        return `Đến ${formatDate(to)}`;
    }

    return props.placeholder;
});

const dayCount = computed(() =>
    props.from && props.to ? `${daysBetween(props.from, props.to)} ngày` : '',
);

const presets = computed(() => {
    const now = today();
    const yesterday = shiftDay(now, -1);
    const monthStart = `${now.slice(0, 7)}-01`;
    const lastMonthEnd = shiftDay(monthStart, -1);

    return [
        { label: 'Hôm nay', from: now, to: now },
        { label: 'Hôm qua', from: yesterday, to: yesterday },
        { label: '7 ngày qua', from: shiftDay(now, -6), to: now },
        { label: '14 ngày qua', from: shiftDay(now, -13), to: now },
        { label: '30 ngày qua', from: shiftDay(now, -29), to: now },
        { label: 'Tháng này', from: monthStart, to: now },
        {
            label: 'Tháng trước',
            from: `${lastMonthEnd.slice(0, 7)}-01`,
            to: lastMonthEnd,
        },
    ].map((preset) => ({
        ...preset,
        range:
            preset.from === preset.to
                ? dayMonth(preset.from)
                : `${dayMonth(preset.from)} – ${dayMonth(preset.to)}`,
    }));
});

type Cell = { day: string | null; label: string };

function cells(month: string): Cell[] {
    const first = new Date(`${month}-01T00:00:00Z`);
    // Tuần bắt đầu từ thứ Hai.
    const lead = (first.getUTCDay() + 6) % 7;
    const count = new Date(
        Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0),
    ).getUTCDate();
    const out: Cell[] = [];

    for (let i = 0; i < lead; i++) {
        out.push({ day: null, label: '' });
    }

    for (let d = 1; d <= count; d++) {
        out.push({
            day: `${month}-${String(d).padStart(2, '0')}`,
            label: String(d),
        });
    }

    return out;
}

const months = computed(() =>
    [view.value, monthAfter(view.value)].map((month) => ({
        key: month,
        title: `Tháng ${Number(month.slice(5))}, ${month.slice(0, 4)}`,
        cells: cells(month),
    })),
);

function dayClass(day: string): string {
    if (day > today()) {
        return 'cursor-default text-ink-5';
    }

    if (day === start.value || day === end.value) {
        return 'bg-brand font-semibold text-white';
    }

    if (start.value && end.value && day > start.value && day < end.value) {
        return 'bg-brand-soft text-brand-strong';
    }

    return 'text-ink hover:bg-hover';
}

function toggle() {
    if (open.value) {
        close();

        return;
    }

    open.value = true;
    picking.value = false;
    start.value = props.from ?? null;
    end.value = props.to ?? null;

    const anchor = (props.to ?? today()).slice(0, 7);
    view.value = monthBefore(anchor);
}

function close() {
    if (!open.value) {
        return;
    }

    open.value = false;

    // Mới bấm một ngày rồi đóng thì lấy đúng ngày đó.
    if (picking.value && start.value) {
        picking.value = false;
        emit('change', { from: start.value, to: start.value });
    }
}

function choose(from: string | null, to: string | null) {
    picking.value = false;
    open.value = false;
    emit('change', { from, to });
}

function pick(day: string) {
    if (day > today()) {
        return;
    }

    if (!picking.value || !start.value) {
        start.value = day;
        end.value = day;
        picking.value = true;

        return;
    }

    const from = day < start.value ? day : start.value;
    const to = day < start.value ? start.value : day;

    start.value = from;
    end.value = to;
    picking.value = false;
    emit('change', { from, to });
}
</script>

<template>
    <div ref="root" class="relative">
        <button
            v-if="look === 'pill'"
            type="button"
            aria-label="Chọn khoảng ngày"
            class="flex h-9 items-center gap-2 rounded-[9px] border border-field bg-card pr-2.5 pl-3 text-[13px] font-medium whitespace-nowrap text-ink hover:border-field-hover"
            :class="{
                'border-brand shadow-[0_0_0_3px_var(--color-brand-ring)] hover:border-brand':
                    open,
            }"
            :aria-expanded="open"
            @click="toggle"
            @keydown.esc="close"
        >
            <IconCalendar class="text-ink-3" />
            {{ label }}
            <span v-if="dayCount" class="font-normal text-ink-3">
                {{ dayCount }}
            </span>
            <IconDown class="text-ink-3" />
        </button>
        <button
            v-else
            type="button"
            aria-label="Chọn khoảng ngày"
            class="crm-input flex items-center justify-between gap-1.5 pr-2 text-left whitespace-nowrap"
            :data-open="open"
            :aria-expanded="open"
            @click="toggle"
            @keydown.esc="close"
        >
            <span class="truncate" :class="{ 'text-ink': from || to }">
                {{ label }}
            </span>
            <IconCalendar class="text-ink-3" />
        </button>

        <div
            v-if="open"
            class="crm-pop absolute top-[42px] z-40 flex max-w-[calc(100vw-32px)] overflow-x-auto rounded-xl border border-border bg-card shadow-[0_16px_40px_rgba(16,41,31,0.18)]"
            :class="align === 'right' ? 'right-0' : 'left-0'"
        >
            <div
                class="flex w-[204px] flex-none flex-col gap-0.5 border-r border-line p-2"
            >
                <button
                    v-for="preset in presets"
                    :key="preset.label"
                    type="button"
                    class="flex h-[34px] items-center justify-between gap-2 rounded-[7px] px-2.5 text-left text-[13px]"
                    :class="
                        preset.from === from && preset.to === to
                            ? 'bg-brand-soft font-semibold text-brand-strong'
                            : 'text-ink hover:bg-hover'
                    "
                    @click="choose(preset.from, preset.to)"
                >
                    <span>{{ preset.label }}</span>
                    <span class="text-[11px] font-normal text-ink-3">
                        {{ preset.range }}
                    </span>
                </button>
            </div>

            <div class="flex flex-col gap-3 px-4 pt-3.5 pb-3">
                <div class="flex gap-5">
                    <div
                        v-for="(month, index) in months"
                        :key="month.key"
                        class="flex-none"
                    >
                        <div class="relative mb-2 text-center">
                            <button
                                v-if="index === 0"
                                type="button"
                                class="absolute top-1/2 left-0 flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-ink-3 hover:bg-hover hover:text-ink"
                                aria-label="Tháng trước"
                                @click="view = monthBefore(view)"
                            >
                                <IconLeft width="14" height="14" />
                            </button>
                            <span class="text-[13px] font-semibold">
                                {{ month.title }}
                            </span>
                            <button
                                v-if="index === 1"
                                type="button"
                                class="absolute top-1/2 right-0 flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-ink-3 hover:bg-hover hover:text-ink disabled:invisible"
                                aria-label="Tháng sau"
                                :disabled="month.key >= today().slice(0, 7)"
                                @click="view = monthAfter(view)"
                            >
                                <IconRight width="14" height="14" />
                            </button>
                        </div>
                        <div class="mb-1 flex gap-0.5 text-[11px] text-ink-3">
                            <span
                                v-for="name in [
                                    'T2',
                                    'T3',
                                    'T4',
                                    'T5',
                                    'T6',
                                    'T7',
                                    'CN',
                                ]"
                                :key="name"
                                class="w-8 text-center"
                            >
                                {{ name }}
                            </span>
                        </div>
                        <div class="grid grid-cols-[repeat(7,32px)] gap-0.5">
                            <template v-for="(cell, i) in month.cells" :key="i">
                                <span v-if="cell.day === null" />
                                <button
                                    v-else
                                    type="button"
                                    class="h-[30px] w-8 rounded-md text-[13px]"
                                    :class="dayClass(cell.day)"
                                    :disabled="cell.day > today()"
                                    @click="pick(cell.day)"
                                >
                                    {{ cell.label }}
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
                <div
                    class="flex items-center justify-between gap-3 border-t border-line pt-2.5"
                >
                    <span class="text-xs text-ink-3">
                        {{
                            picking
                                ? 'Bấm ngày kết thúc của khoảng'
                                : 'Bấm một ngày để bắt đầu chọn khoảng'
                        }}
                    </span>
                    <span class="flex items-center gap-3">
                        <button
                            v-if="clearable && (from || to)"
                            type="button"
                            class="text-[13px] font-medium text-brand-strong hover:underline"
                            @click="choose(null, null)"
                        >
                            Bỏ lọc ngày
                        </button>
                        <button
                            type="button"
                            class="h-8 rounded-lg bg-brand px-3.5 text-[13px] font-semibold text-white hover:brightness-95"
                            @click="close"
                        >
                            Xong
                        </button>
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
