<script setup lang="ts">
import { ref } from 'vue';
import {
    PASSWORD_BLOCKED_HINT,
    usePasswordGuard,
} from '@/composables/usePasswordGuard';
import { IconEye, IconEyeOff } from '@/lib/icons';

// Ô mật khẩu có nút hiện và ẩn, dùng ở các hộp tạo tài khoản và đặt lại mật khẩu.
// Không nhận khoảng trắng và chữ có dấu. Mật khẩu ban đầu hiện sẵn để người tạo đọc lại cho nhân viên.
const props = withDefaults(
    defineProps<{
        modelValue: string;
        invalid?: boolean;
        autocomplete?: string;
        placeholder?: string;
        startShown?: boolean;
    }>(),
    {
        invalid: false,
        autocomplete: 'new-password',
        placeholder: undefined,
        startShown: false,
    },
);

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const shown = ref(props.startShown);
const { blocked, guard } = usePasswordGuard();
</script>

<template>
    <span class="block">
        <span class="relative block">
            <input
                :type="shown ? 'text' : 'password'"
                class="crm-input pr-10"
                maxlength="100"
                :value="modelValue"
                :autocomplete="autocomplete"
                :placeholder="placeholder"
                :aria-invalid="invalid ? 'true' : undefined"
                @input="emit('update:modelValue', guard($event))"
                @compositionend="emit('update:modelValue', guard($event))"
            />
            <button
                type="button"
                tabindex="-1"
                class="absolute top-1/2 right-1.5 flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-ink-3 hover:text-ink"
                :aria-label="shown ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'"
                @click.prevent="shown = !shown"
            >
                <component :is="shown ? IconEyeOff : IconEye" />
            </button>
        </span>
        <span
            v-if="blocked"
            class="mt-1 block text-xs font-normal text-ink-3"
            role="status"
        >
            {{ PASSWORD_BLOCKED_HINT }}
        </span>
    </span>
</template>
