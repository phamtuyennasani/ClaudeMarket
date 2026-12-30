<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import DateRange from '@/components/crm/DateRange.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import FilterField from '@/components/crm/FilterField.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import TabBar from '@/components/crm/TabBar.vue';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { useFilters } from '@/composables/useFilters';
import { date, dateTime, dayMonth, money } from '@/lib/format';
import {
    IconAlert,
    IconCheck,
    IconPlus,
    IconTruck,
    IconUndo,
} from '@/lib/icons';
import { canAct } from '@/lib/nav';
import { RECEIPT_ORDER, RECEIPT_OVER, RECEIPT_STATUS } from '@/lib/status';
import type { Paged, ReceiptStatus, StallRef, SupplierOption } from '@/types';

// T03 Danh sách phiếu nhập hàng.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Nhập hàng' },
            { title: 'Phiếu nhập hàng', href: '/receipts' },
        ],
    },
});

type Row = {
    id: number;
    code: string;
    status: ReceiptStatus;
    stall: StallRef | null;
    receipt_date: string;
    note: string | null;
    lines_count: number;
    short_lines_count: number;
    /** Số dòng nhận dư còn chờ thương lái xử lý. */
    over_lines_count: number;
    /** Phiếu gốc, chỉ có ở phiếu lập cho phần nhận dư. */
    parent: { id: number; code: string } | null;
    suppliers: string[];
    created_by: string | null;
    received_at: string | null;
    received_on_behalf: boolean;
    bao_missing_count: number;
    bao_price_overdue: boolean;
    lots_count: number;
    bao_done_count: number;
    /** Chỉ có khi người xem có quyền giá vốn. */
    cost_done_count?: number;
    hub_profit?: number | null;
    /** Vựa đã nhận hàng và mọi lô đủ giá cho lái: xác nhận thanh toán được. */
    stall_payable: boolean;
    /** Tiền vựa phải trả: giá cho lái nhân số thực nhận, cộng mọi lô. Null khi chưa đủ giá. */
    stall_due_amount: number | null;
    stall_paid_at: string | null;
    stall_paid_by: string | null;
};

const props = defineProps<{
    receipts: Paged<Row>;
    counts: Record<ReceiptStatus, number>;
    over_count: number;
    suppliers: SupplierOption[];
    filters: {
        q: string | null;
        status: string | null;
        supplier_id: string | null;
        stall_id: string | null;
        from: string | null;
        to: string | null;
        overdue: boolean;
    };
}>();

const page = usePage();
const mayCreate = computed(() => canAct(page.props.auth, 'receipts'));
const seesCost = computed(() => page.props.auth.sees_cost === true);
// Xác nhận vựa đã thanh toán: chỉ thương lái, máy chủ kiểm lại.
const mayConfirmPaid = computed(() => page.props.auth.user?.is_owner === true);
const filters = useFilters(props.filters);
const action = useAction();

const total = computed(() =>
    Object.values(props.counts).reduce((sum, n) => sum + n, 0),
);

// Thẻ "Nhận dư hàng" đứng sau "Nhận thiếu hàng". Phiếu ở thẻ này vẫn nằm trong thẻ trạng thái của nó
// nên số đếm không cộng vào "Tất cả".
const tabs = computed(() => [
    { value: null, label: 'Tất cả', count: total.value },
    ...RECEIPT_ORDER.flatMap((status) => [
        {
            value: status as string,
            label: RECEIPT_STATUS[status].label,
            count: props.counts[status] ?? 0,
        },
        ...(status === 'short'
            ? [
                  {
                      value: RECEIPT_OVER.value,
                      label: RECEIPT_OVER.label,
                      count: props.over_count,
                  },
              ]
            : []),
    ]),
]);

const supplierOptions = computed(() =>
    props.suppliers.map((s) => ({ id: s.id, name: s.name, hint: s.code })),
);

const summary = computed(() => {
    const count = `${props.receipts.meta.total} phiếu`;
    const { from, to } = props.filters;

    if (from && to) {
        return from === to
            ? `${count} ngày ${date(from)}`
            : `${count} từ ${dayMonth(from)} đến ${date(to)}`;
    }

    if (from) {
        return `${count} từ ${date(from)}`;
    }

    return to ? `${count} đến ${date(to)}` : count;
});

/** Phiếu đã có lô (vựa đã nhận hàng) thì mới theo dõi giá. */
function isPricing(row: Row): boolean {
    return row.lots_count > 0 && row.status !== 'cancelled';
}

function supplierText(names: string[]): string {
    if (names.length === 0) {
        return '–';
    }

    return names.length === 1 ? names[0] : `${names[0]}, +${names.length - 1}`;
}

const DUE_TITLE = 'Tiền vựa cần trả: giá cho lái nhân số thực nhận';

function paidTitle(row: Row): string {
    return row.stall_paid_by
        ? `${row.stall_paid_by} xác nhận lúc ${dateTime(row.stall_paid_at)}`
        : `Xác nhận lúc ${dateTime(row.stall_paid_at)}`;
}

function paidDetails(row: Row) {
    return [
        {
            label: 'Phiếu',
            value: `${row.code}, ngày ${date(row.receipt_date)}`,
        },
        { label: 'Vựa', value: row.stall?.name ?? '–' },
        { label: 'Vựa cần trả', value: money(row.stall_due_amount) },
    ];
}

async function markPaid(row: Row) {
    const ok = await confirm({
        title: 'Xác nhận vựa đã thanh toán?',
        body: 'Đánh dấu vựa đã trả tiền lấy hàng của phiếu này. Chỉ đánh dấu, không đổi sổ nào.',
        icon: IconCheck,
        confirmText: 'Đã thanh toán',
        details: paidDetails(row),
    });

    if (ok) {
        action.run('post', `/receipts/${row.id}/stall-paid`);
    }
}

async function unmarkPaid(row: Row) {
    const ok = await confirm({
        title: 'Bỏ xác nhận thanh toán?',
        body: 'Phiếu quay về chưa thanh toán. Xác nhận lại được bất cứ lúc nào.',
        tone: 'yellow',
        icon: IconAlert,
        confirmText: 'Bỏ xác nhận',
        details: paidDetails(row),
    });

    if (ok) {
        action.run('delete', `/receipts/${row.id}/stall-paid`);
    }
}
</script>

<template>
    <Head title="Phiếu nhập hàng" />

    <PageHeader title="Phiếu nhập hàng" :description="summary" />

    <section class="crm-panel" style="--px: 10px; --py: 13px">
        <TabBar
            :tabs="tabs"
            :model-value="filters.state.status"
            @update:model-value="(value) => filters.set('status', value)"
        />

        <div
            data-tour="filters"
            class="flex flex-wrap items-end gap-4 px-5 py-4"
        >
            <FilterField label="Tìm phiếu" :max="260">
                <SearchInput
                    v-model="filters.state.q"
                    class="crm-input-lg"
                    placeholder="Mã phiếu"
                    @update:model-value="filters.applyLater()"
                />
            </FilterField>
            <FilterField label="Nhà cung cấp">
                <Combobox
                    class="[&>button]:h-9 [&>button]:px-3"
                    :model-value="
                        filters.state.supplier_id
                            ? Number(filters.state.supplier_id)
                            : null
                    "
                    :options="supplierOptions"
                    placeholder="Tất cả"
                    search-label="Tìm nhà cung cấp"
                    clearable
                    @update:model-value="
                        (id) =>
                            filters.set('supplier_id', id ? String(id) : null)
                    "
                />
            </FilterField>
            <FilterField label="Vựa" :basis="160" :max="200">
                <StallSelect
                    class="[&>button]:h-9 [&>button]:px-3"
                    :model-value="filters.state.stall_id"
                    @update:model-value="
                        (id) => filters.set('stall_id', id ? String(id) : null)
                    "
                />
            </FilterField>
            <FilterField label="Khoảng ngày">
                <DateRange
                    class="[&>button]:h-9 [&>button]:px-3"
                    :from="filters.state.from"
                    :to="filters.state.to"
                    @change="
                        (range) => {
                            filters.state.from = range.from;
                            filters.state.to = range.to;
                            filters.apply();
                        }
                    "
                />
            </FilterField>
            <label class="flex h-9 cursor-pointer items-center gap-2 text-ink">
                <input
                    type="checkbox"
                    :checked="filters.state.overdue"
                    @change="
                        filters.set(
                            'overdue',
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                Chỉ phiếu quá hạn giá cho lái
            </label>
        </div>

        <EmptyState
            v-if="receipts.data.length === 0"
            :filtered="filters.active.value"
            :icon="IconTruck"
            title="Chưa có phiếu nhập nào"
            description="Tạo phiếu nhập để gửi hàng cho vựa. Vựa nhận hàng trên ứng dụng thì tồn kho mới tăng."
            @reset="filters.reset()"
        >
            <Link
                v-if="mayCreate"
                href="/receipts/create"
                class="crm-btn crm-btn-primary"
            >
                <IconPlus />
                Tạo phiếu nhập
            </Link>
        </EmptyState>

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Mã phiếu</th>
                        <th>Ngày</th>
                        <th>Vựa</th>
                        <th>Nhà cung cấp</th>
                        <th>Trạng thái</th>
                        <th>Giá cho lái</th>
                        <th v-if="seesCost">Giá vốn</th>
                        <th v-if="seesCost" class="r whitespace-normal">
                            Lợi nhuận thương lái
                        </th>
                        <th>Thanh toán</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in receipts.data"
                        :key="row.id"
                        class="is-link"
                        @click="router.visit(`/receipts/${row.id}`)"
                    >
                        <td>
                            <Link
                                :href="`/receipts/${row.id}`"
                                class="crm-link"
                                @click.stop
                            >
                                {{ row.code }}
                            </Link>
                            <div
                                v-if="row.parent"
                                class="text-[13px] whitespace-normal text-ink-3"
                            >
                                Phần dư của
                                <span class="whitespace-nowrap">
                                    {{ row.parent.code }}
                                </span>
                            </div>
                        </td>
                        <td>{{ date(row.receipt_date) }}</td>
                        <td><StallCode :stall="row.stall" with-name /></td>
                        <td class="wrap" :title="row.suppliers.join(', ')">
                            <div class="min-w-28">
                                {{ supplierText(row.suppliers) }}
                            </div>
                        </td>
                        <td>
                            <span class="flex flex-wrap items-center gap-1.5">
                                <StatusBadge
                                    :tone="RECEIPT_STATUS[row.status].tone"
                                >
                                    {{ RECEIPT_STATUS[row.status].label }}
                                </StatusBadge>
                                <StatusBadge
                                    v-if="row.over_lines_count > 0"
                                    :tone="RECEIPT_OVER.tone"
                                >
                                    {{ RECEIPT_OVER.label }}
                                </StatusBadge>
                            </span>
                        </td>
                        <td>
                            <span
                                v-if="isPricing(row)"
                                class="flex flex-wrap items-center gap-x-2 gap-y-0.5"
                            >
                                {{ row.bao_done_count }}/{{ row.lots_count }}
                                <StatusBadge
                                    v-if="row.bao_price_overdue"
                                    tone="danger"
                                >
                                    Quá hạn
                                </StatusBadge>
                            </span>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td v-if="seesCost">
                            <template v-if="isPricing(row)">
                                {{ row.cost_done_count ?? 0 }}/{{
                                    row.lots_count
                                }}
                            </template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td v-if="seesCost" class="r">
                            <template v-if="isPricing(row)">
                                <StatusBadge
                                    v-if="
                                        row.hub_profit === null ||
                                        row.hub_profit === undefined
                                    "
                                    tone="amber"
                                >
                                    Thiếu giá
                                </StatusBadge>
                                <template v-else>
                                    {{ money(row.hub_profit) }}
                                </template>
                            </template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td>
                            <div
                                v-if="
                                    row.stall_payable &&
                                    !row.stall_paid_at &&
                                    mayConfirmPaid
                                "
                                class="flex items-center gap-2.5"
                            >
                                <span class="font-semibold" :title="DUE_TITLE">
                                    {{ money(row.stall_due_amount) }}
                                </span>
                                <button
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    :aria-label="`Xác nhận vựa đã thanh toán phiếu ${row.code}`"
                                    :disabled="action.busy.value"
                                    @click.stop="markPaid(row)"
                                >
                                    Xác nhận
                                </button>
                            </div>
                            <template
                                v-else-if="
                                    row.stall_payable || row.stall_paid_at
                                "
                            >
                                <div
                                    class="flex items-center gap-1.5 text-ink-3"
                                >
                                    <StatusBadge
                                        v-if="row.stall_paid_at"
                                        tone="ok"
                                        :title="paidTitle(row)"
                                    >
                                        Đã thanh toán
                                    </StatusBadge>
                                    <StatusBadge v-else tone="warn">
                                        Chưa thanh toán
                                    </StatusBadge>
                                    <button
                                        v-if="
                                            row.stall_paid_at && mayConfirmPaid
                                        "
                                        type="button"
                                        class="-my-1 rounded p-1 hover:text-ink"
                                        title="Bỏ xác nhận"
                                        :aria-label="`Bỏ xác nhận thanh toán phiếu ${row.code}`"
                                        :disabled="action.busy.value"
                                        @click.stop="unmarkPaid(row)"
                                    >
                                        <IconUndo class="size-3.5" />
                                    </button>
                                </div>
                                <div class="mt-0.5 flex items-center gap-1.5">
                                    <span
                                        class="font-semibold"
                                        :title="DUE_TITLE"
                                    >
                                        {{ money(row.stall_due_amount) }}
                                    </span>
                                    <span
                                        v-if="row.stall_paid_at"
                                        class="text-[13px] text-ink-3"
                                    >
                                        {{ date(row.stall_paid_at) }}
                                    </span>
                                </div>
                            </template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="receipts.data.length > 0"
            :meta="receipts.meta"
            unit="phiếu"
        />
    </section>
</template>
