<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import Combobox from '@/components/crm/Combobox.vue';
import type { ComboOption } from '@/components/crm/Combobox.vue';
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

// T19 Danh mục vựa, cùng hộp H01 Thêm và sửa vựa, H15 Ngừng vựa, X17 Mở lại vựa.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Danh mục' },
            { title: 'Vựa', href: '/catalog/stalls' },
        ],
    },
});

type Stall = {
    id: number;
    code: string;
    name: string;
    note: string | null;
    // Tài khoản nhận chuyển khoản: app tạo mã QR khi có đủ ngân hàng và số tài khoản.
    bank_bin: string | null;
    bank_account_no: string | null;
    bank_account_name: string | null;
    /** Số ca mỗi ngày đang chọn. */
    shift_mode: ShiftMode;
    /** Ngày lần đổi gần nhất bắt đầu áp dụng, null khi đã áp dụng. */
    shift_mode_pending_from: string | null;
    /** Đổi lúc này thì áp dụng từ ngày này. */
    shift_mode_change_from: string;
    created_at: string | null;
    is_active: boolean;
    staff_count: number;
    open_shift: {
        id: number;
        work_date: string;
        label: string;
        is_due: boolean;
        has_transactions: boolean;
    } | null;
    lots_count: number;
    // null: người xem không có quyền Khách của vựa.
    owing_customers_count: number | null;
    customer_debt: number | null;
};

type ShiftMode = 'one' | 'two';

const MODES: { id: ShiftMode; name: string; help: string }[] = [
    {
        id: 'one',
        name: '1 ca mỗi ngày',
        help: 'Chốt vào sáng hôm sau.',
    },
    {
        id: 'two',
        name: '2 ca mỗi ngày',
        help: 'Ca sáng và ca tối, mỗi ca kiểm tồn và chốt riêng.',
    },
];

type Bank = { bin: string; short_name: string; name: string };

const props = defineProps<{
    stalls: Stall[];
    can_create: boolean;
    banks: Bank[];
    filters: { q: string | null };
}>();

const bankOptions = computed<ComboOption<string>[]>(() =>
    // Tên đầy đủ dài ("Ngân hàng TMCP Ngoại Thương Việt Nam") nên chỉ để tìm, không hiện.
    props.banks.map((b) => ({
        id: b.bin,
        name: b.short_name,
        keywords: b.name,
    })),
);

function bankLabel(stall: Stall): string | null {
    if (!stall.bank_bin || !stall.bank_account_no) {
        return null;
    }

    const bank = props.banks.find((b) => b.bin === stall.bank_bin);

    return `${bank?.short_name ?? stall.bank_bin} ${stall.bank_account_no}`;
}

const page = usePage();
const mayEdit = computed(() => canAct(page.props.auth, 'cat_stalls'));
const filters = useFilters(props.filters);
const action = useAction();

const activeCount = computed(
    () => props.stalls.filter((s) => s.is_active).length,
);

// H01 Thêm và sửa vựa
const editor = ref<{ open: boolean; stall: Stall | null }>({
    open: false,
    stall: null,
});
const form = reactive({
    code: '',
    name: '',
    note: '',
    shift_mode: 'one' as ShiftMode,
    bank_bin: null as string | null,
    bank_account_no: '',
    bank_account_name: '',
});

function openEditor(stall: Stall | null) {
    action.clear();
    form.code = stall?.code ?? '';
    form.name = stall?.name ?? '';
    form.note = stall?.note ?? '';
    form.shift_mode = stall?.shift_mode ?? 'one';
    form.bank_bin = stall?.bank_bin ?? null;
    form.bank_account_no = stall?.bank_account_no ?? '';
    form.bank_account_name = stall?.bank_account_name ?? '';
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
        shift_mode: form.shift_mode,
        bank_bin: form.bank_bin,
        bank_account_no:
            form.bank_account_no.trim() === ''
                ? null
                : form.bank_account_no.trim(),
        bank_account_name:
            form.bank_account_name.trim() === ''
                ? null
                : form.bank_account_name.trim(),
    };
    const done = () => (editor.value.open = false);

    if (!stall) {
        action.run('post', '/catalog/stalls', data, done);

        return;
    }

    const ok = await confirm({
        title: `Lưu thay đổi ${stall.name}?`,
        body: 'Tên và mã mới hiện ngay trên CRM và trên ứng dụng của vựa. Phiếu và đơn cũ vẫn thuộc vựa này.',
        tone: 'green',
        icon: IconEdit,
        confirmText: 'Lưu thay đổi',
        details: [
            {
                label: 'Mã vựa',
                value:
                    data.code === stall.code
                        ? 'Không đổi'
                        : `${stall.code} thành ${data.code}`,
            },
            {
                label: 'Tên vựa',
                value:
                    data.name === stall.name
                        ? 'Không đổi'
                        : `${stall.name} thành ${data.name}`,
            },
            ...(data.shift_mode === stall.shift_mode
                ? []
                : [{ label: 'Số ca mỗi ngày', value: modeChange(stall) }]),
        ],
    });

    if (ok) {
        action.run('put', `/catalog/stalls/${stall.id}`, data, done);
    }
}

/** "2 ca mỗi ngày, từ ngày 16/12"; lần đổi trước chưa áp dụng mà chọn lại thì là hủy lần đổi đó. */
function modeChange(stall: Stall): string {
    const name = form.shift_mode === 'two' ? '2 ca' : '1 ca';

    return stall.shift_mode_pending_from
        ? `Giữ ${name}, hủy lần đổi từ ngày ${dayMonth(stall.shift_mode_pending_from)}`
        : `${name}, từ ngày ${dayMonth(stall.shift_mode_change_from)}`;
}

const modeNote = computed(() => {
    const stall = editor.value.stall;

    if (!stall) {
        return null;
    }

    if (form.shift_mode !== stall.shift_mode) {
        return stall.shift_mode_pending_from
            ? `${modeChange(stall)}.`
            : `Áp dụng từ ngày ${dayMonth(stall.shift_mode_change_from)}. Ca đang mở vẫn chốt như cũ.${form.shift_mode === 'two' ? ' Cập nhật app trên mọi máy của vựa trước ngày đó.' : ''}`;
    }

    return stall.shift_mode_pending_from
        ? `Bắt đầu áp dụng từ ngày ${dayMonth(stall.shift_mode_pending_from)}.`
        : null;
});

/** Dòng phụ ở cột ca: chỉ ghi khi vựa bán 2 ca hoặc sắp đổi số ca. */
function modeText(stall: Stall): string | null {
    const name = stall.shift_mode === 'two' ? '2 ca mỗi ngày' : '1 ca mỗi ngày';

    if (stall.shift_mode_pending_from) {
        return `${name} từ ${dayMonth(stall.shift_mode_pending_from)}`;
    }

    return stall.shift_mode === 'two' ? name : null;
}

// H15 Ngừng vựa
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

// X17 Mở lại vựa
async function reopen(stall: Stall) {
    const ok = await confirm({
        title: `Mở lại ${stall.name}?`,
        body: 'Vựa hoạt động trở lại và ca đầu tiên tự mở. Cần mở khóa hoặc tạo tài khoản nhân viên cho vựa.',
        tone: 'green',
        icon: IconStore,
        confirmText: 'Mở lại vựa',
    });

    if (ok) {
        action.run('post', `/catalog/stalls/${stall.id}/reopen`);
    }
}

function shiftText(stall: Stall): string {
    if (!stall.open_shift) {
        return 'Không có ca';
    }

    return `${stall.open_shift.label}, ${stall.open_shift.is_due ? 'chưa chốt' : 'đang mở'}`;
}
</script>

<template>
    <Head title="Danh mục vựa" />

    <PageHeader
        title="Vựa"
        :description="`${activeCount} vựa đang hoạt động. Mỗi vựa là một đại lý riêng, không chuyển hàng qua lại.`"
    >
        <button
            v-if="can_create"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openEditor(null)"
        >
            <IconPlus />
            Thêm vựa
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
            title="Chưa có vựa nào"
            description="Thêm vựa đầu tiên để bắt đầu lập phiếu nhập hàng."
            @reset="filters.reset()"
        >
            <button
                v-if="can_create && !filters.active.value"
                type="button"
                class="crm-btn crm-btn-primary"
                @click="openEditor(null)"
            >
                <IconPlus />
                Thêm vựa
            </button>
        </EmptyState>

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Vựa</th>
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
                            <div
                                class="mt-0.5 text-[12.5px] text-ink-3"
                                :data-test="`stall-bank-${stall.id}`"
                            >
                                {{
                                    bankLabel(stall) ??
                                    'Chưa có tài khoản nhận tiền'
                                }}
                            </div>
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
                            <div
                                v-if="modeText(stall)"
                                class="mt-0.5 text-[12.5px] text-ink-3"
                                :data-test="`stall-mode-${stall.id}`"
                            >
                                {{ modeText(stall) }}
                            </div>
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
            Vựa còn tồn hoặc còn khách nợ vẫn ngừng được; phần còn lại do vựa tự
            xử lý ngoài hệ thống.
        </span>
    </div>

    <!-- H01 Thêm và sửa vựa -->
    <Modal
        :open="editor.open"
        :title="editor.stall ? `Sửa ${editor.stall.name}` : 'Thêm vựa'"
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
                    label="Mã vựa"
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
                    label="Tên vựa"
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
            <fieldset class="flex flex-col gap-1.5">
                <legend class="mb-1.5 text-[13px] font-medium text-ink">
                    Số ca mỗi ngày
                </legend>
                <label
                    v-for="mode in MODES"
                    :key="mode.id"
                    class="flex cursor-pointer items-start gap-2"
                >
                    <input
                        v-model="form.shift_mode"
                        type="radio"
                        name="shift-mode"
                        class="mt-1"
                        :value="mode.id"
                    />
                    <span>
                        {{ mode.name }}
                        <span class="block text-[12.5px] text-ink-3">
                            {{ mode.help }}
                        </span>
                    </span>
                </label>
                <span
                    v-if="modeNote"
                    class="text-[12.5px] font-medium text-warn-fg"
                    data-test="shift-mode-note"
                >
                    {{ modeNote }}
                </span>
            </fieldset>
            <div class="flex flex-wrap gap-3.5">
                <Field
                    class="flex-[1_1_200px]"
                    label="Ngân hàng nhận tiền"
                    :error="action.errors.value.bank_bin"
                >
                    <Combobox
                        v-model="form.bank_bin"
                        :options="bankOptions"
                        placeholder="Chưa chọn"
                        search-label="Tìm ngân hàng"
                        clearable
                        :panel-width="360"
                        :invalid="!!action.errors.value.bank_bin"
                    />
                </Field>
                <Field
                    class="flex-[1_1_200px]"
                    label="Số tài khoản"
                    :error="action.errors.value.bank_account_no"
                >
                    <input
                        v-model="form.bank_account_no"
                        type="text"
                        inputmode="numeric"
                        maxlength="40"
                        class="crm-input"
                        placeholder="Ví dụ: 0123456789"
                        :aria-invalid="
                            action.errors.value.bank_account_no
                                ? 'true'
                                : undefined
                        "
                    />
                </Field>
            </div>
            <Field
                label="Tên chủ tài khoản"
                :error="action.errors.value.bank_account_name"
                hint="Không bắt buộc. App hiện tên này dưới mã QR để khách kiểm tra trước khi chuyển."
            >
                <input
                    v-model="form.bank_account_name"
                    type="text"
                    maxlength="100"
                    class="crm-input uppercase"
                    placeholder="Ví dụ: NGUYEN VAN A"
                />
            </Field>
            <div class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Có ngân hàng và số tài khoản thì lúc khách trả bằng chuyển
                    khoản (bán hàng, thu nợ), app của vựa hiện mã QR có sẵn số
                    tiền và nội dung là mã đơn hoặc mã thu nợ.
                </span>
            </div>
            <div v-if="!editor.stall" class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Ca đầu tiên của vựa tự mở ngay khi tạo. Tồn kho và công nợ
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
                {{ editor.stall ? 'Lưu thay đổi' : 'Thêm vựa' }}
            </button>
        </template>
    </Modal>

    <!-- H15 Ngừng vựa -->
    <Modal
        :open="stopping !== null"
        :title="stopping ? `Ngừng ${stopping.name}?` : 'Ngừng vựa'"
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
                            ? `${stopping.open_shift.label}, ${stopping.open_shift.is_due ? 'chưa chốt' : 'đang mở'}`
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
                    Sau khi ngừng, nhân viên của vựa không đăng nhập được và
                    không lập được phiếu nhập cho vựa. Tồn và công nợ còn lại do
                    vựa tự xử lý ngoài hệ thống. Số liệu cũ vẫn xem được và vựa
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
                Giữ vựa hoạt động
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-danger"
                :disabled="action.busy.value"
                @click="submitStop"
            >
                <Spinner v-if="action.busy.value" />
                Ngừng vựa
            </button>
        </template>
    </Modal>
</template>
