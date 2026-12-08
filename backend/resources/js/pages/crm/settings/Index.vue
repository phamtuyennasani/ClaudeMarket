<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import PasswordField from '@/components/crm/PasswordField.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { date, phone } from '@/lib/format';
import { IconAlert, IconInfo, IconLock } from '@/lib/icons';
import type { AccountRow } from '@/types';

// T25 Cài đặt chung của đầu mối và hộp H17 Đổi mật khẩu.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Hệ thống' },
            { title: 'Cài đặt', href: '/settings' },
        ],
    },
});

type Settings = {
    rollover_time: string;
    close_remind_time: string;
    close_alert_time: string;
    bao_due_days: number;
    bao_remind_time: string;
    media_retention_months: number;
    video_max_mb: number;
};

type Key = keyof Settings;

const props = defineProps<{
    settings: Settings;
    defaults: Settings;
    account: AccountRow;
}>();

const SECTIONS: {
    title: string;
    rows: {
        key: Key;
        label: string;
        help: string;
        type: 'time' | 'number';
        unit?: string;
        min?: number;
        max?: number;
    }[];
}[] = [
    {
        title: 'Ca và ngày',
        rows: [
            {
                key: 'rollover_time',
                label: 'Giờ chuyển ngày',
                help: 'Ca không có giao dịch lấy ngày của giao dịch đầu tiên; giao dịch trước giờ này tính cho ngày hôm trước.',
                type: 'time',
            },
            {
                key: 'close_remind_time',
                label: 'Giờ nhắc sạp chốt ca',
                help: 'Gửi thông báo tới ứng dụng của sạp chưa chốt.',
                type: 'time',
            },
            {
                key: 'close_alert_time',
                label: 'Giờ báo đầu mối sạp chưa chốt',
                help: 'Từ giờ này sạp chưa chốt hiện trong Việc cần xử lý.',
                type: 'time',
            },
        ],
    },
    {
        title: 'Giá báo',
        rows: [
            {
                key: 'bao_due_days',
                label: 'Hạn nhập giá báo',
                help: 'Tính từ lúc sạp nhận hàng. Quá hạn, CRM cảnh báo trên danh sách phiếu.',
                type: 'number',
                unit: 'ngày',
                min: 1,
                max: 30,
            },
            {
                key: 'bao_remind_time',
                label: 'Giờ nhắc sạp nhập giá báo',
                help: 'Nhắc vào các ngày sau khi nhận hàng mà phiếu còn thiếu giá báo.',
                type: 'time',
            },
        ],
    },
    {
        title: 'Ảnh và video nhận hàng',
        rows: [
            {
                key: 'media_retention_months',
                label: 'Thời hạn lưu',
                help: 'Sau thời hạn, ảnh và video của phiếu bị xóa; số liệu phiếu vẫn giữ.',
                type: 'number',
                unit: 'tháng',
                min: 1,
                max: 24,
            },
            {
                key: 'video_max_mb',
                label: 'Dung lượng video tối đa',
                help: 'Mỗi dòng hàng được đính nhiều ảnh và một video.',
                type: 'number',
                unit: 'MB',
                min: 10,
                max: 1000,
            },
        ],
    },
];

/** Các mốc giờ cách nhau 30 phút, luôn viết kiểu 24 giờ. Giờ đang lưu lệch mốc thì vẫn có trong danh sách. */
const HALF_HOURS = Array.from(
    { length: 48 },
    (_, i) =>
        `${String(Math.floor(i / 2)).padStart(2, '0')}:${i % 2 === 0 ? '00' : '30'}`,
);

function timeOptions(current: string): string[] {
    const value = current.slice(0, 5);

    return HALF_HOURS.includes(value)
        ? HALF_HOURS
        : [...HALF_HOURS, value].sort();
}

const form = reactive<Settings>({ ...props.settings });
const action = useAction();

watch(
    () => props.settings,
    (settings) => Object.assign(form, settings),
);

const changes = computed(() =>
    SECTIONS.flatMap((section) => section.rows).filter(
        (row) => String(form[row.key]) !== String(props.settings[row.key]),
    ),
);

function show(row: { key: Key; unit?: string }, source: Settings): string {
    return row.unit
        ? `${source[row.key]} ${row.unit}`
        : String(source[row.key]);
}

async function save() {
    // X15
    const ok = await confirm({
        title: 'Lưu cài đặt?',
        body: 'Cài đặt áp dụng cho mọi sạp, tính từ ca kế tiếp.',
        tone: 'yellow',
        icon: IconAlert,
        confirmText: 'Lưu cài đặt',
        details: changes.value.map((row) => ({
            label: row.label,
            value: `${show(row, props.settings)} thành ${show(row, form)}`,
        })),
    });

    if (ok) {
        action.run('put', '/settings', { ...form });
    }
}

// H17 Đổi mật khẩu
const passwordAction = useAction();
const passwordOpen = ref(false);
const password = reactive({ current: '', next: '', again: '' });

function openPassword() {
    passwordAction.clear();
    password.current = '';
    password.next = '';
    password.again = '';
    passwordOpen.value = true;
}

function changePassword() {
    passwordAction.run(
        'put',
        '/settings/password',
        {
            current_password: password.current,
            password: password.next,
            password_confirmation: password.again,
        },
        () => (passwordOpen.value = false),
    );
}
</script>

<template>
    <Head title="Cài đặt" />

    <PageHeader
        title="Cài đặt"
        description="Áp dụng cho toàn bộ đầu mối và các sạp"
    >
        <button
            type="button"
            class="crm-btn crm-btn-secondary"
            :disabled="changes.length === 0 || action.busy.value"
            @click="Object.assign(form, settings)"
        >
            Hoàn lại
        </button>
        <button
            type="button"
            class="crm-btn crm-btn-primary"
            :disabled="changes.length === 0 || action.busy.value"
            @click="save"
        >
            <Spinner v-if="action.busy.value" />
            Lưu cài đặt
        </button>
    </PageHeader>

    <Banner v-if="action.errors.value.domain" tone="error">
        {{ action.errors.value.domain }}
    </Banner>

    <section v-for="section in SECTIONS" :key="section.title" class="crm-panel">
        <h2 class="crm-panel-title px-5 py-3.5">{{ section.title }}</h2>
        <div
            v-for="row in section.rows"
            :key="row.key"
            class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-3.5"
        >
            <label
                :for="`setting-${row.key}`"
                class="flex min-w-0 flex-[1_1_320px] flex-col"
            >
                <span class="font-medium text-ink">{{ row.label }}</span>
                <span class="text-[13px] text-ink-3">{{ row.help }}</span>
                <span
                    v-if="action.errors.value[row.key]"
                    class="mt-1 flex items-center gap-1 text-[12.5px] font-medium text-danger-fg"
                    role="alert"
                >
                    <IconAlert />
                    {{ action.errors.value[row.key] }}
                </span>
                <span
                    v-else-if="
                        String(form[row.key]) !== String(defaults[row.key])
                    "
                    class="text-xs text-ink-3"
                >
                    Mặc định: {{ show(row, defaults) }}
                </span>
            </label>
            <span class="flex flex-[0_0_200px] items-center gap-2">
                <select
                    v-if="row.type === 'time'"
                    :id="`setting-${row.key}`"
                    v-model="form[row.key]"
                    class="crm-input"
                    :aria-invalid="
                        action.errors.value[row.key] ? 'true' : undefined
                    "
                >
                    <option
                        v-for="option in timeOptions(String(form[row.key]))"
                        :key="option"
                        :value="option"
                    >
                        {{ option }}
                    </option>
                </select>
                <template v-else>
                    <input
                        :id="`setting-${row.key}`"
                        v-model.number="form[row.key]"
                        type="number"
                        :min="row.min"
                        :max="row.max"
                        class="crm-input"
                        :aria-invalid="
                            action.errors.value[row.key] ? 'true' : undefined
                        "
                    />
                    <span class="flex-none text-[13px] text-ink-3">
                        {{ row.unit }}
                    </span>
                </template>
            </span>
        </div>
    </section>

    <section class="crm-panel">
        <h2 class="crm-panel-title px-5 py-3.5">Tài khoản đầu mối</h2>
        <div
            class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-3.5"
        >
            <span class="flex min-w-0 flex-[1_1_320px] flex-col">
                <span class="font-medium text-ink">
                    Số điện thoại đăng nhập
                </span>
                <span class="text-[13px] text-ink-3">
                    {{ account.name }}, tài khoản chủ đầu mối với toàn quyền.
                </span>
            </span>
            <span class="flex-[0_0_200px]">
                <input
                    type="text"
                    class="crm-input"
                    :value="phone(account.phone)"
                    disabled
                    aria-label="Số điện thoại đăng nhập"
                />
            </span>
        </div>
        <div
            class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-3.5"
        >
            <span class="flex min-w-0 flex-[1_1_320px] flex-col">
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
            <span class="flex-[0_0_200px]">
                <button
                    type="button"
                    class="crm-btn crm-btn-secondary"
                    @click="openPassword"
                >
                    <IconLock />
                    Đổi mật khẩu
                </button>
            </span>
        </div>
    </section>

    <!-- H17 Đổi mật khẩu -->
    <Modal
        :open="passwordOpen"
        title="Đổi mật khẩu"
        :width="460"
        :busy="passwordAction.busy.value"
        :errors="passwordAction.errors.value"
        @close="passwordOpen = false"
    >
        <form class="flex flex-col gap-3.5" @submit.prevent="changePassword">
            <div
                v-if="passwordAction.errors.value.domain"
                class="crm-note crm-note-danger"
                role="alert"
            >
                <IconAlert />
                <span>{{ passwordAction.errors.value.domain }}</span>
            </div>
            <Field
                label="Mật khẩu hiện tại"
                required
                :error="passwordAction.errors.value.current_password"
            >
                <PasswordField
                    v-model="password.current"
                    autocomplete="current-password"
                    :invalid="!!passwordAction.errors.value.current_password"
                />
            </Field>
            <Field
                label="Mật khẩu mới"
                required
                :error="passwordAction.errors.value.password"
            >
                <PasswordField
                    v-model="password.next"
                    placeholder="Ít nhất 8 ký tự"
                    :invalid="!!passwordAction.errors.value.password"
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
                :disabled="passwordAction.busy.value"
                @click="passwordOpen = false"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="
                    passwordAction.busy.value ||
                    password.current === '' ||
                    password.next.length < 8 ||
                    password.next !== password.again
                "
                @click="changePassword"
            >
                <Spinner v-if="passwordAction.busy.value" />
                Đổi mật khẩu
            </button>
        </template>
    </Modal>
</template>
