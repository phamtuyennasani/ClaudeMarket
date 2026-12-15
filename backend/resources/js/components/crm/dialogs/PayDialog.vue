<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import DateField from '@/components/crm/DateField.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import Segmented from '@/components/crm/Segmented.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { money, today } from '@/lib/format';
import { IconAlert } from '@/lib/icons';

// H09 Đánh dấu đã trả nhà cung cấp: một hoặc nhiều khoản trong một lần.
// Dùng ở Công nợ nhà cung cấp và ở chi tiết phiếu nhập.
export type PayItem = {
    receipt_id: number;
    supplier_id: number;
    receipt_code: string;
    supplier_name: string;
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
        }
    },
);

const total = computed(() =>
    props.items.reduce((sum, item) => sum + item.amount, 0),
);

function submit() {
    action.run(
        'post',
        '/payables/pay',
        {
            items: props.items.map((item) => ({
                receipt_id: item.receipt_id,
                supplier_id: item.supplier_id,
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
        <div class="crm-details">
            <div
                v-for="item in items"
                :key="`${item.receipt_id}-${item.supplier_id}`"
            >
                <span>{{ item.receipt_code }}, {{ item.supplier_name }}</span>
                <span>{{ money(item.amount) }}</span>
            </div>
            <div>
                <span>Tổng đã trả</span>
                <span class="text-base !font-semibold">
                    {{ money(total) }}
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
                :disabled="action.busy.value || items.length === 0"
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Đánh dấu đã trả
            </button>
        </template>
    </Modal>
</template>
