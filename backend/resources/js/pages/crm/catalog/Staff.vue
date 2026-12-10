<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import LockDialog from '@/components/crm/dialogs/LockDialog.vue';
import PasswordDialog from '@/components/crm/dialogs/PasswordDialog.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import Field from '@/components/crm/Field.vue';
import FilterField from '@/components/crm/FilterField.vue';
import Modal from '@/components/crm/Modal.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import PasswordField from '@/components/crm/PasswordField.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { consumeNewFlag, useFilters } from '@/composables/useFilters';
import { dateTime, phone } from '@/lib/format';
import {
    IconAlert,
    IconEdit,
    IconInfo,
    IconLock,
    IconPlus,
    IconUser,
} from '@/lib/icons';
import { canAct } from '@/lib/nav';
import type { AccountRow } from '@/types';

// T20 Nhân viên sạp, cùng hộp H02 Thêm và sửa, H03 Đặt lại mật khẩu, H16 Khóa, X12 Mở khóa.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Danh mục' },
            { title: 'Nhân viên sạp', href: '/catalog/staff' },
        ],
    },
});

const props = defineProps<{
    staff: AccountRow[];
    filters: {
        q: string | null;
        stall_id: string | null;
        status: string | null;
    };
}>();

const page = usePage();
const mayEdit = computed(() => canAct(page.props.auth, 'cat_staff'));
const filters = useFilters(props.filters);
const action = useAction();
const stallsCount = computed(
    () => new Set(props.staff.map((row) => row.stall?.id).filter(Boolean)).size,
);

// H02 Thêm và sửa nhân viên
const editor = ref<{ open: boolean; account: AccountRow | null }>({
    open: false,
    account: null,
});
const form = reactive({
    name: '',
    phone: '',
    stall_id: null as number | null,
    password: '',
});

function openEditor(account: AccountRow | null) {
    action.clear();
    form.name = account?.name ?? '';
    form.phone = account?.phone ?? '';
    form.stall_id =
        account?.stall?.id ??
        (props.filters.stall_id ? Number(props.filters.stall_id) : null);
    form.password = '';
    editor.value = { open: true, account };
}

onMounted(() => {
    if (consumeNewFlag() && mayEdit.value) {
        openEditor(null);
    }
});

async function save() {
    const account = editor.value.account;
    const done = () => (editor.value.open = false);

    if (!account) {
        action.run(
            'post',
            '/catalog/staff',
            {
                name: form.name.trim(),
                phone: form.phone.trim(),
                stall_id: form.stall_id,
                password: form.password,
            },
            done,
        );

        return;
    }

    const ok = await confirm({
        title: `Lưu thay đổi nhân viên ${account.name}?`,
        body: 'Số điện thoại là tên đăng nhập. Đổi số thì nhân viên đăng nhập bằng số mới, mật khẩu giữ nguyên.',
        tone: 'green',
        icon: IconEdit,
        confirmText: 'Lưu thay đổi',
        details: [
            {
                label: 'Họ tên',
                value:
                    form.name.trim() === account.name
                        ? 'Không đổi'
                        : `${account.name} thành ${form.name.trim()}`,
            },
            {
                label: 'Số điện thoại',
                value:
                    form.phone.trim() === (account.phone ?? '')
                        ? 'Không đổi'
                        : `${account.phone ?? 'chưa có'} thành ${form.phone.trim()}`,
            },
        ],
    });

    if (ok) {
        action.run(
            'put',
            `/catalog/staff/${account.id}`,
            { name: form.name.trim(), phone: form.phone.trim() },
            done,
        );
    }
}

const resetting = ref<AccountRow | null>(null);
const locking = ref<AccountRow | null>(null);

// X12 Mở khóa
async function unlock(account: AccountRow) {
    const ok = await confirm({
        title: `Mở khóa tài khoản ${account.name}?`,
        body: `Nhân viên đăng nhập lại được bằng số điện thoại và mật khẩu cũ. Tài khoản vẫn thuộc ${account.stall?.name ?? 'sạp cũ'}.`,
        tone: 'green',
        icon: IconLock,
        confirmText: 'Mở khóa',
    });

    if (ok) {
        action.run('post', `/catalog/staff/${account.id}/unlock`);
    }
}
</script>

<template>
    <Head title="Nhân viên sạp" />

    <PageHeader
        title="Nhân viên sạp"
        :description="`${staff.length} nhân viên ở ${stallsCount} sạp, dùng ứng dụng. Nhân viên cùng sạp có cùng chức năng và đăng nhập bằng số điện thoại.`"
    >
        <button
            v-if="mayEdit"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openEditor(null)"
        >
            <IconPlus />
            Thêm nhân viên
        </button>
    </PageHeader>

    <Banner v-if="action.message.value && !editor.open" tone="error">
        {{ action.message.value }}
    </Banner>

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 11px">
        <div class="crm-filters">
            <FilterField label="Tìm nhân viên">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Tên hoặc số điện thoại"
                    @update:model-value="filters.applyLater()"
                />
            </FilterField>
            <FilterField label="Sạp" :basis="160" :max="200">
                <StallSelect
                    :model-value="filters.state.stall_id"
                    @update:model-value="
                        (id) => filters.set('stall_id', id ? String(id) : null)
                    "
                />
            </FilterField>
            <FilterField label="Trạng thái" :basis="160" :max="200">
                <select
                    class="crm-input"
                    :value="filters.state.status ?? ''"
                    @change="
                        filters.set(
                            'status',
                            ($event.target as HTMLSelectElement).value || null,
                        )
                    "
                >
                    <option value="">Tất cả</option>
                    <option value="active">Hoạt động</option>
                    <option value="locked">Đã khóa</option>
                </select>
            </FilterField>
        </div>

        <EmptyState
            v-if="staff.length === 0"
            :icon="IconUser"
            :filtered="filters.active.value"
            title="Chưa có nhân viên sạp nào"
            description="Tạo tài khoản để nhân viên đăng nhập ứng dụng của sạp."
            @reset="filters.reset()"
        >
            <button
                v-if="mayEdit && !filters.active.value"
                type="button"
                class="crm-btn crm-btn-primary"
                @click="openEditor(null)"
            >
                <IconPlus />
                Thêm nhân viên
            </button>
        </EmptyState>

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Họ tên</th>
                        <th>Số điện thoại đăng nhập</th>
                        <th>Sạp</th>
                        <th>Trạng thái</th>
                        <th>Đăng nhập gần nhất</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in staff" :key="row.id">
                        <td>
                            <span class="flex items-center gap-2.5">
                                <span
                                    class="flex size-[30px] flex-none items-center justify-center rounded-full bg-idle-bg text-[11px] font-semibold text-idle-fg"
                                >
                                    {{ row.initials }}
                                </span>
                                <span class="font-medium">{{ row.name }}</span>
                            </span>
                        </td>
                        <td>{{ phone(row.phone) }}</td>
                        <td><StallCode :stall="row.stall" with-name /></td>
                        <td>
                            <StatusBadge
                                :tone="row.is_active ? 'ok' : 'danger'"
                                dot
                            >
                                {{ row.is_active ? 'Hoạt động' : 'Đã khóa' }}
                            </StatusBadge>
                        </td>
                        <td>
                            <template v-if="row.last_login_at">
                                {{ dateTime(row.last_login_at)
                                }}<template v-if="row.last_login_device"
                                    >, {{ row.last_login_device }}</template
                                >
                            </template>
                            <span v-else class="text-ink-3">
                                Chưa đăng nhập
                            </span>
                        </td>
                        <td>
                            <span
                                v-if="mayEdit"
                                class="flex items-center justify-end gap-1"
                            >
                                <button
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click="openEditor(row)"
                                >
                                    <IconEdit />
                                    Sửa
                                </button>
                                <button
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click="resetting = row"
                                >
                                    <IconLock />
                                    Đặt lại mật khẩu
                                </button>
                                <button
                                    v-if="row.is_active"
                                    type="button"
                                    class="crm-btn crm-btn-danger-outline crm-btn-sm"
                                    @click="locking = row"
                                >
                                    Khóa
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click="unlock(row)"
                                >
                                    Mở khóa
                                </button>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <!-- H02 Thêm và sửa nhân viên -->
    <Modal
        :open="editor.open"
        :title="editor.account ? 'Sửa nhân viên' : 'Thêm nhân viên'"
        :width="520"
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
                    class="flex-[1_1_220px]"
                    label="Họ tên"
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
                <Field
                    class="flex-[1_1_180px]"
                    label="Số điện thoại"
                    required
                    :error="action.errors.value.phone"
                    hint="Dùng để đăng nhập ứng dụng"
                >
                    <input
                        v-model="form.phone"
                        type="tel"
                        inputmode="numeric"
                        maxlength="20"
                        autocomplete="off"
                        class="crm-input"
                        :aria-invalid="
                            action.errors.value.phone ? 'true' : undefined
                        "
                    />
                </Field>
            </div>
            <div class="flex flex-wrap gap-3.5">
                <Field
                    class="flex-[1_1_180px]"
                    label="Sạp"
                    required
                    :error="action.errors.value.stall_id"
                    :hint="
                        editor.account
                            ? 'Nhân viên không chuyển sạp'
                            : undefined
                    "
                >
                    <StallSelect
                        v-model="form.stall_id"
                        :all-label="null"
                        active-only
                        :disabled="editor.account !== null"
                        :invalid="!!action.errors.value.stall_id"
                    />
                </Field>
                <Field
                    v-if="!editor.account"
                    class="flex-[1_1_180px]"
                    label="Mật khẩu ban đầu"
                    required
                    :error="action.errors.value.password"
                    hint="Ít nhất 8 ký tự, có cả chữ và số"
                >
                    <PasswordField
                        v-model="form.password"
                        start-shown
                        :invalid="!!action.errors.value.password"
                    />
                </Field>
            </div>
            <div class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Mỗi nhân viên thuộc một sạp và không chuyển sạp. Khi đổi
                    sạp, khóa tài khoản này rồi tạo tài khoản mới.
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
                    form.name.trim() === '' ||
                    form.phone.trim() === '' ||
                    (!editor.account &&
                        (form.stall_id === null || form.password.length < 8))
                "
                @click="save"
            >
                <Spinner v-if="action.busy.value" />
                {{ editor.account ? 'Lưu thay đổi' : 'Thêm nhân viên' }}
            </button>
        </template>
    </Modal>

    <PasswordDialog
        :open="resetting !== null"
        :account="resetting"
        :url="`/catalog/staff/${resetting?.id}/password`"
        kind="stall"
        @close="resetting = null"
    />
    <LockDialog
        :open="locking !== null"
        :account="locking"
        :url="`/catalog/staff/${locking?.id}/lock`"
        kind="stall"
        @close="locking = null"
    />
</template>
