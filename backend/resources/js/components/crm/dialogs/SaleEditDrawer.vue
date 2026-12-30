<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import type { ComboOption } from '@/components/crm/Combobox.vue';
import DetailList from '@/components/crm/DetailList.vue';
import Drawer from '@/components/crm/Drawer.vue';
import Field from '@/components/crm/Field.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { fetchJson, useQuote } from '@/composables/useQuote';
import { dayMonth, lower, money, qty } from '@/lib/format';
import { IconAlert, IconInfo, IconTrash, IconUndo } from '@/lib/icons';
import type { SaleDetail, SaleLot, SaleOption } from '@/types';

// Thương lái sửa đơn khi ca còn mở: đổi số lượng, giá, bỏ món, thêm món. Cùng luật và phép tính với màn Sửa đơn
// của app vựa; tiền thu thêm hay trả lại khách tính vào ca đang mở của vựa.
const props = defineProps<{ open: boolean; sale: SaleDetail | null }>();

const emit = defineEmits<{ close: [] }>();

type Row = {
    key: number;
    /** Dòng đang có của đơn; món thêm mới thì null. */
    line: SaleDetail['lines'][number] | null;
    lot: SaleLot | null;
    /** Cách bán đang chọn của món thêm mới, theo vị trí trong `lot.sale_options`. */
    option: number;
    quantity: number | null;
    price: number | null;
    removed: boolean;
};

type Quote = {
    total_amount: number;
    debt_amount: number;
    cash_refund: number;
    debt_before: number | null;
    debt_after: number | null;
};

const action = useAction();
const quote = useQuote<Quote>();
const rows = ref<Row[]>([]);
const reason = ref('');
/** Bản của đơn lúc mở ngăn: đơn đổi sau đó thì phải tải lại, không lưu đè. */
const revision = ref(0);
const lots = ref<SaleLot[]>([]);
const lotsError = ref<string | null>(null);
const loadingLots = ref(false);
let nextKey = 0;

function reset() {
    const sale = props.sale;

    if (!sale) {
        return;
    }

    action.clear();
    quote.clear();
    revision.value = sale.revision;
    reason.value = '';
    rows.value = sale.lines.map((line) => ({
        key: ++nextKey,
        line,
        lot: null,
        option: 0,
        quantity: line.quantity,
        price: line.unit_price,
        removed: false,
    }));
    void loadLots();
}

async function loadLots() {
    if (!props.sale) {
        return;
    }

    loadingLots.value = true;
    const { data, error } = await fetchJson<{ data: SaleLot[] }>(
        `/sales/${props.sale.id}/lots`,
    );
    loadingLots.value = false;
    lots.value = data?.data ?? [];
    lotsError.value = error?.message ?? null;
}

watch(
    () => props.open,
    (open) => open && reset(),
    { immediate: true },
);

const lotOptions = computed<ComboOption[]>(() =>
    lots.value.map((lot) => ({
        id: lot.id,
        name: lot.product_name,
        hint: [
            lot.supplier_name,
            `lô ${dayMonth(lot.received_at)}`,
            `còn ${qty(lot.sale_options[0].max_quantity, lot.sale_options[0].unit_name)}`,
        ]
            .filter(Boolean)
            .join(', '),
    })),
);

function add(id: number | null) {
    const lot = lots.value.find((item) => item.id === id);

    if (lot) {
        const option = Math.max(
            lot.sale_options.findIndex((item) => item.is_default),
            0,
        );

        rows.value.push({
            key: ++nextKey,
            line: null,
            lot,
            option,
            quantity: 1,
            price: lot.sale_options[option].suggested_price,
            removed: false,
        });
    }
}

function setOption(row: Row, option: number | null) {
    if (row.lot && option !== null) {
        row.option = option;
        row.price = row.lot.sale_options[option].suggested_price;
    }
}

/** Món mới bỏ thì xóa hẳn; dòng đang có thì gạch đi, còn lấy lại được. */
function remove(row: Row) {
    if (row.line) {
        row.removed = true;
    } else {
        rows.value = rows.value.filter((item) => item !== row);
    }
}

const optionOf = (row: Row): SaleOption | null =>
    row.lot?.sale_options[row.option] ?? null;

const unitOf = (row: Row) =>
    row.line?.unit_name ?? optionOf(row)?.unit_name ?? '';

/** Số nhiều nhất bán được: tồn của lô cộng phần đơn này đang giữ. */
function maxOf(row: Row): number {
    if (!row.line) {
        return optionOf(row)?.max_quantity ?? 0;
    }

    const free = (row.line.lot_remaining_qty ?? 0) / row.line.unit_base_qty;

    return row.line.quantity + Math.floor(free * 1000 + 1e-6) / 1000;
}

function rowError(row: Row): string | null {
    if (row.removed) {
        return null;
    }

    if (typeof row.quantity !== 'number' || row.quantity <= 0) {
        return 'Nhập số lượng lớn hơn 0, hoặc bỏ món này.';
    }

    if (row.quantity > maxOf(row)) {
        return `Lô chỉ còn đủ ${qty(maxOf(row), unitOf(row))}.`;
    }

    // 0đ là chưa chốt giá, vẫn lưu được; ô trống thì chưa.
    return row.price === null ? 'Nhập giá bán.' : null;
}

const amountOf = (row: Row) =>
    Math.round((Number(row.quantity) || 0) * (row.price ?? 0));

const kept = computed(() => rows.value.filter((row) => !row.removed));
const total = computed(() =>
    kept.value.reduce((sum, row) => sum + amountOf(row), 0),
);
const delta = computed(() => total.value - (props.sale?.total_amount ?? 0));
const retail = computed(() => props.sale?.customer === null);
/** Khách lẻ không ghi nợ nên đơn tăng bao nhiêu phải thu đủ bấy nhiêu. */
const extraCash = computed(() => (retail.value ? Math.max(delta.value, 0) : 0));
const changed = computed(() =>
    rows.value.some(
        (row) =>
            !row.line ||
            row.removed ||
            row.quantity !== row.line.quantity ||
            row.price !== row.line.unit_price,
    ),
);
const valid = computed(
    () => kept.value.length > 0 && kept.value.every((row) => !rowError(row)),
);

const body = computed(() => ({
    revision: revision.value,
    extra_cash: extraCash.value,
    lines: kept.value.map((row) => {
        const numbers = { quantity: row.quantity, unit_price: row.price };

        if (row.line) {
            return { id: row.line.id, ...numbers };
        }

        const option = optionOf(row);

        return {
            lot_id: row.lot?.id,
            ...(option?.is_lot_packaging
                ? {}
                : option?.is_base_unit
                  ? { by_base_unit: true }
                  : { packaging_id: option?.packaging_id }),
            ...numbers,
        };
    }),
}));

// Đổi số nào thì hỏi máy chủ tính lại; chưa đổi gì hay còn ô sai thì thôi.
watch(body, () => {
    if (props.open && props.sale && changed.value && valid.value) {
        quote.ask(`/sales/${props.sale.id}/quote`, body.value);
    } else {
        quote.clear();
    }
});

/** Đơn đã được vựa hay máy khác sửa từ lúc mở ngăn này. */
const stale = computed(
    () =>
        quote.error.value?.code === 'SALE_CHANGED' ||
        (props.sale !== null && props.sale.revision !== revision.value),
);

const problem = computed(() => {
    if (kept.value.length === 0) {
        return 'Không bỏ hết món của đơn được. Muốn bỏ cả đơn thì ghi khách trả hàng.';
    }

    return action.message.value ?? quote.error.value?.message ?? null;
});

const outcome = computed(() => {
    const sale = props.sale;
    const result = quote.result.value;

    if (!sale) {
        return [];
    }

    const out = [
        {
            label: 'Tổng đơn',
            value: changed.value
                ? `${money(sale.total_amount)} → ${money(result?.total_amount ?? total.value)}`
                : money(sale.total_amount),
        },
    ];

    if (extraCash.value > 0) {
        out.push({
            label: `Vựa thu thêm của khách (${lower(sale.payment_method_label)})`,
            value: money(extraCash.value),
        });
    }

    if (result && result.cash_refund > 0) {
        out.push({
            label: 'Vựa trả lại khách (tiền mặt)',
            value: money(result.cash_refund),
        });
    }

    if (sale.customer) {
        out.push({
            label: 'Nợ của khách',
            value:
                result && result.debt_after !== result.debt_before
                    ? `${money(result.debt_before)} → ${money(result.debt_after)}`
                    : money(sale.customer.debt_balance),
        });
    }

    return out;
});

const canSave = computed(
    () =>
        !action.busy.value &&
        !stale.value &&
        quote.result.value !== null &&
        reason.value.trim().length >= 2,
);

/** Lấy đơn mới rồi sửa lại từ đầu; lý do đã gõ thì giữ. */
function reload() {
    const typed = reason.value;

    router.reload({
        only: ['sale'],
        onSuccess: () => {
            reset();
            reason.value = typed;
        },
    });
}

function submit() {
    if (props.sale && canSave.value) {
        action.run(
            'put',
            `/sales/${props.sale.id}`,
            { ...body.value, reason: reason.value.trim() },
            () => emit('close'),
        );
    }
}
</script>

<template>
    <Drawer
        :open="open"
        :title="`Sửa đơn ${sale?.code ?? ''}`"
        :description="
            sale
                ? `${sale.stall?.name ?? ''}, ${sale.customer_label}, ${lower(sale.shift_label)}`
                : undefined
        "
        :width="760"
        :busy="action.busy.value"
        @close="emit('close')"
    >
        <template v-if="sale">
            <div v-if="stale" class="crm-note crm-note-warn" role="alert">
                <IconAlert />
                <span class="flex-1">
                    Đơn vừa được sửa ở nơi khác. Tải lại để sửa trên số mới; các
                    số bạn đang nhập sẽ bỏ.
                </span>
                <button
                    type="button"
                    class="crm-btn crm-btn-secondary crm-btn-sm"
                    @click="reload"
                >
                    Tải lại đơn
                </button>
            </div>
            <div
                v-else-if="problem"
                class="crm-note crm-note-danger"
                role="alert"
            >
                <IconAlert />
                <span>{{ problem }}</span>
            </div>

            <div
                class="-mx-5 flex-none overflow-x-auto"
                style="--px: 10px; --py: 9px"
            >
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Sản phẩm và lô</th>
                            <th>Số lượng</th>
                            <th class="r">Giá bán</th>
                            <th class="r">Thành tiền</th>
                            <th><span class="sr-only">Bỏ món</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.key">
                            <td
                                class="wrap min-w-44"
                                :class="{ 'line-through': row.removed }"
                            >
                                <span class="font-medium">
                                    {{
                                        row.line?.product_name ??
                                        row.lot?.product_name
                                    }}<template v-if="row.line"
                                        >,
                                        {{ row.line.packaging_label }}</template
                                    >
                                </span>
                                <div class="text-xs text-ink-3">
                                    {{
                                        [
                                            row.line?.supplier_name ??
                                                row.lot?.supplier_name,
                                            `lô ${dayMonth(row.line?.lot_received_at ?? row.lot?.received_at)}`,
                                        ]
                                            .filter(Boolean)
                                            .join(', ')
                                    }}
                                </div>
                                <div
                                    v-if="rowError(row)"
                                    class="text-xs font-medium text-danger-fg"
                                    role="alert"
                                >
                                    {{ rowError(row) }}
                                </div>
                                <div
                                    v-else-if="!row.removed && row.price === 0"
                                    class="text-xs font-medium text-warn-strong"
                                >
                                    Chưa chốt giá, nhập trước khi chốt ca.
                                </div>
                            </td>
                            <td>
                                <span
                                    class="inline-flex items-center gap-1.5"
                                    :class="{ 'line-through': row.removed }"
                                >
                                    <template v-if="row.removed">
                                        {{
                                            qty(row.line?.quantity, unitOf(row))
                                        }}
                                    </template>
                                    <template v-else>
                                        <input
                                            v-model.number="row.quantity"
                                            type="number"
                                            min="0"
                                            step="0.001"
                                            inputmode="decimal"
                                            class="crm-input h-8 w-[76px] px-2"
                                            :aria-label="`Số lượng ${row.line?.product_name ?? row.lot?.product_name}`"
                                            :aria-invalid="
                                                rowError(row)
                                                    ? 'true'
                                                    : undefined
                                            "
                                        />
                                        <Combobox
                                            v-if="row.lot"
                                            class="w-[140px]"
                                            :model-value="row.option"
                                            :options="
                                                row.lot.sale_options.map(
                                                    (o, id) => ({
                                                        id,
                                                        name: o.label,
                                                        hint: `tối đa ${qty(o.max_quantity, o.unit_name)}`,
                                                    }),
                                                )
                                            "
                                            search-label="Tìm cách bán"
                                            :panel-width="280"
                                            @update:model-value="
                                                (id) => setOption(row, id)
                                            "
                                        />
                                        <template v-else>
                                            {{ unitOf(row) }}
                                        </template>
                                    </template>
                                </span>
                            </td>
                            <td class="r">
                                <template v-if="row.removed">
                                    {{ money(row.line?.unit_price) }}
                                </template>
                                <MoneyInput
                                    v-else
                                    v-model="row.price"
                                    compact
                                    class="ml-auto w-[120px]"
                                    :invalid="row.price === null"
                                    :aria-label="`Giá bán ${row.line?.product_name ?? row.lot?.product_name}`"
                                />
                            </td>
                            <td class="r">
                                {{ row.removed ? '–' : money(amountOf(row)) }}
                            </td>
                            <td>
                                <button
                                    v-if="row.removed"
                                    type="button"
                                    class="flex size-8 items-center justify-center rounded-lg text-ink-3 hover:bg-idle-bg hover:text-ink"
                                    title="Lấy lại món này"
                                    aria-label="Lấy lại món này"
                                    @click="row.removed = false"
                                >
                                    <IconUndo />
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    class="flex size-8 items-center justify-center rounded-lg text-ink-4 hover:bg-danger-bg hover:text-danger-fg"
                                    title="Bỏ món này"
                                    aria-label="Bỏ món này"
                                    @click="remove(row)"
                                >
                                    <IconTrash />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Field
                label="Thêm món"
                :error="lotsError ?? undefined"
                hint="Chỉ có các lô còn hàng ở vựa này."
            >
                <Combobox
                    :model-value="null"
                    :options="lotOptions"
                    :placeholder="
                        loadingLots
                            ? 'Đang tải các lô còn hàng'
                            : 'Chọn sản phẩm và lô'
                    "
                    search-label="Tìm sản phẩm hoặc nhà cung cấp"
                    :panel-width="500"
                    :disabled="loadingLots || lots.length === 0"
                    @update:model-value="add"
                />
            </Field>

            <DetailList
                v-if="!stale"
                :rows="outcome"
                :class="{ 'opacity-60': quote.loading.value }"
            />

            <Field
                label="Lý do sửa"
                required
                :error="action.errors.value.reason"
            >
                <textarea
                    v-model="reason"
                    rows="2"
                    maxlength="500"
                    class="crm-input"
                    placeholder="Ví dụ: vựa ghi sót một thùng, khách báo đếm thiếu"
                />
            </Field>

            <div class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Tiền thu thêm hay trả lại khách tính vào
                    {{ lower(sale.shift_label) }} đang mở của vựa, tức là cộng
                    trừ vào tiền vựa phải nộp. Hàng trừ hoặc cộng lại đúng lô.
                    Vựa nhận thông báo kèm lý do.
                </span>
            </div>
        </template>

        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="emit('close')"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="!canSave"
                @click="submit"
            >
                <Spinner v-if="action.busy.value || quote.loading.value" />
                Lưu đơn
            </button>
        </template>
    </Drawer>
</template>
