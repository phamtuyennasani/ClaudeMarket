<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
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
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { dateTime, fold, phone } from '@/lib/format';
import { IconAlert, IconInfo, IconLock, IconPlus } from '@/lib/icons';
import type { AccountRow } from '@/types';

// T26 Nhân viên đầu mối, cùng hộp H19 Thêm nhân viên, H20 Đặt lại mật khẩu, H21 Khóa, X22 Mở khóa.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Hệ thống' },
            { title: 'Nhân viên đầu mối', href: '/team' },
        ],
    },
});

const props = defineProps<{
    members: AccountRow[];
    templates: {
        key: string;
        label: string;
        can_view_cost: boolean;
        levels: Record<string, number>;
    }[];
}>();

const page = usePage();
const action = useAction();
const term = ref('');
const status = ref<'active' | 'locked' | null>(null);
const stallFilter = ref<number | null>(null);

const stallNames = computed(
    () => new Map((page.props.auth.stalls ?? []).map((s) => [s.id, s.name])),
);

const rows = computed(() => {
    const needle = fold(term.value);

    return props.members.filter(
        (m) =>
            (status.value === null ||
                (status.value === 'active') === m.is_active) &&
            (stallFilter.value === null ||
                m.is_owner ||
                m.stall_scope !== 'selected' ||
                (m.stall_ids ?? []).includes(stallFilter.value)) &&
            (needle === '' || fold(`${m.name} ${m.phone}`).includes(needle)),
    );
});

function scope(member: AccountRow): string {
    if (member.is_owner || member.stall_scope !== 'selected') {
        return 'Tất cả sạp';
    }

    const names = (member.stall_ids ?? []).map(
        (id) => stallNames.value.get(id) ?? `Sạp ${id}`,
    );

    return names.length === 0 ? 'Chưa gán sạp nào' : names.join(', ');
}

// H19 Thêm nhân viên đầu mối
const adding = ref(false);
const form = reactive({
    name: '',
    phone: '',
    password: '',
    template: 'viewer',
});

function openAdd() {
    action.clear();
    form.name = '';
    form.phone = '';
    form.password = '';
    form.template = props.templates.at(-1)?.key ?? 'viewer';
    adding.value = true;
}

function submitAdd() {
    // Máy chủ chuyển thẳng sang trang Phân quyền của tài khoản mới.
    action.run('post', '/team', {
        name: form.name.trim(),
        phone: form.phone.trim(),
        password: form.password,
        template: form.template,
    });
}

const resetting = ref<AccountRow | null>(null);
const locking = ref<AccountRow | null>(null);

// X22 Mở khóa
async function unlock(member: AccountRow) {
    const ok = await confirm({
        title: `Mở khóa tài khoản ${member.name}?`,
        body: 'Nhân viên đăng nhập lại CRM được bằng số điện thoại và mật khẩu cũ, với các quyền đã cấp trước khi khóa.',
        tone: 'green',
        icon: IconLock,
        confirmText: 'Mở khóa',
    });

    if (ok) {
        action.run('post', `/team/${member.id}/unlock`);
    }
}
</script>

<template>
    <Head title="Nhân viên đầu mối" />

    <PageHeader
        title="Nhân viên đầu mối"
        :description="`${members.filter((m) => !m.is_owner).length} nhân viên dùng CRM cùng chủ đầu mối. Chỉ chủ đầu mối tạo tài khoản và cấp quyền.`"
    >
        <button type="button" class="crm-btn crm-btn-primary" @click="openAdd">
            <IconPlus />
            Thêm nhân viên
        </button>
    </PageHeader>

    <Banner v-if="action.message.value && !adding" tone="error">
        {{ action.message.value }}
    </Banner>

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 11px">
        <div class="crm-filters">
            <FilterField label="Tìm nhân viên">
                <SearchInput
                    v-model="term"
                    placeholder="Tên hoặc số điện thoại"
                />
            </FilterField>
            <FilterField label="Phạm vi sạp" :basis="160" :max="200">
                <select v-model="stallFilter" class="crm-input">
                    <option :value="null">Tất cả</option>
                    <option
                        v-for="stall in page.props.auth.stalls ?? []"
                        :key="stall.id"
                        :value="stall.id"
                    >
                        {{ stall.name }}
                    </option>
                </select>
            </FilterField>
            <FilterField label="Trạng thái" :basis="160" :max="200">
                <select v-model="status" class="crm-input">
                    <option :value="null">Tất cả</option>
                    <option value="active">Hoạt động</option>
                    <option value="locked">Đã khóa</option>
                </select>
            </FilterField>
        </div>

        <EmptyState
            v-if="rows.length === 0"
            filtered
            @reset="
                term = '';
                status = null;
                stallFilter = null;
            "
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Họ tên</th>
                        <th>Quyền</th>
                        <th>Phạm vi sạp</th>
                        <th>Trạng thái</th>
                        <th>Đăng nhập gần nhất</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="member in rows" :key="member.id">
                        <td>
                            <span class="flex items-center gap-2.5">
                                <span
                                    class="flex size-[30px] flex-none items-center justify-center rounded-full bg-idle-bg text-[11px] font-semibold text-idle-fg"
                                >
                                    {{ member.initials }}
                                </span>
                                <span class="flex flex-col">
                                    <span class="font-medium">
                                        {{ member.name }}
                                    </span>
                                    <span class="text-xs text-ink-3">
                                        {{ phone(member.phone) }}
                                    </span>
                                </span>
                            </span>
                        </td>
                        <td>
                            <span class="flex flex-col items-start gap-[3px]">
                                <span class="font-medium">
                                    {{
                                        member.is_owner
                                            ? 'Toàn quyền'
                                            : (member.template_label ??
                                              'Tùy chỉnh')
                                    }}
                                </span>
                                <span class="text-xs text-ink-3">
                                    <template v-if="member.is_owner">
                                        Mọi chức năng, kể cả giá vốn
                                    </template>
                                    <template v-else-if="member.summary">
                                        {{ member.summary.act }} mục được thao
                                        tác, {{ member.summary.view }} mục chỉ
                                        xem
                                    </template>
                                </span>
                                <StatusBadge
                                    v-if="
                                        !member.is_owner && member.can_view_cost
                                    "
                                    tone="violet"
                                >
                                    Thấy giá vốn
                                </StatusBadge>
                            </span>
                        </td>
                        <td class="wrap max-w-56">{{ scope(member) }}</td>
                        <td>
                            <StatusBadge
                                :tone="member.is_active ? 'ok' : 'danger'"
                                dot
                            >
                                {{ member.is_active ? 'Hoạt động' : 'Đã khóa' }}
                            </StatusBadge>
                        </td>
                        <td>
                            <template v-if="member.last_login_at">
                                {{ dateTime(member.last_login_at) }}
                            </template>
                            <span v-else class="text-ink-3">
                                Chưa đăng nhập
                            </span>
                        </td>
                        <td>
                            <span
                                v-if="member.is_owner"
                                class="block text-right text-ink-3"
                            >
                                Tài khoản chủ, không khóa được
                            </span>
                            <span
                                v-else
                                class="flex items-center justify-end gap-1"
                            >
                                <Link
                                    :href="`/team/${member.id}/permissions`"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                >
                                    Phân quyền
                                </Link>
                                <button
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click="resetting = member"
                                >
                                    Đặt lại mật khẩu
                                </button>
                                <button
                                    v-if="member.is_active"
                                    type="button"
                                    class="crm-btn crm-btn-danger-outline crm-btn-sm"
                                    @click="locking = member"
                                >
                                    Khóa
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click="unlock(member)"
                                >
                                    Mở khóa
                                </button>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="border-t border-line px-5 py-3 text-[13px] text-ink-3">
            Nhân viên bán hàng ở sạp dùng ứng dụng và quản lý ở mục
            <Link href="/catalog/staff" class="crm-link">
                Danh mục, Nhân viên sạp</Link
            >.
        </div>
    </section>

    <!-- H19 Thêm nhân viên đầu mối -->
    <Modal
        :open="adding"
        title="Thêm nhân viên đầu mối"
        :width="520"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="adding = false"
    >
        <form class="flex flex-col gap-3.5" @submit.prevent="submitAdd">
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
                    hint="Dùng để đăng nhập CRM"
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
                    label="Mật khẩu ban đầu"
                    required
                    :error="action.errors.value.password"
                    hint="Ít nhất 8 ký tự"
                >
                    <PasswordField
                        v-model="form.password"
                        start-shown
                        :invalid="!!action.errors.value.password"
                    />
                </Field>
                <Field
                    class="flex-[1_1_180px]"
                    label="Mẫu quyền"
                    required
                    :error="action.errors.value.template"
                    hint="Chỉnh từng mục ở bước sau"
                >
                    <select v-model="form.template" class="crm-input">
                        <option
                            v-for="template in templates"
                            :key="template.key"
                            :value="template.key"
                        >
                            {{ template.label
                            }}{{
                                template.can_view_cost ? ', thấy giá vốn' : ''
                            }}
                        </option>
                    </select>
                </Field>
            </div>
            <div class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Tài khoản mới chưa được gán sạp nào. Bước tiếp theo là chọn
                    sạp và chỉnh quyền theo từng chức năng.
                </span>
            </div>
            <button type="submit" class="hidden" />
        </form>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="adding = false"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="
                    action.busy.value ||
                    form.name.trim().length < 2 ||
                    form.phone.trim() === '' ||
                    form.password.length < 8
                "
                @click="submitAdd"
            >
                <Spinner v-if="action.busy.value" />
                Thêm và phân quyền
            </button>
        </template>
    </Modal>

    <PasswordDialog
        :open="resetting !== null"
        :account="resetting"
        :url="`/team/${resetting?.id}/password`"
        kind="team"
        @close="resetting = null"
    />
    <LockDialog
        :open="locking !== null"
        :account="locking"
        :url="`/team/${locking?.id}/lock`"
        kind="team"
        @close="locking = null"
    />
</template>
