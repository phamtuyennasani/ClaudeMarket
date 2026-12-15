<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { computed, reactive, ref, watch } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import OwnPasswordDialog from '@/components/crm/dialogs/OwnPasswordDialog.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import PasswordField from '@/components/crm/PasswordField.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { date, dateTime, phone } from '@/lib/format';
import { IconAlert, IconCheck, IconEdit, IconLock } from '@/lib/icons';
import type { AccountRow } from '@/types';

// Tài khoản của tôi: người đang đăng nhập tự sửa họ tên, số điện thoại đăng nhập và đổi mật khẩu (H17).
// Bộ mẫu chưa vẽ trang này; bố cục theo các khối của T25 Cài đặt.
defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tài khoản của tôi', href: '/account' }],
    },
});

const props = defineProps<{ account: AccountRow }>();

const page = usePage();
const action = useAction();
const form = reactive({ name: '', phone: '', current_password: '' });

function fill() {
    form.name = props.account.name;
    form.phone = props.account.phone ?? '';
    form.current_password = '';
}

function reset() {
    fill();
    action.clear();
}

fill();
// Chỉ điền lại khi thông tin đã lưu thật sự đổi; lần lưu bị báo lỗi thì giữ nguyên những gì đang gõ.
// So theo giá trị chứ không theo đối tượng: trang được tải lại (cùng số liệu) thì không xóa những gì đang gõ.
watch(() => `${props.account.name}\n${props.account.phone ?? ''}`, fill);

const digits = (value: string) => value.replace(/\D/g, '');
const name = computed(() => form.name.trim().replace(/\s+/g, ' '));
const nameChanged = computed(() => name.value !== props.account.name);
const phoneChanged = computed(
    () => digits(form.phone) !== (props.account.phone ?? ''),
);
const changed = computed(() => nameChanged.value || phoneChanged.value);
// Số điện thoại là tên đăng nhập, nên đổi số phải nhập mật khẩu hiện tại.
const needsPassword = computed(
    () => phoneChanged.value || !!action.errors.value.current_password,
);

/**
 * Số điện thoại mới phải chưa gắn với tài khoản nào: hỏi máy chủ ngay lúc gõ, chưa có câu trả lời
 * "dùng được" thì chưa cho lưu. Lúc lưu máy chủ vẫn kiểm lại lần nữa.
 */
type PhoneCheck =
    | { state: 'idle' | 'checking' | 'ok' }
    | { state: 'taken' | 'failed'; message: string };

const phoneCheck = ref<PhoneCheck>({ state: 'idle' });

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

const checkPhone = useDebounceFn(async (asked: string) => {
    let next: PhoneCheck;

    try {
        const response = await fetch('/account/phone-check', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify({ phone: asked }),
        });

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        const result = (await response.json()) as {
            available: boolean;
            message?: string;
        };

        next = result.available
            ? { state: 'ok' }
            : {
                  state: 'taken',
                  message:
                      result.message ?? 'Số điện thoại này không dùng được.',
              };
    } catch {
        next = {
            state: 'failed',
            message: 'Chưa kiểm tra được số này. Thử lại sau ít phút.',
        };
    }

    // Người dùng đã gõ tiếp trong lúc chờ thì bỏ câu trả lời cũ.
    if (digits(form.phone) === asked && phoneChanged.value) {
        phoneCheck.value = next;
    }
}, 400);

// Lưu xong hoặc gõ lại đúng số cũ thì không còn gì để kiểm.
watch(phoneChanged, (changedNow) => {
    if (!changedNow) {
        phoneCheck.value = { state: 'idle' };
    }
});

watch(
    () => digits(form.phone),
    (value) => {
        // Câu báo lỗi của lần lưu trước nói về số cũ, gõ số khác thì bỏ đi.
        if (action.errors.value.phone) {
            const { phone: _stale, ...rest } = action.errors.value;
            action.errors.value = rest;
        }

        if (!phoneChanged.value || value.length < 9) {
            phoneCheck.value = { state: 'idle' };

            return;
        }

        phoneCheck.value = { state: 'checking' };
        void checkPhone(value);
    },
);

// Mật khẩu hiện tại không chặn nút Lưu: thiếu thì bấm Lưu sẽ báo ngay ở ô mật khẩu, để người dùng biết vì sao
// chưa lưu được (trước đây nút chỉ mờ đi, sửa cùng lúc tên và số thì dễ tưởng là lưu hỏng).
const ready = computed(
    () =>
        changed.value &&
        name.value.length >= 2 &&
        digits(form.phone).length >= 9 &&
        (!phoneChanged.value || phoneCheck.value.state === 'ok'),
);

const passwordRow = ref<HTMLElement | null>(null);

// Gõ mật khẩu thì bỏ câu nhắc "nhập mật khẩu" của lần bấm Lưu trước.
watch(
    () => form.current_password,
    (value) => {
        if (value !== '' && action.errors.value.current_password) {
            const { current_password: _stale, ...rest } = action.errors.value;
            action.errors.value = rest;
        }
    },
);

function passwordInput(): HTMLInputElement | null {
    return passwordRow.value?.querySelector('input') ?? null;
}

async function save() {
    if (phoneChanged.value) {
        // Trình duyệt tự điền mật khẩu đã lưu thì ô có chữ nhưng trang chưa nhận: lấy thẳng từ ô.
        const typed = passwordInput()?.value ?? '';

        if (form.current_password === '' && typed !== '') {
            form.current_password = typed;
        }

        if (form.current_password === '') {
            action.errors.value = {
                ...action.errors.value,
                current_password:
                    'Nhập mật khẩu hiện tại để lưu số điện thoại mới.',
            };
            passwordInput()?.focus();

            return;
        }
    }

    const ok = await confirm({
        title: 'Lưu thay đổi tài khoản?',
        body: phoneChanged.value
            ? 'Từ lần sau đăng nhập CRM bằng số điện thoại mới, mật khẩu giữ nguyên.'
            : 'Tên mới hiện ngay trên CRM và trong nhật ký thao tác.',
        tone: 'green',
        icon: IconEdit,
        confirmText: 'Lưu thay đổi',
        details: [
            {
                label: 'Họ tên',
                value: nameChanged.value
                    ? `${props.account.name} thành ${name.value}`
                    : 'Không đổi',
            },
            {
                label: 'Số điện thoại',
                value: phoneChanged.value
                    ? `${phone(props.account.phone)} thành ${phone(digits(form.phone))}`
                    : 'Không đổi',
            },
        ],
    });

    if (ok) {
        action.run('put', '/account', {
            name: name.value,
            phone: form.phone,
            ...(phoneChanged.value
                ? { current_password: form.current_password }
                : {}),
        });
    }
}

const passwordOpen = ref(false);
const rowClass =
    'flex flex-wrap items-center gap-3 border-t border-line px-5 py-3.5';
const labelClass = 'flex min-w-0 flex-[1_1_320px] flex-col';
const errorClass =
    'mt-1 flex items-center gap-1 text-[12.5px] font-medium text-danger-fg';
</script>

<template>
    <Head title="Tài khoản của tôi" />

    <PageHeader
        title="Tài khoản của tôi"
        description="Thông tin của tài khoản đang đăng nhập CRM"
    >
        <button
            type="button"
            class="crm-btn crm-btn-secondary"
            :disabled="
                (!changed && form.current_password === '') || action.busy.value
            "
            @click="reset"
        >
            Hoàn lại
        </button>
        <button
            type="button"
            class="crm-btn crm-btn-primary"
            :disabled="!ready || action.busy.value"
            data-test="account-save"
            @click="save"
        >
            <Spinner v-if="action.busy.value" />
            Lưu thay đổi
        </button>
    </PageHeader>

    <Banner v-if="action.errors.value.domain" tone="error">
        {{ action.errors.value.domain }}
    </Banner>

    <section data-tour="account-info" class="crm-panel">
        <h2 class="crm-panel-title px-5 py-3.5">Thông tin</h2>
        <div :class="rowClass">
            <label for="account-name" :class="labelClass">
                <span class="font-medium text-ink">Họ tên</span>
                <span class="text-[13px] text-ink-3">
                    Hiện ở góc dưới thanh bên và trong nhật ký thao tác.
                </span>
                <span
                    v-if="action.errors.value.name"
                    :class="errorClass"
                    role="alert"
                >
                    <IconAlert />
                    {{ action.errors.value.name }}
                </span>
            </label>
            <span class="flex-[0_0_260px]">
                <input
                    id="account-name"
                    v-model="form.name"
                    type="text"
                    maxlength="120"
                    autocomplete="name"
                    class="crm-input"
                    :aria-invalid="
                        action.errors.value.name ? 'true' : undefined
                    "
                />
            </span>
        </div>
        <div :class="rowClass">
            <label for="account-phone" :class="labelClass">
                <span class="font-medium text-ink">
                    Số điện thoại đăng nhập
                </span>
                <span class="text-[13px] text-ink-3">
                    Dùng để đăng nhập CRM. Mỗi số chỉ gắn với một tài khoản.
                </span>
                <span
                    v-if="action.errors.value.phone"
                    :class="errorClass"
                    role="alert"
                >
                    <IconAlert />
                    {{ action.errors.value.phone }}
                </span>
                <span
                    v-else-if="
                        phoneCheck.state === 'taken' ||
                        phoneCheck.state === 'failed'
                    "
                    :class="errorClass"
                    role="alert"
                    data-test="phone-check"
                >
                    <IconAlert />
                    {{ phoneCheck.message }}
                </span>
                <span
                    v-else-if="phoneCheck.state === 'checking'"
                    class="mt-1 text-[12.5px] text-ink-3"
                    role="status"
                    data-test="phone-check"
                >
                    Đang kiểm tra số này…
                </span>
                <span
                    v-else-if="phoneCheck.state === 'ok'"
                    class="mt-1 flex items-center gap-1 text-[12.5px] font-medium text-brand-strong"
                    role="status"
                    data-test="phone-check"
                >
                    <IconCheck />
                    Số này chưa có trong hệ thống, dùng được.
                </span>
            </label>
            <span class="flex-[0_0_260px]">
                <input
                    id="account-phone"
                    v-model="form.phone"
                    type="tel"
                    inputmode="numeric"
                    maxlength="30"
                    autocomplete="tel"
                    class="crm-input"
                    :aria-invalid="
                        action.errors.value.phone ||
                        phoneCheck.state === 'taken'
                            ? 'true'
                            : undefined
                    "
                />
            </span>
        </div>
        <div v-if="needsPassword" ref="passwordRow" :class="rowClass">
            <span :class="labelClass">
                <span class="font-medium text-ink">Mật khẩu hiện tại</span>
                <span class="text-[13px] text-ink-3">
                    Cần nhập để xác nhận đổi số điện thoại đăng nhập.
                </span>
                <span
                    v-if="action.errors.value.current_password"
                    :class="errorClass"
                    role="alert"
                >
                    <IconAlert />
                    {{ action.errors.value.current_password }}
                </span>
            </span>
            <span class="flex-[0_0_260px]">
                <PasswordField
                    v-model="form.current_password"
                    autocomplete="current-password"
                    :invalid="!!action.errors.value.current_password"
                />
            </span>
        </div>
        <div :class="rowClass">
            <span :class="labelClass">
                <span class="font-medium text-ink">Vai trò</span>
                <span class="text-[13px] text-ink-3">
                    {{
                        account.is_owner
                            ? 'Tài khoản thương lái với toàn quyền.'
                            : 'Quyền và phạm vi vựa do thương lái cấp, không tự đổi được.'
                    }}
                </span>
            </span>
            <span class="flex-[0_0_260px] font-medium text-ink">
                {{ page.props.auth.user?.role_label }}
            </span>
        </div>
    </section>

    <section data-tour="account-password" class="crm-panel">
        <h2 class="crm-panel-title px-5 py-3.5">Đăng nhập và mật khẩu</h2>
        <div :class="rowClass">
            <span :class="labelClass">
                <span class="font-medium text-ink">Mật khẩu</span>
                <span class="text-[13px] text-ink-3">
                    <template v-if="account.password_changed_at">
                        Đổi lần gần nhất ngày
                        {{ date(account.password_changed_at) }}.
                    </template>
                    <template v-else>
                        Chưa đổi lần nào kể từ khi tạo tài khoản.
                    </template>
                </span>
            </span>
            <span class="flex-[0_0_260px]">
                <button
                    type="button"
                    class="crm-btn crm-btn-secondary"
                    data-test="account-password"
                    @click="passwordOpen = true"
                >
                    <IconLock />
                    Đổi mật khẩu
                </button>
            </span>
        </div>
        <div :class="rowClass">
            <span :class="labelClass">
                <span class="font-medium text-ink">
                    Lần đăng nhập gần nhất
                </span>
                <span class="text-[13px] text-ink-3">
                    Thấy lần đăng nhập lạ thì đổi mật khẩu ngay.
                </span>
            </span>
            <span class="flex-[0_0_260px] text-ink-2">
                {{
                    account.last_login_at
                        ? dateTime(account.last_login_at)
                        : 'Chưa ghi nhận'
                }}
                <span
                    v-if="account.last_login_device"
                    class="block text-[13px] text-ink-3"
                >
                    {{ account.last_login_device }}
                </span>
            </span>
        </div>
    </section>

    <!-- H17 Đổi mật khẩu -->
    <OwnPasswordDialog :open="passwordOpen" @close="passwordOpen = false" />
</template>
