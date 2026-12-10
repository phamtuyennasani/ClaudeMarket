<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import { Spinner } from '@/components/ui/spinner';
import {
    PASSWORD_BLOCKED_HINT,
    usePasswordGuard,
} from '@/composables/usePasswordGuard';
import {
    IconEye,
    IconEyeOff,
    IconLock,
    IconPhone,
    IconTablet,
} from '@/lib/icons';
import { store } from '@/routes/login';

defineOptions({
    layout: {
        title: 'Đăng nhập',
        description: 'Trang quản trị dành cho chủ đầu mối',
    },
});

defineProps<{
    status?: string;
}>();

const showPassword = ref(false);
// Ô mật khẩu không nhận khoảng trắng và chữ có dấu.
const { blocked: passwordBlocked, guard: guardPassword } = usePasswordGuard();

// Ô nhập của trang đăng nhập theo bộ mẫu: cao 46, bo 10, biểu tượng bên trái, viền xanh khi đang nhập.
const fieldClass =
    'flex h-[46px] items-center gap-2.5 rounded-[10px] border bg-card pr-1.5 pl-3 text-ink-4 transition-[border-color,box-shadow] duration-150';
const fieldTone = (error?: string) =>
    error
        ? 'border-danger-fg focus-within:shadow-[0_0_0_3px_var(--color-danger-ring)]'
        : 'border-field focus-within:border-brand focus-within:shadow-[0_0_0_3px_var(--color-brand-ring)]';
const inputClass =
    'h-10 min-w-0 flex-1 border-0 bg-transparent text-[15px] text-ink outline-none placeholder:text-ink-4 focus-visible:outline-none';
</script>

<template>
    <Head title="Đăng nhập" />

    <Banner v-if="status" tone="info">{{ status }}</Banner>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div class="flex flex-col gap-1.5">
            <label for="phone" class="text-[13.5px] font-medium text-ink-2">
                Số điện thoại
            </label>
            <div :class="[fieldClass, fieldTone(errors.phone)]">
                <IconPhone width="18" height="18" />
                <input
                    id="phone"
                    type="tel"
                    name="phone"
                    inputmode="numeric"
                    required
                    v-focus
                    autocomplete="username"
                    placeholder="0901 234 567"
                    :class="inputClass"
                    :aria-invalid="errors.phone ? 'true' : undefined"
                />
            </div>
            <span
                v-if="errors.phone"
                class="text-xs text-danger-fg"
                role="alert"
            >
                {{ errors.phone }}
            </span>
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="password" class="text-[13.5px] font-medium text-ink-2">
                Mật khẩu
            </label>
            <div :class="[fieldClass, fieldTone(errors.password)]">
                <IconLock width="18" height="18" />
                <input
                    id="password"
                    :type="showPassword ? 'text' : 'password'"
                    name="password"
                    required
                    autocomplete="current-password"
                    :class="inputClass"
                    :aria-invalid="errors.password ? 'true' : undefined"
                    @input="guardPassword"
                    @compositionend="guardPassword"
                />
                <button
                    type="button"
                    class="flex size-9 flex-none items-center justify-center rounded-lg text-ink-3 hover:brightness-[.96] active:translate-y-px"
                    :aria-label="showPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'"
                    @click="showPassword = !showPassword"
                >
                    <IconEyeOff v-if="showPassword" width="18" height="18" />
                    <IconEye v-else width="18" height="18" />
                </button>
            </div>
            <span
                v-if="errors.password"
                class="text-xs text-danger-fg"
                role="alert"
            >
                {{ errors.password }}
            </span>
            <span
                v-else-if="passwordBlocked"
                class="text-xs text-ink-3"
                role="status"
            >
                {{ PASSWORD_BLOCKED_HINT }}
            </span>
        </div>

        <label
            class="flex cursor-pointer items-center gap-2 text-sm text-ink-2"
        >
            <input type="checkbox" name="remember" value="on" checked />
            Ghi nhớ đăng nhập trên máy này
        </label>

        <button
            type="submit"
            class="flex h-[50px] w-full items-center justify-center gap-2 rounded-[10px] bg-brand text-[15.5px] font-semibold text-white shadow-[0_8px_20px_rgba(13,133,88,.28)] transition-[filter,transform] duration-150 hover:brightness-[.96] active:translate-y-px disabled:cursor-not-allowed disabled:opacity-70"
            :disabled="processing"
            data-test="login-button"
        >
            <Spinner v-if="processing" />
            Đăng nhập
        </button>
    </Form>

    <div
        class="flex gap-2.5 rounded-[10px] bg-brand-tint px-3.5 py-3 text-[13px] leading-[1.45] text-brand-ink"
    >
        <span class="flex pt-px text-brand dark:text-brand-strong">
            <IconTablet width="18" height="18" />
        </span>
        <span>
            Nhân viên sạp đăng nhập trên ứng dụng iPad hoặc điện thoại, không
            dùng trang này.
        </span>
    </div>
</template>
