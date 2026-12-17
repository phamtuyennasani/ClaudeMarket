<script setup lang="ts">
import { reactive, watch } from 'vue';
import DetailList from '@/components/crm/DetailList.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { money } from '@/lib/format';
import { IconAlert, IconEdit, IconInfo } from '@/lib/icons';
import type { CustomerRow } from '@/types';

// H18 Thêm và sửa khách sỉ thay vựa. Thêm mới không hỏi lại; sửa, ngừng thì hỏi lại (X19, X20).
// Nợ ban đầu là số khách đã nợ trước khi dùng CRM, bỏ trống là 0. Khách đã có đơn hoặc lần thu
// thì nợ ban đầu khóa lại, chỉ xem.
const props = defineProps<{
    open: boolean;
    /** Bỏ trống là thêm khách mới. */
    customer: CustomerRow | null;
    /** Vựa chọn sẵn khi thêm mới. */
    stallId?: number | null;
}>();

const emit = defineEmits<{ close: [] }>();

const action = useAction();
const form = reactive({
    stall_id: null as number | null,
    name: '',
    phone: '',
    note: '',
    opening_debt: null as number | null,
});

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        action.clear();
        form.stall_id = props.customer?.stall?.id ?? props.stallId ?? null;
        form.name = props.customer?.name ?? '';
        form.phone = props.customer?.phone ?? '';
        form.note = props.customer?.note ?? '';
        form.opening_debt = props.customer?.opening_debt || null;
    },
    { immediate: true },
);

const done = () => emit('close');

async function save() {
    const customer = props.customer;
    const opening = form.opening_debt ?? 0;
    const data = {
        name: form.name.trim(),
        phone: form.phone.trim() === '' ? null : form.phone.trim(),
        note: form.note.trim() === '' ? null : form.note.trim(),
        // Khách đã có giao dịch: không gửi nợ ban đầu, máy chủ giữ nguyên số cũ.
        ...(customer?.opening_locked ? {} : { opening_debt: opening }),
    };

    if (!customer) {
        action.run(
            'post',
            '/customers',
            { stall_id: form.stall_id, ...data },
            done,
        );

        return;
    }

    const ok = await confirm({
        title: 'Lưu thay đổi khách sỉ?',
        body: `Thông tin mới hiện ngay trên ứng dụng của ${customer.stall?.name ?? 'vựa'}.`,
        icon: IconEdit,
        confirmText: 'Lưu thay đổi',
        details: [
            { label: 'Khách', value: data.name },
            ...(data.phone !== customer.phone
                ? [
                      {
                          label: 'Điện thoại',
                          value: `${customer.phone ?? 'chưa có'} thành ${data.phone ?? 'bỏ trống'}`,
                      },
                  ]
                : []),
            ...(!customer.opening_locked && opening !== customer.opening_debt
                ? [
                      {
                          label: 'Nợ ban đầu',
                          value: `${money(customer.opening_debt)} thành ${money(opening)}`,
                      },
                  ]
                : []),
        ],
    });

    if (ok) {
        action.run('put', `/customers/${customer.id}`, data, done);
    }
}

async function setActive(active: boolean) {
    const customer = props.customer;

    if (!customer) {
        return;
    }

    const ok = await confirm(
        active
            ? {
                  title: `Mở lại khách sỉ ${customer.name}?`,
                  body: 'Khách chọn lại được khi vựa tạo đơn mới.',
                  confirmText: 'Mở lại khách',
              }
            : {
                  title: `Ngừng khách sỉ ${customer.name}?`,
                  body: 'Khách không còn chọn được khi tạo đơn mới. Số nợ hiện tại vẫn giữ nguyên trên sổ của vựa.',
                  tone: 'yellow',
                  icon: IconAlert,
                  confirmText: 'Ngừng khách',
                  details: [
                      { label: 'Vựa', value: customer.stall?.name ?? '' },
                      {
                          label: 'Nợ hiện tại',
                          value: money(customer.debt_balance),
                      },
                  ],
              },
    );

    if (ok) {
        action.run(
            'put',
            `/customers/${customer.id}`,
            { is_active: active },
            done,
        );
    }
}
</script>

<template>
    <Modal
        :open="open"
        :title="customer ? 'Sửa khách sỉ' : 'Thêm khách sỉ thay vựa'"
        :description="
            customer
                ? `Khách của ${customer.stall?.name ?? 'vựa'}`
                : 'Khách hiện ngay trên ứng dụng của vựa, nợ bắt đầu từ nợ ban đầu'
        "
        :width="520"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="emit('close')"
    >
        <form class="flex flex-col gap-3.5" @submit.prevent="save">
            <div
                v-if="action.errors.value.domain"
                class="crm-note crm-note-danger"
                role="alert"
            >
                <IconAlert />
                <span>{{ action.errors.value.domain }}</span>
            </div>

            <div class="flex flex-wrap gap-3.5">
                <div v-if="customer" class="crm-field flex-[1_1_160px]">
                    <span>Vựa</span>
                    <div
                        class="flex h-[34px] items-center font-normal text-ink"
                    >
                        <StallCode :stall="customer.stall" with-name />
                    </div>
                    <span class="text-xs font-normal text-ink-3">
                        Không đổi được vựa của khách
                    </span>
                </div>
                <Field
                    v-else
                    class="flex-[1_1_160px]"
                    label="Vựa"
                    required
                    :error="action.errors.value.stall_id"
                    hint="Khách chỉ thuộc một vựa"
                >
                    <StallSelect
                        v-model="form.stall_id"
                        :all-label="null"
                        active-only
                        :invalid="!!action.errors.value.stall_id"
                    />
                </Field>
                <Field
                    class="flex-[1_1_240px]"
                    label="Tên khách"
                    required
                    :error="action.errors.value.name"
                >
                    <input
                        v-model="form.name"
                        v-focus
                        type="text"
                        maxlength="120"
                        class="crm-input"
                        :aria-invalid="
                            action.errors.value.name ? 'true' : undefined
                        "
                    />
                </Field>
            </div>
            <div class="flex flex-wrap gap-3.5">
                <Field
                    class="flex-[1_1_180px]"
                    label="Điện thoại"
                    :error="action.errors.value.phone"
                >
                    <input
                        v-model="form.phone"
                        type="tel"
                        inputmode="numeric"
                        maxlength="20"
                        class="crm-input"
                        :aria-invalid="
                            action.errors.value.phone ? 'true' : undefined
                        "
                    />
                </Field>
                <Field
                    class="flex-[1_1_220px]"
                    label="Nợ ban đầu"
                    :error="action.errors.value.opening_debt"
                    :hint="
                        customer?.opening_locked
                            ? 'Khách đã có đơn hoặc lần thu nên không sửa được'
                            : 'Số khách đã nợ trước khi dùng CRM, bỏ trống là 0'
                    "
                >
                    <MoneyInput
                        v-model="form.opening_debt"
                        :disabled="customer?.opening_locked"
                        :invalid="!!action.errors.value.opening_debt"
                    />
                </Field>
            </div>
            <Field label="Ghi chú" :error="action.errors.value.note">
                <input
                    v-model="form.note"
                    type="text"
                    maxlength="500"
                    class="crm-input"
                />
            </Field>

            <DetailList
                v-if="customer"
                :rows="[
                    {
                        label: 'Nợ hiện tại',
                        value: money(customer.debt_balance),
                    },
                    {
                        label: 'Trạng thái',
                        value: customer.is_active
                            ? 'Đang giao dịch'
                            : 'Đã ngừng',
                    },
                ]"
            />

            <div class="crm-note crm-note-info">
                <IconInfo />
                <span v-if="customer">
                    Khách đã có giao dịch thì chỉ ngừng, không xóa. Khách đã
                    ngừng không còn chọn được khi tạo đơn mới.
                </span>
                <span v-else>
                    Bán hàng, ghi nợ và thu nợ vẫn do vựa làm trên ứng dụng.
                </span>
            </div>
            <button type="submit" class="hidden" />
        </form>

        <template #footer>
            <span v-if="customer" class="mr-auto">
                <button
                    type="button"
                    class="crm-btn"
                    :class="
                        customer.is_active
                            ? 'crm-btn-danger-outline'
                            : 'crm-btn-secondary'
                    "
                    :disabled="
                        action.busy.value ||
                        (customer.is_active && customer.debt_balance > 0)
                    "
                    :title="
                        customer.is_active && customer.debt_balance > 0
                            ? 'Khách còn nợ nên chưa ngừng được'
                            : undefined
                    "
                    @click="setActive(!customer.is_active)"
                >
                    {{ customer.is_active ? 'Ngừng khách' : 'Mở lại khách' }}
                </button>
            </span>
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
                    form.name.trim() === '' ||
                    form.stall_id === null
                "
                @click="save"
            >
                <Spinner v-if="action.busy.value" />
                {{ customer ? 'Lưu thay đổi' : 'Thêm khách sỉ' }}
            </button>
        </template>
    </Modal>
</template>
