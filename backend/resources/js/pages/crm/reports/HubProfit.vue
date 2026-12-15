<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import BarChart from '@/components/crm/BarChart.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import ReportFilters from '@/components/crm/ReportFilters.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import { useFilters } from '@/composables/useFilters';
import { date, dayMonth, money, moneyShort, millions } from '@/lib/format';
import { IconTrending } from '@/lib/icons';
import type { ProductOption, SupplierOption } from '@/types';

// T15 Báo cáo lợi nhuận thương lái: giá cho lái trừ giá vốn, nhân số thực nhận sau điều chỉnh, theo ngày nhận hàng.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Báo cáo' },
            { title: 'Lợi nhuận thương lái', href: '/reports/hub-profit' },
        ],
    },
});

type Group = {
    lots_count: number;
    missing_prices: number;
    profit: number | null;
};

type Row = {
    lot_id: number;
    lot_code: string | null;
    receipt_id: number;
    receipt_code: string;
    received_date: string;
    stall_id: number;
    stall_name: string;
    product_name: string;
    supplier_name: string | null;
    net_received_qty: number;
    bao_value: number | null;
    cost_value: number | null;
    profit: number | null;
};

const props = defineProps<{
    report: {
        rows: Row[];
        summary: Group;
        by_stall: (Group & { stall_id: number; stall_name: string })[];
        by_day: (Group & { date: string })[];
        by_supplier: (Group & {
            supplier_id: number | null;
            supplier_name: string | null;
        })[];
        by_product: (Group & { product_id: number; product_name: string })[];
    };
    products: ProductOption[];
    suppliers: SupplierOption[];
    filters: {
        stall_id: string | null;
        product_id: string | null;
        supplier_id: string | null;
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

// Giá trị theo giá cho lái và giá vốn chỉ cộng các lô đủ cả hai giá, để khớp với lợi nhuận.
const complete = computed(() =>
    props.report.rows.filter((r) => r.profit !== null),
);
const baoTotal = computed(() =>
    complete.value.reduce((sum, r) => sum + (r.bao_value ?? 0), 0),
);
const costTotal = computed(() =>
    complete.value.reduce((sum, r) => sum + (r.cost_value ?? 0), 0),
);
const receiptsCount = computed(
    () => new Set(props.report.rows.map((r) => r.receipt_id)).size,
);

const days = computed(() =>
    props.report.by_day.map((day) => {
        const rows = complete.value.filter((r) => r.received_date === day.date);

        return {
            ...day,
            receipts: new Set(
                props.report.rows
                    .filter((r) => r.received_date === day.date)
                    .map((r) => r.receipt_id),
            ).size,
            bao: rows.reduce((sum, r) => sum + (r.bao_value ?? 0), 0),
            cost: rows.reduce((sum, r) => sum + (r.cost_value ?? 0), 0),
        };
    }),
);

/** Phiếu còn dòng thiếu giá, để ô số liệu chỉ ngay chỗ cần nhập. */
const missingNote = computed(() => {
    const missing = props.report.rows.filter((r) => r.profit === null);

    if (missing.length === 0) {
        return 'mọi dòng đã đủ giá';
    }

    const codes = [...new Set(missing.map((r) => r.receipt_code))];
    const first = missing.find((r) => r.receipt_code === codes[0]);
    const what = first?.cost_value === null ? 'chờ giá vốn' : 'chờ giá cho lái';

    return codes.length === 1
        ? `${codes[0]}, ${what}`
        : `${codes[0]} và ${codes.length - 1} phiếu khác`;
});

const stats = computed(() => [
    {
        label: 'Lợi nhuận thương lái',
        value: moneyShort(props.report.summary.profit),
        sub:
            props.report.summary.missing_prices > 0
                ? `chưa gồm ${props.report.summary.missing_prices} dòng thiếu giá`
                : 'mọi dòng đã đủ giá',
    },
    {
        label: 'Giá trị theo giá cho lái',
        value: moneyShort(baoTotal.value),
        sub: `${props.report.summary.lots_count} dòng hàng`,
    },
    {
        label: 'Giá trị theo giá vốn',
        value: moneyShort(costTotal.value),
        sub: `${receiptsCount.value} phiếu`,
    },
    {
        label: 'Dòng thiếu giá',
        value: `${props.report.summary.missing_prices} dòng`,
        sub: missingNote.value,
    },
]);

const stallOf = (id: number) =>
    (page.props.auth.stalls ?? []).find((stall) => stall.id === id) ?? null;

const byProfit = <T extends Group>(rows: T[]): T[] =>
    [...rows].sort((a, b) => (b.profit ?? -Infinity) - (a.profit ?? -Infinity));

const stallRows = computed(() => {
    const total = props.report.by_stall.reduce(
        (sum, row) => sum + Math.max(row.profit ?? 0, 0),
        0,
    );

    return byProfit(props.report.by_stall).map((row) => ({
        ...row,
        share:
            row.profit !== null && row.profit > 0 && total > 0
                ? Math.round((row.profit / total) * 100)
                : null,
    }));
});

// Bảng xếp hạng dài thì chỉ hiện phần đầu, bấm để xem hết.
const TOP = 8;
const more = reactive({ supplier: false, product: false });
const supplierRows = computed(() => byProfit(props.report.by_supplier));
const productRows = computed(() => byProfit(props.report.by_product));
</script>

<template>
    <Head title="Lợi nhuận thương lái" />

    <PageHeader
        title="Lợi nhuận thương lái"
        description="Giá cho lái trừ giá vốn, nhân số lượng thực nhận sau điều chỉnh. Tính theo ngày nhận hàng."
    />

    <StatStrip :items="stats" />

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 11px">
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 pt-3.5">
            <h2 class="crm-panel-title">Lợi nhuận theo ngày nhận hàng</h2>
            <span class="text-xs text-ink-3">triệu đồng</span>
        </div>

        <ReportFilters
            :filters="filters.state"
            :suppliers="suppliers"
            :products="products"
            @change="change"
        />

        <EmptyState
            v-if="report.rows.length === 0"
            :icon="IconTrending"
            title="Chưa có lô nào nhận trong kỳ"
            description="Đổi khoảng ngày hoặc bỏ bớt điều kiện lọc để xem số liệu."
        />

        <template v-else>
            <div class="px-5 pt-1 pb-4">
                <BarChart
                    :key="`${filters.state.from}-${filters.state.to}`"
                    :items="
                        report.by_day.map((day) => ({
                            label: dayMonth(day.date),
                            title: date(day.date),
                            value: day.profit,
                            note:
                                day.missing_prices > 0
                                    ? `${day.missing_prices} dòng thiếu giá`
                                    : undefined,
                        }))
                    "
                    :format="millions"
                />
            </div>

            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Ngày nhận hàng</th>
                            <th class="r">Số phiếu</th>
                            <th class="r">Số dòng</th>
                            <th class="r">Theo giá cho lái</th>
                            <th class="r">Theo giá vốn</th>
                            <th class="r">Lợi nhuận thương lái</th>
                            <th>Giá</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="day in days" :key="day.date">
                            <td>{{ date(day.date) }}</td>
                            <td class="r">{{ day.receipts }}</td>
                            <td class="r">{{ day.lots_count }}</td>
                            <td class="r">{{ money(day.bao) }}</td>
                            <td class="r">{{ money(day.cost) }}</td>
                            <td class="r">
                                <span
                                    v-if="day.profit === null"
                                    class="text-ink-3"
                                >
                                    Chưa tính được
                                </span>
                                <span v-else class="font-semibold">
                                    {{ money(day.profit) }}
                                </span>
                            </td>
                            <td>
                                <span
                                    v-if="day.missing_prices > 0"
                                    class="inline-flex rounded-md bg-amber-bg px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-amber-fg"
                                >
                                    {{ day.missing_prices }} dòng thiếu giá
                                </span>
                                <span v-else class="text-ink-3">Đủ giá</span>
                            </td>
                        </tr>
                        <tr class="bg-subtle font-semibold">
                            <td>Cộng</td>
                            <td class="r">{{ receiptsCount }}</td>
                            <td class="r">{{ report.summary.lots_count }}</td>
                            <td class="r">{{ money(baoTotal) }}</td>
                            <td class="r">{{ money(costTotal) }}</td>
                            <td class="r">
                                {{ money(report.summary.profit) }}
                            </td>
                            <td />
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </section>

    <div v-if="report.rows.length > 0" class="flex flex-wrap items-start gap-4">
        <section
            class="crm-panel flex-[1_1_320px] overflow-hidden"
            style="--px: 14px; --py: 11px"
        >
            <h2 class="crm-panel-title px-5 py-3.5">Theo vựa</h2>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Vựa</th>
                            <th class="r">Lợi nhuận thương lái</th>
                            <th class="r">Tỷ trọng</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in stallRows" :key="row.stall_id">
                            <td>
                                <StallCode
                                    v-if="stallOf(row.stall_id)"
                                    :stall="stallOf(row.stall_id)"
                                    with-name
                                />
                                <template v-else>{{ row.stall_name }}</template>
                            </td>
                            <td class="r">
                                <span
                                    v-if="row.profit === null"
                                    class="text-ink-3"
                                >
                                    Thiếu giá
                                </span>
                                <span v-else class="font-semibold">
                                    {{ money(row.profit) }}
                                </span>
                            </td>
                            <td class="r">
                                {{ row.share === null ? '' : `${row.share}%` }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section
            class="crm-panel flex-[1_1_320px] overflow-hidden"
            style="--px: 14px; --py: 11px"
        >
            <h2 class="crm-panel-title px-5 py-3.5">Theo nhà cung cấp</h2>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Nhà cung cấp</th>
                            <th class="r">Số dòng</th>
                            <th class="r">Lợi nhuận thương lái</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in more.supplier
                                ? supplierRows
                                : supplierRows.slice(0, TOP)"
                            :key="row.supplier_id ?? 0"
                        >
                            <td class="wrap">
                                {{
                                    row.supplier_name ?? 'Không rõ nhà cung cấp'
                                }}
                            </td>
                            <td class="r">{{ row.lots_count }}</td>
                            <td class="r">
                                <span
                                    v-if="row.profit === null"
                                    class="text-ink-3"
                                >
                                    Thiếu giá
                                </span>
                                <span v-else class="font-semibold">
                                    {{ money(row.profit) }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <button
                v-if="supplierRows.length > TOP"
                type="button"
                class="crm-link block w-full border-t border-line px-5 py-2.5 text-left text-[13px]"
                @click="more.supplier = !more.supplier"
            >
                {{
                    more.supplier
                        ? 'Thu gọn'
                        : `Xem cả ${supplierRows.length} nhà cung cấp`
                }}
            </button>
        </section>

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
                            <th class="r">Lợi nhuận thương lái</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in more.product
                                ? productRows
                                : productRows.slice(0, TOP)"
                            :key="row.product_id"
                        >
                            <td class="wrap">{{ row.product_name }}</td>
                            <td class="r">
                                <span
                                    v-if="row.profit === null"
                                    class="text-ink-3"
                                >
                                    Thiếu giá
                                </span>
                                <span v-else class="font-semibold">
                                    {{ money(row.profit) }}
                                </span>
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
    </div>
</template>
