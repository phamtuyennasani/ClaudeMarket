<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import LineChart from '@/components/crm/LineChart.vue';
import KpiStrip from '@/components/crm/overview/KpiStrip.vue';
import OverviewTop from '@/components/crm/overview/OverviewTop.vue';
import { date, money, moneyShort, number, qty } from '@/lib/format';
import {
    IconAlert,
    IconBanknote,
    IconClock,
    IconTruck,
    IconWallet,
} from '@/lib/icons';
import {
    DOWN,
    FLAT,
    UP,
    change,
    chartAxis,
    daysOf,
    moneyUnit,
    rangeShort,
    series,
    spark,
} from '@/lib/overview';
import type { Kpi, OverviewFilters } from '@/lib/overview';

// Tổng quan NCC (nhóm Tổng quan): tiền hàng vựa nhận theo giá vốn, tiền đã trả và còn nợ từng nhà cung cấp. Cả trang
// cần quyền Công nợ nhà cung cấp. Còn nợ là số hiện tại; nhập hàng và đã trả tính trong kỳ đang chọn.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Tổng quan' },
            { title: 'Tổng quan NCC', href: '/overview/suppliers' },
        ],
    },
});

type Day = { date: string; bought: number; paid: number };

const props = defineProps<{
    filters: OverviewFilters;
    supplier_options: { id: number; code: string; name: string }[];
    /** Sản phẩm đã giao trong kỳ (theo ngày vựa nhận), tiền nhập theo giá vốn. */
    products: {
        product_id: number;
        name: string;
        base_unit: string;
        qty: number | null;
        lots_count: number;
        missing_cost: number;
        amount: number;
        suppliers_count: number;
    }[];
    summary: {
        unpaid_amount: number;
        unpaid_count: number;
        unpaid_suppliers: number;
        waiting_count: number;
        oldest: {
            days: number;
            receipt_code: string;
            supplier_id: number;
        } | null;
        bought_amount: number;
        bought_waiting_count: number;
        previous_bought_amount: number;
        paid_amount: number;
        paid_count: number;
        paid_transfer_amount: number;
        previous_paid_amount: number;
        /** Nhà cung cấp bớt lúc trả, không nằm trong paid_amount. */
        discount_amount: number;
    };
    by_day: Day[];
    previous_by_day: Day[];
    suppliers: {
        id: number;
        name: string;
        unpaid_amount: number;
        unpaid_count: number;
        waiting_count: number;
        oldest_received_at: string | null;
        bought_amount: number;
        paid_amount: number;
        discount_amount: number;
    }[];
}>();

const days = computed(() => daysOf(props.filters.from, props.filters.to));

const supplierName = computed(
    () =>
        props.supplier_options.find((s) => s.id === props.filters.supplier_id)
            ?.name ?? null,
);

const productTotals = computed(() => ({
    amount: props.products.reduce((sum, row) => sum + row.amount, 0),
    lots: props.products.reduce((sum, row) => sum + row.lots_count, 0),
    missing: props.products.reduce((sum, row) => sum + row.missing_cost, 0),
}));

/** Đường dẫn trang Công nợ nhà cung cấp, giữ nhà cung cấp đang chọn. */
function payablesHref(extra: Record<string, string | number> = {}): string {
    const query = new URLSearchParams({
        ...(props.filters.supplier_id
            ? { supplier_id: String(props.filters.supplier_id) }
            : {}),
        ...Object.fromEntries(
            Object.entries(extra).map(([k, v]) => [k, String(v)]),
        ),
    }).toString();

    return query ? `/payables?${query}` : '/payables';
}

const oldestName = computed(
    () =>
        props.suppliers.find((s) => s.id === props.summary.oldest?.supplier_id)
            ?.name ?? '',
);

const kpis = computed<Kpi[]>(() => {
    const s = props.summary;

    return [
        {
            key: 'unpaid',
            label: 'Còn nợ nhà cung cấp',
            icon: IconWallet,
            box: 'bg-danger-bg text-danger-fg',
            stroke: 'var(--color-danger-fg)',
            value: moneyShort(s.unpaid_amount),
            chip: 'Hiện tại',
            chipClass: FLAT,
            sub: `${number(s.unpaid_count)} khoản, ${number(s.unpaid_suppliers)} nhà cung cấp`,
            spark: '',
        },
        {
            key: 'bought',
            label: 'Tiền hàng nhập (giá vốn)',
            icon: IconTruck,
            box: 'bg-info-bg text-info-strong',
            stroke: 'var(--color-chart-blue)',
            value: moneyShort(s.bought_amount),
            ...change(s.bought_amount, s.previous_bought_amount),
            sub:
                s.bought_waiting_count > 0
                    ? `chưa tính ${s.bought_waiting_count} khoản thiếu giá vốn`
                    : 'theo ngày vựa nhận hàng',
            spark: spark(series(props.by_day, days.value, (d) => d.bought)),
        },
        {
            key: 'paid',
            label: 'Đã trả nhà cung cấp',
            icon: IconBanknote,
            box: 'bg-brand-soft text-brand dark:text-brand-strong',
            stroke: 'var(--color-chart-green)',
            value: moneyShort(s.paid_amount),
            ...change(s.paid_amount, s.previous_paid_amount),
            sub:
                s.paid_count > 0
                    ? `tiền mặt ${moneyShort(s.paid_amount - s.paid_transfer_amount)}, chuyển khoản ${moneyShort(s.paid_transfer_amount)}`
                    : 'chưa trả khoản nào trong kỳ',
            spark: spark(series(props.by_day, days.value, (d) => d.paid)),
        },
        {
            key: 'waiting',
            label: 'Khoản chờ giá vốn',
            icon: IconAlert,
            box: 'bg-warn-bg text-warn-strong',
            stroke: 'var(--color-warn-strong)',
            value: `${number(s.waiting_count)} khoản`,
            chip: s.waiting_count > 0 ? 'Cần nhập giá vốn' : 'Đủ giá vốn',
            chipClass: s.waiting_count > 0 ? DOWN : UP,
            sub: 'chưa tính được tiền nợ',
            spark: '',
        },
        {
            key: 'oldest',
            label: 'Khoản nợ lâu nhất',
            icon: IconClock,
            box: 'bg-amber-bg text-amber-fg',
            stroke: 'var(--color-chart-amber)',
            value: s.oldest ? `${number(s.oldest.days)} ngày` : '–',
            chip: 'Hiện tại',
            chipClass: FLAT,
            sub: s.oldest
                ? `${s.oldest.receipt_code}, ${oldestName.value}`
                : 'không có khoản nào chưa trả',
            spark: '',
        },
    ];
});

const LINES = [
    {
        key: 'bought' as const,
        label: 'Tiền hàng nhập',
        color: 'var(--color-chart-blue)',
    },
    {
        key: 'paid' as const,
        label: 'Đã trả',
        color: 'var(--color-chart-green)',
    },
];

const chart = computed(() => {
    const lines = LINES.map((line) => ({
        ...line,
        values: series(props.by_day, days.value, (d) => d[line.key]),
    }));

    return {
        series: lines,
        ...chartAxis(days.value),
        unit: moneyUnit(Math.max(0, ...lines.flatMap((line) => line.values))),
    };
});

const totals = computed(() => ({
    bought: props.summary.bought_amount,
    paid: props.summary.paid_amount,
}));
</script>

<template>
    <Head title="Tổng quan NCC" />

    <OverviewTop
        title="Tổng quan NCC"
        path="/overview/suppliers"
        :filters="filters"
        :suppliers="supplier_options"
    />

    <KpiStrip :kpis="kpis" />

    <section data-tour="ncc-chart" class="crm-panel min-w-0">
        <div
            class="flex flex-wrap items-center justify-between gap-2.5 px-5 pt-3.5"
        >
            <h2 class="crm-panel-title">Nhập hàng và trả tiền theo ngày</h2>
            <Link
                :href="payablesHref()"
                class="text-[13px] font-medium text-brand-strong hover:text-brand-hover"
            >
                Mở công nợ nhà cung cấp
            </Link>
        </div>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-2 px-5 pt-2.5">
            <span
                v-for="line in LINES"
                :key="line.key"
                class="flex items-center gap-2"
            >
                <span
                    class="h-0 w-4 flex-none border-t-[3px]"
                    :style="{ borderColor: line.color }"
                />
                <span class="text-xs text-ink-3">{{ line.label }}</span>
                <span class="text-[15px] font-semibold">
                    {{ moneyShort(totals[line.key]) }}
                </span>
            </span>
            <span class="ml-auto text-xs text-ink-4">
                Tiền hàng theo ngày vựa nhận, chỉ tính khoản đủ giá vốn; đã trả
                theo ngày trả. Kỳ {{ rangeShort(filters.from, filters.to) }}.
            </span>
        </div>
        <LineChart
            :key="`ncc-${filters.from}-${filters.to}-${filters.supplier_id}`"
            class="px-5 pt-[18px] pb-4"
            :labels="chart.labels"
            :titles="chart.titles"
            :series="chart.series"
            :format="moneyShort"
            :scale="chart.unit.scale"
            :unit="chart.unit.name"
        />
        <div
            v-if="summary.discount_amount > 0"
            class="border-t border-line px-5 py-2.5 text-xs text-ink-3"
        >
            Nhà cung cấp bớt {{ money(summary.discount_amount) }} khi trả tiền
            trong kỳ, không tính vào số Đã trả.
        </div>
    </section>

    <section
        data-tour="ncc-suppliers"
        class="crm-panel overflow-hidden"
        style="--px: 12px; --py: 10px"
    >
        <div class="flex items-baseline gap-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Theo nhà cung cấp</h2>
            <span class="text-xs text-ink-3">
                Còn nợ hiện tại; nhập và trả trong kỳ
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Nhà cung cấp</th>
                        <th class="r">Còn nợ</th>
                        <th class="r">Số khoản</th>
                        <th class="r">Chờ giá vốn</th>
                        <th>Nợ từ ngày</th>
                        <th class="r">Nhập trong kỳ</th>
                        <th class="r">Đã trả trong kỳ</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in suppliers" :key="row.id">
                        <td>
                            <Link
                                :href="payablesHref({ supplier_id: row.id })"
                                class="font-semibold text-ink"
                            >
                                {{ row.name }}
                            </Link>
                        </td>
                        <td class="r font-semibold">
                            {{
                                row.unpaid_amount > 0
                                    ? money(row.unpaid_amount)
                                    : '–'
                            }}
                        </td>
                        <td class="r">
                            {{
                                row.unpaid_count > 0
                                    ? number(row.unpaid_count)
                                    : '–'
                            }}
                        </td>
                        <td
                            class="r"
                            :class="{
                                'font-medium text-warn-fg':
                                    row.waiting_count > 0,
                            }"
                        >
                            {{
                                row.waiting_count > 0
                                    ? number(row.waiting_count)
                                    : '–'
                            }}
                        </td>
                        <td>
                            {{
                                row.oldest_received_at
                                    ? date(row.oldest_received_at)
                                    : '–'
                            }}
                        </td>
                        <td class="r">
                            {{
                                row.bought_amount > 0
                                    ? moneyShort(row.bought_amount)
                                    : '–'
                            }}
                        </td>
                        <td class="r">
                            {{
                                row.paid_amount > 0
                                    ? moneyShort(row.paid_amount)
                                    : '–'
                            }}
                            <div
                                v-if="row.discount_amount > 0"
                                class="text-xs text-ink-3"
                            >
                                được bớt {{ money(row.discount_amount) }}
                            </div>
                        </td>
                    </tr>
                    <tr v-if="suppliers.length === 0">
                        <td colspan="7" class="py-8 text-center text-ink-3">
                            Không có khoản nợ nào, cũng chưa nhập hay trả tiền
                            nhà cung cấp nào trong kỳ.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
    <section
        data-tour="ncc-products"
        class="crm-panel overflow-hidden"
        style="--px: 12px; --py: 10px"
    >
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Sản phẩm đã giao trong kỳ</h2>
            <span class="text-xs text-ink-3">
                {{ supplierName ?? 'Mọi nhà cung cấp' }}, theo ngày vựa nhận
                hàng, {{ rangeShort(filters.from, filters.to) }}
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th class="r">Số lượng</th>
                        <th class="r">Số lô</th>
                        <th v-if="!filters.supplier_id" class="r">
                            Nhà cung cấp
                        </th>
                        <th class="r">Tổng tiền nhập</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in products" :key="row.product_id">
                        <td class="font-semibold">{{ row.name }}</td>
                        <td class="r tabular-nums">
                            {{ qty(row.qty, row.base_unit) }}
                        </td>
                        <td class="r">{{ number(row.lots_count) }}</td>
                        <td v-if="!filters.supplier_id" class="r">
                            {{ number(row.suppliers_count) }}
                        </td>
                        <td class="r">
                            <span class="font-semibold tabular-nums">
                                {{ money(row.amount) }}
                            </span>
                            <span
                                v-if="row.missing_cost > 0"
                                class="block text-xs font-medium text-warn-fg"
                            >
                                chưa tính {{ row.missing_cost }} lô thiếu giá
                                vốn
                            </span>
                        </td>
                    </tr>
                    <tr v-if="products.length === 0">
                        <td
                            :colspan="filters.supplier_id ? 4 : 5"
                            class="py-8 text-center text-ink-3"
                        >
                            Chưa có hàng nào được giao trong kỳ.
                        </td>
                    </tr>
                </tbody>
                <tfoot v-if="products.length > 0">
                    <tr>
                        <td class="font-semibold">
                            {{ number(products.length) }} sản phẩm
                        </td>
                        <td />
                        <td class="r font-semibold">
                            {{ number(productTotals.lots) }}
                        </td>
                        <td v-if="!filters.supplier_id" />
                        <td class="r font-semibold tabular-nums">
                            {{ money(productTotals.amount) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div
            v-if="productTotals.missing > 0"
            class="border-t border-line px-5 py-2.5 text-xs text-ink-3"
        >
            Tổng tiền nhập chưa tính {{ productTotals.missing }} lô chưa có giá
            vốn. Bảng này cộng từng lô đã có giá vốn, còn số "Nhập trong kỳ" ở
            trên chỉ cộng khoản phải trả đã đủ giá vốn cả phiếu, nên hai số có
            thể lệch nhau tới khi nhập đủ giá vốn.
        </div>
    </section>
</template>
