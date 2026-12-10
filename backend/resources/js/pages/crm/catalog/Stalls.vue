<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import DetailList from '@/components/crm/DetailList.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { consumeNewFlag, useFilters } from '@/composables/useFilters';
import { date, dayMonth, moneyShort } from '@/lib/format';
import {
    IconAlert,
    IconEdit,
    IconInfo,
    IconPlus,
    IconStore,
} from '@/lib/icons';
import { canAct } from '@/lib/nav';

// T19 Danh mục sạp, cùng hộp H01 Thêm và sửa sạp, H15 Ngừng sạp, X17 Mở lại sạp.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Danh mục' },
            { title: 'Sạp', href: '/catalog/stalls' },
        ],
    },
});

type Stall = {
    id: number;
    code: string;
    name: string;
    note: string | null;
    created_at: string | null;
    is_active: boolean;
    staff_count: number;
    open_shift: {
        id: number;
        work_date: string;
        is_due: boolean;
        has_transactions: boolean;
    } | null;
    lots_count: number;
    // null: người xem không có quyền Khách của sạp.
    owing_customers_count: number | null;
    customer_debt: number | null;
};

const props = defineProps<{
    stalls: Stall[];
    can_create: boolean;
    filters: { q: string | null };
}>();

const page = usePage();
const mayEdit = computed(() => canAct(page.props.auth, 'cat_stalls'));
const filters = useFilters(props.filters);
const action = useAction();

const activeCount = computed(
    () => props.stalls.filter((s) => s.is_active).length,
);

// H01 Thêm và sửa sạp
const editor = ref<{ open: boolean; stall: Stall | null }>({
    open: false,
    stall: null,
});
const form = reactive({ code: '', name: '', note: '' });

function openEditor(stall: Stall | null) {
    action.clear();
    form.code = stall?.code ?? '';
    form.name = stall?.name ?? '';
    form.note = stall?.note ?? '';
    editor.value = { open: true, stall };
}

onMounted(() => {
    if (consumeNewFlag() && props.can_create) {
        openEditor(null);
    }
});

async function save() {
    const stall = editor.value.stall;
    const data = {
        code: form.code.trim(),
        name: form.name.trim(),
        note: form.note.trim() === '' ? null : form.note.trim(),
    };
    const done = () => (editor.value.open = false);

    if (!stall) {
        action.run('post', '/catalog/stalls', data, done);

        return;
    }

    const ok = await confirm({
        title: `Lưu thay đổi ${stall.name}?`,
        body: 'Tên và mã mới hiện ngay trên CRM và trên ứng dụng của sạp. Phiếu và đơn cũ vẫn thuộc sạp này.',
        tone: 'green',
        icon: IconEdit,
        confirmText: 'Lưu thay đổi',
        details: [
            {
                label: 'Mã sạp',
                value:
                    data.code === stall.code
                        ? 'Không đổi'
                        : `${stall.code} thành ${data.code}`,
            },
            {
                label: 'Tên sạp',
                value:
                    data.name === stall.name
                        ? 'Không đổi'
                        : `${stall.name} thành ${data.name}`,
            },
        ],
    });

    if (ok) {
        action.run('put', `/catalog/stalls/${stall.id}`, data, done);
    }
}

// H15 Ngừng sạp
const stopping = ref<Stall | null>(null);

function openStop(stall: Stall) {
    action.clear();
    stopping.value = stall;
}

function submitStop() {
    if (stopping.value) {
        action.run(
            'post',
            `/catalog/stalls/${stopping.value.id}/stop`,
            {},
            () => (stopping.value = null),
        );
    }
}

// X17 Mở lại sạp
async function reopen(stall: Stall) {
    const ok = await confirm({
        title: `Mở lại ${stall.name}?`,
        body: 'Sạp hoạt động trở lại và ca đầu tiên tự mở. Cần mở khóa hoặc tạo tài khoản nhân viên cho sạp.',
        tone: 'green',
        icon: IconStore,
        confirmText: 'Mở lại sạp',
    });

    if (ok) {
        action.run('post', `/catalog/stalls/${stall.id}/reopen`);
    }
}

function shiftText(stall: Stall): string {
    if (!stall.open_shift) {
        return 'Không có ca';
    }

    return `Ca ${dayMonth(stall.open_shift.work_date)}, ${stall.open_shift.is_due ? 'chưa chốt' : 'đang mở'}`;
}
</script>

<template>
    <Head title="Danh mục sạp" />

    <PageHeader
        title="Sạp"
        :description="`${activeCount} sạp đang hoạt động. Mỗi sạp là một đại lý riêng, không chuyển hàng qua lại.`"
    >
        <button
            v-if="can_create"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openEditor(null)"
        >
            <IconPlus />
            Thêm sạp
        </button>
    </PageHeader>

    <Banner
        v-if="action.message.value && !editor.open && !stopping"
        tone="error"
    >
        {{ action.message.value }}
    </Banner>

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 11px">
        <EmptyState
            v-if="stalls.length === 0"
            :icon="IconStore"
            :filtered="filters.active.value"
            title="Chưa có sạp nào"
            description="Thêm sạp đầu tiên để bắt đầu lập phiếu nhập hàng."
            @reset="filters.reset()"
        >
            <button
                v-if="can_create && !filters.active.value"
                type="button"
                class="crm-btn crm-btn-primary"
                @click="openEditor(null)"
            >
                <IconPlus />
                Thêm sạp
            </button>
        </EmptyState>

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Sạp</th>
                        <th>Trạng thái</th>
                        <th class="r">Nhân viên</th>
                        <th>Ca hiện tại</th>
                        <th class="r">Lô còn hàng</th>
                        <th class="r">Khách nợ</th>
                        <th>Ngày tạo</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="stall in stalls" :key="stall.id">
                        <td :title="stall.note ?? undefined">
                            <StallCode :stall="stall" with-name large />
                        </td>
                        <td>
                            <StatusBadge
                                :tone="stall.is_active ? 'ok' : 'idle'"
                                dot
                            >
                                {{
                                    stall.is_active
                                        ? 'Đang hoạt động'
                                        : 'Đã ngừng'
                                }}
                            </StatusBadge>
                        </td>
                        <td class="r">
                            <Link
                                :href="`/catalog/staff?stall_id=${stall.id}`"
                                class="hover:text-brand-strong"
                            >
                                {{ stall.staff_count }}
                            </Link>
                        </td>
                        <td>
                            <Link
                                v-if="stall.open_shift"
                                :href="`/shifts/${stall.open_shift.id}`"
                                class="hover:text-brand-strong"
                            >
                                {{ shiftText(stall) }}
                            </Link>
                            <span v-else class="text-ink-3">Không có ca</span>
                        </td>
                        <td class="r">
                            <Link
                                :href="`/stock?stall_id=${stall.id}`"
                                class="hover:text-brand-strong"
                            >
                                {{ stall.lots_count }}
                            </Link>
                        </td>
                        <td class="r">
                            <Link
                                v-if="(stall.customer_debt ?? 0) > 0"
                                :href="`/customers?stall_id=${stall.id}`"
                                class="hover:text-brand-strong"
                            >
                                {{ moneyShort(stall.customer_debt ?? 0) }}
                            </Link>
                            <span v-else class="text-ink-3">{{
                                stall.customer_debt === null ? '—' : '0đ'
                            }}</span>
                        </td>
                        <td>{{ date(stall.created_at) }}</td>
                        <td>
                            <span
                                v-if="mayEdit"
                                class="flex items-center justify-end gap-1"
                            >
                                <template v-if="stall.is_active">
                                    <button
                                        type="button"
                                        class="crm-btn crm-btn-secondary crm-btn-sm"
                                        @click="openEditor(stall)"
                                    >
                                        <IconEdit />
                                        Sửa
                                    </button>
                                    <button
                                        type="button"
                                        class="crm-btn crm-btn-danger-outline crm-btn-sm"
                                        @click="openStop(stall)"
                                    >
                                        Ngừng
                                    </button>
                                </template>
                                <button
                                    v-else
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click="reopen(stall)"
                                >
                                    Mở lại
                                </button>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <div class="crm-note crm-note-info">
        <IconInfo />
        <span>
            Sạp còn tồn hoặc còn khách nợ vẫn ngừng được; phần còn lại do sạp tự
            xử lý ngoài hệ thống.
        </span>
    </div>

    <!-- H01 Thêm và sửa sạp -->
    <Modal
        :open="editor.open"
        :title="editor.stall ? `Sửa ${editor.stall.name}` : 'Thêm sạp'"
        :width="500"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="editor.open = false"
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
                <Field
                    class="flex-[1_1_120px]"
                    label="Mã sạp"
                    required
                    :error="action.errors.value.code"
                    hint="Hiện trên ô mã, tối đa 3 ký tự"
                >
                    <input
                        v-model="form.code"
                        v-focus
                        type="text"
                        maxlength="3"
                        class="crm-input uppercase"
                        :aria-invalid="
                            action.errors.value.code ? 'true' : undefined
                        "
                    />
                </Field>
                <Field
                    class="flex-[1_1_240px]"
                    label="Tên sạp"
                    required
                    :error="action.errors.value.name"
                >
                    <input
                        v-model="form.name"
                        type="text"
                        maxlength="120"
                        class="crm-input"
                        :aria-invalid="
                            action.errors.value.name ? 'true' : undefined
                        "
                    />
                </Field>
            </div>
            <Field label="Ghi chú" :error="action.errors.value.note">
                <textarea
                    v-model="form.note"
                    rows="2"
                    maxlength="500"
                    class="crm-input"
                    placeholder="Vị trí trong chợ, người liên hệ"
                />
            </Field>
            <div v-if="!editor.stall" class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Ca đầu tiên của sạp tự mở ngay khi tạo. Tồn kho và công nợ
                    bắt đầu từ 0.
                </span>
            </div>
            <button type="submit" class="hidden" />
        </form>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="editor.open = false"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="
                    action.busy.value ||
                    form.code.trim() === '' ||
                    form.name.trim() === ''
                "
                @click="save"
            >
                <Spinner v-if="action.busy.value" />
                {{ editor.stall ? 'Lưu thay đổi' : 'Thêm sạp' }}
            </button>
        </template>
    </Modal>

    <!-- H15 Ngừng sạp -->
    <Modal
        :open="stopping !== null"
        :title="stopping ? `Ngừng ${stopping.name}?` : 'Ngừng sạp'"
        :width="500"
        :busy="action.busy.value"
        @close="stopping = null"
    >
        <div v-if="stopping" class="flex flex-col gap-3.5">
            <div
                v-if="action.message.value"
                class="crm-note crm-note-danger"
                role="alert"
            >
                <IconAlert />
                <span>{{ action.message.value }}</span>
            </div>
            <DetailList
                :rows="[
                    {
                        label: 'Lô còn hàng',
                        value: `${stopping.lots_count} lô`,
                    },
                    {
                        label: 'Khách còn nợ',
                        value:
                            stopping.customer_debt === null
                                ? 'Bạn không có quyền xem công nợ khách'
                                : `${stopping.owing_customers_count ?? 0} khách, ${moneyShort(stopping.customer_debt)}`,
                    },
                    {
                        label: 'Ca hiện tại',
                        value: stopping.open_shift
                            ? `Ngày ${dayMonth(stopping.open_shift.work_date)}, ${stopping.open_shift.is_due ? 'chưa chốt' : 'đang mở'}`
                            : 'Không có ca',
                    },
                    {
                        label: 'Nhân viên',
                        value: `${stopping.staff_count} tài khoản`,
                    },
                ]"
            />
            <div class="crm-note crm-note-warn">
                <IconAlert />
                <span>
                    Sau khi ngừng, nhân viên của sạp không đăng nhập được và
                    không lập được phiếu nhập cho sạp. Tồn và công nợ còn lại do
                    sạp tự xử lý ngoài hệ thống. Số liệu cũ vẫn xem được và sạp
                    mở lại được sau.
                </span>
            </div>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="stopping = null"
            >
                Giữ sạp hoạt động
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-danger"
                :disabled="action.busy.value"
                @click="submitStop"
            >
                <Spinner v-if="action.busy.value" />
                Ngừng sạp
            </button>
        </template>
    </Modal>
</template>
