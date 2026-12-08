<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { useCrumbs } from '@/composables/useCrumbs';
import { date, dayMonth, money, number, qty, time } from '@/lib/format';
import type { CountLine, ShiftRow } from '@/types';

// T11 Chi tiết ca: số liệu của ca, bán theo lô và tồn chốt theo lô.

const props = defineProps<{
    shift: ShiftRow;
    stats: {
        orders_count: number;
        revenue: number;
        sales_paid: number;
        new_debt: number;
        debt_orders_count: number;
        debt_customers_count: number;
        debt_collected: number;
        cash_refunded: number;
        collected: number;
        profit: number;
        lots_missing_bao_price: number;
    };
    counts: CountLine[];
    lots: {
        lot_id: number;
        lot_code: string | null;
        product_name: string | null;
        base_unit: string | null;
        sold_qty: number;
        amount: number;
        profit: number | null;
    }[];
}>();

const closed = computed(() => props.shift.status === 'closed');
const stallName = computed(() => props.shift.stall?.name ?? 'sạp');

useCrumbs(() => [
    { title: 'Hoạt động của sạp' },
    { title: 'Ca và chốt ca', href: '/shifts' },
    { title: `${stallName.value}, ca ${dayMonth(props.shift.work_date)}` },
]);

/** "07/12/2026 06:22", cách ghi thời điểm ở đầu trang của bộ mẫu. */
function full(value: string | null): string {
    return value ? `${date(value)} ${time(value)}` : '–';
}

const items = computed(() => [
    {
        label: 'Số đơn',
        value: `${number(props.stats.orders_count)} đơn`,
        sub: `${props.stats.debt_orders_count} đơn có ghi nợ`,
    },
    {
        label: 'Doanh thu',
        value: money(props.stats.revenue),
        sub: `gồm ghi nợ mới ${money(props.stats.new_debt)}`,
    },
    {
        label: 'Tiền đã thu',
        value: money(props.stats.collected),
        sub: `tiền bán ${money(props.stats.sales_paid)}, cộng thu nợ ${money(props.stats.debt_collected)}, trừ tiền trả lại ${money(props.stats.cash_refunded)}`,
    },
    {
        label: 'Lợi nhuận của sạp',
        value: money(props.stats.profit),
        sub:
            props.stats.lots_missing_bao_price > 0
                ? `${props.stats.lots_missing_bao_price} lô chưa có giá báo, chưa tính`
                : 'doanh thu trừ giá báo của hàng đã bán',
        tone:
            props.stats.lots_missing_bao_price > 0
                ? ('warn' as const)
                : ('default' as const),
    },
]);

const shrinkLines = computed(() =>
    props.counts.filter((line) => line.shrink_qty > 0),
);
</script>

<template>
    <Head :title="`Ca ngày ${dayMonth(shift.work_date)} của ${stallName}`" />

    <PageHeader
        :title="`Ca ngày ${dayMonth(shift.work_date)} của ${stallName}`"
    >
        <template #badge>
            <StatusBadge
                :tone="closed ? 'ok' : shift.is_due ? 'warn' : 'info'"
                dot
                class="font-semibold"
            >
                {{
                    closed ? 'Đã chốt' : shift.is_due ? 'Chưa chốt' : 'Đang mở'
                }}
            </StatusBadge>
        </template>
        <template #description>
            Mở {{ full(shift.opened_at)
            }}<template v-if="closed"
                >, chốt {{ full(shift.closed_at) }} bởi
                {{ shift.closed_by ?? 'hệ thống' }}</template
            >
        </template>
        <Link
            :href="`/sales?shift_id=${shift.id}`"
            class="crm-btn crm-btn-secondary"
        >
            Xem đơn của ca
        </Link>
        <Link
            v-if="shift.can_close"
            :href="`/shifts?close=${shift.id}`"
            class="crm-btn crm-btn-primary"
        >
            Chốt ca thay
        </Link>
    </PageHeader>

    <Banner v-if="!closed && shift.is_due" tone="warn" title="Ca chưa chốt.">
        Ca này đã qua ngày nhưng sạp chưa chốt. Số liệu bên dưới tính tới lúc
        này và còn thay đổi cho tới khi chốt.
    </Banner>
    <Banner v-else-if="!closed" tone="blue" title="Ca đang mở.">
        Số liệu bên dưới tính tới lúc này. Sạp chốt ca vào sáng hôm sau.
    </Banner>

    <StatStrip :items="items" />

    <section class="crm-panel overflow-hidden" style="--px: 12px; --py: 11px">
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Tồn chốt theo lô</h2>
            <span class="text-xs text-ink-3">
                <template v-if="!closed">có sau khi ca được chốt</template>
                <template v-else-if="shrinkLines.length > 0">
                    hao hụt ở {{ shrinkLines.length }} trên
                    {{ counts.length }} lô
                </template>
                <template v-else>
                    {{ counts.length }} lô, không có hao hụt
                </template>
            </span>
        </div>
        <div v-if="closed" class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Lô</th>
                        <th>Sản phẩm</th>
                        <th class="r">Tồn trên sổ</th>
                        <th class="r">Tồn chốt</th>
                        <th class="r">Hao hụt</th>
                        <th>Ghi chú hao hụt</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="line in counts"
                        :key="line.lot_id"
                        :class="{ '!bg-[#fff9f2]': line.shrink_qty > 0 }"
                    >
                        <td>
                            <Link
                                :href="`/stock?lot=${line.lot_id}`"
                                class="crm-link"
                            >
                                {{ line.lot_code ?? `Lô ${line.lot_id}` }}
                            </Link>
                        </td>
                        <td :title="line.packaging_label ?? undefined">
                            {{ line.product_name }}
                        </td>
                        <td class="r">
                            {{
                                qty(line.book_qty, line.base_unit ?? undefined)
                            }}
                        </td>
                        <td class="r">
                            {{
                                qty(
                                    line.counted_qty,
                                    line.base_unit ?? undefined,
                                )
                            }}
                        </td>
                        <td class="r">
                            <span
                                v-if="line.shrink_qty > 0"
                                class="font-medium text-danger-fg"
                            >
                                {{
                                    qty(
                                        line.shrink_qty,
                                        line.base_unit ?? undefined,
                                    )
                                }}
                            </span>
                            <span v-else class="text-ink-3">0</span>
                        </td>
                        <td class="wrap">{{ line.note ?? '' }}</td>
                    </tr>
                    <tr v-if="counts.length === 0">
                        <td colspan="6" class="text-center text-ink-3">
                            Lúc chốt sạp không còn lô nào có hàng.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="crm-panel overflow-hidden" style="--px: 12px; --py: 11px">
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Bán theo lô trong ca</h2>
            <span class="text-xs text-ink-3">
                lượng bán đã trừ hàng khách trả; lô chưa có giá báo thì chưa
                tính được lợi nhuận
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Lô</th>
                        <th>Sản phẩm</th>
                        <th class="r">Bán ròng</th>
                        <th class="r">Tiền bán</th>
                        <th class="r">Lợi nhuận sạp</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in lots" :key="row.lot_id">
                        <td>
                            <Link
                                :href="`/stock?lot=${row.lot_id}`"
                                class="crm-link"
                            >
                                {{ row.lot_code ?? `Lô ${row.lot_id}` }}
                            </Link>
                        </td>
                        <td>{{ row.product_name }}</td>
                        <td class="r">
                            {{ qty(row.sold_qty, row.base_unit ?? undefined) }}
                        </td>
                        <td class="r">{{ money(row.amount) }}</td>
                        <td class="r">
                            <StatusBadge
                                v-if="row.profit === null"
                                tone="amber"
                            >
                                Chưa có giá báo
                            </StatusBadge>
                            <template v-else>{{ money(row.profit) }}</template>
                        </td>
                    </tr>
                    <tr v-if="lots.length === 0">
                        <td colspan="5" class="text-center text-ink-3">
                            Ca này chưa bán lô nào.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
