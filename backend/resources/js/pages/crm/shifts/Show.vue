<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import ClampText from '@/components/crm/ClampText.vue';
import DetailList from '@/components/crm/DetailList.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { useCrumbs } from '@/composables/useCrumbs';
import {
    date,
    dayMonth,
    isoDay,
    lower,
    money,
    number,
    qty,
    time,
} from '@/lib/format';
import { IconAlert } from '@/lib/icons';
import type { CountLine, ShiftRow, SpoilLine } from '@/types';

// T11 Chi tiết ca: số liệu của ca, bán theo lô và tồn chốt theo lô.
// Ca đã chốt thì có thêm khối đối chiếu (thương lái nhận tiền vựa nộp rồi xác nhận ca)
// và các khoản vựa chi trong ca. Tiền phải nộp là tiền đã thu trừ tổng chi.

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
    /** Đơn và lần thu làm lúc mất mạng trước khi ca này mở: tiền do người của ca trước giữ. */
    offline_before: {
        sales_count: number;
        collections_count: number;
        amount: number;
    };
    counts: CountLine[];
    /** Hàng hư bỏ khi phân lại hàng trong ca. */
    spoils: SpoilLine[];
    lots: {
        lot_id: number;
        lot_code: string | null;
        product_name: string | null;
        base_unit: string | null;
        sold_qty: number;
        spoiled_qty: number;
        amount: number;
        profit: number | null;
    }[];
}>();

const closed = computed(() => props.shift.status === 'closed');
const stallName = computed(() => props.shift.stall?.name ?? 'vựa');

useCrumbs(() => [
    { title: 'Hoạt động của vựa' },
    { title: 'Ca và chốt ca', href: '/shifts' },
    { title: `${stallName.value}, ${lower(props.shift.short_label)}` },
]);

/** "07/12/2026 06:22", cách ghi thời điểm ở đầu trang của bộ mẫu. */
function full(value: string | null): string {
    return value ? `${date(value)} ${time(value)}` : '–';
}

/** "06:00 đến 18:00 ngày 15/12", "18:00 15/12 đến 06:00 16/12"; ca cả ngày không có giờ cố định. */
const hours = computed(() => {
    const { starts_at: from, ends_at: to } = props.shift;

    if (!from || !to) {
        return null;
    }

    return isoDay(from) === isoDay(to)
        ? `${time(from)} đến ${time(to)} ngày ${dayMonth(from)}`
        : `${time(from)} ${dayMonth(from)} đến ${time(to)} ${dayMonth(to)}`;
});

const closeFrom = computed(() =>
    props.shift.slot === 'full'
        ? 'Vựa chốt ca vào sáng hôm sau.'
        : `Vựa chốt được từ ${time(props.shift.due_at)} ngày ${dayMonth(props.shift.due_at)}.`,
);

/** "2 đơn và 1 lần thu nợ" làm lúc mất mạng trước khi ca mở, null khi không có. */
const offlineBefore = computed(() => {
    const { sales_count: sales, collections_count: collections } =
        props.offline_before;

    return (
        [
            sales > 0 ? `${sales} đơn bán` : null,
            collections > 0 ? `${collections} lần thu nợ` : null,
        ]
            .filter((part) => part !== null)
            .join(' và ') || null
    );
});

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
        label: 'Lợi nhuận của vựa',
        value: money(props.stats.profit),
        sub:
            props.stats.lots_missing_bao_price > 0
                ? `${props.stats.lots_missing_bao_price} lô chưa có giá cho lái, chưa tính`
                : 'doanh thu trừ giá cho lái của hàng đã bán',
        tone:
            props.stats.lots_missing_bao_price > 0
                ? ('warn' as const)
                : ('default' as const),
    },
]);

const shrinkLines = computed(() =>
    props.counts.filter((line) => line.shrink_qty > 0),
);

const expenses = computed(() => props.shift.expenses ?? []);

const pending = computed(() => props.shift.confirm_status === 'pending');
const confirmed = computed(() => props.shift.confirm_status === 'confirmed');
const due = computed(() => props.shift.due_amount ?? 0);

/** "Khớp", "Thiếu 50.000đ" hoặc "Thừa 50.000đ" so với tiền phải nộp. */
function diffText(diff: number): string {
    if (diff === 0) {
        return 'Khớp';
    }

    return diff < 0 ? `Thiếu ${money(-diff)}` : `Thừa ${money(diff)}`;
}

// Hộp xác nhận ca: tiền thực nhận điền sẵn bằng tiền phải nộp, khác số đó thì phải ghi chú.
const action = useAction();
const confirmOpen = ref(false);
const received = ref<number | null>(null);
const note = ref('');

const diff = computed(() =>
    received.value === null ? null : received.value - due.value,
);
const noteMissing = computed(
    () => diff.value !== null && diff.value !== 0 && note.value.trim() === '',
);

function openConfirm() {
    action.clear();
    received.value = Math.max(due.value, 0);
    note.value = '';
    confirmOpen.value = true;
}

function submitConfirm() {
    action.run(
        'post',
        `/shifts/${props.shift.id}/confirm`,
        { received_amount: received.value, note: note.value.trim() || null },
        () => {
            confirmOpen.value = false;
        },
    );
}

const confirmRows = computed(() => [
    { label: 'Vựa', value: stallName.value },
    {
        label: 'Ca',
        value: `${props.shift.label}, chốt ${full(props.shift.closed_at)}`,
    },
    {
        label: 'Số đơn và doanh thu',
        value: `${number(props.stats.orders_count)} đơn, ${money(props.stats.revenue)}`,
    },
    {
        label: 'Hao hụt lúc chốt',
        value:
            shrinkLines.value.length > 0
                ? `${shrinkLines.value.length} trên ${props.counts.length} lô`
                : 'Không có',
    },
    ...(props.spoils.length > 0
        ? [
              {
                  label: 'Hàng hư khi phân lại',
                  value: props.spoils
                      .map(
                          (line) =>
                              `${line.product_name} ${qty(line.shrink_qty, line.base_unit ?? undefined)}`,
                      )
                      .join(', '),
              },
          ]
        : []),
    { label: 'Tiền bán hàng trong ca', value: money(props.stats.sales_paid) },
    { label: 'Tiền thu nợ cũ', value: money(props.stats.debt_collected) },
    ...(props.stats.cash_refunded > 0
        ? [
              {
                  label: 'Tiền trả lại khách',
                  value: `trừ ${money(props.stats.cash_refunded)}`,
              },
          ]
        : []),
    {
        label: 'Vựa chi trong ca',
        value:
            props.shift.expenses_total > 0
                ? `trừ ${money(props.shift.expenses_total)}`
                : 'Không có',
    },
    { label: 'Tiền phải nộp', value: money(due.value) },
    ...(props.shift.close_note
        ? [{ label: 'Ghi chú của vựa', value: props.shift.close_note }]
        : []),
]);

// Danh sách ca mở trang này kèm ?confirm=1 khi bấm nút Xác nhận ở một dòng.
onMounted(() => {
    if (
        props.shift.can_confirm &&
        new URLSearchParams(window.location.search).has('confirm')
    ) {
        openConfirm();
    }
});
</script>

<template>
    <Head :title="`${shift.label} của ${stallName}`" />

    <PageHeader :title="`${shift.label} của ${stallName}`">
        <template #badge>
            <StatusBadge
                :tone="
                    confirmed
                        ? 'ok'
                        : pending
                          ? 'amber'
                          : shift.is_due
                            ? 'warn'
                            : 'info'
                "
                dot
                class="font-semibold"
            >
                {{
                    confirmed
                        ? 'Đã xác nhận'
                        : pending
                          ? 'Đã chốt, chờ xác nhận'
                          : shift.is_due
                            ? 'Chưa chốt'
                            : 'Đang mở'
                }}
            </StatusBadge>
        </template>
        <template #description>
            <template v-if="hours">{{ hours }}. </template>Mở
            {{ full(shift.opened_at)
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
        <button
            v-if="shift.can_confirm"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openConfirm"
        >
            Xác nhận ca
        </button>
    </PageHeader>

    <Banner v-if="!closed && shift.is_due" tone="warn" title="Ca chưa chốt.">
        Ca này đã tới lúc chốt nhưng vựa chưa chốt. Số liệu bên dưới tính tới
        lúc này và còn thay đổi cho tới khi chốt.
    </Banner>
    <Banner v-else-if="!closed" tone="blue" title="Ca đang mở.">
        Số liệu bên dưới tính tới lúc này. {{ closeFrom }}
    </Banner>
    <Banner
        v-if="offlineBefore"
        tone="warn"
        title="Có giao dịch từ trước khi ca mở."
    >
        {{ offlineBefore }} ghi lúc máy mất mạng, trước khi ca này mở nhưng gửi
        lên sau, tổng {{ money(offline_before.amount) }}. Tiền có thể do người
        của ca trước giữ, hãy hỏi lại khi đối chiếu.
    </Banner>

    <StatStrip :items="items" />

    <section
        v-if="shift.close_note"
        class="crm-stats"
        aria-label="Ghi chú của vựa"
        data-section="close-note"
    >
        <div class="crm-stat flex-[1_1_320px]">
            <h2 class="crm-stat-label">Ghi chú của vựa lúc chốt ca</h2>
            <ClampText
                :text="shift.close_note"
                class="mt-0.5 max-w-[90ch] text-sm leading-[1.5] text-ink"
            />
        </div>
    </section>

    <section
        v-if="closed"
        data-tour="shift-confirm"
        class="crm-panel overflow-hidden"
    >
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Đối chiếu và xác nhận</h2>
            <span class="text-xs text-ink-3">
                <template v-if="confirmed">
                    {{ shift.confirmed_by ?? 'Thương lái' }} xác nhận lúc
                    {{ full(shift.confirmed_at) }}
                </template>
                <template v-else>
                    vựa nộp tiền đã thu của ca trừ các khoản đã chi về thương
                    lái; thương lái nhận tiền, đối chiếu rồi xác nhận
                </template>
            </span>
        </div>
        <div
            class="grid gap-px border-t border-line bg-gap sm:grid-cols-2 lg:grid-cols-3"
        >
            <div class="bg-card px-5 py-3.5">
                <div class="text-[13px] text-ink-3">Tiền đã thu</div>
                <div class="mt-0.5 text-lg font-semibold">
                    {{ money(shift.collected) }}
                </div>
                <div class="mt-0.5 text-xs text-ink-3">
                    bán hàng {{ money(stats.sales_paid) }}, thu nợ
                    {{ money(stats.debt_collected)
                    }}<template v-if="stats.cash_refunded > 0"
                        >, trừ {{ money(stats.cash_refunded) }} trả lại
                        khách</template
                    >
                </div>
            </div>
            <div class="bg-card px-5 py-3.5">
                <div class="text-[13px] text-ink-3">Vựa chi trong ca</div>
                <div class="mt-0.5 text-lg font-semibold">
                    {{ money(shift.expenses_total) }}
                </div>
                <div class="mt-0.5 text-xs text-ink-3">
                    {{
                        expenses.length > 0
                            ? `${expenses.length} khoản, xem bảng chi bên dưới`
                            : 'vựa không ghi khoản chi nào'
                    }}
                </div>
            </div>
            <div class="bg-card px-5 py-3.5">
                <div class="text-[13px] text-ink-3">Tiền phải nộp</div>
                <div class="mt-0.5 text-lg font-semibold">
                    {{ money(due) }}
                </div>
                <div class="mt-0.5 text-xs text-ink-3">
                    tiền báo cáo của vựa: tiền đã thu trừ tổng chi
                </div>
            </div>
            <div class="bg-card px-5 py-3.5">
                <div class="text-[13px] text-ink-3">Thực nhận</div>
                <div class="mt-0.5 text-lg font-semibold">
                    <template v-if="confirmed">
                        {{ money(shift.received_amount) }}
                    </template>
                    <span v-else class="text-ink-3">Chưa nhận</span>
                </div>
            </div>
            <div class="bg-card px-5 py-3.5">
                <div class="text-[13px] text-ink-3">Chênh lệch</div>
                <div
                    class="mt-0.5 text-lg font-semibold"
                    :class="{
                        'text-danger-fg':
                            confirmed && (shift.confirm_diff ?? 0) !== 0,
                        'text-brand-strong':
                            confirmed && (shift.confirm_diff ?? 0) === 0,
                    }"
                >
                    <template v-if="confirmed">
                        {{ diffText(shift.confirm_diff ?? 0) }}
                    </template>
                    <span v-else class="text-ink-3">–</span>
                </div>
            </div>
            <div class="bg-card px-5 py-3.5">
                <div class="text-[13px] text-ink-3">Ghi chú xác nhận</div>
                <div class="mt-1 text-[13.5px] break-words">
                    <template v-if="shift.confirm_note">
                        {{ shift.confirm_note }}
                    </template>
                    <span v-else class="text-ink-3">
                        {{ confirmed ? 'Không có' : '–' }}
                    </span>
                </div>
            </div>
        </div>
    </section>

    <section
        v-if="closed"
        class="crm-panel overflow-hidden"
        style="--px: 12px; --py: 11px"
        data-section="expenses"
    >
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Chi của vựa trong ca</h2>
            <span class="text-xs text-ink-3">
                vựa ghi lúc chốt ca, chi từ tiền đã thu; đã trừ vào tiền phải
                nộp
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Khoản chi</th>
                        <th>Ghi chú</th>
                        <th class="r">Số tiền</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in expenses" :key="item.id">
                        <td>
                            {{ item.name }}
                            <StatusBadge
                                v-if="item.kind === 'other'"
                                tone="idle"
                                class="ml-1.5"
                            >
                                Khoản khác
                            </StatusBadge>
                        </td>
                        <td class="wrap">
                            <template v-if="item.note">{{
                                item.note
                            }}</template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td class="r">{{ money(item.amount) }}</td>
                    </tr>
                    <tr v-if="expenses.length === 0">
                        <td colspan="3" class="text-center text-ink-3">
                            Vựa không ghi khoản chi nào trong ca này.
                        </td>
                    </tr>
                    <tr v-else class="bg-subtle font-semibold">
                        <td colspan="2">Tổng chi</td>
                        <td class="r">{{ money(shift.expenses_total) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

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
                        :class="{ '!bg-warn-row': line.shrink_qty > 0 }"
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
                            Lúc chốt vựa không còn lô nào có hàng.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section
        v-if="spoils.length > 0"
        class="crm-panel overflow-hidden"
        style="--px: 12px; --py: 11px"
    >
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Hàng hư khi phân lại hàng</h2>
            <span class="text-xs text-ink-3">
                đã trừ khỏi tồn trước lúc chốt, tính vào hao hụt của ca
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Lúc</th>
                        <th>Lô</th>
                        <th>Sản phẩm</th>
                        <th class="r">Trước khi phân</th>
                        <th class="r">Hàng hư</th>
                        <th>Phân sang</th>
                        <th>Lý do</th>
                        <th>Người ghi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in spoils" :key="line.repack_id">
                        <td>{{ full(line.repacked_at) }}</td>
                        <td>
                            <Link
                                :href="`/stock?lot=${line.lot_id}`"
                                class="crm-link"
                            >
                                {{ line.lot_code ?? `Lô ${line.lot_id}` }}
                            </Link>
                        </td>
                        <td>{{ line.product_name }}</td>
                        <td class="r">
                            {{
                                qty(line.book_qty, line.base_unit ?? undefined)
                            }}
                        </td>
                        <td class="r font-medium text-danger-fg">
                            {{
                                qty(
                                    line.shrink_qty,
                                    line.base_unit ?? undefined,
                                )
                            }}
                        </td>
                        <td>{{ line.repacked_to ?? 'Giữ quy cách cũ' }}</td>
                        <td class="wrap">{{ line.note ?? '' }}</td>
                        <td>{{ line.repacked_by ?? '' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="crm-panel overflow-hidden" style="--px: 12px; --py: 11px">
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Bán theo lô trong ca</h2>
            <span class="text-xs text-ink-3">
                lượng bán đã trừ hàng khách trả; lợi nhuận đã trừ tiền hàng hư
                khi phân lại; lô chưa có giá cho lái thì chưa tính được
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Lô</th>
                        <th>Sản phẩm</th>
                        <th class="r">Bán ròng</th>
                        <th v-if="spoils.length > 0" class="r">Hàng hư</th>
                        <th class="r">Tiền bán</th>
                        <th class="r">Lợi nhuận vựa</th>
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
                        <td v-if="spoils.length > 0" class="r">
                            {{
                                qty(row.spoiled_qty, row.base_unit ?? undefined)
                            }}
                        </td>
                        <td class="r">{{ money(row.amount) }}</td>
                        <td class="r">
                            <StatusBadge
                                v-if="row.profit === null"
                                tone="amber"
                            >
                                Chưa có giá cho lái
                            </StatusBadge>
                            <template v-else>{{ money(row.profit) }}</template>
                        </td>
                    </tr>
                    <tr v-if="lots.length === 0">
                        <td
                            :colspan="spoils.length > 0 ? 6 : 5"
                            class="text-center text-ink-3"
                        >
                            Ca này chưa bán lô nào.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
    <!-- Thương lái xác nhận ca -->
    <Modal
        :open="confirmOpen"
        title="Xác nhận ca"
        description="Đã nhận tiền vựa nộp và đã đối chiếu số liệu của ca."
        :width="520"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="confirmOpen = false"
    >
        <div
            v-if="action.errors.value.domain"
            class="crm-note crm-note-danger"
            role="alert"
        >
            <IconAlert />
            <span>{{ action.errors.value.domain }}</span>
        </div>
        <DetailList :rows="confirmRows" />
        <Field
            label="Tiền thực nhận"
            required
            :error="action.errors.value.received_amount"
        >
            <MoneyInput
                v-model="received"
                :invalid="Boolean(action.errors.value.received_amount)"
                aria-label="Tiền thực nhận"
            />
        </Field>
        <div
            v-if="diff !== null"
            class="text-[13px] font-medium"
            :class="diff === 0 ? 'text-brand-strong' : 'text-danger-fg'"
        >
            {{
                diff === 0
                    ? 'Khớp với tiền phải nộp.'
                    : `${diffText(diff)} so với tiền phải nộp.`
            }}
        </div>
        <Field
            label="Ghi chú"
            :required="diff !== null && diff !== 0"
            :error="action.errors.value.note"
            hint="Bắt buộc khi tiền thực nhận khác tiền phải nộp. Tồn hoặc hao hụt chưa khớp thì ghi lại kết quả làm việc với vựa ở đây."
        >
            <textarea
                v-model="note"
                rows="3"
                maxlength="500"
                class="crm-input"
                :aria-invalid="noteMissing ? 'true' : undefined"
            />
        </Field>
        <div class="crm-note crm-note-warn">
            <IconAlert />
            <span>
                Xác nhận xong không sửa lại được. Tồn lệch thì lập phiếu điều
                chỉnh tồn riêng; số liệu của ca không đổi.
            </span>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="confirmOpen = false"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="
                    action.busy.value || received === null || noteMissing
                "
                @click="submitConfirm"
            >
                <Spinner v-if="action.busy.value" />
                Xác nhận ca
            </button>
        </template>
    </Modal>
</template>
