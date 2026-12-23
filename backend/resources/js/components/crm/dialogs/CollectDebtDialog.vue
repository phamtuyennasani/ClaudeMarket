<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import DetailList from '@/components/crm/DetailList.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import Segmented from '@/components/crm/Segmented.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { money } from '@/lib/format';
import { IconAlert, IconInfo } from '@/lib/icons';
import type { CustomerRow } from '@/types';

// Thương lái thu nợ khách sỉ trực tiếp trên CRM. Tiền thương lái giữ nên không vào ca của vựa.
// Dùng ở Sổ nợ của khách và danh sách Khách của vựa.
const props = defineProps<{
    open: boolean;
    customer: CustomerRow | null;
}>();

const emit = defineEmits<{ close: [] }>();

const action = useAction();
const amount = ref<number | null>(null);
const method = ref<'cash' | 'transfer'>('cash');
const note = ref('');
const METHODS: { value: 'cash' | 'transfer'; label: string }[] = [
    { value: 'cash', label: 'Tiền mặt' },
    { value: 'transfer', label: 'Chuyển khoản' },
];

watch(
    () => props.open,
    (open) => {
        if (open) {
            action.clear();
            amount.value = null;
            method.value = 'cash';
            note.value = '';
        }
    },
);

const debt = computed(() => props.customer?.debt_balance ?? 0);
const left = computed(() => debt.value - (amount.value ?? 0));

/** Lỗi ở ô số tiền: báo ngay khi gõ quá nợ, không đợi máy chủ. */
const amountError = computed(() =>
    left.value < 0
        ? `Không thu quá số nợ hiện tại là ${money(debt.value)}.`
        : action.errors.value.amount,
);

function submit() {
    if (!props.customer) {
        return;
    }

    action.run(
        'post',
        `/customers/${props.customer.id}/collections`,
        {
            amount: amount.value,
            payment_method: method.value,
            note: note.value.trim() === '' ? null : note.value.trim(),
        },
        () => emit('close'),
    );
}
</script>

<template>
    <Modal
        :open="open"
        :title="`Thu nợ ${customer?.name ?? ''}`"
        :width="500"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="emit('close')"
    >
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
                { label: 'Vựa', value: customer?.stall?.name ?? null },
                { label: 'Nợ hiện tại', value: money(debt) },
                {
                    label: 'Còn nợ sau khi thu',
                    value: left < 0 ? '–' : money(left),
                },
            ]"
        />
        <Field label="Số tiền thu" required :error="amountError">
            <span class="flex items-center gap-2">
                <MoneyInput
                    v-model="amount"
                    class="flex-1"
                    aria-label="Số tiền thu"
                    :invalid="!!amountError"
                />
                <button
                    type="button"
                    class="crm-btn crm-btn-secondary"
                    @click.prevent="amount = debt"
                >
                    Thu hết
                </button>
            </span>
        </Field>
        <Field
            label="Khách trả bằng"
            required
            :error="action.errors.value.payment_method"
        >
            <Segmented v-model="method" :options="METHODS" class="self-start" />
        </Field>
        <Field label="Ghi chú" :error="action.errors.value.note">
            <input
                v-model="note"
                type="text"
                maxlength="500"
                class="crm-input"
                placeholder="Không bắt buộc"
            />
        </Field>
        <div class="crm-note crm-note-info">
            <IconInfo />
            <span>
                Tiền này thương lái giữ, không tính vào ca và không tính vào
                tiền vựa phải nộp. Vựa nhận thông báo và thấy lần thu trong sổ
                nợ trên ứng dụng.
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
                :disabled="action.busy.value || !amount || left < 0"
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Lưu lần thu
            </button>
        </template>
    </Modal>
</template>
