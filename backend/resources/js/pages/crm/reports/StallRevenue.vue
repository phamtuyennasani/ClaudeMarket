<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import BarChart from '@/components/crm/BarChart.vue';
import Combobox from '@/components/crm/Combobox.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import FilterField from '@/components/crm/FilterField.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import ReportFilters from '@/components/crm/ReportFilters.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { useFilters } from '@/composables/useFilters';
import {
    date,
    dayMonth,
    millions,
    money,
    moneyShort,
    number,
    percent,
    qty,
} from '@/lib/format';
import { IconChart } from '@/lib/icons';
import { SLOT_OPTIONS } from '@/lib/shifts';
import type { ShiftSlot } from '@/types';

// T16 Báo cáo doanh thu và lợi nhuận vựa, tính theo ca, cùng cách tính với Tổng quan:
// - Lợi nhuận vựa = doanh thu − giá cho lái của phần hàng đã bán − chi phí phát sinh vựa ghi lúc chốt ca.
// - Tiền thực tế = tiền đã thu − chi phí phát sinh, đúng bằng tiền vựa nộp về thương lái.
// Ca chưa chốt chưa có chi phí phát sinh. Lợi nhuận theo sản phẩm là trước phát sinh vì phát sinh không chia theo sản phẩm.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Báo cáo' },
            { title: 'Doanh thu vựa', href: '/reports/stall-revenue' },
        ],
    },
});

type Sums = {
    orders_count: number;
    revenue: number;
    /** Tiền đã thu: tiền bán hàng cộng thu nợ, trừ tiền trả lại khách. */
    collected: number;
    /** Tiền khách trả cho đơn bán trong kỳ. */
    sales_paid: number;
    /** Tiền thu nợ cũ trong kỳ. */
    debt_collected: number;
    /** Tiền mặt trả lại khách khi khách trả hàng. */
    cash_refunded: number;
    new_debt: number;
    /** Lợi nhuận vựa trước chi phí phát sinh: doanh thu trừ giá cho lái. */
    profit: number;
    lots_missing_bao_price: number;
    shrink_qty: number;
    /** Chi phí phát sinh vựa ghi lúc chốt ca (bốc xếp, cước xe, lương, khoản khác). */
    expenses_total: number;
    /** Tiền thực tế: tiền đã thu trừ chi phí phát sinh. */
    net_collected: number;
    /** Lợi nhuận vựa sau chi phí phát sinh. */
    net_profit: number;
};

const props = defineProps<{
    report: {
        totals: Sums;
        by_day: (Sums & { date: string })[];
        by_stall: (Sums & {
            stall_id: number;
            stall_code: string;
            stall_name: string;
            shifts_count: number;
        })[];
        /** Cộng theo loại ca, cả ngày, sáng rồi tối. */
        by_slot: (Sums & {
            slot: ShiftSlot;
            label: string;
            shifts_count: number;
        })[];
        by_shift: (Sums & {
            shift_id: number;
            stall_id: number;
            stall_name: string;
            work_date: string;
            label: string;
            status: string;
            closed_by: string | null;
            confirm_status: 'pending' | 'confirmed' | null;
            expenses_total: number;
            due_amount: number | null;
            received_amount: number | null;
            confirm_note: string | null;
        })[];
        by_product: {
            product_id: number;
            product_name: string;
            orders_count?: number;
            base_unit: string;
            revenue: number;
            base_qty: number;
            profit: number | null;
            missing_bao_price: number;
        }[];
        by_customer: {
            customer_id: number | null;
            customer_name: string | null;
            stall_id: number;
            orders_count: number;
            revenue: number;
            paid: number;
            new_debt: number;
        }[];
        expenses_by_kind: {
            kind: string;
            label: string;
            amount: number;
            count: number;
        }[];
        open_shifts_count: number;
    };
    /** Có vựa bán 2 ca mỗi ngày: hiện ô lọc loại ca. */
    two_shifts: boolean;
    filters: {
        stall_id: string | null;
        slot: string | null;
        from: string;
        to: string;
    };
}>();

const page = usePage();
const filters = useFilters(props.filters);

function change(patch: Record<string, string | null>) {
    Object.assign(filters.state, patch);
    filters.apply();
}

function margin(row: { profit: number | null; revenue: number }): string {
    return row.profit === null || row.revenue <= 0
        ? ''
        : percent((row.profit / row.revenue) * 100).replace('+', '');
}

/** Biên lợi nhuận sau chi phí phát sinh. */
function netMargin(row: Sums): string {
    return margin({ profit: row.net_profit, revenue: row.revenue });
}

const stats = computed(() => {
    const t = props.report.totals;
    const open = props.report.open_shifts_count;

    return [
        {
            label: 'Số đơn',
            value: `${number(t.orders_count)} đơn`,
            sub: `của ${props.report.by_stall.length} vựa`,
        },
        {
            label: 'Doanh thu',
            value: moneyShort(t.revenue),
            sub: 'gồm cả phần ghi nợ',
        },
        {
            label: 'Tiền đã thu',
            value: moneyShort(t.collected),
            sub: `bán hàng ${moneyShort(t.sales_paid)}, thu nợ ${moneyShort(t.debt_collected)}${t.cash_refunded > 0 ? `, trả lại khách ${moneyShort(t.cash_refunded)}` : ''}`,
        },
        {
            label: 'Chi phí phát sinh',
            value: moneyShort(t.expenses_total),
            sub:
                open > 0
                    ? `vựa ghi lúc chốt ca, chưa gồm ${open} ca chưa chốt`
                    : 'vựa ghi lúc chốt ca',
        },
        {
            label: 'Tiền thực tế',
            value: moneyShort(t.net_collected),
            sub: 'tiền đã thu trừ phát sinh, bằng tiền vựa nộp về',
        },
        {
            label: 'Lợi nhuận các vựa',
            value: moneyShort(t.net_profit),
            sub:
                t.lots_missing_bao_price > 0
                    ? `chưa gồm ${t.lots_missing_bao_price} lô chưa có giá cho lái`
                    : t.expenses_total > 0
                      ? `đã trừ phát sinh, trước đó ${moneyShort(t.profit)}`
                      : netMargin(t)
                        ? `biên ${netMargin(t)}`
                        : 'chưa có doanh thu trong kỳ',
        },
    ];
});

/** Độ dài thanh của một loại chi phí phát sinh, so với loại nhiều tiền nhất. */
function expenseShare(amount: number): number {
    const max = Math.max(
        0,
        ...props.report.expenses_by_kind.map((row) => row.amount),
    );

    return max > 0 ? (amount / max) * 100 : 0;
}

function slotName(slot: ShiftSlot): string {
    return SLOT_OPTIONS.find((option) => option.id === slot)?.name ?? slot;
}

/** Phần doanh thu của một loại ca trong cả kỳ. */
function revenueShare(revenue: number): string {
    const total = props.report.totals.revenue;

    return total > 0 ? `${Math.round((revenue / total) * 100)}%` : '–';
}

const empty = computed(() => props.report.by_shift.length === 0);

/** Ca đã chốt trong kỳ, mới nhất trước: tiền phải nộp về thương lái và số thương lái thực nhận. */
const handIns = computed(() =>
    props.report.by_shift
        .filter((row) => row.confirm_status !== null)
        .sort(
            (a, b) =>
                b.work_date.localeCompare(a.work_date) ||
                a.stall_name.localeCompare(b.stall_name) ||
                b.shift_id - a.shift_id,
        ),
);

const handInTotals = computed(() => {
    const done = handIns.value.filter(
        (row) => row.confirm_status === 'confirmed',
    );
    const received = done.reduce(
        (sum, row) => sum + (row.received_amount ?? 0),
        0,
    );

    return {
        due: handIns.value.reduce((sum, row) => sum + (row.due_amount ?? 0), 0),
        salesPaid: handIns.value.reduce((sum, row) => sum + row.sales_paid, 0),
        debtCollected: handIns.value.reduce(
            (sum, row) => sum + row.debt_collected,
            0,
        ),
        expenses: handIns.value.reduce(
            (sum, row) => sum + row.expenses_total,
            0,
        ),
        received,
        diff:
            received -
            done.reduce((sum, row) => sum + (row.due_amount ?? 0), 0),
        pending: handIns.value.length - done.length,
    };
});

/** "Khớp", "Thiếu 50.000đ" hoặc "Thừa 50.000đ" so với tiền phải nộp. */
function diffText(diff: number): string {
    if (diff === 0) {
        return 'Khớp';
    }

    return diff < 0 ? `Thiếu ${money(-diff)}` : `Thừa ${money(diff)}`;
}

/** Trong kỳ có ca sáng hoặc ca tối: một ngày có thể gồm nhiều ca nên bảng trên ghi theo ngày. */
const hasSlots = computed(() =>
    props.report.by_slot.some((row) => row.slot !== 'full'),
);

/** Bảng chỉ liệt kê ca ngày có phát sinh; biểu đồ vẫn vẽ đủ mọi ngày của kỳ. */
const activeDays = computed(() =>
    props.report.by_day.filter(
        (day) =>
            day.orders_count > 0 ||
            day.revenue !== 0 ||
            day.collected !== 0 ||
            day.new_debt !== 0 ||
            day.expenses_total !== 0,
    ),
);
const period = computed(() =>
    props.filters.from.slice(0, 4) === props.filters.to.slice(0, 4)
        ? `${dayMonth(props.filters.from)} – ${date(props.filters.to)}`
        : `${date(props.filters.from)} – ${date(props.filters.to)}`,
);

const stallOf = (id: number) =>
    (page.props.auth.stalls ?? []).find((stall) => stall.id === id) ?? null;

// Bảng xếp hạng dài thì chỉ hiện phần đầu, bấm để xem hết.
const TOP = 8;
const more = reactive({ product: false, customer: false });

const productRows = computed(() =>
    [...props.report.by_product].sort((a, b) => b.revenue - a.revenue),
);

/** Khách lẻ của các vựa gộp thành một dòng ở đầu bảng, khách sỉ xếp theo doanh thu. */
const customerRows = computed(() => {
    const walkIns = props.report.by_customer.filter(
        (row) => row.customer_id === null,
    );
    const named = props.report.by_customer
        .filter((row) => row.customer_id !== null)
        .sort((a, b) => b.revenue - a.revenue);
    const rows: {
        key: string;
        customer_id: number | null;
        name: string;
        stall_id: number | null;
        revenue: number;
    }[] = [];

    if (walkIns.length > 0) {
        rows.push({
            key: 'walk-in',
            customer_id: null,
            name:
                walkIns.length === 1
                    ? 'Khách lẻ'
                    : `Khách lẻ, cả ${walkIns.length} vựa`,
            stall_id: walkIns.length === 1 ? walkIns[0].stall_id : null,
            revenue: walkIns.reduce((sum, row) => sum + row.revenue, 0),
        });
    }

    for (const row of named) {
        rows.push({
            key: `${row.stall_id}-${row.customer_id}`,
            customer_id: row.customer_id,
            name: row.customer_name ?? '',
            stall_id: row.stall_id,
            revenue: row.revenue,
        });
    }

    return rows;
});
</script>

<template>
    <Head title="Doanh thu vựa" />

    <PageHeader
        title="Doanh thu và lợi nhuận vựa"
        description="Lợi nhuận vựa bằng doanh thu trừ giá cho lái của phần hàng đã bán, trừ chi phí phát sinh vựa ghi lúc chốt ca. Tiền thực tế bằng tiền đã thu trừ phát sinh. Tính theo ca."
    />

    <StatStrip :items="stats" />

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 11px">
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 pt-3.5">
            <h2 class="crm-panel-title">
                {{ hasSlots ? 'Doanh thu theo ngày' : 'Doanh thu theo ca' }}
            </h2>
            <span class="text-xs text-ink-3">triệu đồng</span>
        </div>

        <ReportFilters :filters="filters.state" @change="change">
            <FilterField
                v-if="two_shifts"
                label="Loại ca"
                :basis="140"
                :max="180"
            >
                <Combobox
                    :model-value="filters.state.slot"
                    :options="SLOT_OPTIONS"
                    placeholder="Tất cả"
                    search-label="Tìm loại ca"
                    clearable
                    @update:model-value="(slot) => change({ slot })"
                />
            </FilterField>
        </ReportFilters>

        <EmptyState
            v-if="empty"
            :icon="IconChart"
            title="Chưa có ca nào trong kỳ"
            description="Đổi khoảng ngày hoặc chọn vựa khác để xem số liệu."
        />

        <template v-else>
            <div class="px-5 pt-1 pb-4">
                <BarChart
                    :key="`${filters.state.from}-${filters.state.to}`"
                    :items="
                        report.by_day.map((day) => ({
                            label: dayMonth(day.date),
                            title: date(day.date),
                            value: day.revenue,
                        }))
                    "
                    :format="millions"
                />
            </div>

            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>{{ hasSlots ? 'Ngày' : 'Ca ngày' }}</th>
                            <th class="r">Số đơn</th>
                            <th class="r">Doanh thu</th>
                            <th class="r">Tiền bán hàng</th>
                            <th class="r">Thu nợ</th>
                            <th class="r">Tiền đã thu</th>
                            <th class="r">Phát sinh</th>
                            <th class="r">Tiền thực tế</th>
                            <th class="r">Chưa thu</th>
                            <th class="r">Lợi nhuận vựa</th>
                            <th class="r">Biên</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in activeDays" :key="row.date">
                            <td>
                                {{ hasSlots ? '' : 'Ca ' }}{{ date(row.date) }}
                            </td>
                            <td class="r">{{ number(row.orders_count) }}</td>
                            <td class="r">{{ money(row.revenue) }}</td>
                            <td class="r">{{ money(row.sales_paid) }}</td>
                            <td class="r">{{ money(row.debt_collected) }}</td>
                            <td class="r">
                                {{ money(row.collected) }}
                                <div
                                    v-if="row.cash_refunded > 0"
                                    class="text-xs text-ink-3"
                                >
                                    đã trừ {{ money(row.cash_refunded) }} trả
                                    lại khách
                                </div>
                            </td>
                            <td class="r">
                                <template v-if="row.expenses_total > 0">
                                    {{ money(row.expenses_total) }}
                                </template>
                                <span v-else class="text-ink-3">0</span>
                            </td>
                            <td class="r">{{ money(row.net_collected) }}</td>
                            <td class="r">{{ money(row.new_debt) }}</td>
                            <td class="r font-semibold">
                                {{ money(row.net_profit) }}
                            </td>
                            <td class="r">{{ netMargin(row) }}</td>
                        </tr>
                        <tr class="bg-subtle font-semibold">
                            <td>Cộng</td>
                            <td class="r">
                                {{ number(report.totals.orders_count) }}
                            </td>
                            <td class="r">
                                {{ money(report.totals.revenue) }}
                            </td>
                            <td class="r">
                                {{ money(report.totals.sales_paid) }}
                            </td>
                            <td class="r">
                                {{ money(report.totals.debt_collected) }}
                            </td>
                            <td class="r">
                                {{ money(report.totals.collected) }}
                            </td>
                            <td class="r">
                                {{ money(report.totals.expenses_total) }}
                            </td>
                            <td class="r">
                                {{ money(report.totals.net_collected) }}
                            </td>
                            <td class="r">
                                {{ money(report.totals.new_debt) }}
                            </td>
                            <td class="r">
                                {{ money(report.totals.net_profit) }}
                            </td>
                            <td class="r">{{ netMargin(report.totals) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </section>

    <template v-if="!empty">
        <section
            v-if="hasSlots"
            class="crm-panel overflow-hidden"
            style="--px: 14px; --py: 11px"
            data-test="by-slot"
        >
            <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
                <h2 class="crm-panel-title">Ca sáng và ca tối</h2>
                <span class="text-xs text-ink-3">cùng kỳ {{ period }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Loại ca</th>
                            <th class="r">Số ca</th>
                            <th class="r">Số đơn</th>
                            <th class="r">Doanh thu</th>
                            <th class="r">Tỷ trọng</th>
                            <th class="r">Trung bình một ca</th>
                            <th class="r">Tiền đã thu</th>
                            <th class="r">Phát sinh</th>
                            <th class="r">Tiền thực tế</th>
                            <th class="r">Lợi nhuận vựa</th>
                            <th class="r">Biên</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in report.by_slot" :key="row.slot">
                            <td>{{ slotName(row.slot) }}</td>
                            <td class="r">{{ number(row.shifts_count) }}</td>
                            <td class="r">{{ number(row.orders_count) }}</td>
                            <td class="r">{{ money(row.revenue) }}</td>
                            <td class="r">{{ revenueShare(row.revenue) }}</td>
                            <td class="r">
                                {{
                                    money(
                                        Math.round(
                                            row.revenue / row.shifts_count,
                                        ),
                                    )
                                }}
                            </td>
                            <td class="r">{{ money(row.collected) }}</td>
                            <td class="r">
                                <template v-if="row.expenses_total > 0">
                                    {{ money(row.expenses_total) }}
                                </template>
                                <span v-else class="text-ink-3">0</span>
                            </td>
                            <td class="r">{{ money(row.net_collected) }}</td>
                            <td class="r font-semibold">
                                {{ money(row.net_profit) }}
                            </td>
                            <td class="r">{{ netMargin(row) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section
            class="crm-panel overflow-hidden"
            style="--px: 14px; --py: 11px"
        >
            <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
                <h2 class="crm-panel-title">Theo vựa</h2>
                <span class="text-xs text-ink-3">cùng kỳ {{ period }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Vựa</th>
                            <th class="r">Số đơn</th>
                            <th class="r">Doanh thu</th>
                            <th class="r">Tiền bán hàng</th>
                            <th class="r">Thu nợ</th>
                            <th class="r">Tiền đã thu</th>
                            <th class="r">Phát sinh</th>
                            <th class="r">Tiền thực tế</th>
                            <th class="r">Chưa thu</th>
                            <th class="r">Lợi nhuận vựa</th>
                            <th class="r">Biên</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in report.by_stall" :key="row.stall_id">
                            <td>
                                <StallCode
                                    :stall="{
                                        id: row.stall_id,
                                        code: row.stall_code,
                                        name: row.stall_name,
                                    }"
                                    with-name
                                />
                            </td>
                            <td class="r">{{ number(row.orders_count) }}</td>
                            <td class="r">{{ money(row.revenue) }}</td>
                            <td class="r">{{ money(row.sales_paid) }}</td>
                            <td class="r">{{ money(row.debt_collected) }}</td>
                            <td class="r">
                                {{ money(row.collected) }}
                                <div
                                    v-if="row.cash_refunded > 0"
                                    class="text-xs text-ink-3"
                                >
                                    đã trừ {{ money(row.cash_refunded) }} trả
                                    lại khách
                                </div>
                            </td>
                            <td class="r">
                                <template v-if="row.expenses_total > 0">
                                    {{ money(row.expenses_total) }}
                                </template>
                                <span v-else class="text-ink-3">0</span>
                            </td>
                            <td class="r">{{ money(row.net_collected) }}</td>
                            <td class="r">{{ money(row.new_debt) }}</td>
                            <td class="r">
                                <span class="font-semibold">
                                    {{ money(row.net_profit) }}
                                </span>
                                <div
                                    v-if="row.lots_missing_bao_price > 0"
                                    class="text-xs text-ink-3"
                                >
                                    chưa gồm {{ row.lots_missing_bao_price }} lô
                                    chưa có giá cho lái
                                </div>
                            </td>
                            <td class="r">{{ netMargin(row) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section
            v-if="handIns.length > 0"
            class="crm-panel overflow-hidden"
            style="--px: 14px; --py: 11px"
        >
            <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
                <h2 class="crm-panel-title">Tiền nộp về thương lái theo ca</h2>
                <span class="text-xs text-ink-3">
                    ca đã chốt trong kỳ; tiền phải nộp là tiền bán hàng cộng thu
                    nợ của ca, trừ các khoản vựa chi trong ca
                    <template v-if="handInTotals.pending > 0">
                        , còn {{ handInTotals.pending }} ca chờ xác nhận
                    </template>
                </span>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Ca</th>
                            <th>Vựa</th>
                            <th class="r">Từ bán hàng</th>
                            <th class="r">Từ thu nợ</th>
                            <th class="r">Chi của vựa</th>
                            <th class="r">Phải nộp</th>
                            <th class="r">Thực nhận</th>
                            <th class="r">Chênh lệch</th>
                            <th>Xác nhận</th>
                            <th>Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in handIns" :key="row.shift_id">
                            <td>
                                <Link
                                    :href="`/shifts/${row.shift_id}`"
                                    class="crm-link"
                                >
                                    {{ row.label }}
                                </Link>
                            </td>
                            <td>{{ row.stall_name }}</td>
                            <td class="r">{{ money(row.sales_paid) }}</td>
                            <td class="r">{{ money(row.debt_collected) }}</td>
                            <td class="r">
                                <template v-if="row.expenses_total > 0">
                                    {{ money(row.expenses_total) }}
                                </template>
                                <span v-else class="text-ink-3">0</span>
                            </td>
                            <td class="r">
                                {{ money(row.due_amount) }}
                                <div
                                    v-if="row.cash_refunded > 0"
                                    class="text-xs text-ink-3"
                                >
                                    đã trừ {{ money(row.cash_refunded) }} trả
                                    lại khách
                                </div>
                            </td>
                            <td class="r">
                                <template
                                    v-if="row.confirm_status === 'confirmed'"
                                >
                                    {{ money(row.received_amount) }}
                                </template>
                                <span v-else class="text-ink-3">–</span>
                            </td>
                            <td
                                class="r"
                                :class="{
                                    'font-medium text-danger-fg':
                                        row.confirm_status === 'confirmed' &&
                                        row.received_amount !== row.due_amount,
                                }"
                            >
                                <template
                                    v-if="row.confirm_status === 'confirmed'"
                                >
                                    {{
                                        diffText(
                                            (row.received_amount ?? 0) -
                                                (row.due_amount ?? 0),
                                        )
                                    }}
                                </template>
                                <span v-else class="text-ink-3">–</span>
                            </td>
                            <td>
                                <StatusBadge
                                    :tone="
                                        row.confirm_status === 'confirmed'
                                            ? 'ok'
                                            : 'amber'
                                    "
                                >
                                    {{
                                        row.confirm_status === 'confirmed'
                                            ? 'Đã xác nhận'
                                            : 'Chờ xác nhận'
                                    }}
                                </StatusBadge>
                            </td>
                            <td class="wrap">{{ row.confirm_note ?? '' }}</td>
                        </tr>
                        <tr class="bg-subtle font-semibold">
                            <td colspan="2">Cộng</td>
                            <td class="r">
                                {{ money(handInTotals.salesPaid) }}
                            </td>
                            <td class="r">
                                {{ money(handInTotals.debtCollected) }}
                            </td>
                            <td class="r">
                                {{ money(handInTotals.expenses) }}
                            </td>
                            <td class="r">{{ money(handInTotals.due) }}</td>
                            <td class="r">
                                {{ money(handInTotals.received) }}
                            </td>
                            <td class="r">
                                {{ diffText(handInTotals.diff) }}
                            </td>
                            <td colspan="2" />
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="flex flex-wrap items-start gap-4">
            <section
                class="crm-panel flex-[1_1_320px] overflow-hidden"
                style="--px: 14px; --py: 11px"
            >
                <h2 class="crm-panel-title px-5 py-3.5">Theo sản phẩm</h2>
                <div class="overflow-x-auto">
                    <table class="crm-table">
                        <thead>
                            <tr>
                                <th>Sản phẩm</th>
                                <th class="r">Doanh thu</th>
                                <th
                                    class="r"
                                    title="Chi phí phát sinh không chia theo sản phẩm nên lợi nhuận ở đây là trước phát sinh"
                                >
                                    Lợi nhuận trước phát sinh
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in more.product
                                    ? productRows
                                    : productRows.slice(0, TOP)"
                                :key="row.product_id"
                            >
                                <td class="wrap">
                                    {{ row.product_name }}
                                    <p
                                        v-if="row.orders_count !== undefined"
                                        class="mt-0.5 text-xs whitespace-nowrap text-ink-3"
                                    >
                                        {{ qty(row.base_qty, row.base_unit) }} ·
                                        {{ number(row.orders_count) }} đơn
                                    </p>
                                </td>
                                <td class="r">{{ money(row.revenue) }}</td>
                                <td class="r">
                                    <span
                                        v-if="row.profit === null"
                                        class="text-ink-3"
                                    >
                                        Chưa có giá cho lái
                                    </span>
                                    <span v-else class="font-semibold">
                                        {{ money(row.profit) }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="productRows.length === 0">
                                <td colspan="3" class="text-ink-3">
                                    Chưa bán sản phẩm nào trong kỳ.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <button
                    v-if="productRows.length > TOP"
                    type="button"
                    class="crm-link block w-full border-t border-line px-5 py-2.5 text-left text-[13px]"
                    @click="more.product = !more.product"
                >
                    {{
                        more.product
                            ? 'Thu gọn'
                            : `Xem cả ${productRows.length} sản phẩm`
                    }}
                </button>
            </section>

            <section
                class="crm-panel flex-[1_1_320px] overflow-hidden"
                style="--px: 14px; --py: 11px"
            >
                <h2 class="crm-panel-title px-5 py-3.5">Theo khách</h2>
                <div class="overflow-x-auto">
                    <table class="crm-table">
                        <thead>
                            <tr>
                                <th>Khách</th>
                                <th>Vựa</th>
                                <th class="r">Doanh thu</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in more.customer
                                    ? customerRows
                                    : customerRows.slice(0, TOP)"
                                :key="row.key"
                            >
                                <td class="wrap">
                                    <Link
                                        v-if="row.customer_id"
                                        :href="`/customers/${row.customer_id}`"
                                        class="hover:text-brand-strong"
                                    >
                                        {{ row.name }}
                                    </Link>
                                    <span v-else class="text-ink-3">
                                        {{ row.name }}
                                    </span>
                                </td>
                                <td>
                                    <StallCode
                                        v-if="
                                            row.stall_id &&
                                            stallOf(row.stall_id)
                                        "
                                        :stall="stallOf(row.stall_id)"
                                        with-name
                                    />
                                </td>
                                <td class="r font-semibold">
                                    {{ money(row.revenue) }}
                                </td>
                            </tr>
                            <tr v-if="customerRows.length === 0">
                                <td colspan="3" class="text-ink-3">
                                    Chưa có đơn nào trong kỳ.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <button
                    v-if="customerRows.length > TOP"
                    type="button"
                    class="crm-link block w-full border-t border-line px-5 py-2.5 text-left text-[13px]"
                    @click="more.customer = !more.customer"
                >
                    {{
                        more.customer
                            ? 'Thu gọn'
                            : `Xem cả ${customerRows.length} dòng`
                    }}
                </button>
            </section>

            <section
                class="crm-panel flex flex-[1_1_260px] flex-col gap-3.5 px-5 pt-3.5 pb-4"
            >
                <div class="flex items-baseline justify-between gap-2">
                    <h2 class="crm-panel-title">Chi phí phát sinh</h2>
                    <span class="text-xs text-ink-3">theo loại</span>
                </div>
                <div>
                    <span class="text-[22px] leading-[1.2] font-semibold">
                        {{ money(report.totals.expenses_total) }}
                    </span>
                    <div class="text-xs text-ink-3">
                        vựa ghi lúc chốt ca<template
                            v-if="report.open_shifts_count > 0"
                            >, chưa gồm {{ report.open_shifts_count }} ca chưa
                            chốt</template
                        >
                    </div>
                </div>
                <div
                    v-if="report.expenses_by_kind.length === 0"
                    class="py-4 text-center text-[13px] text-ink-3"
                >
                    Chưa có khoản chi nào trong kỳ.
                </div>
                <div v-else class="flex flex-col gap-[11px] text-[13px]">
                    <div
                        v-for="row in report.expenses_by_kind"
                        :key="row.kind"
                        class="flex items-center gap-2.5"
                    >
                        <span class="flex-[0_0_84px] truncate">
                            {{ row.label }}
                        </span>
                        <span class="h-1.5 flex-1 rounded-[3px] bg-idle-bg">
                            <span
                                class="block h-1.5 rounded-[3px] bg-chart-amber"
                                :style="{
                                    width: `${expenseShare(row.amount)}%`,
                                }"
                            />
                        </span>
                        <span
                            class="text-right font-semibold whitespace-nowrap"
                        >
                            {{ moneyShort(row.amount) }}
                        </span>
                    </div>
                </div>
                <div
                    class="mt-auto flex flex-col gap-1 border-t border-line pt-2.5 text-[13px]"
                >
                    <div class="flex justify-between gap-2">
                        <span class="text-ink-3">Tiền đã thu</span>
                        <span>{{ money(report.totals.collected) }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-ink-3">Trừ phát sinh</span>
                        <span>−{{ money(report.totals.expenses_total) }}</span>
                    </div>
                    <div class="flex justify-between gap-2 font-semibold">
                        <span>Tiền thực tế</span>
                        <span>{{ money(report.totals.net_collected) }}</span>
                    </div>
                </div>
            </section>
        </div>
    </template>
</template>
