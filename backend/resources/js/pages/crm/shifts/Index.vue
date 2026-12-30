<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import DateRange from '@/components/crm/DateRange.vue';
import Drawer from '@/components/crm/Drawer.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import FilterField from '@/components/crm/FilterField.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import type { Stat } from '@/components/crm/StatStrip.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { useFilters, visitWith } from '@/composables/useFilters';
import {
    date,
    dateTime,
    dayMonth,
    lower,
    money,
    number,
    qty,
    time,
} from '@/lib/format';
import { IconAlert, IconClock, IconPlus, IconTrash } from '@/lib/icons';
import { SLOT_OPTIONS } from '@/lib/shifts';
import type { Paged, ShiftRow, UnitQty } from '@/types';

// T10 Ca và chốt ca, cùng ngăn H11 Chốt ca thay vựa. Ca đã chốt chờ thương lái nhận tiền và xác nhận ở trang chi tiết ca.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Hoạt động của vựa' },
            { title: 'Ca và chốt ca', href: '/shifts' },
        ],
    },
});

type SheetLine = {
    lot_id: number;
    lot_code: string | null;
    product_name: string;
    base_unit: string;
    packaging_label: string | null;
    received_at: string | null;
    book_qty: number;
};

type UnpricedSale = {
    id: number;
    code: string;
    created_at: string;
    customer_label: string;
    lines: {
        id: number;
        product_name: string;
        unit_name: string;
        quantity: number;
    }[];
};

const props = defineProps<{
    shifts: Paged<ShiftRow>;
    summary: {
        open_count: number;
        open_by_label: { label: string; count: number }[];
        due: { stall: string | null; label: string }[];
        closed_today: {
            count: number;
            first: string | null;
            last: string | null;
            by_label: { label: string; count: number }[];
            shrink_qty: number;
            shrink_units: UnitQty[];
        };
        /** Ca đã chốt, chờ thương lái nhận tiền và xác nhận. */
        pending: { count: number; due_amount: number; oldest: string | null };
    };
    /** Giờ CRM bắt đầu báo vựa chưa chốt ca, lấy từ Cài đặt. */
    alert_time: string;
    /** Giờ báo ca sáng chưa chốt, trong ngày; chỉ dùng khi có vựa bán 2 ca. */
    morning_alert_time: string;
    /** Có vựa bán 2 ca mỗi ngày: hiện ô lọc loại ca. */
    two_shifts: boolean;
    closing: {
        shift: ShiftRow;
        lines: SheetLine[];
        /** Đơn còn món bán giá 0đ: nhập giá hết rồi mới chốt được. */
        unpriced_sales: UnpricedSale[];
        /** Khoản chi vựa đã lưu nháp trên app, null khi vựa chưa lưu. */
        expense_draft: ExpenseDraft | null;
    } | null;
    filters: {
        stall_id: string | null;
        status: string | null;
        slot: string | null;
        from: string | null;
        to: string | null;
    };
}>();

const filters = useFilters(props.filters, { keep: ['close'] });

const STATUS_OPTIONS = [
    { id: 'open', name: 'Đang mở' },
    { id: 'closed', name: 'Đã chốt' },
    { id: 'pending', name: 'Chờ xác nhận' },
    { id: 'confirmed', name: 'Đã xác nhận' },
];

/** "08/12 06:12", cách ghi thời điểm trong bảng của bộ mẫu. */
function stamp(value: string | null): string {
    return value ? `${dayMonth(value)} ${time(value)}` : '–';
}

/** "13 kg" hoặc "13 kg, 4 bó": hao hụt không cộng lẫn đơn vị. */
function shrinkText(units: UnitQty[] | undefined): string {
    return (units ?? []).map((u) => qty(u.qty, u.unit)).join(', ');
}

const stats = computed<Stat[]>(() => {
    const s = props.summary;
    const closed = s.closed_today;
    const dueLabels = new Set(s.due.map((d) => d.label));
    // Các vựa cùng thiếu một ca thì ghi tên ca ở tiêu đề, khác ca thì ghi kèm từng vựa.
    const dueLabel = dueLabels.size === 1 ? lower(s.due[0].label) : null;

    return [
        {
            label: 'Ca đang mở',
            value: `${s.open_count} ca`,
            sub:
                s.open_by_label
                    .map((d) => `${d.count} ${lower(d.label)}`)
                    .join(', ') || 'không có ca nào đang mở',
        },
        {
            label: dueLabel ? `Chưa chốt ${dueLabel}` : 'Chưa chốt ca',
            value: `${new Set(s.due.map((d) => d.stall)).size} vựa`,
            sub:
                s.due
                    .map((d) =>
                        dueLabel ? d.stall : `${d.stall} (${lower(d.label)})`,
                    )
                    .join(', ') || 'mọi ca tới hạn đều đã chốt',
            tone: s.due.length > 0 ? 'warn' : 'default',
        },
        {
            label: 'Đã chốt hôm nay',
            value: `${closed.count} ca`,
            sub: closed.first
                ? `sớm nhất ${time(closed.first)}, muộn nhất ${time(closed.last)}`
                : 'chưa có ca nào chốt',
        },
        {
            label:
                closed.by_label.length === 1
                    ? `Hao hụt ${lower(closed.by_label[0].label)}`
                    : 'Hao hụt chốt hôm nay',
            value: shrinkText(closed.shrink_units) || '0',
            sub:
                closed.by_label.length > 1
                    ? closed.by_label
                          .map((d) => `${d.count} ${lower(d.label)}`)
                          .join(', ')
                    : `ở ${closed.count} ca đã chốt`,
        },
        {
            label: 'Chờ xác nhận',
            value: `${s.pending.count} ca`,
            sub:
                s.pending.count > 0
                    ? `tiền phải nộp ${money(s.pending.due_amount)}${s.pending.oldest ? `, cũ nhất ${lower(s.pending.oldest)}` : ''}`
                    : 'mọi ca đã chốt đều đã xác nhận',
            tone: s.pending.count > 0 ? 'warn' : 'default',
        },
    ];
});

function tone(shift: ShiftRow) {
    if (shift.status === 'closed') {
        return shift.confirm_status === 'confirmed'
            ? ('ok' as const)
            : ('amber' as const);
    }

    return shift.is_due ? ('warn' as const) : ('info' as const);
}

function label(shift: ShiftRow): string {
    if (shift.status === 'closed') {
        return shift.confirm_status === 'confirmed'
            ? 'Đã xác nhận'
            : 'Chờ xác nhận';
    }

    return shift.is_due ? 'Chưa chốt' : 'Đang mở';
}

/** "thiếu 50.000đ" hoặc "thừa 50.000đ" khi tiền thực nhận khác tiền phải nộp. */
function diffText(diff: number | null): string {
    if (!diff) {
        return '';
    }

    return diff < 0 ? `thiếu ${money(-diff)}` : `thừa ${money(diff)}`;
}

// H11 Chốt ca thay
const action = useAction();
const mode = ref<'book' | 'count'>('book');
const counted = reactive<Record<number, { qty: number | null; note: string }>>(
    {},
);

// Các khoản vựa chi trong ca (vựa báo cho thương lái): ba khoản cố định và các khoản khác.
const FIXED = [
    { kind: 'loading', label: 'Bốc xếp' },
    { kind: 'freight', label: 'Cước xe' },
    { kind: 'wage', label: 'Lương' },
] as const;
type ExpenseDraft = {
    expenses: {
        kind: string;
        name: string;
        amount: number;
        note: string | null;
    }[];
    total: number;
    /** Ghi chú chốt ca vựa lưu cùng bản nháp; chốt thay thì giữ nguyên ghi chú này. */
    note: string | null;
    saved_at: string | null;
    saved_by: string | null;
};
type OtherExpense = {
    key: number;
    name: string;
    amount: number | null;
    note: string;
};
const fixed = reactive<Record<string, number | null>>({});
const others = ref<OtherExpense[]>([]);
let otherKey = 0;

function addOther() {
    others.value.push({ key: ++otherKey, name: '', amount: null, note: '' });
}

function removeOther(key: number) {
    others.value = others.value.filter((row) => row.key !== key);
}

function blank(row: OtherExpense): boolean {
    return (
        row.name.trim() === '' && !(row.amount ?? 0) && row.note.trim() === ''
    );
}

// Câu báo khoản chi đã điền sẵn từ bản nháp vựa lưu trên app: "... lưu nháp hôm nay 10:20, Trần Thị Mai."
const draftNote = computed(() => {
    const draft = props.closing?.expense_draft;

    if (!draft?.saved_at) {
        return null;
    }

    const by = draft.saved_by ? `, ${draft.saved_by}` : '';
    // Vựa có thể chỉ lưu nháp ghi chú, chưa có khoản chi nào.
    const what =
        draft.expenses.length > 0
            ? 'Đã điền sẵn khoản chi vựa lưu nháp'
            : 'Vựa lưu nháp';

    return `${what} ${dateTime(draft.saved_at).toLowerCase()}${by}.`;
});

const expensesTotal = computed(
    () =>
        FIXED.reduce((sum, f) => sum + (fixed[f.kind] ?? 0), 0) +
        others.value.reduce(
            (sum, row) => sum + (blank(row) ? 0 : (row.amount ?? 0)),
            0,
        ),
);

const expenses = computed(() => [
    ...FIXED.filter((f) => (fixed[f.kind] ?? 0) > 0).map((f) => ({
        kind: f.kind,
        amount: fixed[f.kind] ?? 0,
    })),
    ...others.value
        .filter((row) => !blank(row))
        .map((row) => ({
            kind: 'other',
            name: row.name.trim(),
            amount: row.amount ?? 0,
            note: row.note.trim() || null,
        })),
]);

watch(
    () => props.closing,
    (closing) => {
        action.clear();
        mode.value = 'book';

        for (const key of Object.keys(counted)) {
            delete counted[Number(key)];
        }

        for (const line of closing?.lines ?? []) {
            counted[line.lot_id] = { qty: line.book_qty, note: '' };
        }

        // Vựa đã lưu nháp khoản chi trên app thì điền sẵn, thương lái sửa được trước khi chốt.
        const draft = closing?.expense_draft?.expenses ?? [];

        for (const f of FIXED) {
            fixed[f.kind] =
                draft.find((row) => row.kind === f.kind)?.amount ?? null;
        }

        others.value = draft
            .filter((row) => row.kind === 'other')
            .map((row) => ({
                key: ++otherKey,
                name: row.name,
                amount: row.amount || null,
                note: row.note ?? '',
            }));
    },
    { immediate: true },
);

function shrink(line: SheetLine): number {
    const row = counted[line.lot_id];
    const value =
        row?.qty === null || row?.qty === undefined
            ? line.book_qty
            : Number(row.qty);

    return Math.max(Math.round((line.book_qty - value) * 1000) / 1000, 0);
}

const shrinkLines = computed(() =>
    mode.value === 'count'
        ? (props.closing?.lines ?? []).filter((line) => shrink(line) > 0)
        : [],
);

const problem = computed(() => {
    for (const row of others.value) {
        if (blank(row)) {
            continue;
        }

        if (row.name.trim() === '') {
            return 'Khoản chi khác phải có tên.';
        }

        if (!(row.amount ?? 0)) {
            return `${row.name.trim()}: nhập số tiền đã chi.`;
        }
    }

    if (mode.value !== 'count') {
        return null;
    }

    for (const line of props.closing?.lines ?? []) {
        const row = counted[line.lot_id];

        if (row && Number(row.qty) > line.book_qty) {
            return `${line.product_name}: tồn chốt không được lớn hơn tồn trên sổ.`;
        }

        if (shrink(line) > 0 && row.note.trim() === '') {
            return `${line.product_name}: lô có hao hụt phải có ghi chú.`;
        }
    }

    return null;
});

function submit() {
    const closing = props.closing;

    if (!closing) {
        return;
    }

    action.run(
        'post',
        `/shifts/${closing.shift.id}/close`,
        mode.value === 'book'
            ? { expenses: expenses.value }
            : {
                  lines: closing.lines.map((line) => ({
                      lot_id: line.lot_id,
                      book_qty: line.book_qty,
                      counted_qty: Math.max(line.book_qty - shrink(line), 0),
                      note: counted[line.lot_id].note.trim() || null,
                  })),
                  expenses: expenses.value,
              },
    );
}

function reloadSheet() {
    router.reload({ only: ['closing'] });
}
</script>

<template>
    <Head title="Ca và chốt ca" />

    <PageHeader
        title="Ca và chốt ca"
        :description="`Ca tự mở sau khi chốt ca trước. Vựa chốt vào buổi sáng; từ ${alert_time} CRM báo vựa chưa chốt.${two_shifts ? ` Vựa bán 2 ca chốt thêm ca sáng vào cuối buổi chiều, từ ${morning_alert_time} thì báo.` : ''} Ca đã chốt chờ thương lái nhận tiền và xác nhận.`"
    />

    <StatStrip :items="stats" />

    <section class="crm-panel" style="--px: 9px; --py: 11px">
        <div class="crm-filters">
            <FilterField label="Vựa" :basis="160" :max="200">
                <StallSelect
                    :model-value="filters.state.stall_id"
                    @update:model-value="
                        (id) => filters.set('stall_id', id ? String(id) : null)
                    "
                />
            </FilterField>
            <FilterField label="Trạng thái" :basis="160" :max="200">
                <Combobox
                    :model-value="filters.state.status"
                    :options="STATUS_OPTIONS"
                    placeholder="Tất cả"
                    search-label="Tìm trạng thái"
                    clearable
                    @update:model-value="
                        (value) => filters.set('status', value)
                    "
                />
            </FilterField>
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
                    @update:model-value="(value) => filters.set('slot', value)"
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
        </div>

        <EmptyState
            v-if="shifts.data.length === 0"
            :filtered="filters.active.value"
            :icon="IconClock"
            title="Chưa có ca nào"
            description="Ca đầu tiên tự mở khi vựa được tạo."
            @reset="filters.reset()"
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Ca</th>
                        <th>Vựa</th>
                        <th>Trạng thái</th>
                        <th>Mở lúc</th>
                        <th>Chốt lúc</th>
                        <th>Người chốt</th>
                        <th class="r">Số đơn</th>
                        <th class="r">Doanh thu</th>
                        <th class="r">Vựa chi</th>
                        <th class="r">Tiền nộp</th>
                        <th class="r">Hao hụt</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="shift in shifts.data"
                        :key="shift.id"
                        class="is-link"
                        :class="{ '!bg-warn-row': shift.is_due }"
                        @click="router.visit(`/shifts/${shift.id}`)"
                    >
                        <td>
                            <Link
                                :href="`/shifts/${shift.id}`"
                                class="crm-link"
                                @click.stop
                            >
                                {{ shift.short_label }}
                            </Link>
                        </td>
                        <td><StallCode :stall="shift.stall" with-name /></td>
                        <td>
                            <StatusBadge
                                :tone="tone(shift)"
                                dot
                                class="font-semibold"
                            >
                                {{ label(shift) }}
                            </StatusBadge>
                        </td>
                        <td>{{ stamp(shift.opened_at) }}</td>
                        <td>
                            <template v-if="shift.closed_at">
                                {{ stamp(shift.closed_at) }}
                            </template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td>
                            <template v-if="shift.closed_by">
                                {{ shift.closed_by }}
                            </template>
                            <span v-else class="text-ink-3">–</span>
                            <div
                                v-if="shift.close_note"
                                class="max-w-[200px] truncate text-xs text-ink-3"
                                :title="shift.close_note"
                                data-test="close-note"
                            >
                                {{ shift.close_note }}
                            </div>
                        </td>
                        <td class="r">{{ number(shift.orders_count) }}</td>
                        <td class="r">{{ money(shift.revenue) }}</td>
                        <td class="r">
                            <template
                                v-if="
                                    shift.status === 'closed' &&
                                    shift.expenses_total > 0
                                "
                            >
                                {{ money(shift.expenses_total) }}
                            </template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td class="r">
                            <template
                                v-if="shift.confirm_status === 'confirmed'"
                            >
                                {{ money(shift.received_amount) }}
                                <div
                                    v-if="shift.confirm_diff"
                                    class="text-xs font-medium text-danger-fg"
                                >
                                    {{ diffText(shift.confirm_diff) }}
                                </div>
                            </template>
                            <template v-else-if="shift.status === 'closed'">
                                {{ money(shift.due_amount) }}
                            </template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td class="r">
                            <template
                                v-if="
                                    shift.status === 'closed' &&
                                    (shift.shrink_qty ?? 0) > 0
                                "
                            >
                                {{
                                    shrinkText(shift.shrink_units) ||
                                    qty(shift.shrink_qty)
                                }}
                            </template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td>
                            <button
                                v-if="shift.can_close"
                                type="button"
                                class="crm-btn crm-btn-secondary crm-btn-sm"
                                @click.stop="
                                    visitWith({ close: shift.id }, ['closing'])
                                "
                            >
                                Chốt thay
                            </button>
                            <button
                                v-else-if="shift.can_confirm"
                                type="button"
                                class="crm-btn crm-btn-secondary crm-btn-sm"
                                @click.stop="
                                    router.visit(
                                        `/shifts/${shift.id}?confirm=1`,
                                    )
                                "
                            >
                                Xác nhận
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="shifts.data.length > 0"
            :meta="shifts.meta"
            unit="ca"
        />
    </section>

    <!-- H11 Chốt ca thay -->
    <Drawer
        :open="closing !== null"
        :title="
            closing
                ? `Chốt ca thay ${closing.shift.stall?.name ?? 'vựa'}`
                : 'Chốt ca thay'
        "
        :description="
            closing
                ? `${closing.shift.label}, mở lúc ${date(closing.shift.opened_at)} ${time(closing.shift.opened_at)}, ${number(closing.shift.orders_count)} đơn, ${closing.lines.length} lô còn hàng`
                : undefined
        "
        :width="800"
        :busy="action.busy.value"
        @close="visitWith({ close: null }, ['closing'])"
    >
        <template v-if="closing">
            <div
                v-if="action.message.value"
                class="crm-note crm-note-danger"
                role="alert"
            >
                <IconAlert />
                <span class="flex-1">{{ action.message.value }}</span>
                <button
                    type="button"
                    class="flex-none font-medium underline"
                    @click="reloadSheet"
                >
                    Tải lại số trên sổ
                </button>
            </div>
            <div v-if="!closing.shift.can_close" class="crm-note crm-note-warn">
                <IconAlert />
                <span>Ca này chưa tới lúc chốt hoặc đã được chốt.</span>
            </div>
            <div
                v-if="closing.unpriced_sales.length > 0"
                class="crm-note crm-note-warn"
            >
                <IconAlert />
                <div class="min-w-0 flex-1">
                    Còn {{ closing.unpriced_sales.length }} đơn chưa chốt giá.
                    Mở từng đơn, bấm Sửa đơn để nhập giá rồi mới chốt ca được.
                    <ul class="mt-1.5 flex flex-col gap-1">
                        <li
                            v-for="item in closing.unpriced_sales"
                            :key="item.id"
                        >
                            <Link
                                :href="`/sales?sale=${item.id}&shift_id=${closing.shift.id}`"
                                class="font-semibold underline"
                            >
                                {{ item.code }}
                            </Link>
                            {{ item.customer_label }}:
                            {{
                                item.lines
                                    .map(
                                        (line) =>
                                            `${line.product_name} ${qty(line.quantity, line.unit_name)}`,
                                    )
                                    .join(', ')
                            }}
                        </li>
                    </ul>
                </div>
            </div>

            <div role="radiogroup" class="flex flex-col gap-0.5">
                <label class="flex h-[34px] cursor-pointer items-center gap-2">
                    <input
                        v-model="mode"
                        type="radio"
                        name="cachchot"
                        value="book"
                    />
                    Lấy tồn trên sổ làm tồn chốt, không ghi hao hụt
                </label>
                <label class="flex h-[34px] cursor-pointer items-center gap-2">
                    <input
                        v-model="mode"
                        type="radio"
                        name="cachchot"
                        value="count"
                    />
                    Nhập tồn đếm thực tế của từng lô để ghi hao hụt
                </label>
            </div>

            <div class="-mx-5 overflow-x-auto" style="--px: 10px; --py: 9px">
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
                            v-for="line in closing.lines"
                            :key="line.lot_id"
                            :class="{
                                '!bg-warn-row':
                                    mode === 'count' && shrink(line) > 0,
                            }"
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
                                {{ qty(line.book_qty, line.base_unit) }}
                            </td>
                            <td class="r">
                                <span
                                    v-if="
                                        mode === 'count' && counted[line.lot_id]
                                    "
                                    class="inline-flex items-center gap-1"
                                >
                                    <input
                                        v-model.number="
                                            counted[line.lot_id].qty
                                        "
                                        type="number"
                                        min="0"
                                        step="0.001"
                                        :max="line.book_qty"
                                        class="crm-input h-8 w-[76px] px-2"
                                        :class="{
                                            '!border-warn-strong':
                                                shrink(line) > 0,
                                        }"
                                        :aria-label="`Tồn chốt của ${line.product_name}`"
                                    />
                                    {{ line.base_unit }}
                                </span>
                                <template v-else>
                                    {{ qty(line.book_qty, line.base_unit) }}
                                </template>
                            </td>
                            <td class="r">
                                <span
                                    v-if="mode === 'count' && shrink(line) > 0"
                                    class="font-medium text-danger-fg"
                                >
                                    {{ qty(shrink(line), line.base_unit) }}
                                </span>
                                <span v-else class="text-ink-3">0</span>
                            </td>
                            <td>
                                <input
                                    v-if="
                                        mode === 'count' && counted[line.lot_id]
                                    "
                                    v-model="counted[line.lot_id].note"
                                    type="text"
                                    maxlength="500"
                                    class="crm-input w-[170px]"
                                    placeholder="Chỉ cần khi có hao hụt"
                                    :aria-invalid="
                                        shrink(line) > 0 &&
                                        counted[line.lot_id].note.trim() === ''
                                            ? 'true'
                                            : undefined
                                    "
                                />
                            </td>
                        </tr>
                        <tr v-if="closing.lines.length === 0">
                            <td colspan="6" class="text-center text-ink-3">
                                Vựa không còn lô nào có hàng.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="text-[12.5px] text-ink-3">
                Có {{ closing.lines.length }} lô còn hàng.
                <template v-if="mode === 'count'">
                    Lô không sửa thì tồn chốt bằng tồn trên sổ. Đang ghi hao hụt
                    ở {{ shrinkLines.length }} lô.
                </template>
            </div>

            <div class="flex flex-col gap-2.5" data-section="expenses">
                <div class="flex flex-wrap items-baseline gap-2">
                    <h3 class="text-[14px] font-semibold">Chi trong ca</h3>
                    <span class="text-xs text-ink-3">
                        các khoản vựa báo đã chi từ tiền thu được; khoản nào
                        không chi thì để trống
                    </span>
                </div>
                <div
                    v-if="draftNote"
                    class="crm-note"
                    data-test="expense-draft"
                >
                    {{ draftNote }}
                    <template v-if="closing.expense_draft?.note">
                        Ghi chú của vựa: {{ closing.expense_draft.note }}
                    </template>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label
                        v-for="f in FIXED"
                        :key="f.kind"
                        class="flex flex-col gap-1"
                    >
                        <span class="text-[13px] text-ink-3">
                            {{ f.label }}
                        </span>
                        <MoneyInput
                            v-model="fixed[f.kind]"
                            :aria-label="f.label"
                        />
                    </label>
                </div>
                <div
                    v-for="row in others"
                    :key="row.key"
                    class="flex items-center gap-2"
                >
                    <input
                        v-model="row.name"
                        type="text"
                        maxlength="100"
                        class="crm-input min-w-0 flex-[3_1_0]"
                        placeholder="Tên khoản chi"
                        aria-label="Tên khoản chi"
                        :aria-invalid="
                            !blank(row) && row.name.trim() === ''
                                ? 'true'
                                : undefined
                        "
                    />
                    <MoneyInput
                        v-model="row.amount"
                        class="w-[150px] flex-none"
                        :invalid="!blank(row) && !(row.amount ?? 0)"
                        aria-label="Số tiền đã chi"
                    />
                    <input
                        v-model="row.note"
                        type="text"
                        maxlength="500"
                        class="crm-input min-w-0 flex-[4_1_0]"
                        placeholder="Ghi chú (không bắt buộc)"
                        aria-label="Ghi chú khoản chi"
                    />
                    <button
                        type="button"
                        class="flex size-8 flex-none items-center justify-center rounded-lg text-ink-4 hover:bg-danger-bg hover:text-danger-fg"
                        title="Bỏ khoản chi này"
                        aria-label="Bỏ khoản chi này"
                        @click="removeOther(row.key)"
                    >
                        <IconTrash />
                    </button>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button
                        type="button"
                        class="crm-btn crm-btn-secondary crm-btn-sm"
                        @click="addOther"
                    >
                        <IconPlus />
                        Thêm khoản chi khác
                    </button>
                    <span class="text-[13px]">
                        Tổng chi
                        <b>{{ money(expensesTotal) }}</b>, tiền phải nộp
                        <b>{{
                            money(
                                (closing.shift.collected ?? 0) - expensesTotal,
                            )
                        }}</b>
                    </span>
                </div>
            </div>

            <div v-if="problem" class="crm-note crm-note-danger" role="alert">
                <IconAlert />
                <span>{{ problem }}</span>
            </div>
            <div class="crm-note crm-note-warn">
                <IconAlert />
                <span>
                    Hao hụt không vượt quá tồn trên sổ và lô có hao hụt phải có
                    ghi chú. Sau khi chốt, vựa không sửa được đơn, lần thu nợ và
                    các khoản chi của ca này; ca kế tiếp tự mở.
                </span>
            </div>
        </template>

        <template v-if="closing" #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="visitWith({ close: null }, ['closing'])"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="
                    action.busy.value ||
                    !closing.shift.can_close ||
                    closing.unpriced_sales.length > 0 ||
                    problem !== null
                "
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Chốt ca
            </button>
        </template>
    </Drawer>
</template>
