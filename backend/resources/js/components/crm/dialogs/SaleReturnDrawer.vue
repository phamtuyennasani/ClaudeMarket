<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import DetailList from '@/components/crm/DetailList.vue';
import Drawer from '@/components/crm/Drawer.vue';
import Field from '@/components/crm/Field.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { useQuote } from '@/composables/useQuote';
import { dayMonth, lower, money, qty } from '@/lib/format';
import { IconAlert, IconInfo } from '@/lib/icons';
import type { SaleDetail } from '@/types';

// Thương lái ghi khách trả hàng cho đơn của mọi ca. Hàng về đúng lô cũ; tiền trừ vào nợ của khách trước, còn lại
// trả tiền mặt và tính vào ca đang mở của vựa, kể cả khi ca của đơn đã chốt.
const props = defineProps<{ open: boolean; sale: SaleDetail | null }>();

const emit = defineEmits<{ close: [] }>();

type Quote = {
    total_amount: number;
    debt_offset_amount: number;
    cash_refund_amount: number;
    debt_before: number | null;
    debt_after: number | null;
    shift_label: string;
};

const action = useAction();
const quote = useQuote<Quote>();
const note = ref('');
/** Số lượng trả theo mã dòng của đơn. */
const back = ref<Record<number, number | null>>({});

const lines = computed(() =>
    (props.sale?.lines ?? []).filter((line) => line.returnable_quantity > 0),
);

watch(
    () => props.open,
    (open) => {
        if (open) {
            action.clear();
            quote.clear();
            note.value = '';
            back.value = Object.fromEntries(
                lines.value.map((line) => [line.id, null]),
            );
        }
    },
    { immediate: true },
);

const picked = computed(() =>
    lines.value
        .map((line) => ({
            sale_line_id: line.id,
            quantity: Number(back.value[line.id]) || 0,
        }))
        .filter((line) => line.quantity !== 0),
);

function lineError(line: SaleDetail['lines'][number]): string | null {
    const value = Number(back.value[line.id]) || 0;

    if (value < 0) {
        return 'Số lượng trả không được âm.';
    }

    return value > line.returnable_quantity
        ? `Chỉ còn trả được ${qty(line.returnable_quantity, line.unit_name)}.`
        : null;
}

const valid = computed(
    () =>
        picked.value.length > 0 &&
        lines.value.every((line) => !lineError(line)),
);

watch(picked, () => {
    if (props.open && props.sale && valid.value) {
        quote.ask(`/sales/${props.sale.id}/returns/quote`, {
            lines: picked.value,
        });
    } else {
        quote.clear();
    }
});

function returnAll() {
    back.value = Object.fromEntries(
        lines.value.map((line) => [line.id, line.returnable_quantity]),
    );
}

const outcome = computed(() => {
    const result = quote.result.value;
    const out = [
        {
            label: 'Giá trị hàng trả',
            value: result ? money(result.total_amount) : null,
        },
        {
            label: 'Vựa trả lại khách (tiền mặt)',
            value: result ? money(result.cash_refund_amount) : null,
        },
    ];

    if (props.sale?.customer) {
        out.push({
            label: 'Nợ của khách',
            value:
                result && result.debt_offset_amount > 0
                    ? `${money(result.debt_before)} → ${money(result.debt_after)}`
                    : money(props.sale.customer.debt_balance),
        });
    }

    out.push({
        label: 'Tính vào ca của vựa',
        value: result ? `${result.shift_label}, đang mở` : null,
    });

    return out;
});

const problem = computed(
    () => action.message.value ?? quote.error.value?.message ?? null,
);

const canSave = computed(
    () =>
        !action.busy.value &&
        quote.result.value !== null &&
        note.value.trim().length >= 2,
);

function submit() {
    const result = quote.result.value;

    if (props.sale && result && canSave.value) {
        action.run(
            'post',
            `/sales/${props.sale.id}/returns`,
            {
                lines: picked.value,
                note: note.value.trim(),
                expected_refund: result.cash_refund_amount,
            },
            () => emit('close'),
        );
    }
}
</script>

<template>
    <Drawer
        :open="open"
        :title="`Khách trả hàng ${sale?.code ?? ''}`"
        :description="
            sale
                ? `${sale.stall?.name ?? ''}, ${sale.customer_label}, ${lower(sale.shift_label)}`
                : undefined
        "
        :width="680"
        :busy="action.busy.value"
        @close="emit('close')"
    >
        <template v-if="sale">
            <div v-if="problem" class="crm-note crm-note-danger" role="alert">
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
                            <th class="r">Còn trả được</th>
                            <th class="r">Giá bán</th>
                            <th>Số lượng trả</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="line in lines" :key="line.id">
                            <td class="wrap min-w-44">
                                <span class="font-medium">
                                    {{ line.product_name }},
                                    {{ line.packaging_label }}
                                </span>
                                <div class="text-xs text-ink-3">
                                    {{
                                        [
                                            line.supplier_name,
                                            `lô ${dayMonth(line.lot_received_at)}`,
                                        ]
                                            .filter(Boolean)
                                            .join(', ')
                                    }}
                                </div>
                                <div
                                    v-if="lineError(line)"
                                    class="text-xs font-medium text-danger-fg"
                                    role="alert"
                                >
                                    {{ lineError(line) }}
                                </div>
                            </td>
                            <td class="r">
                                {{ qty(line.returnable_quantity) }}
                            </td>
                            <td class="r">{{ money(line.unit_price) }}</td>
                            <td>
                                <span class="inline-flex items-center gap-1.5">
                                    <input
                                        v-model.number="back[line.id]"
                                        type="number"
                                        min="0"
                                        :max="line.returnable_quantity"
                                        step="0.001"
                                        inputmode="decimal"
                                        placeholder="0"
                                        class="crm-input h-8 w-[76px] px-2"
                                        :aria-label="`Số lượng trả ${line.product_name}`"
                                        :aria-invalid="
                                            lineError(line) ? 'true' : undefined
                                        "
                                    />
                                    {{ line.unit_name }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <button
                type="button"
                class="crm-btn crm-btn-secondary crm-btn-sm self-start"
                @click="returnAll"
            >
                Trả hết
            </button>

            <DetailList
                :rows="outcome"
                :class="{ 'opacity-60': quote.loading.value }"
            />

            <Field label="Lý do trả" required :error="action.errors.value.note">
                <textarea
                    v-model="note"
                    rows="2"
                    maxlength="500"
                    class="crm-input"
                    placeholder="Ví dụ: hàng dập, khách lấy nhầm loại"
                />
            </Field>

            <div class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Hàng nhập lại đúng lô cũ nên vựa phải cầm hàng, không thì
                    lúc chốt ca sẽ thiếu. Tiền trả lại khách trừ vào tiền vựa
                    phải nộp của ca đang mở<template
                        v-if="sale.shift_status !== 'open'"
                        >; số đã chốt của {{ lower(sale.shift_label) }} giữ
                        nguyên</template
                    >. Vựa nhận thông báo kèm lý do.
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
                Ghi trả hàng
            </button>
        </template>
    </Drawer>
</template>
