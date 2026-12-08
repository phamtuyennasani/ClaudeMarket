<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import Field from '@/components/crm/Field.vue';
import FilterField from '@/components/crm/FilterField.vue';
import Modal from '@/components/crm/Modal.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { consumeNewFlag, useFilters } from '@/composables/useFilters';
import { money, phone } from '@/lib/format';
import { IconAlert, IconBuilding, IconEdit, IconPlus } from '@/lib/icons';
import { canAct } from '@/lib/nav';

// T22 Danh mục nhà cung cấp và hộp H04 Thêm và sửa nhà cung cấp.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Danh mục' },
            { title: 'Nhà cung cấp', href: '/catalog/suppliers' },
        ],
    },
});

type Supplier = {
    id: number;
    code: string;
    name: string;
    phone: string | null;
    address: string | null;
    note: string | null;
    is_active: boolean;
    /** Chỉ có khi người xem được mở Công nợ nhà cung cấp. */
    unpaid_count?: number;
    unpaid_amount?: number;
    waiting_count?: number;
};

const props = defineProps<{
    suppliers: Supplier[];
    next_code: string;
    filters: { q: string | null; status: string | null };
}>();

const page = usePage();
const mayEdit = computed(() => canAct(page.props.auth, 'cat_suppliers'));
const showsDebt = computed(() =>
    props.suppliers.some((s) => s.unpaid_amount !== undefined),
);
const filters = useFilters(props.filters);
const action = useAction();

const editor = ref<{ open: boolean; supplier: Supplier | null }>({
    open: false,
    supplier: null,
});
const form = reactive({ name: '', phone: '', address: '', note: '' });

function openEditor(supplier: Supplier | null) {
    action.clear();
    form.name = supplier?.name ?? '';
    form.phone = supplier?.phone ?? '';
    form.address = supplier?.address ?? '';
    form.note = supplier?.note ?? '';
    editor.value = { open: true, supplier };
}

onMounted(() => {
    if (consumeNewFlag() && mayEdit.value) {
        openEditor(null);
    }
});

const clean = (value: string) => (value.trim() === '' ? null : value.trim());

async function save() {
    const supplier = editor.value.supplier;
    const data = {
        name: form.name.trim(),
        phone: clean(form.phone),
        address: clean(form.address),
        note: clean(form.note),
    };
    const done = () => (editor.value.open = false);

    if (!supplier) {
        action.run('post', '/catalog/suppliers', data, done);

        return;
    }

    const ok = await confirm({
        title: `Lưu thay đổi nhà cung cấp ${supplier.name}?`,
        body: 'Tên mới hiện trên các phiếu và báo cáo, kể cả phiếu cũ. Mã nhà cung cấp không đổi.',
        tone: 'yellow',
        icon: IconEdit,
        confirmText: 'Lưu thay đổi',
        details: [
            { label: 'Mã', value: supplier.code },
            {
                label: 'Tên',
                value:
                    data.name === supplier.name
                        ? 'Không đổi'
                        : `${supplier.name} thành ${data.name}`,
            },
        ],
    });

    if (ok) {
        action.run('put', `/catalog/suppliers/${supplier.id}`, data, done);
    }
}

async function setActive(supplier: Supplier, active: boolean) {
    const ok = await confirm(
        active
            ? {
                  title: `Mở lại nhà cung cấp ${supplier.name}?`,
                  body: 'Nhà cung cấp chọn lại được khi tạo phiếu nhập.',
                  tone: 'green',
                  icon: IconBuilding,
                  confirmText: 'Mở lại',
              }
            : {
                  title: `Ngừng nhà cung cấp ${supplier.name}?`,
                  body: 'Nhà cung cấp không còn chọn được khi tạo phiếu nhập. Phiếu cũ và khoản phải trả vẫn giữ nguyên, mở lại được sau.',
                  tone: 'yellow',
                  icon: IconAlert,
                  confirmText: 'Ngừng nhà cung cấp',
              },
    );

    if (ok) {
        action.run(
            'post',
            `/catalog/suppliers/${supplier.id}/${active ? 'reopen' : 'stop'}`,
            {},
            () => (editor.value.open = false),
        );
    }
}
</script>

<template>
    <Head title="Danh mục nhà cung cấp" />

    <PageHeader
        title="Nhà cung cấp"
        :description="`${suppliers.length} nhà cung cấp. Hàng của nhà cung cấp giao thẳng về sạp theo phiếu nhập.`"
    >
        <button
            v-if="mayEdit"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openEditor(null)"
        >
            <IconPlus />
            Thêm nhà cung cấp
        </button>
    </PageHeader>

    <Banner v-if="action.message.value && !editor.open" tone="error">
        {{ action.message.value }}
    </Banner>

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 11px">
        <div class="crm-filters">
            <FilterField label="Tìm nhà cung cấp">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Tên, mã hoặc số điện thoại"
                    @update:model-value="filters.applyLater()"
                />
            </FilterField>
        </div>

        <EmptyState
            v-if="suppliers.length === 0"
            :icon="IconBuilding"
            :filtered="filters.active.value"
            title="Chưa có nhà cung cấp nào"
            description="Thêm nhà cung cấp để chọn trên từng dòng của phiếu nhập."
            @reset="filters.reset()"
        >
            <button
                v-if="mayEdit && !filters.active.value"
                type="button"
                class="crm-btn crm-btn-primary"
                @click="openEditor(null)"
            >
                <IconPlus />
                Thêm nhà cung cấp
            </button>
        </EmptyState>

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Tên</th>
                        <th>Mã</th>
                        <th>Điện thoại</th>
                        <th>Địa chỉ</th>
                        <th v-if="showsDebt" class="r">Chưa trả</th>
                        <th>Ghi chú</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="supplier in suppliers" :key="supplier.id">
                        <td>
                            <span class="flex items-center gap-2">
                                <span class="font-semibold">
                                    {{ supplier.name }}
                                </span>
                                <StatusBadge
                                    v-if="!supplier.is_active"
                                    tone="idle"
                                >
                                    Đã ngừng
                                </StatusBadge>
                            </span>
                        </td>
                        <td>
                            <span class="text-ink-3">{{ supplier.code }}</span>
                        </td>
                        <td>{{ phone(supplier.phone) }}</td>
                        <td class="wrap">{{ supplier.address ?? '' }}</td>
                        <td v-if="showsDebt" class="r">
                            <Link
                                v-if="
                                    (supplier.unpaid_amount ?? 0) > 0 ||
                                    (supplier.waiting_count ?? 0) > 0
                                "
                                :href="`/payables?supplier_id=${supplier.id}`"
                                class="hover:text-brand-strong"
                                :title="
                                    (supplier.waiting_count ?? 0) > 0
                                        ? `Còn ${supplier.waiting_count} khoản chờ đủ giá vốn, chưa tính được số tiền`
                                        : undefined
                                "
                            >
                                {{ money(supplier.unpaid_amount ?? 0) }}
                            </Link>
                            <span v-else class="text-ink-3">0đ</span>
                        </td>
                        <td class="wrap max-w-64">{{ supplier.note ?? '' }}</td>
                        <td>
                            <span v-if="mayEdit" class="flex justify-end">
                                <button
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click="openEditor(supplier)"
                                >
                                    <IconEdit />
                                    Sửa
                                </button>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <!-- H04 Thêm và sửa nhà cung cấp -->
    <Modal
        :open="editor.open"
        :title="editor.supplier ? 'Sửa nhà cung cấp' : 'Thêm nhà cung cấp'"
        :description="
            editor.supplier
                ? `Mã ${editor.supplier.code}, không đổi được`
                : `Mã ${next_code} được cấp tự động`
        "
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
                    class="flex-[1_1_260px]"
                    label="Tên nhà cung cấp"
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
                    class="flex-[1_1_160px]"
                    label="Điện thoại"
                    :error="action.errors.value.phone"
                >
                    <input
                        v-model="form.phone"
                        type="tel"
                        maxlength="20"
                        class="crm-input"
                        :aria-invalid="
                            action.errors.value.phone ? 'true' : undefined
                        "
                    />
                </Field>
            </div>
            <Field label="Địa chỉ" :error="action.errors.value.address">
                <input
                    v-model="form.address"
                    type="text"
                    maxlength="255"
                    class="crm-input"
                />
            </Field>
            <Field label="Ghi chú" :error="action.errors.value.note">
                <textarea
                    v-model="form.note"
                    rows="2"
                    maxlength="500"
                    class="crm-input"
                    placeholder="Giờ giao hàng, cách thanh toán"
                />
            </Field>
            <button type="submit" class="hidden" />
        </form>
        <template #footer>
            <span v-if="editor.supplier" class="mr-auto">
                <button
                    type="button"
                    class="crm-btn"
                    :class="
                        editor.supplier.is_active
                            ? 'crm-btn-danger-outline'
                            : 'crm-btn-secondary'
                    "
                    :disabled="action.busy.value"
                    @click="
                        setActive(editor.supplier, !editor.supplier.is_active)
                    "
                >
                    {{
                        editor.supplier.is_active
                            ? 'Ngừng nhà cung cấp'
                            : 'Mở lại nhà cung cấp'
                    }}
                </button>
            </span>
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
                :disabled="action.busy.value || form.name.trim() === ''"
                @click="save"
            >
                <Spinner v-if="action.busy.value" />
                {{ editor.supplier ? 'Lưu thay đổi' : 'Thêm nhà cung cấp' }}
            </button>
        </template>
    </Modal>
</template>
