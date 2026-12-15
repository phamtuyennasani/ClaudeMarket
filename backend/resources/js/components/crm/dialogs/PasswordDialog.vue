<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import DetailList from '@/components/crm/DetailList.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import PasswordField from '@/components/crm/PasswordField.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { phone } from '@/lib/format';
import { IconAlert, IconInfo, IconLock } from '@/lib/icons';
import type { AccountRow } from '@/types';

// H03 và H20 Đặt lại mật khẩu cho nhân viên vựa hoặc nhân viên thương lái, hỏi lại bằng X13 và X23.
const props = defineProps<{
    open: boolean;
    account: AccountRow | null;
    /** Đường dẫn nhận mật khẩu mới. */
    url: string;
    kind: 'stall' | 'team';
}>();

const emit = defineEmits<{ close: [] }>();

const action = useAction();
const password = ref('');
const again = ref('');

watch(
    () => props.open,
    (open) => {
        if (open) {
            action.clear();
            password.value = '';
            again.value = '';
        }
    },
);

const mismatch = computed(
    () => again.value !== '' && again.value !== password.value,
);

async function submit() {
    const account = props.account;

    if (!account || password.value.length < 8 || mismatch.value) {
        return;
    }

    const ok = await confirm({
        title: `Đặt lại mật khẩu của ${account.name}?`,
        body:
            props.kind === 'stall'
                ? 'Mọi thiết bị đang đăng nhập tài khoản này sẽ bị đăng xuất. Anh cần báo mật khẩu mới cho nhân viên.'
                : 'Tài khoản này sẽ bị đăng xuất khỏi CRM trên mọi máy. Anh cần báo mật khẩu mới cho nhân viên.',
        tone: 'yellow',
        icon: IconLock,
        confirmText: 'Đặt lại mật khẩu',
    });

    if (ok) {
        action.run('post', props.url, { password: password.value }, () =>
            emit('close'),
        );
    }
}
</script>

<template>
    <Modal
        :open="open"
        title="Đặt lại mật khẩu"
        :width="460"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="emit('close')"
    >
        <form
            v-if="account"
            class="flex flex-col gap-3.5"
            @submit.prevent="submit"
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
                    kind === 'stall'
                        ? {
                              label: 'Nhân viên',
                              value: account.stall
                                  ? `${account.name}, ${account.stall.name}`
                                  : account.name,
                          }
                        : {
                              label: 'Nhân viên thương lái',
                              value: account.name,
                          },
                    { label: 'Số điện thoại', value: phone(account.phone) },
                ]"
            />
            <Field
                label="Mật khẩu mới"
                required
                :error="action.errors.value.password"
            >
                <PasswordField
                    v-model="password"
                    placeholder="Ít nhất 8 ký tự, có cả chữ và số"
                    :invalid="!!action.errors.value.password"
                />
            </Field>
            <Field
                label="Nhập lại mật khẩu mới"
                required
                :error="mismatch ? 'Hai lần nhập chưa giống nhau.' : undefined"
            >
                <PasswordField v-model="again" :invalid="mismatch" />
            </Field>
            <div class="crm-note crm-note-info">
                <IconInfo />
                <span v-if="kind === 'stall'">
                    Các thiết bị đang đăng nhập bằng tài khoản này sẽ phải đăng
                    nhập lại.
                </span>
                <span v-else>
                    Tài khoản này sẽ bị đăng xuất khỏi CRM trên mọi máy và phải
                    đăng nhập lại.
                </span>
            </div>
            <button type="submit" class="hidden" />
        </form>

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
                    password.length < 8 ||
                    password !== again
                "
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Đặt lại mật khẩu
            </button>
        </template>
    </Modal>
</template>
