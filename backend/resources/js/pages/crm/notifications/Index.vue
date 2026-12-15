<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import TabBar from '@/components/crm/TabBar.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { consumeNewFlag, visitWith } from '@/composables/useFilters';
import { date, dateTime, time } from '@/lib/format';
import { IconAlert, IconBell, IconInfo, IconSend } from '@/lib/icons';
import { notificationLook, notificationTarget } from '@/lib/notifications';
import type { NotificationItem } from '@/lib/notifications';
import type { Paged, StallRef } from '@/types';

// T23 Thông báo: hộp thư của người đang đăng nhập, thẻ Thông báo chung đã gửi, và hộp H12 Soạn thông báo chung.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Hệ thống' },
            { title: 'Thông báo', href: '/notifications' },
        ],
    },
});

const props = defineProps<{
    tab: 'inbox' | 'sent';
    notifications: Paged<NotificationItem>;
    unread_count: number;
    sent_count: number;
    announcements:
        | {
              id: number;
              title: string;
              body: string;
              all_stalls: boolean;
              stalls: StallRef[];
              recipients_count: number;
              read_count: number;
              sent_by: string | null;
              created_at: string;
          }[]
        | null;
    can_view_sent: boolean;
    can_send: boolean;
    /** Số nhân viên sẽ nhận theo mã vựa; null khi không có quyền gửi. */
    staff_counts: Record<string, number> | null;
    /** Máy chủ đã cài Firebase: thông báo hiện ngay trên máy của nhân viên vựa. */
    push_enabled: boolean;
    /** Số máy sẽ nhận thông báo đẩy theo mã vựa; null khi chưa cài Firebase hoặc không có quyền gửi. */
    push_devices: Record<string, number> | null;
    filters: { unread: boolean };
}>();

const page = usePage();
const action = useAction();
const stalls = computed(() =>
    (page.props.auth.stalls ?? []).filter((s) => s.is_active),
);

function open(item: NotificationItem) {
    const target = notificationTarget(item);

    if (item.read_at === null) {
        // Đánh dấu đã đọc rồi mới mở chứng từ liên quan.
        router.post(
            `/notifications/${item.id}/read`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (target !== '/notifications') {
                        router.visit(target);
                    }
                },
            },
        );

        return;
    }

    if (target !== '/notifications') {
        router.visit(target);
    }
}

function readAll() {
    action.run('post', '/notifications/read-all');
}

// H12 Soạn thông báo chung
const composing = ref(false);
const form = reactive({
    all: true,
    stall_ids: [] as number[],
    title: '',
    body: '',
});

function openCompose() {
    action.clear();
    form.all = true;
    form.stall_ids = [];
    form.title = '';
    form.body = '';
    composing.value = true;
}

onMounted(() => {
    if (consumeNewFlag() && props.can_send) {
        openCompose();
    }
});

const targets = computed(() =>
    form.all
        ? stalls.value
        : stalls.value.filter((s) => form.stall_ids.includes(s.id)),
);

const recipients = computed(() =>
    targets.value.reduce(
        (sum, stall) => sum + (props.staff_counts?.[stall.id] ?? 0),
        0,
    ),
);

const pushDevices = computed(() =>
    targets.value.reduce(
        (sum, stall) => sum + (props.push_devices?.[stall.id] ?? 0),
        0,
    ),
);

async function send() {
    // X14
    const ok = await confirm({
        title: `Gửi thông báo tới ${targets.value.length} vựa?`,
        body: 'Thông báo đã gửi không thu hồi được.',
        tone: 'green',
        icon: IconSend,
        confirmText: 'Gửi thông báo',
        details: [
            {
                label: 'Gửi tới',
                value: `${
                    form.all
                        ? 'Tất cả vựa trong phạm vi của bạn'
                        : targets.value.map((s) => s.name).join(', ')
                }, ${recipients.value} nhân viên`,
            },
            {
                label: 'Thông báo đẩy',
                value: props.push_enabled
                    ? `${pushDevices.value} máy hiện ngay trên màn hình`
                    : 'Chưa bật, nhân viên thấy khi mở ứng dụng',
            },
            { label: 'Tiêu đề', value: form.title.trim() },
        ],
    });

    if (ok) {
        action.run(
            'post',
            '/announcements',
            {
                title: form.title.trim(),
                body: form.body.trim(),
                all_stalls: form.all,
                stall_ids: form.all ? [] : form.stall_ids,
            },
            () => (composing.value = false),
        );
    }
}
</script>

<template>
    <Head title="Thông báo" />

    <PageHeader
        title="Thông báo"
        :description="
            tab === 'sent'
                ? 'Các thông báo chung thương lái đã gửi cho vựa.'
                : unread_count > 0
                  ? `${unread_count} thông báo chưa đọc`
                  : 'Không có thông báo nào chưa đọc'
        "
    >
        <button
            v-if="tab === 'inbox' && unread_count > 0"
            type="button"
            class="crm-btn crm-btn-secondary"
            :disabled="action.busy.value"
            @click="readAll"
        >
            Đánh dấu đã đọc hết
        </button>
        <button
            v-if="can_send"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openCompose"
        >
            <IconSend />
            Soạn thông báo chung
        </button>
    </PageHeader>

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 11px">
        <TabBar
            v-if="can_view_sent"
            :tabs="[
                {
                    value: 'inbox',
                    label: 'Gửi tới thương lái',
                    count: unread_count,
                },
                {
                    value: 'sent',
                    label: 'Thông báo chung đã gửi',
                    count: sent_count,
                },
            ]"
            :model-value="tab"
            @update:model-value="
                (value) =>
                    router.visit(
                        value === 'sent'
                            ? '/notifications?tab=sent'
                            : '/notifications',
                    )
            "
        />

        <template v-if="tab === 'inbox'">
            <EmptyState
                v-if="notifications.data.length === 0"
                :icon="IconBell"
                :filtered="filters.unread"
                title="Chưa có thông báo nào"
                description="Hệ thống báo khi vựa nhận thiếu hàng, quá hạn giá cho lái hoặc chưa chốt ca."
                @reset="visitWith({ unread: null, page: null })"
            />

            <ul v-else data-tour="list" class="divide-y divide-line">
                <li v-for="item in notifications.data" :key="item.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-3 px-5 py-3 text-left hover:bg-subtle"
                        :class="{ 'bg-row-hover': item.read_at === null }"
                        @click="open(item)"
                    >
                        <span
                            class="size-2 flex-none rounded-full"
                            :class="{ 'bg-alert': item.read_at === null }"
                            :aria-label="
                                item.read_at === null ? 'Chưa đọc' : undefined
                            "
                        />
                        <span
                            class="flex size-[34px] flex-none items-center justify-center rounded-[9px]"
                            :class="
                                item.read_at === null
                                    ? notificationLook(item).box
                                    : 'bg-idle-bg text-idle-fg'
                            "
                        >
                            <component :is="notificationLook(item).icon" />
                        </span>
                        <span class="flex min-w-0 flex-1 flex-col">
                            <span
                                class="text-ink"
                                :class="
                                    item.read_at === null
                                        ? 'font-semibold'
                                        : 'font-medium'
                                "
                            >
                                {{ item.title }}
                            </span>
                            <span class="text-[13px] text-ink-3">
                                {{ item.body }}
                            </span>
                        </span>
                        <span
                            class="flex-none text-xs whitespace-nowrap text-ink-3"
                        >
                            {{ dateTime(item.created_at) }}
                        </span>
                    </button>
                </li>
            </ul>

            <Pagination
                v-if="notifications.data.length > 0"
                :meta="notifications.meta"
                unit="thông báo"
            />
        </template>

        <template v-else>
            <EmptyState
                v-if="!announcements || announcements.length === 0"
                :icon="IconSend"
                title="Chưa gửi thông báo chung nào"
                description="Thông báo chung tới mọi nhân viên của các vựa được chọn, hiện trên ứng dụng của vựa."
            >
                <button
                    v-if="can_send"
                    type="button"
                    class="crm-btn crm-btn-primary"
                    @click="openCompose"
                >
                    <IconSend />
                    Soạn thông báo chung
                </button>
            </EmptyState>

            <div v-else class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Tiêu đề và nội dung</th>
                            <th>Gửi tới</th>
                            <th>Thời gian gửi</th>
                            <th>Đã xem</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in announcements"
                            :key="item.id"
                            :title="
                                item.sent_by
                                    ? `Người gửi: ${item.sent_by}`
                                    : undefined
                            "
                        >
                            <td class="wrap max-w-xl">
                                <span class="flex flex-col">
                                    <span class="font-medium">
                                        {{ item.title }}
                                    </span>
                                    <span
                                        class="text-xs whitespace-pre-line text-ink-3"
                                    >
                                        {{ item.body }}
                                    </span>
                                </span>
                            </td>
                            <td class="wrap">
                                {{
                                    item.all_stalls
                                        ? 'Tất cả vựa'
                                        : item.stalls
                                              .map((s) => s.name)
                                              .join(', ')
                                }}
                            </td>
                            <td>
                                {{ date(item.created_at) }}
                                {{ time(item.created_at) }}
                            </td>
                            <td>
                                {{ item.read_count }} trên
                                {{ item.recipients_count }} nhân viên
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </section>

    <!-- H12 Soạn thông báo chung -->
    <Modal
        :open="composing"
        title="Soạn thông báo chung"
        :width="560"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="composing = false"
    >
        <div class="flex flex-col gap-3.5">
            <div
                v-if="action.errors.value.domain"
                class="crm-note crm-note-danger"
                role="alert"
            >
                <IconAlert />
                <span>{{ action.errors.value.domain }}</span>
            </div>
            <div class="crm-field">
                <span>
                    Gửi tới
                    <span class="text-danger-fg" aria-hidden="true">*</span>
                </span>
                <div class="flex flex-wrap gap-x-5" role="radiogroup">
                    <label
                        class="flex h-[34px] cursor-pointer items-center gap-2 font-normal text-ink"
                    >
                        <input v-model="form.all" type="radio" :value="true" />
                        Tất cả vựa
                    </label>
                    <label
                        class="flex h-[34px] cursor-pointer items-center gap-2 font-normal text-ink"
                    >
                        <input v-model="form.all" type="radio" :value="false" />
                        Chọn vựa
                    </label>
                </div>
                <div v-if="!form.all" class="flex flex-wrap gap-2">
                    <label
                        v-for="stall in stalls"
                        :key="stall.id"
                        class="flex h-8 cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 font-normal text-ink"
                        :class="
                            form.stall_ids.includes(stall.id)
                                ? 'border-brand bg-brand-tint'
                                : 'border-field bg-card'
                        "
                    >
                        <input
                            v-model="form.stall_ids"
                            type="checkbox"
                            :value="stall.id"
                        />
                        {{ stall.name }}
                    </label>
                </div>
                <span
                    v-if="action.errors.value.stall_ids"
                    class="flex items-center gap-1 text-[12.5px] font-medium text-danger-fg"
                    role="alert"
                >
                    <IconAlert />
                    {{ action.errors.value.stall_ids }}
                </span>
                <span v-else class="text-xs font-normal text-ink-3">
                    Mọi nhân viên của vựa được chọn đều nhận trong ứng dụng{{
                        push_enabled
                            ? ', máy đã cho phép thông báo thì hiện ngay trên màn hình'
                            : ''
                    }}
                </span>
            </div>
            <div v-if="!push_enabled" class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Máy chủ chưa cài Firebase nên chưa có thông báo đẩy. Nhân
                    viên vẫn thấy thông báo khi mở ứng dụng.
                </span>
            </div>
            <Field label="Tiêu đề" required :error="action.errors.value.title">
                <input
                    v-model="form.title"
                    type="text"
                    maxlength="150"
                    class="crm-input"
                    :aria-invalid="
                        action.errors.value.title ? 'true' : undefined
                    "
                />
            </Field>
            <Field label="Nội dung" required :error="action.errors.value.body">
                <textarea
                    v-model="form.body"
                    rows="4"
                    maxlength="2000"
                    class="crm-input"
                    :aria-invalid="
                        action.errors.value.body ? 'true' : undefined
                    "
                />
            </Field>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="composing = false"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="
                    action.busy.value ||
                    form.title.trim().length < 2 ||
                    form.body.trim().length < 2 ||
                    targets.length === 0
                "
                @click="send"
            >
                <Spinner v-if="action.busy.value" />
                Gửi thông báo
            </button>
        </template>
    </Modal>
</template>
