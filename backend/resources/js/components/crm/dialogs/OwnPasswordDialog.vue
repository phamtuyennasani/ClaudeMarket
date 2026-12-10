<script setup lang="ts">
import { reactive, watch } from 'vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import PasswordField from '@/components/crm/PasswordField.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { IconAlert, IconInfo } from '@/lib/icons';

// H17 Đổi mật khẩu của chính người đang đăng nhập. Dùng ở T25 Cài đặt và trang Tài khoản của tôi.
const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: [] }>();

const action = useAction();
const password = reactive({ current: '', next: '', again: '' });

watch(
    () => props.open,
    (open) => {
        if (open) {
            action.clear();
            password.current = '';
            password.next = '';
            password.again = '';
        }
    },
);

function submit() {
    action.run(
        'put',
        '/account/password',
        {
            current_password: password.current,
            password: password.next,
            password_confirmation: password.again,
        },
        () => emit('close'),
    );
}
</script>

<template>
    <Modal
        :open="open"
        title="Đổi mật khẩu"
        :width="460"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="emit('close')"
    >
        <form class="flex flex-col gap-3.5" @submit.prevent="submit">
            <div
                v-if="action.errors.value.domain"
                class="crm-note crm-note-danger"
                role="alert"
            >
                <IconAlert />
                <span>{{ action.errors.value.domain }}</span>
            </div>
            <Field
                label="Mật khẩu hiện tại"
                required
                :error="action.errors.value.current_password"
            >
                <PasswordField
                    v-model="password.current"
                    autocomplete="current-password"
                    :invalid="!!action.errors.value.current_password"
                />
            </Field>
            <Field
                label="Mật khẩu mới"
                required
                :error="action.errors.value.password"
            >
                <PasswordField
                    v-model="password.next"
                    placeholder="Ít nhất 8 ký tự, có cả chữ và số"
                    :invalid="!!action.errors.value.password"
                />
            </Field>
            <Field
                label="Nhập lại mật khẩu mới"
                required
                :error="
                    password.again !== '' && password.again !== password.next
                        ? 'Hai lần nhập chưa giống nhau.'
                        : undefined
                "
            >
                <PasswordField
                    v-model="password.again"
                    :invalid="
                        password.again !== '' &&
                        password.again !== password.next
                    "
                />
            </Field>
            <div class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Sau khi đổi, các máy khác đang đăng nhập tài khoản này phải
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
                    password.current === '' ||
                    password.next.length < 8 ||
                    password.next !== password.again
                "
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Đổi mật khẩu
            </button>
        </template>
    </Modal>
</template>
