<script lang="ts">
type Row = {
    label: string;
    unit?: string;
    base_qty?: number;
    revenue?: number;
    orders_count?: number;
    [key: string]: string | number | null | undefined;
};

type Section = {
    unit: string | null;
    quantity: number | null;
    count: number;
    rows: Row[];
};

export type SalesAnswer = {
    scope: string;
    slot: string;
    as_of: string;
    open_shifts: number;
    source: string;
    title: string;
    metric: string;
    filters: {
        from: string;
        to: string;
        group: string;
        metric: string;
        ascending: boolean;
        ranked: boolean;
        stall_id: number | null;
        product: string | null;
        customer: string | null;
        unit: string | null;
    };
    summary: Record<string, number | null>;
    sections: Section[];
    warnings: string[];
};
</script>

<script setup lang="ts">
import { computed, ref } from 'vue';
import { date, money, number, qty } from '@/lib/format';
import { IconArrow, IconCalendar } from '@/lib/icons';
import AssistantFace from './AssistantFace.vue';

const props = defineProps<{ answer: SalesAnswer }>();
const expanded = ref<Record<number, boolean>>({});
const metric = computed(() => props.answer.filters.metric);
const snapshot = computed(() =>
    ['stock', 'debt'].includes(props.answer.filters.group),
);
const singleSnapshot = computed(() => {
    const { filters, sections } = props.answer;
    return (
        sections.length === 1 &&
        sections[0].count === 1 &&
        ((filters.group === 'stock' && !!filters.product) ||
            (filters.group === 'debt' && !!filters.customer))
    );
});
const period = computed(() => {
    const { from, to } = props.answer.filters;
    return from === to ? date(to) : [date(from), date(to)].join(' – ');
});
const byDay = computed(
    () => props.answer.filters.group === 'day' && !props.answer.filters.ranked,
);
// Câu trả lời lấy số liệu ngay trong CRM, không gửi lại kết quả cho mô hình.
const highlight = computed(() => {
    const { filters, sections, summary } = props.answer;
    const row = sections[0]?.rows[0];
    if (
        filters.group === 'stock' &&
        filters.product &&
        row &&
        typeof row.stock_qty === 'number'
    ) {
        return row.stock_qty === 0
            ? row.label + ' hiện đã hết hàng.'
            : row.label +
                  ' hiện còn ' +
                  qty(row.stock_qty, row.unit) +
                  ' trong kho.';
    }
    if (
        filters.group === 'debt' &&
        row &&
        typeof summary.debt_balance === 'number'
    ) {
        if (filters.customer) {
            return summary.debt_balance === 0
                ? row.label + ' hiện không còn nợ.'
                : row.label + ' còn nợ ' + money(summary.debt_balance) + '.';
        }
        return (
            'Mình tìm thấy ' +
            number(sections[0].count) +
            ' khách còn nợ trong phạm vi bạn chọn.'
        );
    }
    if (
        filters.group === 'summary' &&
        ['revenue', 'orders_count'].includes(filters.metric) &&
        typeof summary.orders_count === 'number' &&
        summary.orders_count > 0 &&
        typeof summary.revenue === 'number'
    ) {
        return (
            'Mình ghi nhận ' +
            number(summary.orders_count) +
            ' đơn với doanh thu ' +
            money(summary.revenue) +
            '.'
        );
    }
    if (
        filters.group !== 'product' ||
        filters.product ||
        filters.metric !== 'base_qty' ||
        filters.ascending ||
        !sections.length ||
        sections.length > 3
    )
        return '';
    const first = sections.map((section) => section.rows[0]);
    if (
        first.some(
            (row) =>
                !row || typeof row.base_qty !== 'number' || row.base_qty <= 0,
        )
    )
        return '';
    const leaders = first.map(
        (row) => row.label + ' (' + qty(row.base_qty, row.unit) + ')',
    );
    if (leaders.length === 1)
        return (
            first[0].label +
            ' bán nhiều nhất với ' +
            qty(first[0].base_qty, first[0].unit) +
            '.'
        );
    return (
        'Dẫn đầu từng nhóm là ' +
        new Intl.ListFormat('vi').format(leaders) +
        '.'
    );
});
const labels: Record<string, string> = {
    revenue: 'Doanh thu',
    orders_count: 'Số đơn',
    collected: 'Đã thu',
    new_debt: 'Nợ phát sinh',
};
const details = computed(() =>
    Object.keys(labels).filter(
        (key) => key !== metric.value && key in props.answer.summary,
    ),
);

function display(key: string, value: Row[string], unit?: string): string {
    const amount = typeof value === 'number' ? value : null;
    if (key === 'base_qty' || key === 'stock_qty') return qty(amount, unit);
    if (key === 'orders_count') return number(amount) + ' đơn';
    return money(amount);
}

function caption(row: Row): string {
    if (row.unit && metric.value === 'orders_count')
        return qty(row.base_qty, row.unit);
    if (row.unit && metric.value === 'base_qty')
        return (
            display('orders_count', row.orders_count) +
            ' · ' +
            money(row.revenue)
        );
    if (metric.value !== 'revenue') return money(row.revenue);
    if (row.unit) return qty(row.base_qty, row.unit);
    return display('orders_count', row.orders_count);
}
</script>

<template>
    <article
        class="overflow-hidden rounded-2xl rounded-tl-sm border border-border bg-card text-ink shadow-xs"
    >
        <div class="space-y-1.5 p-4 pb-3">
            <div class="flex items-center gap-2.5">
                <AssistantFace avatar />
                <div
                    class="flex min-w-0 grow flex-wrap items-center justify-between gap-x-2 gap-y-1"
                >
                    <h3
                        class="grow basis-32 text-[15px] font-semibold wrap-anywhere"
                    >
                        {{ answer.metric }}
                        <template
                            v-if="
                                answer.filters.group !== 'summary' &&
                                !singleSnapshot
                            "
                        >
                            {{ answer.title.toLocaleLowerCase('vi') }}
                        </template>
                    </h3>
                    <span
                        class="shrink-0 rounded-md bg-brand-soft px-1.5 py-0.5 text-[11px] font-semibold text-brand-strong"
                        >Dữ liệu CRM</span
                    >
                </div>
            </div>
            <p
                v-if="highlight"
                class="pb-1 leading-relaxed wrap-anywhere"
                :class="{
                    'my-2 rounded-xl bg-brand-tint px-3 py-2.5 text-base font-medium text-brand-strong':
                        singleSnapshot,
                }"
            >
                {{ highlight }}
            </p>
            <p
                v-if="
                    metric === 'orders_count' &&
                    answer.filters.group === 'product'
                "
                class="text-xs text-ink-3"
            >
                Mỗi đơn chỉ tính một lần cho từng mặt hàng, kể cả khi khách trả
                hàng.
            </p>
            <div
                class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-ink-3"
            >
                <IconCalendar class="size-3.5" />{{ period }}
            </div>
            <p class="text-xs text-ink-3">
                {{ answer.scope }} · {{ snapshot ? 'Hiện tại' : answer.slot }}
                <template v-if="answer.filters.unit">
                    · {{ answer.filters.unit }}</template
                >
            </p>
            <p
                v-if="metric === 'base_qty' && answer.sections.length"
                class="text-xs text-ink-3"
            >
                Đã trừ hàng trả<span v-if="answer.sections.length > 1">
                    · Xếp riêng theo đơn vị</span
                >
            </p>
        </div>

        <div
            v-if="!singleSnapshot && metric in answer.summary"
            class="mx-4 mb-3 rounded-xl bg-brand-tint px-3 py-2.5"
        >
            <div
                class="text-[23px] leading-tight font-semibold tracking-tight text-brand-strong tabular-nums"
            >
                {{ display(metric, answer.summary[metric]) }}
            </div>
            <dl
                v-if="answer.filters.group === 'summary'"
                class="mt-2 space-y-1 text-[13px]"
            >
                <div
                    v-for="key in details"
                    :key="key"
                    class="flex justify-between gap-2"
                >
                    <dt class="text-ink-3">{{ labels[key] }}</dt>
                    <dd class="font-medium tabular-nums">
                        {{ display(key, answer.summary[key]) }}
                    </dd>
                </div>
            </dl>
            <p v-else class="mt-1 text-xs text-ink-3">
                {{ snapshot ? 'Tổng dư nợ' : 'Tổng cả kỳ' }}
            </p>
        </div>

        <section
            v-for="(part, i) in singleSnapshot ? [] : answer.sections"
            v-show="part.count"
            :key="i"
            class="mx-4 border-t border-border py-3"
        >
            <div
                class="mb-2 flex flex-wrap items-center justify-between gap-1 text-xs font-medium text-ink-3"
            >
                <span v-if="part.unit"
                    >{{ snapshot ? 'Tổng tồn' : 'Cả kỳ' }} ·
                    {{ qty(part.quantity, part.unit) }}</span
                >
                <span v-else-if="byDay">Theo ngày bán</span>
                <span v-else>{{ answer.metric }}</span>
                <span v-if="!byDay">{{
                    answer.filters.ascending ? 'Thấp đến cao' : 'Cao đến thấp'
                }}</span>
            </div>
            <ol class="space-y-1">
                <li
                    v-for="(row, index) in part.rows.slice(
                        0,
                        expanded[i] ? undefined : 4,
                    )"
                    :key="index"
                    class="flex items-center gap-2.5 rounded-lg py-1.5 text-[13px]"
                >
                    <span
                        v-if="!byDay"
                        class="flex size-6 shrink-0 items-center justify-center rounded-lg text-xs font-semibold tabular-nums"
                        :class="
                            index === 0
                                ? 'bg-brand text-white'
                                : 'bg-subtle text-ink-3'
                        "
                    >
                        {{ index + 1 }}
                    </span>
                    <span class="min-w-0 grow font-medium wrap-anywhere">{{
                        row.label
                    }}</span>
                    <div class="shrink-0 text-right tabular-nums">
                        <div
                            class="font-semibold"
                            :class="{
                                'text-brand-strong': index === 0 && !byDay,
                            }"
                        >
                            {{ display(metric, row[metric], row.unit) }}
                        </div>
                        <div v-if="!snapshot" class="text-xs text-ink-3">
                            {{ caption(row) }}
                        </div>
                    </div>
                </li>
            </ol>
            <button
                v-if="part.rows.length > 4"
                type="button"
                class="mt-1 py-1 text-xs font-semibold text-brand-strong hover:underline"
                :aria-expanded="!!expanded[i]"
                @click="expanded[i] = !expanded[i]"
            >
                {{
                    expanded[i]
                        ? 'Thu gọn'
                        : 'Xem thêm ' + (part.rows.length - 4) + ' dòng'
                }}
            </button>
            <p
                v-if="part.rows.length < part.count"
                class="mt-1 text-xs text-ink-3"
            >
                Đã lấy {{ part.rows.length }} trong {{ part.count }} dòng.
            </p>
        </section>

        <div class="space-y-1 px-4 pb-3 text-xs leading-relaxed text-ink-3">
            <p v-for="message in answer.warnings" :key="message">
                {{ message }}
            </p>
            <p v-if="answer.open_shifts">
                {{ answer.open_shifts }} ca chưa chốt. Số liệu có thể thay đổi.
            </p>
        </div>
        <footer
            class="flex flex-wrap items-center justify-between gap-2 border-t border-border bg-subtle px-4 py-2.5 text-xs"
        >
            <span class="text-ink-3">{{ answer.as_of }}</span>
            <a
                :href="answer.source"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center gap-1 font-semibold text-brand-strong hover:underline"
            >
                {{ snapshot ? 'Xem dữ liệu gốc' : 'Xem báo cáo gốc' }}
                <IconArrow class="size-3.5 -rotate-45" />
            </a>
        </footer>
    </article>
</template>
