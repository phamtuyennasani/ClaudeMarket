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

// Thương lái điều chỉnh sổ nợ: thêm một dòng tăng hoặc giảm nợ kèm lý do, các dòng cũ giữ nguyên.
const props = defineProps<{
    open: boolean;
    customer: CustomerRow | null;
}>();

const emit = defineEmits<{ close: [] }>();

type Direction = 'decrease' | 'increase';

const action = useAction();
const direction = ref<Direction>('decrease');
const amount = ref<number | null>(null);
const reason = ref('');
const DIRECTIONS: { value: Direction; label: string }[] = [
    { value: 'decrease', label: 'Giảm nợ' },
    { value: 'increase', label: 'Tăng nợ' },
];

watch(
    () => props.open,
    (open) => {
        if (open) {
            action.clear();
            // Khách hết nợ thì chỉ tăng được.
            direction.value =
                (props.customer?.debt_balance ?? 0) > 0
                    ? 'decrease'
                    : 'increase';
            amount.value = null;
            reason.value = '';
        }
    },
);

const debt = computed(() => props.customer?.debt_balance ?? 0);
const after = computed(
    () =>
        debt.value +
        (direction.value === 'increase' ? 1 : -1) * (amount.value ?? 0),
);

/** Lỗi ở ô số tiền: báo ngay khi giảm quá nợ, không đợi máy chủ. */
const amountError = computed(() =>
    after.value < 0
        ? `Không giảm quá số nợ hiện tại là ${money(debt.value)}.`
        : action.errors.value.amount,
);

function submit() {
    if (!props.customer) {
        return;
    }

    action.run(
        'post',
        `/customers/${props.customer.id}/adjustments`,
        {
            direction: direction.value,
            amount: amount.value,
            reason: reason.value.trim(),
        },
        () => emit('close'),
    );
}
</script>

<template>
    <Modal
        :open="open"
        :title="`Điều chỉnh nợ ${customer?.name ?? ''}`"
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
                    label: 'Nợ sau điều chỉnh',
                    value: after < 0 ? '–' : money(after),
                },
            ]"
        />
        <Field
            label="Hướng điều chỉnh"
            required
            :error="action.errors.value.direction"
        >
            <Segmented
                v-model="direction"
                :options="DIRECTIONS"
                class="self-start"
            />
        </Field>
        <Field label="Số tiền" required :error="amountError">
            <MoneyInput v-model="amount" :invalid="!!amountError" />
        </Field>
        <Field label="Lý do" required :error="action.errors.value.reason">
            <textarea
                v-model="reason"
                rows="2"
                maxlength="500"
                class="crm-input"
                placeholder="Ví dụ: vựa ghi sót một đơn, bớt tiền hàng dập"
            />
        </Field>
        <div class="crm-note crm-note-info">
            <IconInfo />
            <span>
                Điều chỉnh chỉ sửa số nợ, không ghi là tiền thu; khách trả tiền
                thì dùng Thu nợ. Các dòng cũ giữ nguyên, ghi nhầm thì điều chỉnh
                ngược lại. Vựa nhận thông báo.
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
                :disabled="
                    action.busy.value ||
                    !amount ||
                    after < 0 ||
                    reason.trim().length < 2
                "
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Lưu điều chỉnh
            </button>
        </template>
    </Modal>
</template>
