<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import DateRange from '@/components/crm/DateRange.vue';
import DetailList from '@/components/crm/DetailList.vue';
import PayDialog from '@/components/crm/dialogs/PayDialog.vue';
import type { PayItem } from '@/components/crm/dialogs/PayDialog.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import Field from '@/components/crm/Field.vue';
import FilterField from '@/components/crm/FilterField.vue';
import Modal from '@/components/crm/Modal.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import TabBar from '@/components/crm/TabBar.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { useFilters, visitWith } from '@/composables/useFilters';
import { date, dayMonth, money } from '@/lib/format';
import { IconAlert, IconCheck, IconInfo, IconWallet } from '@/lib/icons';
import type { StallRef, SupplierOption } from '@/types';

// T14 Công nợ nhà cung cấp, cùng hộp H09 Đánh dấu đã trả và H10 Bỏ đánh dấu.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Công nợ' },
            { title: 'Nhà cung cấp', href: '/payables' },
        ],
    },
});

type Row = {
    receipt_id: number;
    receipt_code: string;
    stall_id: number;
    supplier_id: number;
    supplier_name: string;
    received_at: string | null;
    lines_count: number;
    status: 'paid' | 'waiting' | 'unpaid';
    /** Khoản đã trả thì là số thực trả, phần nhà cung cấp bớt nằm ở discount_amount. */
    amount: number | null;
    discount_amount: number;
    payment_id: number | null;
    paid_on: string | null;
    paid_method: 'cash' | 'transfer' | null;
    paid_method_label: string | null;
    paid_note: string | null;
    paid_by_name: string | null;
    stall: StallRef | null;
};

type TabKey = 'unpaid' | 'paid' | 'all';

const props = defineProps<{
    tab: TabKey;
    payables: Row[];
    summary: {
        unpaid_count: number;
        unpaid_amount: number;
        unpaid_suppliers: number;
        waiting_count: number;
        paid_count: number;
        paid_amount: number;
        discount_amount: number;
        paid_from: string | null;
        oldest: {
            days: number;
            receipt_code: string;
            supplier_name: string;
        } | null;
    };
    suppliers: SupplierOption[];
    today: string;
    can_pay: boolean;
    filters: {
        q: string | null;
        stall_id: string | null;
        supplier_id: string | null;
        from: string | null;
        to: string | null;
    };
}>();

const filters = useFilters(props.filters, { keep: ['tab'] });
const action = useAction();
const id = (row: Row) => `${row.receipt_id}:${row.supplier_id}`;

const stats = computed(() => [
    {
        label: 'Chưa trả',
        value: money(props.summary.unpaid_amount),
        sub: `${props.summary.unpaid_count} khoản, ${props.summary.unpaid_suppliers} nhà cung cấp`,
    },
    {
        label: 'Chờ đủ giá vốn',
        value: `${props.summary.waiting_count} khoản`,
        sub: 'chưa tính được số tiền',
    },
    {
        label: props.summary.paid_from
            ? `Đã trả từ ${dayMonth(props.summary.paid_from)}`
            : 'Đã trả',
        value: money(props.summary.paid_amount),
        sub:
            props.summary.discount_amount > 0
                ? `${props.summary.paid_count} khoản, được bớt ${money(props.summary.discount_amount)}`
                : `${props.summary.paid_count} khoản`,
    },
    {
        label: 'Khoản chưa trả lâu nhất',
        value: props.summary.oldest
            ? `${props.summary.oldest.days} ngày`
            : 'Không có',
        sub: props.summary.oldest
            ? `${props.summary.oldest.receipt_code}, ${props.summary.oldest.supplier_name}`
            : 'không còn khoản nào chưa trả',
    },
]);

// Bảng dài thì chia trang ngay trên trình duyệt, không tải lại.
const PER_PAGE = 12;
const pageNo = ref(1);
const meta = computed(() => ({
    current_page: pageNo.value,
    last_page: Math.max(1, Math.ceil(props.payables.length / PER_PAGE)),
    per_page: PER_PAGE,
    total: props.payables.length,
}));
const shown = computed(() =>
    props.payables.slice(
        (pageNo.value - 1) * PER_PAGE,
        pageNo.value * PER_PAGE,
    ),
);

// Chọn nhiều khoản để đánh dấu trong một lần.
const selected = ref<string[]>([]);
watch(
    () => props.payables,
    () => {
        selected.value = [];
        pageNo.value = 1;
    },
);

const canSelect = computed(() => props.tab !== 'paid' && props.can_pay);
const ready = computed(() => shown.value.filter((r) => r.status === 'unpaid'));
const chosen = computed(() =>
    props.payables.filter(
        (row) => row.status === 'unpaid' && selected.value.includes(id(row)),
    ),
);
const chosenTotal = computed(() =>
    chosen.value.reduce((sum, row) => sum + (row.amount ?? 0), 0),
);
const allPicked = computed(
    () =>
        ready.value.length > 0 &&
        ready.value.every((row) => selected.value.includes(id(row))),
);

function toggleAll(checked: boolean) {
    const ids = ready.value.map(id);

    selected.value = checked
        ? [...new Set([...selected.value, ...ids])]
        : selected.value.filter((key) => !ids.includes(key));
}

// H09
const paying = ref<PayItem[] | null>(null);

function openPay(rows: Row[]) {
    paying.value = rows.map((row) => ({
        receipt_id: row.receipt_id,
        supplier_id: row.supplier_id,
        receipt_code: row.receipt_code,
        supplier_name: row.supplier_name,
        amount: row.amount ?? 0,
    }));
}

// H10
const unmarking = ref<Row | null>(null);
const unmarkReason = ref('');

function openUnmark(row: Row) {
    action.clear();
    unmarkReason.value = '';
    unmarking.value = row;
}

function submitUnmark() {
    const row = unmarking.value;

    if (!row?.payment_id) {
        return;
    }

    action.run(
        'post',
        `/payables/${row.payment_id}/unmark`,
        { reason: unmarkReason.value.trim() },
        () => (unmarking.value = null),
    );
}
</script>

<template>
    <Head title="Công nợ nhà cung cấp" />

    <PageHeader
        title="Công nợ nhà cung cấp"
        :description="
            tab === 'paid'
                ? 'Các khoản đã đánh dấu trả. Muốn sửa giá vốn hoặc tính lại tiền theo số thực nhận thì bỏ đánh dấu trước; chỉ đổi tồn thì không cần.'
                : 'Mỗi khoản là toàn bộ dòng của một nhà cung cấp trên một phiếu. Nhà cung cấp bớt tiền thì sửa số thực trả lúc đánh dấu.'
        "
    />

    <StatStrip :items="stats" />

    <section class="crm-panel overflow-hidden" style="--px: 12px; --py: 11px">
        <TabBar
            :tabs="[
                {
                    value: 'unpaid' as TabKey,
                    label: 'Chưa trả',
                    count: summary.unpaid_count + summary.waiting_count,
                },
                {
                    value: 'paid' as TabKey,
                    label: 'Đã trả',
                    count: summary.paid_count,
                },
                {
                    value: 'all' as TabKey,
                    label: 'Tất cả',
                    count:
                        summary.unpaid_count +
                        summary.waiting_count +
                        summary.paid_count,
                },
            ]"
            :model-value="tab"
            @update:model-value="
                (value) => visitWith({ tab: value === 'unpaid' ? null : value })
            "
        />

        <div class="crm-filters">
            <FilterField label="Tìm phiếu">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Mã phiếu"
                    @update:model-value="filters.applyLater()"
                />
            </FilterField>
            <FilterField label="Nhà cung cấp" :basis="160" :max="200">
                <Combobox
                    :model-value="
                        filters.state.supplier_id
                            ? Number(filters.state.supplier_id)
                            : null
                    "
                    :options="
                        suppliers.map((s) => ({
                            id: s.id,
                            name: s.name,
                            hint: s.code,
                        }))
                    "
                    placeholder="Tất cả"
                    search-label="Tìm nhà cung cấp"
                    clearable
                    :panel-width="280"
                    @update:model-value="
                        (value) =>
                            filters.set(
                                'supplier_id',
                                value ? String(value) : null,
                            )
                    "
                />
            </FilterField>
            <FilterField label="Vựa" :basis="160" :max="200">
                <StallSelect
                    :model-value="filters.state.stall_id"
                    @update:model-value="
                        (value) =>
                            filters.set(
                                'stall_id',
                                value ? String(value) : null,
                            )
                    "
                />
            </FilterField>
            <FilterField
                :label="tab === 'paid' ? 'Ngày trả' : 'Ngày nhận'"
                :basis="160"
                :max="220"
            >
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
        </div>

        <div
            v-if="chosen.length > 0"
            class="flex flex-wrap items-center gap-3 border-t border-border bg-brand-tint px-5 py-2.5"
        >
            <span class="font-semibold text-ink">
                Đã chọn {{ chosen.length }} khoản, tổng
                {{ money(chosenTotal) }}
            </span>
            <button
                type="button"
                class="crm-btn crm-btn-primary crm-btn-sm"
                @click="openPay(chosen)"
            >
                <IconCheck />
                Đánh dấu đã trả
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-link crm-btn-sm"
                @click="selected = []"
            >
                Bỏ chọn
            </button>
        </div>

        <EmptyState
            v-if="payables.length === 0"
            :icon="IconWallet"
            :filtered="filters.active.value"
            :title="
                tab === 'paid'
                    ? 'Chưa có khoản nào được đánh dấu trả'
                    : tab === 'all'
                      ? 'Chưa có khoản phải trả nào'
                      : 'Không còn khoản nào chưa trả'
            "
            description="Khoản phải trả xuất hiện khi vựa nhận hàng từ phiếu nhập."
            @reset="filters.reset()"
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th v-if="canSelect" class="w-10">
                            <input
                                type="checkbox"
                                aria-label="Chọn mọi khoản chưa trả trên trang này"
                                :checked="allPicked"
                                :disabled="ready.length === 0"
                                @change="
                                    toggleAll(
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                        </th>
                        <th>Phiếu</th>
                        <th>Ngày nhận</th>
                        <th>Vựa</th>
                        <th>Nhà cung cấp</th>
                        <th class="r">Số dòng</th>
                        <th class="r">Số tiền</th>
                        <th v-if="tab !== 'paid'">Trạng thái</th>
                        <th v-if="tab !== 'unpaid'">Ngày trả</th>
                        <th v-if="tab !== 'unpaid'">Hình thức</th>
                        <template v-if="tab === 'paid'">
                            <th>Người đánh dấu</th>
                            <th>Ghi chú</th>
                        </template>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in shown"
                        :key="id(row)"
                        :class="{ 'is-picked': selected.includes(id(row)) }"
                    >
                        <td v-if="canSelect">
                            <input
                                v-if="row.status !== 'paid'"
                                v-model="selected"
                                type="checkbox"
                                :value="id(row)"
                                :disabled="row.status !== 'unpaid'"
                                :title="
                                    row.status === 'waiting'
                                        ? 'Khoản còn dòng thiếu giá vốn nên chưa đánh dấu trả được'
                                        : undefined
                                "
                                :aria-label="`Chọn khoản ${row.receipt_code}, ${row.supplier_name}`"
                            />
                        </td>
                        <td>
                            <Link
                                :href="`/receipts/${row.receipt_id}`"
                                class="crm-link"
                            >
                                {{ row.receipt_code }}
                            </Link>
                        </td>
                        <td>{{ date(row.received_at) }}</td>
                        <td><StallCode :stall="row.stall" with-name /></td>
                        <td>{{ row.supplier_name }}</td>
                        <td class="r">{{ row.lines_count }}</td>
                        <td class="r">
                            <span v-if="row.amount === null" class="text-ink-3">
                                Chưa tính được
                            </span>
                            <span v-else class="font-semibold">
                                {{ money(row.amount) }}
                            </span>
                            <div
                                v-if="row.discount_amount > 0"
                                class="text-xs text-ink-3"
                            >
                                được bớt {{ money(row.discount_amount) }}
                            </div>
                        </td>
                        <td v-if="tab !== 'paid'">
                            <span
                                class="inline-flex rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
                                :class="
                                    row.status === 'paid'
                                        ? 'bg-brand-soft text-brand-strong'
                                        : row.status === 'waiting'
                                          ? 'bg-caution-bg text-caution-fg'
                                          : 'bg-warn-bg text-warn-fg'
                                "
                            >
                                {{
                                    row.status === 'paid'
                                        ? 'Đã trả'
                                        : row.status === 'waiting'
                                          ? 'Chờ đủ giá vốn'
                                          : 'Chưa trả'
                                }}
                            </span>
                        </td>
                        <td v-if="tab !== 'unpaid'">
                            <template v-if="row.paid_on">
                                {{ date(row.paid_on) }}
                            </template>
                        </td>
                        <td v-if="tab !== 'unpaid'">
                            <span
                                v-if="row.paid_method"
                                class="inline-flex rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
                                :class="
                                    row.paid_method === 'transfer'
                                        ? 'bg-info-bg text-info-strong'
                                        : 'bg-idle-bg text-ink-2'
                                "
                            >
                                {{ row.paid_method_label }}
                            </span>
                        </td>
                        <template v-if="tab === 'paid'">
                            <td>{{ row.paid_by_name ?? '' }}</td>
                            <td class="wrap max-w-56">
                                {{ row.paid_note ?? '' }}
                            </td>
                        </template>
                        <td class="text-right whitespace-nowrap">
                            <template v-if="can_pay">
                                <button
                                    v-if="row.status === 'unpaid'"
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click="openPay([row])"
                                >
                                    Đánh dấu đã trả
                                </button>
                                <button
                                    v-else-if="row.status === 'paid'"
                                    type="button"
                                    class="crm-btn crm-btn-danger-outline crm-btn-sm"
                                    @click="openUnmark(row)"
                                >
                                    Bỏ đánh dấu
                                </button>
                                <Link
                                    v-else
                                    :href="`/receipts/${row.receipt_id}`"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                >
                                    Nhập giá vốn
                                </Link>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="payables.length > 0"
            :meta="meta"
            unit="khoản"
            local
            @page="(n) => (pageNo = n)"
        />
    </section>

    <!-- H09 Đánh dấu đã trả -->
    <PayDialog
        :open="paying !== null"
        :items="paying ?? []"
        :day="today"
        @close="paying = null"
        @done="paying = null"
    />

    <!-- H10 Bỏ đánh dấu đã trả -->
    <Modal
        :open="unmarking !== null"
        title="Bỏ đánh dấu đã trả"
        :width="500"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="unmarking = null"
    >
        <div v-if="unmarking" class="flex flex-col gap-3.5">
            <div
                v-if="action.errors.value.domain"
                class="crm-note crm-note-danger"
                role="alert"
            >
                <IconAlert />
                <span>{{ action.errors.value.domain }}</span>
            </div>
            <DetailList
                :rows="[
                    {
                        label: 'Khoản',
                        value: `${unmarking.receipt_code}, ${unmarking.supplier_name}`,
                    },
                    {
                        label: 'Số thực trả',
                        value: money(unmarking.amount),
                    },
                    ...(unmarking.discount_amount > 0
                        ? [
                              {
                                  label: 'Nhà cung cấp bớt',
                                  value: money(unmarking.discount_amount),
                              },
                          ]
                        : []),
                    {
                        label: 'Đã đánh dấu',
                        value: `${date(unmarking.paid_on)}, ${(unmarking.paid_method_label ?? 'tiền mặt').toLowerCase()}, bởi ${unmarking.paid_by_name ?? 'không rõ'}`,
                    },
                ]"
            />
            <Field
                label="Lý do"
                required
                :error="action.errors.value.reason"
                hint="Bắt buộc nhập để lưu vào nhật ký"
            >
                <textarea
                    v-model="unmarkReason"
                    v-focus
                    rows="3"
                    maxlength="500"
                    class="crm-input"
                    placeholder="Ví dụ: đánh dấu nhầm phiếu, chưa chuyển tiền"
                    :aria-invalid="
                        action.errors.value.reason ? 'true' : undefined
                    "
                />
            </Field>
            <div class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Khoản này quay về trạng thái chưa trả. Giá vốn và số thực
                    nhận của các lô liên quan sửa lại được.
                </span>
            </div>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="unmarking = null"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-danger"
                :disabled="action.busy.value || unmarkReason.trim().length < 2"
                @click="submitUnmark"
            >
                <Spinner v-if="action.busy.value" />
                Bỏ đánh dấu
            </button>
        </template>
    </Modal>
</template>
