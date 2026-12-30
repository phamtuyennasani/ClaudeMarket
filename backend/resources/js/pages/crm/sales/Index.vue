<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import DateRange from '@/components/crm/DateRange.vue';
import SaleEditDrawer from '@/components/crm/dialogs/SaleEditDrawer.vue';
import SaleReturnDrawer from '@/components/crm/dialogs/SaleReturnDrawer.vue';
import Drawer from '@/components/crm/Drawer.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import FilterField from '@/components/crm/FilterField.vue';
import OfflineMark from '@/components/crm/OfflineMark.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import PaymentProofs from '@/components/crm/PaymentProofs.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import Segmented from '@/components/crm/Segmented.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import TabBar from '@/components/crm/TabBar.vue';
import UnpricedMark from '@/components/crm/UnpricedMark.vue';
import { useFilters, visitWith } from '@/composables/useFilters';
import {
    date,
    dayMonth,
    lower,
    money,
    moneyShort,
    number,
    phone,
    qty,
    time,
} from '@/lib/format';
import {
    IconAlert,
    IconEdit,
    IconImage,
    IconInfo,
    IconReceipt,
    IconUndo,
} from '@/lib/icons';
import { PAYMENT_STATUS } from '@/lib/status';
import type {
    Paged,
    PaymentMethod,
    SaleAmounts,
    SaleDetail,
    SaleLine,
    SaleLineChange,
    SaleRow,
} from '@/types';

// T08 Đơn bán. Bấm một đơn để mở N02 Chi tiết đơn; từ đó thương lái sửa đơn (ca còn mở) hoặc ghi khách trả hàng (mọi ca).
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Hoạt động của vựa' },
            { title: 'Đơn bán', href: '/sales' },
        ],
    },
});

const PAYMENT_METHODS: { value: PaymentMethod | null; label: string }[] = [
    { value: null, label: 'Tất cả' },
    { value: 'cash', label: 'Tiền mặt' },
    { value: 'transfer', label: 'Chuyển khoản' },
];

const props = defineProps<{
    sales: Paged<SaleRow>;
    counts: {
        value: string;
        label: string;
        count: number;
        total_amount: number;
        debt_amount: number;
    }[];
    sale: SaleDetail | null;
    filters: {
        q: string | null;
        stall_id: string | null;
        customer_id: string | null;
        shift_id: string | null;
        payment_status: string | null;
        payment_method: string | null;
        from: string | null;
        to: string | null;
    };
}>();

/** Chuyển khoản thì "khách chuyển", tiền mặt thì "khách đưa". */
const paidVerb = (sale: { payment_method: string | null }) =>
    sale.payment_method === 'transfer' ? 'chuyển' : 'đưa';

const filters = useFilters(props.filters, { keep: ['sale'] });

/** Ngăn đang mở thay cho chi tiết đơn: sửa đơn hoặc khách trả hàng. */
const mode = ref<'edit' | 'return' | null>(null);

watch(
    () => props.sale?.id,
    () => {
        mode.value = null;
    },
);

const totals = computed(() => ({
    count: props.counts.reduce((sum, c) => sum + c.count, 0),
    amount: props.counts.reduce((sum, c) => sum + c.total_amount, 0),
    debt: props.counts.reduce((sum, c) => sum + c.debt_amount, 0),
}));

const stats = computed(() => [
    {
        label:
            props.filters.from && props.filters.to
                ? `Số đơn, ${dayMonth(props.filters.from)} – ${dayMonth(props.filters.to)}`
                : 'Số đơn',
        value: `${number(totals.value.count)} đơn`,
        sub: 'theo bộ lọc đang chọn',
    },
    {
        label: 'Doanh thu',
        value: moneyShort(totals.value.amount),
        sub: 'gồm cả phần ghi nợ',
    },
    {
        label: 'Khách đã trả lúc mua',
        value: moneyShort(totals.value.amount - totals.value.debt),
        sub: 'chưa tính các lần thu nợ',
    },
    {
        label: 'Ghi nợ mới',
        value: moneyShort(totals.value.debt),
        sub: `${number(props.counts.filter((c) => c.value !== 'paid').reduce((sum, c) => sum + c.count, 0))} đơn có ghi nợ`,
    },
]);

const tabs = computed(() => [
    { value: null, label: 'Tất cả', count: totals.value.count },
    ...props.counts.map((c) => ({
        value: c.value as string,
        label: c.label,
        count: c.count,
    })),
]);

/** "1.000.000đ chuyển khoản", "0đ". */
const paidText = (amounts: SaleAmounts) =>
    amounts.paid_amount > 0
        ? `${money(amounts.paid_amount)} ${amounts.payment_method === 'transfer' ? 'chuyển khoản' : 'tiền mặt'}`
        : money(0);

/** "Su su: 5 bịch thành 3 bịch, giá 95.000đ thành 90.000đ", "Thêm Cà tím: 1 thùng, giá 340.000đ". */
function changeText(change: SaleLineChange): string {
    const {
        product_name: name,
        unit_name: unit,
        quantity_before: before,
        quantity_after: after,
        price_before: priceBefore,
        price_after: priceAfter,
    } = change;

    if (before === null) {
        return `Thêm ${name}: ${qty(after, unit)}, giá ${money(priceAfter)}`;
    }

    if (after === null) {
        return `Bỏ ${name}: ${qty(before, unit)}, giá ${money(priceBefore)}`;
    }

    const parts = [
        before !== after
            ? `${qty(before, unit)} thành ${qty(after, unit)}`
            : null,
        priceBefore !== priceAfter
            ? `giá ${money(priceBefore)} thành ${money(priceAfter)}`
            : null,
    ].filter(Boolean);

    return `${name}: ${parts.join(', ')}`;
}

/** Món bán giá 0đ, chưa nhập giá; khách trả lại hết rồi thì không cần giá nữa. */
const isUnpriced = (line: SaleLine) =>
    line.unit_price === 0 && line.returnable_quantity > 0;

/** Đơn chưa chốt giá thì chưa thể gọi là "Trả đủ", chỉ ghi nhãn Chưa chốt giá. */
const showsPayment = (row: SaleRow) =>
    row.unpriced_lines_count === 0 || row.payment_status !== 'paid';

/** Vì sao sửa được hay không sửa được đơn đang xem. */
const actionNote = computed(() => {
    const sale = props.sale;

    if (!sale) {
        return '';
    }

    if (!sale.can_act) {
        return 'Chỉ thương lái sửa được đơn và ghi khách trả hàng, khi vựa còn hoạt động.';
    }

    if (sale.can_edit) {
        return 'Ca còn mở nên sửa được đơn. Tiền sửa đơn và trả hàng tính vào ca đang mở của vựa.';
    }

    const why =
        sale.shift_status === 'open'
            ? 'Đơn đã có trả hàng nên không sửa được nữa'
            : 'Ca của đơn đã chốt nên không sửa được đơn';

    return sale.can_return
        ? `${why}. Khách trả hàng thì vẫn ghi được, tiền tính vào ca đang mở của vựa.`
        : `${why}. Hàng của đơn đã trả hết.`;
});

/** Dòng thời gian của một đơn: tạo đơn, lần sửa cuối, các lần khách trả hàng; mới nhất ở trên. */
const timeline = computed(() => {
    const sale = props.sale;

    if (!sale) {
        return [];
    }

    const stamp = (value: string) => `${dayMonth(value)} ${time(value)}`;
    const who = sale.seller?.name ? `, ${sale.seller.name}` : '';
    // Sửa đơn đổi được tiền khách đưa: lúc tạo đơn thì theo số trước lần sửa đầu tiên.
    const first = sale.edits[0]?.before;
    const created = first?.payment_method ? first : sale;
    const paid = `khách ${paidVerb(created)} ${money(created.cash_given ?? created.paid_amount)}`;
    // Đơn bán lúc mất mạng: lưu trên máy trước, máy chủ nhận khi có mạng lại.
    const events: {
        when: string;
        text: string;
        items?: string[];
        sub?: string;
        at: string;
    }[] = sale.offline_at
        ? [
              {
                  when: sale.offline_at,
                  text: `Bán lúc mất mạng, ${paid}`,
                  sub: 'đơn lưu trên máy, gửi bù khi có mạng',
                  at: `${stamp(sale.offline_at)}${who}`,
              },
              {
                  when: sale.created_at,
                  text: 'Máy chủ nhận đơn gửi bù',
                  sub: 'tính vào ca đang mở lúc nhận',
                  at: stamp(sale.created_at),
              },
          ]
        : [
              {
                  when: sale.created_at,
                  text: `Tạo đơn, ${paid}`,
                  at: `${stamp(sale.created_at)}${who}`,
              },
          ];

    for (const edit of sale.edits) {
        const { before, after } = edit;
        // Lần sửa trước 24/12/2026 chưa ghi từng món nên chỉ có số dòng thêm, bỏ.
        const itemized = edit.line_changes.length > 0;
        const parts = [
            !itemized && edit.lines_added > 0
                ? `thêm ${edit.lines_added} dòng`
                : null,
            !itemized && edit.lines_removed > 0
                ? `bỏ ${edit.lines_removed} dòng`
                : null,
            before && after && edit.payment_corrected
                ? `sửa khách đã trả ${paidText(before)} thành ${paidText(after)}`
                : null,
            before && after && before.debt_amount !== after.debt_amount
                ? `nợ của đơn ${money(before.debt_amount)} thành ${money(after.debt_amount)}`
                : null,
            edit.extra_cash > 0 ? `thu thêm ${money(edit.extra_cash)}` : null,
            edit.cash_refund > 0
                ? `trả lại tiền ${money(edit.cash_refund)}`
                : null,
            edit.debt_offset > 0 ? `cấn nợ ${money(edit.debt_offset)}` : null,
        ].filter(Boolean);

        events.push({
            when: edit.at,
            text:
                before && after
                    ? before.total_amount === after.total_amount
                        ? `Sửa đơn, tổng vẫn ${money(after.total_amount)}`
                        : `Sửa đơn, tổng ${money(before.total_amount)} thành ${money(after.total_amount)}`
                    : 'Sửa đơn',
            items: [
                ...edit.line_changes.map(changeText),
                ...(edit.reason ? [`Lý do: ${edit.reason}`] : []),
            ],
            sub: parts.join(', ') || undefined,
            at: `${stamp(edit.at)}${edit.user_name ? `, ${edit.user_name}` : ''}`,
        });
    }

    // Đơn sửa trước khi có nhật ký chi tiết: vẫn báo là đã sửa.
    if (sale.edited_at && sale.edits.length === 0) {
        events.push({
            when: sale.edited_at,
            text: 'Vựa sửa đơn trong ca',
            at: stamp(sale.edited_at),
        });
    }

    for (const item of sale.returns) {
        const parts = [
            item.debt_offset_amount > 0
                ? `cấn nợ ${money(item.debt_offset_amount)}`
                : null,
            item.cash_refund_amount > 0
                ? `trả lại tiền ${money(item.cash_refund_amount)}`
                : null,
            item.shift_id !== sale.shift_id
                ? `tính vào ${lower(item.shift_label)}`
                : null,
        ].filter(Boolean);

        events.push({
            when: item.created_at,
            text: `Khách trả hàng ${money(item.total_amount)}`,
            items: item.note ? [`Ghi chú: ${item.note}`] : [],
            sub: parts.join(', ') || undefined,
            at: `${stamp(item.created_at)}${item.user_name ? `, ${item.user_name}` : ''}`,
        });
    }

    return events.sort((a, b) => b.when.localeCompare(a.when));
});

function openSale(id: number) {
    visitWith({ sale: id }, ['sale']);
}
</script>

<template>
    <Head title="Đơn bán" />

    <PageHeader
        title="Đơn bán"
        description="Đơn do vựa tạo, không hủy được. Sai sót thì sửa đơn khi ca còn mở; ca đã chốt thì ghi khách trả hàng."
    />

    <StatStrip :items="stats" />

    <section class="crm-panel" style="--px: 12px; --py: 11px">
        <TabBar
            :tabs="tabs"
            :model-value="filters.state.payment_status"
            @update:model-value="
                (value) => filters.set('payment_status', value)
            "
        />

        <div class="crm-filters">
            <FilterField label="Tìm đơn">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Mã đơn hoặc tên khách"
                    @update:model-value="filters.applyLater()"
                />
            </FilterField>
            <FilterField label="Vựa" :basis="160" :max="200">
                <StallSelect
                    :model-value="filters.state.stall_id"
                    @update:model-value="
                        (id) => filters.set('stall_id', id ? String(id) : null)
                    "
                />
            </FilterField>
            <FilterField label="Khoảng ngày" :basis="160" :max="220">
                <DateRange
                    :from="filters.state.from"
                    :to="filters.state.to"
                    clearable
                    @change="
                        (range) => {
                            filters.state.from = range.from;
                            filters.state.to = range.to;
                            filters.apply();
                        }
                    "
                />
            </FilterField>
            <FilterField label="Hình thức trả" :basis="260" :max="300">
                <div class="flex">
                    <Segmented
                        :options="PAYMENT_METHODS"
                        :model-value="
                            (filters.state
                                .payment_method as PaymentMethod | null) ?? null
                        "
                        @update:model-value="
                            (value) => filters.set('payment_method', value)
                        "
                    />
                </div>
            </FilterField>
            <span
                v-if="filters.state.shift_id || filters.state.customer_id"
                class="flex h-[34px] items-center gap-2"
            >
                <StatusBadge v-if="filters.state.shift_id" tone="info">
                    Đang lọc theo một ca
                    <button
                        type="button"
                        class="underline"
                        @click="filters.set('shift_id', null)"
                    >
                        bỏ lọc
                    </button>
                </StatusBadge>
                <StatusBadge v-if="filters.state.customer_id" tone="info">
                    Đang lọc theo một khách
                    <button
                        type="button"
                        class="underline"
                        @click="filters.set('customer_id', null)"
                    >
                        bỏ lọc
                    </button>
                </StatusBadge>
            </span>
        </div>

        <EmptyState
            v-if="sales.data.length === 0"
            :filtered="filters.active.value"
            :icon="IconReceipt"
            title="Chưa có đơn bán nào"
            description="Đơn do nhân viên vựa tạo trên ứng dụng sẽ hiện ở đây."
            @reset="filters.reset()"
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Thời gian</th>
                        <th>Vựa</th>
                        <th>Khách</th>
                        <th class="r">Số dòng</th>
                        <th class="r">Tổng tiền</th>
                        <th class="r">Khách trả</th>
                        <th class="r">Ghi nợ</th>
                        <th>Thanh toán</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in sales.data"
                        :key="row.id"
                        class="is-link"
                        :class="{
                            'is-unpriced': row.unpriced_lines_count > 0,
                            'is-picked': sale?.id === row.id,
                        }"
                        @click="openSale(row.id)"
                    >
                        <td>
                            <button
                                type="button"
                                class="crm-link"
                                @click.stop="openSale(row.id)"
                            >
                                {{ row.code }}
                            </button>
                            <!-- Dưới mã đơn, không ở cột Thanh toán: màn hẹp phải cuộn ngang mới thấy cột đó. -->
                            <div
                                v-if="row.unpriced_lines_count > 0"
                                class="mt-0.5"
                            >
                                <UnpricedMark
                                    :count="row.unpriced_lines_count"
                                />
                            </div>
                        </td>
                        <td>
                            {{ dayMonth(row.created_at) }}
                            {{ time(row.created_at) }}
                            <div v-if="row.offline_at" class="mt-0.5">
                                <OfflineMark
                                    :at="row.offline_at"
                                    :received-at="row.created_at"
                                />
                            </div>
                        </td>
                        <td><StallCode :stall="row.stall" with-name /></td>
                        <td :class="{ 'text-ink-3': row.customer_id === null }">
                            {{ row.customer_label }}
                            <p
                                v-if="row.note"
                                class="line-clamp-2 max-w-56 text-xs break-words whitespace-normal text-ink-3"
                                :title="row.note"
                            >
                                Ghi chú: {{ row.note }}
                            </p>
                        </td>
                        <td class="r">{{ row.lines_count }}</td>
                        <td class="r font-semibold">
                            {{ money(row.total_amount) }}
                        </td>
                        <td class="r">
                            <template v-if="row.paid_amount > 0">
                                {{ money(row.paid_amount) }}
                                <div class="text-xs text-ink-3">
                                    {{ row.payment_method_label }}
                                </div>
                            </template>
                            <span v-else class="text-ink-3">–</span>
                            <div
                                v-if="row.proofs_count > 0"
                                class="inline-flex items-center gap-1 text-xs text-brand-strong"
                                title="Vựa đã thêm ảnh chứng minh thanh toán"
                            >
                                <IconImage width="13" height="13" />
                                {{ row.proofs_count }} ảnh
                            </div>
                        </td>
                        <td class="r">
                            <template v-if="row.debt_amount > 0">
                                {{ money(row.debt_amount) }}
                            </template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td>
                            <StatusBadge
                                v-if="showsPayment(row)"
                                class="font-semibold"
                                :tone="
                                    PAYMENT_STATUS[row.payment_status]?.tone ??
                                    'idle'
                                "
                            >
                                {{ row.payment_status_label }}
                            </StatusBadge>
                            <span v-else class="text-ink-3">–</span>
                            <StatusBadge
                                v-if="row.has_returns"
                                tone="idle"
                                class="ml-1.5"
                            >
                                Có trả hàng
                            </StatusBadge>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="sales.data.length > 0"
            :meta="sales.meta"
            unit="đơn"
        />
    </section>

    <!-- N02 Chi tiết đơn -->
    <Drawer
        :open="sale !== null && mode === null"
        :title="sale ? `Đơn ${sale.code}` : 'Chi tiết đơn'"
        :description="
            sale
                ? `${sale.stall?.name ?? ''}, ${date(sale.created_at)} ${time(sale.created_at)}, ${lower(sale.shift_label)}`
                : undefined
        "
        :width="620"
        @close="visitWith({ sale: null }, ['sale'])"
    >
        <template v-if="sale">
            <div class="flex items-center justify-between gap-2.5">
                <span class="flex min-w-0 items-center gap-2.5">
                    <span
                        class="flex size-[30px] flex-none items-center justify-center rounded-full bg-idle-bg text-[11px] font-semibold text-idle-fg"
                    >
                        {{ sale.customer?.initials ?? 'KL' }}
                    </span>
                    <span class="flex min-w-0 flex-col">
                        <span class="font-medium">
                            {{ sale.customer_label }}
                        </span>
                        <span class="text-xs text-ink-3">
                            <template v-if="sale.customer">
                                Khách sỉ của {{ sale.stall?.name
                                }}<template v-if="sale.customer.phone"
                                    >,
                                    {{ phone(sale.customer.phone) }}</template
                                >
                            </template>
                            <template v-else>Khách lẻ, trả đủ lúc mua</template>
                        </span>
                    </span>
                </span>
                <span class="flex flex-wrap items-center justify-end gap-1.5">
                    <OfflineMark
                        v-if="sale.offline_at"
                        :at="sale.offline_at"
                        :received-at="sale.created_at"
                    />
                    <UnpricedMark
                        v-if="sale.unpriced_lines_count > 0"
                        :count="sale.unpriced_lines_count"
                    />
                    <StatusBadge
                        v-if="showsPayment(sale)"
                        class="font-semibold"
                        :tone="
                            PAYMENT_STATUS[sale.payment_status]?.tone ?? 'idle'
                        "
                    >
                        {{ sale.payment_status_label }}
                    </StatusBadge>
                </span>
            </div>

            <div
                v-if="sale.unpriced_lines_count > 0"
                class="crm-note crm-note-warn"
            >
                <IconAlert />
                <span>
                    Đơn có {{ sale.unpriced_lines_count }} món chưa chốt giá
                    (0đ). Nhập giá ở Sửa đơn trước khi chốt ca.
                </span>
            </div>

            <div
                class="-mx-5 flex-none overflow-x-auto"
                style="--px: 10px; --py: 9px"
            >
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Sản phẩm và lô</th>
                            <th class="r">Số lượng</th>
                            <th class="r">Giá bán</th>
                            <th class="r">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="line in sale.lines"
                            :key="line.id"
                            :class="{ 'is-unpriced': isUnpriced(line) }"
                        >
                            <td>
                                <span class="font-medium">
                                    {{ line.product_name }},
                                    {{ line.packaging_label }}
                                </span>
                                <br />
                                <Link
                                    :href="`/stock?lot=${line.lot_id}`"
                                    class="text-xs text-ink-3 hover:text-brand-strong hover:underline"
                                >
                                    Xem lô
                                </Link>
                            </td>
                            <td class="r">
                                {{ qty(line.quantity) }}
                                <div
                                    v-if="line.returned_quantity > 0"
                                    class="text-xs text-amber-strong"
                                >
                                    trả {{ qty(line.returned_quantity) }}
                                </div>
                            </td>
                            <td class="r">
                                {{ money(line.unit_price) }}
                                <div
                                    v-if="isUnpriced(line)"
                                    class="text-xs font-medium text-warn-strong"
                                >
                                    chưa chốt giá
                                </div>
                            </td>
                            <td class="r">{{ money(line.amount) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="crm-details">
                <div>
                    <span>Tổng tiền</span>
                    <span class="text-base !font-semibold">
                        {{ money(sale.total_amount) }}
                    </span>
                </div>
                <div v-if="(sale.cash_given ?? sale.paid_amount) > 0">
                    <span>Hình thức trả</span>
                    <span>{{ sale.payment_method_label }}</span>
                </div>
                <div>
                    <span>Khách {{ paidVerb(sale) }} lúc mua</span>
                    <span>
                        {{ money(sale.cash_given ?? sale.paid_amount)
                        }}<template v-if="(sale.change_amount ?? 0) > 0"
                            >, thối lại
                            {{ money(sale.change_amount) }}</template
                        >
                    </span>
                </div>
                <div>
                    <span>Ghi nợ từ đơn này</span>
                    <span>
                        {{
                            sale.debt_amount > 0 ? money(sale.debt_amount) : '–'
                        }}
                    </span>
                </div>
                <div v-if="sale.customer">
                    <span>Nợ hiện tại của khách</span>
                    <span>{{ money(sale.customer.debt_balance) }}</span>
                </div>
                <div>
                    <span>Người bán</span>
                    <span>{{ sale.seller?.name ?? '–' }}</span>
                </div>
                <div v-if="sale.note">
                    <span>Ghi chú</span>
                    <span class="min-w-0 break-words">{{ sale.note }}</span>
                </div>
            </div>

            <template v-if="sale.proofs.length > 0">
                <div class="text-[13px] font-semibold">
                    Ảnh chứng minh thanh toán
                </div>
                <PaymentProofs
                    :key="sale.id"
                    :proofs="sale.proofs"
                    :document="`đơn ${sale.code}`"
                />
            </template>

            <div class="text-[13px] font-semibold">Lịch sử</div>
            <ol class="flex flex-col text-[13.5px]">
                <li
                    v-for="(event, index) in timeline"
                    :key="index"
                    class="flex gap-2.5"
                >
                    <span
                        class="flex w-2 flex-none flex-col items-center pt-1.5"
                    >
                        <span class="size-2 flex-none rounded-full bg-brand" />
                        <span
                            v-if="index < timeline.length - 1"
                            class="mt-1 w-px flex-1 bg-border"
                        />
                    </span>
                    <span class="flex min-w-0 flex-1 flex-col pb-3">
                        <span>{{ event.text }}</span>
                        <span
                            v-for="(item, line) in event.items"
                            :key="line"
                            class="text-[13px] break-words text-ink-2"
                        >
                            {{ item }}
                        </span>
                        <span v-if="event.sub" class="text-xs text-ink-3">
                            {{ event.sub }}
                        </span>
                        <span class="text-xs text-ink-4">{{ event.at }}</span>
                    </span>
                </li>
            </ol>

            <div class="crm-note crm-note-info">
                <IconInfo />
                <span>{{ actionNote }}</span>
            </div>
        </template>

        <template v-if="sale" #footer>
            <Link
                :href="`/shifts/${sale.shift_id}`"
                class="crm-btn crm-btn-secondary"
            >
                Mở ca của đơn
            </Link>
            <Link
                v-if="sale.customer"
                :href="`/customers/${sale.customer.id}`"
                class="crm-btn crm-btn-secondary"
            >
                Mở sổ nợ của khách
            </Link>
            <button
                v-if="sale.can_return"
                type="button"
                class="crm-btn crm-btn-secondary"
                @click="mode = 'return'"
            >
                <IconUndo />
                Khách trả hàng
            </button>
            <button
                v-if="sale.can_edit"
                type="button"
                class="crm-btn crm-btn-primary"
                @click="mode = 'edit'"
            >
                <IconEdit />
                Sửa đơn
            </button>
        </template>
    </Drawer>

    <SaleEditDrawer :open="mode === 'edit'" :sale="sale" @close="mode = null" />
    <SaleReturnDrawer
        :open="mode === 'return'"
        :sale="sale"
        @close="mode = null"
    />
</template>
