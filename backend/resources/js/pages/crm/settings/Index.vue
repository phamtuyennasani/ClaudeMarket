<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import Combobox from '@/components/crm/Combobox.vue';
import OwnPasswordDialog from '@/components/crm/dialogs/OwnPasswordDialog.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { date, phone } from '@/lib/format';
import { IconAlert, IconLock } from '@/lib/icons';
import type { AccountRow } from '@/types';
import ReportAiSettings, { type ReportAiStatus } from './ReportAiSettings.vue';

// T25 Cài đặt chung của thương lái và hộp H17 Đổi mật khẩu.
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
    night_start_time: string;
    close_early_minutes: number;
    morning_remind_time: string;
    morning_alert_time: string;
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
    reportAi: ReportAiStatus | null;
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
                help: 'Dùng cho vựa bán 2 ca: ca sáng bắt đầu, ca tối kết thúc ở giờ này. Vựa bán 1 ca thì ca mở ngày nào mang ngày đó tới khi chốt.',
                type: 'time',
            },
            {
                key: 'close_remind_time',
                label: 'Giờ nhắc vựa chốt ca',
                help: 'Gửi thông báo tới ứng dụng của vựa chưa chốt, nhắc lại mỗi ngày tới khi chốt.',
                type: 'time',
            },
            {
                key: 'close_alert_time',
                label: 'Giờ báo thương lái vựa chưa chốt',
                help: 'Từ giờ này vựa chưa chốt hiện trong Việc cần xử lý, thương lái được báo lại mỗi ngày tới khi chốt.',
                type: 'time',
            },
        ],
    },
    {
        title: 'Vựa bán 2 ca mỗi ngày',
        rows: [
            {
                key: 'night_start_time',
                label: 'Giờ bắt đầu ca tối',
                help: 'Ca sáng từ giờ chuyển ngày tới giờ này, ca tối từ giờ này tới giờ chuyển ngày hôm sau. Bật 2 ca cho từng vựa ở Danh mục, Vựa.',
                type: 'time',
            },
            {
                key: 'close_early_minutes',
                label: 'Được chốt sớm',
                help: 'Ca sáng và ca tối chốt được trước giờ kết thúc bấy nhiêu phút. Đơn bán sau lúc chốt vào ca kế tiếp.',
                type: 'number',
                unit: 'phút',
                min: 0,
                max: 120,
            },
            {
                key: 'morning_remind_time',
                label: 'Giờ nhắc chốt ca sáng',
                help: 'Trong ngày. Ca tối dùng giờ nhắc vựa chốt ca ở trên, vào sáng hôm sau.',
                type: 'time',
            },
            {
                key: 'morning_alert_time',
                label: 'Giờ báo ca sáng chưa chốt',
                help: 'Trong ngày. Ca tối dùng giờ báo thương lái ở trên, vào sáng hôm sau.',
                type: 'time',
            },
        ],
    },
    {
        title: 'Giá cho lái',
        rows: [
            {
                key: 'bao_due_days',
                label: 'Hạn về giá cho lái',
                help: 'Tính từ lúc vựa nhận hàng. Quá hạn, CRM cảnh báo trên danh sách phiếu.',
                type: 'number',
                unit: 'ngày',
                min: 1,
                max: 30,
            },
            {
                key: 'bao_remind_time',
                label: 'Giờ nhắc vựa về giá cho lái',
                help: 'Nhắc vào các ngày sau khi nhận hàng mà phiếu còn thiếu giá cho lái.',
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

/** Danh sách giờ của ô chọn giờ: cách nhau nửa tiếng, gõ "6" là ra 06:00, 06:30, 16:00... */
function timeChoices(key: Key) {
    return timeOptions(String(form[key])).map((t) => ({ id: t, name: t }));
}

function setTime(key: Key, value: string | null) {
    if (value !== null) {
        (form as Record<Key, string | number>)[key] = value;
    }
}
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
        body: 'Cài đặt áp dụng cho mọi vựa. Giờ chốt và giờ nhắc áp dụng cả cho ca đang mở.',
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
const passwordOpen = ref(false);
</script>

<template>
    <Head title="Cài đặt" />

    <PageHeader
        title="Cài đặt"
        description="Áp dụng cho toàn bộ thương lái và các vựa"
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
    <ReportAiSettings v-if="reportAi" :status="reportAi" />

    <Banner v-if="action.errors.value.domain" tone="error">
        {{ action.errors.value.domain }}
    </Banner>

    <section
        v-for="(section, index) in SECTIONS"
        :key="section.title"
        :data-tour="index === 0 ? 'settings-sections' : undefined"
        class="crm-panel"
    >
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
                <Combobox
                    v-if="row.type === 'time'"
                    :id="`setting-${row.key}`"
                    class="w-full"
                    :model-value="String(form[row.key])"
                    :options="timeChoices(row.key)"
                    search-label="Tìm giờ, ví dụ 18:30"
                    :panel-width="220"
                    :invalid="Boolean(action.errors.value[row.key])"
                    @update:model-value="(value) => setTime(row.key, value)"
                />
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

    <section data-tour="settings-owner" class="crm-panel">
        <h2 class="crm-panel-title px-5 py-3.5">Tài khoản thương lái</h2>
        <div
            class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-3.5"
        >
            <span class="flex min-w-0 flex-[1_1_320px] flex-col">
                <span class="font-medium text-ink">
                    Số điện thoại đăng nhập
                </span>
                <span class="text-[13px] text-ink-3">
                    {{ account.name }}, tài khoản thương lái với toàn quyền.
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
                    @click="passwordOpen = true"
                >
                    <IconLock />
                    Đổi mật khẩu
                </button>
            </span>
        </div>
    </section>

    <!-- H17 Đổi mật khẩu -->
    <OwnPasswordDialog :open="passwordOpen" @close="passwordOpen = false" />
</template>
