<script lang="ts">
type Column = {
    key: string;
    label: string;
    format: 'quantity' | 'days' | 'count' | 'money' | 'percent';
};
type Row = {
    label: string;
    unit: string | null;
    values: Record<string, number | null>;
};
export type Analysis = {
    kind: 'analysis';
    group: string;
    title: string;
    scope: string;
    slot: string;
    from: string;
    to: string;
    days: number;
    target_days: number | null;
    suggested_days?: number;
    compare_from: string | null;
    compare_to: string | null;
    source: string;
    as_of: string;
    sources: string[];
    columns: Column[];
    conditions: {
        field: string;
        op: 'gt' | 'gte' | 'lt' | 'lte' | 'eq';
        value: number;
    }[];
    rows: Row[];
    total: number;
    warnings: string[];
    can_restock: boolean;
};
</script>

<script setup lang="ts">
import { computed, ref } from 'vue';
import { date, money, qty } from '@/lib/format';
import { IconArrow } from '@/lib/icons';
import AssistantFace from './AssistantFace.vue';

const props = defineProps<{ answer: Analysis }>();
const visible = ref(3);
const approximation = new Intl.NumberFormat('vi-VN', {
    maximumFractionDigits: 2,
});
function duration(days: number) {
    if (days > 0 && days < 0.01) return 'dưới 0,01 ngày';
    return approximation.format(days) + ' ngày';
}
const ops = { gt: '>', gte: '≥', lt: '<', lte: '≤', eq: '=' };
const primary = computed(() => props.answer.columns[0]);
const secondary = computed(() => props.answer.columns.slice(1));
const forecast = computed(() =>
    props.answer.columns.some((col) => col.key === 'days_left'),
);
const conditions = computed(() =>
    props.answer.conditions
        .map((c) => {
            const col = props.answer.columns.find((k) => k.key === c.field);
            return col
                ? [
                      col.label,
                      ops[c.op],
                      format(col, c.value).replace(/^\+/, ''),
                  ].join(' ')
                : '';
        })
        .join(' · '),
);

function period(from: string, to: string) {
    return from === to ? date(from) : date(from) + ' – ' + date(to);
}

function format(col: Column, value: number | null, unit?: string | null) {
    if (value == null) return '—';
    const sign =
        value > 0 && ['growth_pct', 'change'].includes(col.key) ? '+' : '';
    if (col.format === 'money') return sign + money(value);
    if (col.format === 'percent')
        return sign + approximation.format(value) + '%';
    if (col.format === 'days') return duration(value);
    return (
        sign +
        qty(value, col.format === 'quantity' ? (unit ?? undefined) : undefined)
    );
}

const summary = computed(() => {
    const a = props.answer;
    if (!a.rows.length)
        return a.conditions.length
            ? 'Mình chưa tìm thấy dòng nào thỏa hết các điều kiện này.'
            : 'Mình chưa thấy dữ liệu trong khoảng bạn chọn.';
    const first = a.rows[0];
    const change = first.values.growth_pct;
    if (a.rows.length === 1 && change != null) {
        const subject =
            a.group === 'summary'
                ? primary.value.label
                : first.label +
                  ' · ' +
                  primary.value.label.toLocaleLowerCase('vi');
        const trend =
            subject +
            (change === 0
                ? ' không đổi'
                : (change > 0 ? ' tăng ' : ' giảm ') +
                  approximation.format(Math.abs(change)) +
                  '%');
        if (first.values.days_left != null) {
            if (first.values.stock_qty === 0)
                return trend + ', hiện đã hết hàng.';
            return (
                trend +
                ', tồn kho ước tính đủ bán ' +
                duration(first.values.days_left) +
                '.'
            );
        }
        return trend + ' so với kỳ đối chiếu.';
    }
    if (a.group === 'product' && forecast.value) {
        const low = a.rows.filter(
            (row) => row.values.days_left != null && row.values.days_left < 2,
        ).length;
        if (low)
            return (
                'Trong các mặt hàng bên dưới, có ' +
                low +
                ' mặt hàng còn đủ bán dưới 2 ngày.'
            );
    }
    if (a.group === 'summary') return '';
    const label = (
        {
            product: 'mặt hàng',
            customer: 'khách',
            stall: 'vựa',
            day: 'ngày',
            slot: 'loại ca',
        } as Record<string, string>
    )[a.group];
    return (
        'Mình tìm thấy ' +
        a.total +
        ' ' +
        label +
        (a.conditions.length ? ' thỏa điều kiện.' : ' trong phạm vi này.')
    );
});
</script>

<template>
    <article
        class="min-w-0 space-y-3 rounded-2xl rounded-tl-sm border border-border bg-card p-4 tabular-nums"
    >
        <header class="flex items-center gap-2.5">
            <AssistantFace avatar />
            <div>
                <h3 class="font-semibold">
                    {{ primary.label }} · {{ answer.title }}
                </h3>
                <p class="text-xs text-ink-3">
                    {{ answer.scope }} · {{ answer.slot }}
                </p>
            </div>
        </header>
        <div class="text-[13px] leading-5 text-ink-3">
            <div>{{ period(answer.from, answer.to) }}</div>
            <div v-if="answer.compare_from && answer.compare_to">
                So với {{ period(answer.compare_from, answer.compare_to) }}
            </div>
            <div v-if="conditions" class="font-medium text-brand-strong">
                {{ conditions }}
            </div>
        </div>
        <p
            v-if="summary"
            class="rounded-xl bg-brand-tint px-3 py-2.5 leading-relaxed wrap-anywhere"
        >
            {{ summary }}
        </p>
        <section
            v-for="(row, index) in answer.rows.slice(0, visible)"
            :key="index"
            class="border-t border-border pt-2.5"
        >
            <div
                class="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1 font-semibold wrap-anywhere"
            >
                <h4>{{ row.label }}</h4>
                <span class="text-base text-brand-strong">{{
                    format(primary, row.values[primary.key], row.unit)
                }}</span>
            </div>
            <dl
                v-if="secondary.length"
                class="mt-1 space-y-0.5 text-[13px] leading-5"
            >
                <div
                    v-for="col in secondary"
                    :key="col.key"
                    class="flex justify-between gap-2"
                    :class="
                        col.key === 'reorder_qty'
                            ? 'mt-2 rounded-lg bg-brand-soft px-2 py-1.5 font-semibold text-brand-strong'
                            : 'text-ink-3'
                    "
                >
                    <dt>
                        {{ col.label
                        }}<template v-if="col.key === 'reorder_qty'">
                            cho {{ answer.target_days }} ngày</template
                        >
                    </dt>
                    <dd
                        class="text-right font-medium"
                        :class="{
                            'text-brand-strong':
                                col.key === 'growth_pct' &&
                                (row.values[col.key] ?? 0) > 0,
                        }"
                    >
                        {{ format(col, row.values[col.key], row.unit) }}
                    </dd>
                </div>
            </dl>
        </section>
        <button
            v-if="answer.rows.length > visible"
            type="button"
            class="text-[13px] font-semibold text-brand-strong"
            @click="visible += 10"
        >
            Xem thêm {{ Math.min(10, answer.rows.length - visible) }} dòng
        </button>
        <p v-if="answer.rows.length < answer.total" class="text-xs text-ink-3">
            Đã lấy {{ answer.rows.length }} trong {{ answer.total }} kết quả.
        </p>
        <div class="space-y-1.5 text-xs leading-4.5 text-ink-3">
            <p v-if="forecast">
                Ước tính theo lượng bán sau trả hàng, chia đều cho
                {{ answer.days }} ngày. Mình để trống khi lượng bán không dương.
            </p>
            <p v-for="warning in answer.warnings" :key="warning">
                {{ warning }}
            </p>
            <p class="mt-2 border-t border-border pt-2">
                {{ answer.sources.join(' · ') }}<br />Cập nhật lúc
                {{ answer.as_of }}
            </p>
        </div>
        <a
            class="inline-flex items-center gap-1 text-[13px] font-semibold text-brand-strong"
            :href="answer.source"
            target="_blank"
            rel="noopener"
            >Đối chiếu bán hàng <IconArrow
        /></a>
    </article>
</template>
