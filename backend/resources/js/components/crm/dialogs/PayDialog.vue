<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import DateField from '@/components/crm/DateField.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import Segmented from '@/components/crm/Segmented.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { money, today } from '@/lib/format';
import { IconAlert } from '@/lib/icons';

// H09 Đánh dấu đã trả nhà cung cấp: một hoặc nhiều khoản trong một lần. Số thực trả điền sẵn bằng số phải trả;
// nhà cung cấp bớt tiền thì sửa nhỏ lại, phần chênh ghi là khoản được bớt và không còn nợ.
// Dùng ở Công nợ nhà cung cấp và ở chi tiết phiếu nhập.
export type PayItem = {
    receipt_id: number;
    supplier_id: number;
    receipt_code: string;
    supplier_name: string;
    /** Số phải trả theo giá vốn. */
    amount: number;
};

const props = defineProps<{
    open: boolean;
    items: PayItem[];
    /** Ngày nghiệp vụ hôm nay theo máy chủ; bỏ trống thì lấy theo máy. */
    day?: string;
}>();

const emit = defineEmits<{ close: []; done: [] }>();

const action = useAction();
const paidOn = ref(props.day ?? today());
const note = ref('');
const method = ref<'cash' | 'transfer'>('cash');
/** Số thực trả của từng khoản, theo thứ tự trong items; null khi ô đang trống. */
const paid = ref<(number | null)[]>([]);
const METHODS: { value: 'cash' | 'transfer'; label: string }[] = [
    { value: 'cash', label: 'Tiền mặt' },
    { value: 'transfer', label: 'Chuyển khoản' },
];

watch(
    () => props.open,
    (open) => {
        if (open) {
            action.clear();
            paidOn.value = props.day ?? today();
            note.value = '';
            method.value = 'cash';
            paid.value = props.items.map((item) => item.amount);
        }
    },
    { immediate: true },
);

const owedTotal = computed(() =>
    props.items.reduce((sum, item) => sum + item.amount, 0),
);
const paidTotal = computed(() =>
    paid.value.reduce<number>((sum, amount) => sum + (amount ?? 0), 0),
);

/** Lỗi của từng ô Số thực trả; khoản phải trả 0đ thì không có gì để nhập. */
const paidErrors = computed(() =>
    props.items.map((item, i) => {
        const amount = paid.value[i] ?? null;

        if (item.amount > 0 && (amount === null || amount <= 0)) {
            return 'Nhập số thực trả';
        }

        return amount !== null && amount > item.amount
            ? 'Không được lớn hơn số phải trả'
            : (action.errors.value[`items.${i}.paid_amount`] ?? null);
    }),
);
const invalid = computed(() =>
    props.items.some((item, i) => {
        const amount = paid.value[i] ?? null;

        return (
            amount === null ||
            amount > item.amount ||
            (item.amount > 0 && amount <= 0)
        );
    }),
);
/** Tổng được bớt, chỉ tính khi mọi ô đã nhập đúng để không báo một số bớt sai lúc đang gõ dở. */
const discount = computed(() =>
    invalid.value ? 0 : owedTotal.value - paidTotal.value,
);

function submit() {
    action.run(
        'post',
        '/payables/pay',
        {
            items: props.items.map((item, i) => ({
                receipt_id: item.receipt_id,
                supplier_id: item.supplier_id,
                owed_amount: item.amount,
                // Trả đủ thì để trống, máy chủ lấy đúng số phải trả.
                paid_amount:
                    paid.value[i] === item.amount
                        ? null
                        : (paid.value[i] ?? null),
            })),
            paid_on: paidOn.value,
            payment_method: method.value,
            note: note.value.trim() === '' ? null : note.value.trim(),
        },
        () => {
            emit('done');
            emit('close');
        },
    );
}
</script>

<template>
    <Modal
        :open="open"
        :title="`Đánh dấu đã trả ${items.length} khoản`"
        :width="520"
        :busy="action.busy.value"
        :errors="{
            paid_on: action.errors.value.paid_on,
            payment_method: action.errors.value.payment_method,
            note: action.errors.value.note,
        }"
        @close="emit('close')"
    >
        <div
            v-if="action.errors.value.domain || action.errors.value.items"
            class="crm-note crm-note-danger"
            role="alert"
        >
            <IconAlert />
            <span>
                {{ action.errors.value.domain ?? action.errors.value.items }}
            </span>
        </div>
        <div class="flex flex-col gap-2">
            <ul class="flex flex-col rounded-[10px] border border-line">
                <li
                    v-for="(item, i) in items"
                    :key="`${item.receipt_id}-${item.supplier_id}`"
                    class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-line px-3 py-2.5 first:border-t-0"
                >
                    <div class="min-w-0 flex-[1_1_200px] text-[13.5px]">
                        <div class="font-medium text-ink">
                            {{ item.receipt_code }}, {{ item.supplier_name }}
                        </div>
                        <div class="text-ink-3">
                            Phải trả {{ money(item.amount) }}
                        </div>
                    </div>
                    <div class="flex w-44 flex-none flex-col gap-1">
                        <label class="flex flex-col gap-1">
                            <span class="text-xs font-medium text-ink-3">
                                Số thực trả
                            </span>
                            <MoneyInput
                                v-model="paid[i]"
                                :disabled="
                                    item.amount <= 0 || action.busy.value
                                "
                                :invalid="!!paidErrors[i]"
                                :aria-label="`Số thực trả ${item.receipt_code}, ${item.supplier_name}`"
                            />
                        </label>
                        <span
                            v-if="paidErrors[i]"
                            class="text-xs font-medium text-danger-fg"
                            role="alert"
                        >
                            {{ paidErrors[i] }}
                        </span>
                        <span
                            v-else-if="(paid[i] ?? 0) < item.amount"
                            class="text-xs font-medium text-brand-strong"
                        >
                            Được bớt
                            {{ money(item.amount - (paid[i] ?? 0)) }}
                        </span>
                    </div>
                </li>
            </ul>
            <p class="text-xs text-ink-3">
                Nhà cung cấp bớt tiền thì sửa Số thực trả thành số đã đưa.
            </p>
        </div>
        <div class="crm-details">
            <div v-if="discount > 0">
                <span>Tổng phải trả</span>
                <span>{{ money(owedTotal) }}</span>
            </div>
            <div v-if="discount > 0">
                <span>Nhà cung cấp bớt</span>
                <span>{{ money(discount) }}</span>
            </div>
            <div>
                <span>Tổng thực trả</span>
                <span class="text-base !font-semibold">
                    {{ money(paidTotal) }}
                </span>
            </div>
        </div>
        <Field
            label="Hình thức trả"
            required
            :error="action.errors.value.payment_method"
        >
            <Segmented v-model="method" :options="METHODS" class="self-start" />
        </Field>
        <div class="flex flex-wrap gap-3.5">
            <Field
                class="flex-[1_1_160px]"
                label="Ngày trả"
                required
                :error="action.errors.value.paid_on"
            >
                <DateField
                    v-model="paidOn"
                    label="Chọn ngày trả"
                    :max="day ?? today()"
                    :invalid="!!action.errors.value.paid_on"
                />
            </Field>
            <Field
                class="flex-[1_1_240px]"
                label="Ghi chú"
                :error="action.errors.value.note"
            >
                <input
                    v-model="note"
                    type="text"
                    maxlength="500"
                    class="crm-input"
                    placeholder="Không bắt buộc"
                />
            </Field>
        </div>
        <div v-if="discount > 0" class="crm-note crm-note-warn">
            <IconAlert />
            <span>
                {{ money(discount) }} được bớt sẽ không còn nợ nữa. Nếu mới trả
                một phần và còn nợ phần kia thì chưa đánh dấu.
            </span>
        </div>
        <div class="crm-note crm-note-warn">
            <IconAlert />
            <span>
                Sau khi đánh dấu, giá vốn của các dòng này bị khóa và không điều
                chỉnh tồn được các lô liên quan.
            </span>
        </div>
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
                :disabled="action.busy.value || items.length === 0 || invalid"
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Đánh dấu đã trả
            </button>
        </template>
    </Modal>
</template>
