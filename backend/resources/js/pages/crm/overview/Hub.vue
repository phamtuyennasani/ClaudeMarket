<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import LineChart from '@/components/crm/LineChart.vue';
import KpiStrip from '@/components/crm/overview/KpiStrip.vue';
import OverviewTop from '@/components/crm/overview/OverviewTop.vue';
import { money, moneyShort, number } from '@/lib/format';
import {
    IconAlert,
    IconBanknote,
    IconCoins,
    IconTag,
    IconTrending,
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
    percent,
    rangeShort,
    series,
    spark,
} from '@/lib/overview';
import type { Kpi, OverviewFilters } from '@/lib/overview';
import { RECEIPT_STATUS } from '@/lib/status';
import type { ReceiptStatus } from '@/types';

// Tổng quan thương lái (nhóm Tổng quan): lợi nhuận thương lái theo ngày vựa nhận hàng (giá cho lái trừ giá vốn), chi phí
// phát sinh của phiếu nhập (theo ngày phiếu) và phiếu nhập hàng. Mỗi khối chỉ có khi người xem có quyền ở mục tương
// ứng, máy chủ trả null thì ẩn.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Tổng quan' },
            { title: 'Tổng quan thương lái', href: '/overview/hub' },
        ],
    },
});

/** Lợi nhuận của một nhóm (ngày, vựa, nhà cung cấp, sản phẩm): profit null khi chưa dòng nào đủ giá. */
type Summary = {
    lots_count: number;
    missing_prices: number;
    profit: number | null;
};

const props = defineProps<{
    filters: OverviewFilters;
    hub: {
        profit: number | null;
        previous_profit: number | null;
        missing_prices: number;
        lots_count: number;
        previous_lots_count: number;
        bao_value: number;
        previous_bao_value: number;
        cost_value: number;
        previous_cost_value: number;
        /** Nhà cung cấp bớt lúc trả tiền trong kỳ, chưa cộng vào lợi nhuận. */
        supplier_discount: number;
        by_day: (Summary & { date: string })[];
        previous_by_day: (Summary & { date: string })[];
        by_stall: (Summary & { stall_id: number; stall_name: string })[];
        by_supplier: (Summary & {
            supplier_id: number | null;
            supplier_name: string | null;
        })[];
        by_product: (Summary & { product_id: number; product_name: string })[];
    } | null;
    expenses: {
        total: number;
        previous_total: number;
        count: number;
        receipts_count: number;
        by_kind: { kind: string; amount: number; count: number }[];
        by_day: { date: string; amount: number }[];
    } | null;
    /** Phiếu chi tạo trong kỳ; null khi người xem không có quyền ở mục Phiếu chi. */
    vouchers: {
        total: number;
        previous_total: number;
        count: number;
        by_day: { date: string; amount: number }[];
    } | null;
    receipts: {
        by_status: Record<ReceiptStatus, number>;
        total: number;
        received_in_period: number;
    } | null;
}>();

const days = computed(() => daysOf(props.filters.from, props.filters.to));
const previousDays = computed(() =>
    daysOf(props.filters.previous_from, props.filters.previous_to),
);

/** Đường dẫn báo cáo Lợi nhuận thương lái cùng kỳ và vựa, thêm điều kiện nếu có. */
function reportHref(extra: Record<string, number> = {}): string {
    const query = new URLSearchParams({
        from: props.filters.from,
        to: props.filters.to,
        ...(props.filters.stall_id
            ? { stall_id: String(props.filters.stall_id) }
            : {}),
        ...Object.fromEntries(
            Object.entries(extra).map(([k, v]) => [k, String(v)]),
        ),
    });

    return `/reports/hub-profit?${query.toString()}`;
}

const kpis = computed<Kpi[]>(() => {
    const out: Kpi[] = [];
    const hub = props.hub;

    if (hub) {
        out.push(
            {
                key: 'profit',
                label: 'Lợi nhuận thương lái',
                icon: IconTrending,
                box: 'bg-violet-bg text-violet-strong',
                stroke: 'var(--color-violet-strong)',
                value: moneyShort(hub.profit),
                ...change(hub.profit, hub.previous_profit),
                sub:
                    hub.bao_value > 0
                        ? `biên ${percent(hub.profit ?? 0, hub.bao_value)}% giá cho lái`
                        : 'chưa có hàng đủ giá',
                spark: spark(
                    series(hub.by_day, days.value, (d) => d.profit ?? 0),
                ),
            },
            {
                key: 'bao',
                label: 'Tiền hàng đã giao vựa',
                icon: IconBanknote,
                box: 'bg-brand-soft text-brand dark:text-brand-strong',
                stroke: 'var(--color-chart-green)',
                value: moneyShort(hub.bao_value),
                ...change(hub.bao_value, hub.previous_bao_value),
                sub: `${number(hub.lots_count - hub.missing_prices)} dòng đủ giá`,
                spark: '',
            },
            {
                key: 'cost',
                label: 'Giá vốn',
                icon: IconTag,
                box: 'bg-info-bg text-info-strong',
                stroke: 'var(--color-chart-blue)',
                value: moneyShort(hub.cost_value),
                ...change(hub.cost_value, hub.previous_cost_value),
                sub: 'của các dòng đủ giá',
                spark: '',
            },
            {
                key: 'missing',
                label: 'Dòng thiếu giá',
                icon: IconAlert,
                box: 'bg-warn-bg text-warn-strong',
                stroke: 'var(--color-warn-strong)',
                value: `${number(hub.missing_prices)} dòng`,
                chip: hub.missing_prices > 0 ? 'Cần nhập giá' : 'Đủ giá',
                chipClass: hub.missing_prices > 0 ? DOWN : UP,
                sub: `trên ${number(hub.lots_count)} dòng nhận trong kỳ`,
                spark: '',
            },
        );
    }

    const expenses = props.expenses;

    if (expenses) {
        out.push({
            key: 'expenses',
            label: 'Chi phí phát sinh',
            icon: IconWallet,
            box: 'bg-danger-bg text-danger-fg',
            stroke: 'var(--color-danger-fg)',
            value: moneyShort(expenses.total),
            ...change(expenses.total, expenses.previous_total),
            sub:
                expenses.count > 0
                    ? `${number(expenses.count)} khoản của ${number(expenses.receipts_count)} phiếu`
                    : 'chưa ghi khoản nào',
            spark: spark(series(expenses.by_day, days.value, (d) => d.amount)),
        });
    }

    // Tổng chi lấy từ phiếu chi (Công nợ, Phiếu chi) theo ngày tạo. Phiếu chi không gắn vựa nên lọc vựa không đổi số này.
    const vouchers = props.vouchers;

    if (vouchers) {
        const scope = props.filters.stall_id ? ', tính chung mọi vựa' : '';

        out.push({
            key: 'vouchers',
            label: 'Tổng chi',
            icon: IconCoins,
            box: 'bg-caution-bg text-caution-fg',
            stroke: 'var(--color-caution-fg)',
            value: moneyShort(vouchers.total),
            ...change(vouchers.total, vouchers.previous_total),
            sub:
                vouchers.count > 0
                    ? `${number(vouchers.count)} phiếu chi${scope}`
                    : 'chưa có phiếu chi nào',
            spark: spark(series(vouchers.by_day, days.value, (d) => d.amount)),
        });
    }

    // Có khối lợi nhuận thì số phiếu đã nằm ở khối Phiếu nhập hàng ngay dưới, không cần thêm ô.
    if (props.receipts && !hub) {
        out.push({
            key: 'receipts',
            label: 'Phiếu đang theo dõi',
            icon: IconTruck,
            box: 'bg-teal-bg text-teal-fg',
            stroke: 'var(--color-teal-fg)',
            value: `${number(props.receipts.total)} phiếu`,
            chip: 'Hiện tại',
            chipClass: FLAT,
            sub: `${number(props.receipts.received_in_period)} phiếu vựa nhận trong kỳ`,
            spark: '',
        });
    }

    return out;
});

// Lợi nhuận theo ngày nhận hàng, kỳ này so với kỳ trước. Ngày chưa dòng nào đủ giá tính là 0.
const chart = computed(() => {
    const current = series(
        props.hub?.by_day ?? [],
        days.value,
        (d) => d.profit ?? 0,
    );
    const previous = series(
        props.hub?.previous_by_day ?? [],
        previousDays.value,
        (d) => d.profit ?? 0,
    );

    return {
        current,
        previous,
        ...chartAxis(days.value),
        previousLabels: chartAxis(previousDays.value).labels,
        unit: moneyUnit(Math.max(0, ...current, ...previous)),
    };
});

/** Độ dài thanh lợi nhuận của từng vựa, so với vựa lãi nhiều nhất. */
const stallMax = computed(() =>
    Math.max(0, ...(props.hub?.by_stall ?? []).map((row) => row.profit ?? 0)),
);

/** Độ dài thanh của từng loại chi, so với loại tốn nhiều nhất. */
const kindMax = computed(() =>
    Math.max(0, ...(props.expenses?.by_kind ?? []).map((row) => row.amount)),
);

function share(profit: number | null): number {
    return stallMax.value > 0 && profit !== null && profit > 0
        ? (profit / stallMax.value) * 100
        : 0;
}

const RECEIPT_BARS: { status: ReceiptStatus; color: string }[] = [
    { status: 'draft', color: 'var(--color-chart-gray)' },
    { status: 'waiting', color: 'var(--color-chart-blue)' },
    { status: 'short', color: 'var(--color-chart-orange)' },
    { status: 'received', color: 'var(--color-chart-teal)' },
    { status: 'completed', color: 'var(--color-chart-green)' },
];

const receiptMax = computed(() =>
    Math.max(
        1,
        ...RECEIPT_BARS.map((b) => props.receipts?.by_status[b.status] ?? 0),
    ),
);

/** Dòng phụ dưới tên nhà cung cấp hay sản phẩm: số dòng hàng, thiếu giá bao nhiêu. */
function linesText(row: Summary): string {
    return row.missing_prices > 0
        ? `${row.lots_count} dòng, ${row.missing_prices} thiếu giá`
        : `${row.lots_count} dòng`;
}
</script>

<template>
    <Head title="Tổng quan thương lái" />

    <OverviewTop
        title="Tổng quan thương lái"
        path="/overview/hub"
        :filters="filters"
    />

    <KpiStrip :kpis="kpis" />

    <div class="flex flex-wrap items-stretch gap-4">
        <section
            v-if="hub"
            data-tour="hub-chart"
            class="crm-panel min-w-0 flex-[2_1_620px]"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2.5 px-5 pt-3.5"
            >
                <h2 class="crm-panel-title">Lợi nhuận theo ngày nhận hàng</h2>
                <Link
                    :href="reportHref()"
                    class="text-[13px] font-medium text-brand-strong hover:text-brand-hover"
                >
                    Mở báo cáo lợi nhuận thương lái
                </Link>
            </div>
            <div
                class="flex flex-wrap items-center gap-x-3 gap-y-2 px-5 pt-2.5"
            >
                <span
                    class="text-[22px] leading-[1.2] font-semibold tracking-[-0.01em]"
                >
                    {{ moneyShort(hub.profit) }}
                </span>
                <span
                    class="rounded-md px-1.5 py-px text-xs font-semibold"
                    :class="change(hub.profit, hub.previous_profit).chipClass"
                >
                    {{ change(hub.profit, hub.previous_profit).chip }}
                </span>
                <span
                    class="ml-auto flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-ink-3"
                >
                    <span class="flex items-center gap-1.5">
                        <span class="h-0 w-4 border-t-2 border-brand" />
                        Kỳ này, {{ rangeShort(filters.from, filters.to) }}
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span
                            class="h-0 w-4 border-t-2 border-dashed border-chart-gray"
                        />
                        Kỳ trước,
                        {{
                            rangeShort(
                                filters.previous_from,
                                filters.previous_to,
                            )
                        }}
                    </span>
                </span>
            </div>
            <LineChart
                :key="`hub-${filters.from}-${filters.to}-${filters.stall_id}`"
                class="px-5 pt-[18px] pb-4"
                :labels="chart.labels"
                :titles="chart.titles"
                :current="chart.current"
                :previous="chart.previous"
                :previous-labels="chart.previousLabels"
                :format="moneyShort"
                :scale="chart.unit.scale"
                :unit="chart.unit.name"
            />
            <div
                v-if="hub.missing_prices > 0"
                class="border-t border-line px-5 py-2.5 text-xs text-ink-3"
            >
                Chưa tính {{ hub.missing_prices }} dòng thiếu giá cho lái hoặc
                giá vốn.
            </div>
            <div
                v-if="hub.supplier_discount > 0"
                class="border-t border-line px-5 py-2.5 text-xs text-ink-3"
            >
                Nhà cung cấp bớt {{ money(hub.supplier_discount) }} khi trả tiền
                trong kỳ, chưa cộng vào lợi nhuận.
            </div>
        </section>

        <section
            v-if="receipts"
            data-tour="hub-receipts"
            class="crm-panel flex min-w-0 flex-[1_1_300px] flex-col gap-3.5 px-4 pt-3.5 pb-4"
        >
            <div class="flex items-center justify-between">
                <h2 class="crm-panel-title">Phiếu nhập hàng</h2>
                <span class="text-xs text-ink-3">Hiện tại</span>
            </div>
            <div>
                <span class="text-[22px] leading-[1.2] font-semibold">
                    {{ receipts.total }} phiếu
                </span>
                <div class="text-xs text-ink-3">
                    đang theo dõi<template
                        v-if="receipts.by_status.cancelled > 0"
                        >, không tính {{ receipts.by_status.cancelled }} phiếu
                        đã hủy
                    </template>
                </div>
            </div>
            <div class="flex flex-col gap-[11px] text-[13px]">
                <Link
                    v-for="bar in RECEIPT_BARS"
                    :key="bar.status"
                    :href="`/receipts?status=${bar.status}`"
                    class="flex items-center gap-2.5 text-ink"
                >
                    <span
                        class="size-2 flex-none rounded-full"
                        :style="{ background: bar.color }"
                    />
                    <span class="flex-[0_0_118px]">
                        {{ RECEIPT_STATUS[bar.status].short }}
                    </span>
                    <span class="h-1.5 flex-1 rounded-[3px] bg-idle-bg">
                        <span
                            class="crm-grow-x block h-1.5 rounded-[3px]"
                            :style="{
                                background: bar.color,
                                width: `${(receipts.by_status[bar.status] / receiptMax) * 100}%`,
                            }"
                        />
                    </span>
                    <span class="w-5 text-right font-semibold">
                        {{ receipts.by_status[bar.status] }}
                    </span>
                </Link>
            </div>
            <Link
                href="/receipts"
                class="mt-auto text-[13px] font-medium text-brand-strong hover:text-brand-hover"
            >
                Mở danh sách phiếu
            </Link>
        </section>
    </div>

    <template v-if="hub">
        <section
            data-tour="hub-stalls"
            class="crm-panel overflow-hidden"
            style="--px: 12px; --py: 10px"
        >
            <div class="flex items-baseline gap-2.5 px-5 py-3.5">
                <h2 class="crm-panel-title">Lợi nhuận theo vựa</h2>
                <span class="text-xs text-ink-3">
                    {{ rangeShort(filters.from, filters.to) }}
                </span>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Vựa</th>
                            <th class="r">Dòng hàng nhận</th>
                            <th class="r">Thiếu giá</th>
                            <th class="r">Lợi nhuận</th>
                            <th>So với vựa lãi nhiều nhất</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in hub.by_stall" :key="row.stall_id">
                            <td>
                                <Link
                                    :href="
                                        reportHref({ stall_id: row.stall_id })
                                    "
                                    class="font-semibold text-ink"
                                >
                                    {{ row.stall_name }}
                                </Link>
                            </td>
                            <td class="r">{{ number(row.lots_count) }}</td>
                            <td
                                class="r"
                                :class="{
                                    'font-medium text-warn-fg':
                                        row.missing_prices > 0,
                                }"
                            >
                                {{
                                    row.missing_prices > 0
                                        ? number(row.missing_prices)
                                        : '–'
                                }}
                            </td>
                            <td class="r font-semibold">
                                {{ moneyShort(row.profit) }}
                            </td>
                            <td>
                                <span
                                    class="block h-1.5 w-32 rounded-[3px] bg-gap"
                                >
                                    <span
                                        class="crm-grow-x block h-1.5 rounded-[3px] bg-chart-violet"
                                        :style="{
                                            width: `${share(row.profit)}%`,
                                        }"
                                    />
                                </span>
                            </td>
                        </tr>
                        <tr v-if="hub.by_stall.length === 0">
                            <td colspan="5" class="py-8 text-center text-ink-3">
                                Chưa có vựa nào nhận hàng trong kỳ.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div data-tour="hub-tops" class="flex flex-wrap items-stretch gap-4">
            <section
                v-for="list in [
                    {
                        key: 'supplier',
                        title: 'Nhà cung cấp lãi nhiều nhất',
                        rows: hub.by_supplier.map((r) => ({
                            id: r.supplier_id ?? 0,
                            name: r.supplier_name ?? 'Không ghi nhà cung cấp',
                            href: r.supplier_id
                                ? reportHref({ supplier_id: r.supplier_id })
                                : null,
                            row: r,
                        })),
                    },
                    {
                        key: 'product',
                        title: 'Sản phẩm lãi nhiều nhất',
                        rows: hub.by_product.map((r) => ({
                            id: r.product_id,
                            name: r.product_name,
                            href: reportHref({ product_id: r.product_id }),
                            row: r,
                        })),
                    },
                ]"
                :key="list.key"
                class="crm-panel flex min-w-0 flex-[1_1_340px] flex-col px-4 pt-3.5 pb-2"
            >
                <h2 class="crm-panel-title mb-2">{{ list.title }}</h2>
                <div
                    v-if="list.rows.length === 0"
                    class="border-t border-line py-8 text-center text-[13px] text-ink-3"
                >
                    Chưa có hàng nhận trong kỳ.
                </div>
                <component
                    :is="item.href ? Link : 'div'"
                    v-for="item in list.rows"
                    :key="item.id"
                    :href="item.href ?? undefined"
                    class="flex items-center gap-2.5 border-t border-line py-[9px] text-ink"
                >
                    <span class="min-w-0 flex-1 leading-[1.3]">
                        <span class="block truncate font-medium">
                            {{ item.name }}
                        </span>
                        <span class="block text-xs text-ink-3">
                            {{ linesText(item.row) }}
                        </span>
                    </span>
                    <span class="font-semibold">
                        {{ moneyShort(item.row.profit) }}
                    </span>
                </component>
            </section>
            <section
                v-if="expenses"
                data-tour="hub-expenses"
                class="crm-panel flex min-w-0 flex-[1_1_340px] flex-col px-4 pt-3.5 pb-2"
            >
                <div class="mb-2 flex items-baseline justify-between gap-2">
                    <h2 class="crm-panel-title">Chi phí phát sinh theo loại</h2>
                    <span class="text-[13px] font-semibold">
                        {{ moneyShort(expenses.total) }}
                    </span>
                </div>
                <div
                    v-if="expenses.by_kind.length === 0"
                    class="border-t border-line py-8 text-center text-[13px] text-ink-3"
                >
                    Chưa có khoản chi nào trên phiếu nhập trong kỳ.
                </div>
                <div
                    v-for="row in expenses.by_kind.slice(0, 6)"
                    :key="row.kind"
                    class="flex items-center gap-2.5 border-t border-line py-[9px]"
                >
                    <span class="min-w-0 flex-1 leading-[1.3]">
                        <span class="block truncate font-medium">
                            {{ row.kind }}
                        </span>
                        <span class="mt-1 block h-1 rounded-[2px] bg-gap">
                            <span
                                class="crm-grow-x block h-1 rounded-[2px] bg-chart-orange"
                                :style="{
                                    width: `${kindMax > 0 ? (row.amount / kindMax) * 100 : 0}%`,
                                }"
                            />
                        </span>
                    </span>
                    <span class="text-xs text-ink-3">
                        {{ row.count }} khoản
                    </span>
                    <span class="w-[72px] text-right font-semibold">
                        {{ moneyShort(row.amount) }}
                    </span>
                </div>
                <div
                    v-if="expenses.by_kind.length > 6"
                    class="border-t border-line py-[9px] text-xs text-ink-3"
                >
                    Còn {{ expenses.by_kind.length - 6 }} loại khác,
                    {{
                        moneyShort(
                            expenses.by_kind
                                .slice(6)
                                .reduce((sum, row) => sum + row.amount, 0),
                        )
                    }}
                </div>
            </section>
        </div>
    </template>
</template>
