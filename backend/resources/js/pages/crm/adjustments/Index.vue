<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import DateRange from '@/components/crm/DateRange.vue';
import DetailList from '@/components/crm/DetailList.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import Field from '@/components/crm/Field.vue';
import FilterField from '@/components/crm/FilterField.vue';
import Modal from '@/components/crm/Modal.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import Segmented from '@/components/crm/Segmented.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { consumeNewFlag, useFilters } from '@/composables/useFilters';
import { date, dayMonth, money, qty, signed, time } from '@/lib/format';
import { IconAlert, IconInfo, IconPlus, IconSliders } from '@/lib/icons';
import type { Paged, StallRef } from '@/types';

// T07 Điều chỉnh tồn và hộp H05 Tạo điều chỉnh tồn.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Kho' },
            { title: 'Điều chỉnh tồn', href: '/adjustments' },
        ],
    },
});

/** supplier: sửa số thực nhận nên tính lại tiền nhà cung cấp; stock: chỉ đổi tồn. */
type Mode = 'supplier' | 'stock';

type Row = {
    id: number;
    stall: StallRef | null;
    lot_id: number;
    lot_code: string | null;
    product_name: string | null;
    base_unit: string | null;
    packaging_label: string | null;
    unit_name: string | null;
    unit_base_qty: number | null;
    receipt_id: number | null;
    receipt_code: string | null;
    before_qty: number;
    delta_qty: number;
    after_qty: number;
    mode: Mode;
    mode_label: string;
    note: string | null;
    user: string | null;
    created_at: string;
};

type LotOption = {
    id: number;
    code: string | null;
    stall: StallRef | null;
    product_name: string;
    packaging_label: string;
    unit_name: string;
    receipt_code: string | null;
    receipt_completed: boolean;
    supplier_name: string | null;
    /** Khoản nhà cung cấp đã đánh dấu trả: chỉ đổi được tồn. */
    payable_paid: boolean;
    received_at: string | null;
    remaining_units: number;
    net_received_units: number;
    /** Chỉ có khi người xem có quyền giá vốn. */
    cost_price?: number | null;
    bao_price?: number | null;
};

const props = defineProps<{
    adjustments: Paged<Row>;
    lots?: LotOption[];
    can_create: boolean;
    filters: {
        q: string | null;
        stall_id: string | null;
        direction: string | null;
        from: string | null;
        to: string | null;
    };
}>();

const filters = useFilters(props.filters);

/** Đổi số theo đơn vị gốc sang số theo quy cách của lô để dễ đối chiếu với phiếu. */
function units(row: Row, value: number): number {
    return row.unit_base_qty && row.unit_base_qty > 0
        ? Math.round((value / row.unit_base_qty) * 1000) / 1000
        : value;
}

// H05 Tạo điều chỉnh tồn
const action = useAction();
const open = ref(false);
const loadingLots = ref(false);
const form = ref({
    stall_id: null as number | null,
    lot_id: null as number | null,
    direction: 'down' as 'down' | 'up',
    amount: null as number | null,
    mode: 'supplier' as Mode,
    note: '',
});

const lotOptions = computed(() =>
    (props.lots ?? [])
        .filter(
            (lot) =>
                form.value.stall_id === null ||
                lot.stall?.id === form.value.stall_id,
        )
        .map((lot) => ({
            id: lot.id,
            name: `${lot.code ?? `Lô ${lot.id}`}, ${lot.product_name}, ${lot.packaging_label}`,
            hint: `${lot.stall?.name ?? ''}, còn ${qty(lot.remaining_units, lot.unit_name)}, nhận ${dayMonth(lot.received_at)}`,
        })),
);

const picked = computed(
    () =>
        (props.lots ?? []).find((lot) => lot.id === form.value.lot_id) ?? null,
);

const delta = computed(() => {
    const amount = Number(form.value.amount) || 0;

    return form.value.direction === 'down' ? -amount : amount;
});

const after = computed(() =>
    picked.value
        ? Math.round((picked.value.remaining_units + delta.value) * 1000) / 1000
        : null,
);

const mode = computed<Mode>(() =>
    picked.value?.payable_paid ? 'stock' : form.value.mode,
);

const supplier = computed(() => picked.value?.supplier_name ?? 'nhà cung cấp');
const up = computed(() => form.value.direction === 'up');

/** Tiền của lô đổi bao nhiêu khi số thực nhận đổi, tính như máy chủ: làm tròn trên cả lô. */
function moneyChange(price: number | null | undefined): number | null {
    const lot = picked.value;

    if (!lot || price === null || price === undefined) {
        return null;
    }

    const value = (units: number) => Math.round(units * price);

    return (
        value(lot.net_received_units + delta.value) -
        value(lot.net_received_units)
    );
}

const payableChange = computed(() => moneyChange(picked.value?.cost_price));
const profitChange = computed(() => {
    const bao = moneyChange(picked.value?.bao_price);

    return bao === null || payableChange.value === null
        ? null
        : bao - payableChange.value;
});

/** "giảm 500.000đ", "tăng 80.000đ", "không đổi"; thiếu giá thì nói rõ là chưa tính được. */
function changeText(value: number | null, missing: string): string {
    if (mode.value === 'stock' || value === 0) {
        return 'không đổi';
    }

    return value === null
        ? missing
        : `${value > 0 ? 'tăng' : 'giảm'} ${money(Math.abs(value))}`;
}

/** Số nào đổi khi lưu, hiện ngay trong hộp và nhắc lại ở hộp xác nhận. Người không có quyền giá vốn thì không có tiền. */
const effects = computed(() => {
    const lot = picked.value;

    if (!lot || !delta.value || lot.cost_price === undefined) {
        return [];
    }

    return [
        {
            label: lot.payable_paid
                ? `Tiền đã trả ${supplier.value}`
                : `Phải trả ${supplier.value}`,
            value: changeText(payableChange.value, 'lô chưa có giá vốn'),
        },
        {
            label: 'Lợi nhuận thương lái',
            value: changeText(profitChange.value, 'lô chưa đủ giá'),
        },
    ];
});

/** Tồn có thể nhiều hơn số thực nhận do các lần chỉ đổi tồn; số thực nhận thì không giảm xuống dưới 0. */
const aboveReceived = computed(
    () =>
        mode.value === 'supplier' &&
        picked.value !== null &&
        picked.value.net_received_units + delta.value < 0,
);

function openCreate(lotId: number | null = null) {
    action.clear();
    form.value = {
        stall_id: props.filters.stall_id
            ? Number(props.filters.stall_id)
            : null,
        lot_id: lotId,
        direction: 'down',
        amount: null,
        mode: 'supplier',
        note: '',
    };
    open.value = true;

    if (props.lots === undefined) {
        loadingLots.value = true;
        router.reload({
            only: ['lots'],
            onFinish: () => (loadingLots.value = false),
        });
    }
}

onMounted(() => {
    const lotId = Number(
        new URLSearchParams(window.location.search).get('lot_id'),
    );

    if (consumeNewFlag() && props.can_create) {
        openCreate(lotId > 0 ? lotId : null);
    }
});

async function submit() {
    const lot = picked.value;

    if (!lot || after.value === null) {
        return;
    }

    // X07
    const ok = await confirm({
        title: 'Lưu điều chỉnh tồn?',
        body:
            mode.value === 'stock'
                ? 'Chỉ đổi tồn: tiền nhà cung cấp và lợi nhuận thương lái giữ nguyên. Không xóa được, muốn sửa phải tạo một điều chỉnh ngược lại.'
                : 'Số thực nhận đổi theo nên tiền phải trả nhà cung cấp và lợi nhuận thương lái tính lại. Không xóa được, muốn sửa phải tạo một điều chỉnh ngược lại.',
        tone: 'yellow',
        confirmText: 'Lưu điều chỉnh',
        details: [
            {
                label: 'Lô',
                value: `${lot.code ?? `Lô ${lot.id}`}, ${lot.product_name}, ${lot.stall?.name ?? ''}`,
            },
            ...effects.value,
        ],
        before: qty(lot.remaining_units, lot.unit_name),
        after: qty(after.value, lot.unit_name),
        beforeLabel: 'Tồn trên sổ',
        afterLabel: 'Tồn sau điều chỉnh',
    });

    if (ok) {
        action.run(
            'post',
            '/adjustments',
            {
                lot_id: lot.id,
                delta: delta.value,
                mode: mode.value,
                note: form.value.note.trim(),
            },
            () => {
                open.value = false;
                router.reload({ only: ['lots'] });
            },
        );
    }
}
</script>

<template>
    <Head title="Điều chỉnh tồn" />

    <PageHeader
        title="Điều chỉnh tồn"
        description="Chỉ thương lái điều chỉnh, kể cả lô của phiếu đã hoàn tất. Mỗi lần chọn tính lại tiền nhà cung cấp hoặc chỉ đổi tồn."
    >
        <button
            v-if="can_create"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openCreate()"
        >
            <IconPlus />
            Tạo điều chỉnh
        </button>
    </PageHeader>

    <section class="crm-panel" style="--px: 14px; --py: 11px">
        <div class="crm-filters">
            <FilterField label="Tìm lô">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Mã lô hoặc sản phẩm"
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
            <FilterField label="Hướng" :basis="170" :max="200">
                <div class="flex">
                    <Segmented
                        :options="[
                            { value: null, label: 'Tất cả' },
                            { value: 'down', label: 'Giảm' },
                            { value: 'up', label: 'Tăng' },
                        ]"
                        :model-value="filters.state.direction"
                        @update:model-value="
                            (value) => filters.set('direction', value)
                        "
                    />
                </div>
            </FilterField>
        </div>

        <EmptyState
            v-if="adjustments.data.length === 0"
            :filtered="filters.active.value"
            :icon="IconSliders"
            title="Chưa có lần điều chỉnh nào"
            description="Điều chỉnh dùng khi số trên sổ của một lô sai so với thực tế, ví dụ vựa đếm nhầm lúc nhận hàng."
            @reset="filters.reset()"
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Vựa</th>
                        <th>Lô</th>
                        <th>Sản phẩm</th>
                        <th class="r">Trước</th>
                        <th class="r">Chênh</th>
                        <th class="r">Sau</th>
                        <th>Ghi chú</th>
                        <th>Người làm</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in adjustments.data" :key="row.id">
                        <td>
                            {{ date(row.created_at) }}
                            {{ time(row.created_at) }}
                        </td>
                        <td><StallCode :stall="row.stall" with-name /></td>
                        <td>
                            <Link
                                :href="`/stock?lot=${row.lot_id}`"
                                class="crm-link"
                                :title="row.receipt_code ?? undefined"
                            >
                                {{ row.lot_code ?? `Lô ${row.lot_id}` }}
                            </Link>
                        </td>
                        <td>
                            <span class="font-medium">
                                {{ row.product_name }}
                            </span>
                            <br />
                            <span class="text-xs text-ink-3">
                                {{ row.packaging_label }}
                            </span>
                        </td>
                        <td class="r">{{ qty(units(row, row.before_qty)) }}</td>
                        <td
                            class="r font-medium"
                            :class="
                                row.delta_qty < 0
                                    ? 'text-danger-fg'
                                    : 'text-brand-strong'
                            "
                        >
                            {{
                                signed(units(row, row.delta_qty)).replace(
                                    '-',
                                    '−',
                                )
                            }}
                        </td>
                        <td class="r">
                            {{ qty(units(row, row.after_qty)) }}
                        </td>
                        <td class="wrap max-w-80">
                            {{ row.note }}
                            <div class="text-xs text-ink-3">
                                {{ row.mode_label }}
                            </div>
                        </td>
                        <td>{{ row.user ?? '–' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="adjustments.data.length > 0"
            :meta="adjustments.meta"
            unit="lần điều chỉnh"
        />
    </section>

    <!-- H05 Tạo điều chỉnh tồn -->
    <Modal
        :open="open"
        title="Tạo điều chỉnh tồn"
        :width="560"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="open = false"
    >
        <div
            v-if="action.errors.value.domain"
            class="crm-note crm-note-danger"
            role="alert"
        >
            <IconAlert />
            <span>{{ action.errors.value.domain }}</span>
        </div>

        <div class="flex flex-wrap gap-3.5">
            <Field class="flex-[1_1_160px]" label="Vựa" required>
                <StallSelect
                    v-model="form.stall_id"
                    all-label="Tất cả vựa"
                    :disabled="!!filters.state.stall_id"
                    @update:model-value="form.lot_id = null"
                />
            </Field>
            <Field
                class="flex-[1_1_260px]"
                label="Lô"
                required
                :error="action.errors.value.lot_id"
                :hint="
                    loadingLots
                        ? 'Đang tải danh sách lô'
                        : 'Gõ mã lô hoặc tên sản phẩm để tìm'
                "
            >
                <Combobox
                    v-model="form.lot_id"
                    :options="lotOptions"
                    placeholder="Chọn lô"
                    search-label="Tìm mã lô hoặc sản phẩm"
                    :panel-width="420"
                    :disabled="loadingLots"
                    :invalid="!!action.errors.value.lot_id"
                />
            </Field>
        </div>

        <DetailList
            v-if="picked"
            :rows="[
                {
                    label: 'Tồn trên sổ',
                    value: qty(picked.remaining_units, picked.unit_name),
                },
                {
                    label: 'Thuộc phiếu',
                    value: picked.receipt_code
                        ? `${picked.receipt_code}, ${picked.receipt_completed ? 'đã hoàn tất' : 'chưa hoàn tất'}`
                        : 'Không có phiếu',
                },
                {
                    label: 'Nhà cung cấp',
                    value: `${picked.supplier_name ?? 'Không có'}, ${picked.payable_paid ? 'đã trả tiền' : 'chưa trả tiền'}`,
                },
            ]"
        />

        <div class="flex flex-wrap gap-3.5">
            <div class="crm-field flex-[1_1_170px]">
                <span>Hướng điều chỉnh</span>
                <div role="radiogroup" class="flex gap-4 font-normal text-ink">
                    <label
                        class="flex h-[34px] cursor-pointer items-center gap-2"
                    >
                        <input
                            v-model="form.direction"
                            type="radio"
                            name="huong"
                            value="down"
                        />
                        Giảm
                    </label>
                    <label
                        class="flex h-[34px] cursor-pointer items-center gap-2"
                    >
                        <input
                            v-model="form.direction"
                            type="radio"
                            name="huong"
                            value="up"
                        />
                        Tăng
                    </label>
                </div>
            </div>
            <Field
                class="flex-[1_1_120px]"
                label="Số lượng chênh"
                required
                :error="
                    aboveReceived
                        ? `Lô chỉ thực nhận ${qty(picked?.net_received_units, picked?.unit_name)}. Phần còn lại chọn Chỉ đổi tồn.`
                        : action.errors.value.delta
                "
            >
                <input
                    v-model.number="form.amount"
                    type="number"
                    min="0"
                    step="0.001"
                    inputmode="decimal"
                    class="crm-input"
                    :aria-invalid="
                        action.errors.value.delta ? 'true' : undefined
                    "
                />
            </Field>
            <div class="crm-field flex-[1_1_120px]">
                <span>Tồn sau điều chỉnh</span>
                <div
                    class="flex h-[34px] items-center text-base font-semibold"
                    :class="
                        after !== null && after < 0
                            ? 'text-danger-fg'
                            : 'text-ink'
                    "
                >
                    {{
                        picked && after !== null
                            ? qty(after, picked.unit_name)
                            : '–'
                    }}
                </div>
            </div>
        </div>

        <div v-if="picked && !picked.payable_paid" class="crm-field">
            <span id="cach-tinh">Cách tính</span>
            <div
                role="radiogroup"
                aria-labelledby="cach-tinh"
                class="flex flex-col gap-2 font-normal text-ink"
            >
                <label
                    v-for="option in [
                        {
                            value: 'supplier' as const,
                            title: up
                                ? 'Tăng tiền nhà cung cấp'
                                : 'Giảm tiền nhà cung cấp',
                            hint: `Số thực nhận sai: tiền phải trả ${supplier} và lợi nhuận thương lái tính lại theo số mới.`,
                        },
                        {
                            value: 'stock' as const,
                            title: 'Chỉ đổi tồn',
                            hint: `Tiền phải trả ${supplier} và lợi nhuận thương lái giữ nguyên.`,
                        },
                    ]"
                    :key="option.value"
                    class="flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2.5"
                    :class="
                        form.mode === option.value
                            ? 'border-brand bg-brand-soft'
                            : 'border-line'
                    "
                >
                    <input
                        v-model="form.mode"
                        type="radio"
                        name="cach-tinh"
                        class="mt-1"
                        :value="option.value"
                    />
                    <span class="flex min-w-0 flex-col">
                        <span class="font-medium">{{ option.title }}</span>
                        <span class="text-[12.5px] text-ink-3">
                            {{ option.hint }}
                        </span>
                    </span>
                </label>
            </div>
        </div>
        <div v-else-if="picked" class="crm-note crm-note-info">
            <IconInfo />
            <span>
                Đã trả tiền {{ supplier }} cho phiếu này nên chỉ đổi tồn. Tiền
                đã trả và lợi nhuận thương lái giữ nguyên.
            </span>
        </div>

        <DetailList v-if="effects.length > 0" :rows="effects" />

        <Field label="Ghi chú" required :error="action.errors.value.note">
            <textarea
                v-model="form.note"
                rows="3"
                maxlength="500"
                class="crm-input"
                placeholder="Ví dụ: đếm lại lúc nhận thấy thiếu 2 bịch so với phiếu"
                :aria-invalid="action.errors.value.note ? 'true' : undefined"
            />
        </Field>

        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="open = false"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="
                    action.busy.value ||
                    !picked ||
                    !form.amount ||
                    form.amount <= 0 ||
                    (after ?? 0) < 0 ||
                    aboveReceived ||
                    form.note.trim().length < 2
                "
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Lưu điều chỉnh
            </button>
        </template>
    </Modal>
</template>
