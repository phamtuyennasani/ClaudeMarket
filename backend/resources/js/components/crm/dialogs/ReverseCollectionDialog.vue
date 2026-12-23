<script setup lang="ts">
import { ref, watch } from 'vue';
import DetailList from '@/components/crm/DetailList.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { dayMonth, money, time } from '@/lib/format';
import { IconAlert } from '@/lib/icons';

// Đảo một lần thu nợ: ghi dòng ngược lại, số tiền trở lại thành nợ. Lần thu của vựa thì trừ vào ca đang mở
// của vựa, lần thương lái tự thu thì không đụng tới ca.
export type ReversibleCollection = {
    id: number;
    code: string | null;
    amount: number;
    collected_by: string | null;
    created_at: string;
    by_wholesaler: boolean;
};

const props = defineProps<{
    collection: ReversibleCollection | null;
    /** Nợ hiện tại của khách. */
    debt: number;
}>();

const emit = defineEmits<{ close: [] }>();

const action = useAction();
const reason = ref('');

watch(
    () => props.collection,
    (collection) => {
        if (collection) {
            action.clear();
            reason.value = '';
        }
    },
);

function submit() {
    if (!props.collection) {
        return;
    }

    action.run(
        'post',
        `/collections/${props.collection.id}/reverse`,
        { reason: reason.value.trim() },
        () => emit('close'),
    );
}
</script>

<template>
    <Modal
        :open="collection !== null"
        :title="`Đảo lần thu ${collection?.code ?? ''}`"
        :width="480"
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
            v-if="collection"
            :rows="[
                { label: 'Số tiền đã thu', value: money(collection.amount) },
                {
                    label: 'Người thu',
                    value: `${collection.collected_by ?? 'Vựa'}, ${dayMonth(collection.created_at)} ${time(collection.created_at)}`,
                },
                {
                    label: 'Nợ sau khi đảo',
                    value: money(debt + collection.amount),
                },
            ]"
        />
        <Field label="Lý do đảo" required :error="action.errors.value.reason">
            <textarea
                v-model="reason"
                rows="2"
                maxlength="500"
                class="crm-input"
                placeholder="Ví dụ: nhập nhầm khách, nhập sai số tiền"
            />
        </Field>
        <div class="crm-note crm-note-warn">
            <IconAlert />
            <span v-if="collection?.by_wholesaler">
                Số tiền này trở lại thành nợ của khách. Ca và tiền của vựa không
                đổi. Đã đảo thì không bỏ đảo được.
            </span>
            <span v-else>
                Số tiền này trở lại thành nợ của khách và trừ vào tiền của ca
                đang mở ở vựa. Đã đảo thì không bỏ đảo được.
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
                class="crm-btn crm-btn-danger"
                :disabled="action.busy.value || reason.trim().length < 2"
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Đảo lần thu
            </button>
        </template>
    </Modal>
</template>
