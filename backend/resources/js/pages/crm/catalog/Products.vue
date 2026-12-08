<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import Drawer from '@/components/crm/Drawer.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import Field from '@/components/crm/Field.vue';
import FilterField from '@/components/crm/FilterField.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { consumeNewFlag, useFilters } from '@/composables/useFilters';
import { qty } from '@/lib/format';
import {
    IconAlert,
    IconEdit,
    IconInfo,
    IconPlus,
    IconTag,
    IconTrash,
} from '@/lib/icons';
import { canAct } from '@/lib/nav';

// T21 Danh mục sản phẩm, cùng ngăn N03 Thêm và sửa sản phẩm và các hộp X08 đến X11.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Danh mục' },
            { title: 'Sản phẩm', href: '/catalog/products' },
        ],
    },
});

type Packaging = {
    id: number;
    label: string;
    unit_name: string;
    base_qty: number;
    is_active: boolean;
};

type Product = {
    id: number;
    name: string;
    base_unit: string;
    note: string | null;
    is_active: boolean;
    in_use: boolean;
    lots_count: number;
    lots_stalls_count: number;
    packagings: Packaging[];
};

type DraftPackaging = {
    key: number;
    id: number | null;
    label: string;
    unit_name: string;
    base_qty: number | null;
};

const props = defineProps<{
    products: Product[];
    filters: { q: string | null; status: string | null };
}>();

const page = usePage();
const mayEdit = computed(() => canAct(page.props.auth, 'cat_products'));
const filters = useFilters(props.filters);
const action = useAction();

// Danh mục dài thì chia trang ngay trên trình duyệt.
const PER_PAGE = 12;
const pageNo = ref(1);
const meta = computed(() => ({
    current_page: pageNo.value,
    last_page: Math.max(1, Math.ceil(props.products.length / PER_PAGE)),
    per_page: PER_PAGE,
    total: props.products.length,
}));
const shown = computed(() =>
    props.products.slice(
        (pageNo.value - 1) * PER_PAGE,
        pageNo.value * PER_PAGE,
    ),
);

watch(
    () => props.products.length,
    () => (pageNo.value = Math.min(pageNo.value, meta.value.last_page)),
);

// N03 Thêm và sửa sản phẩm
let nextKey = 1;
const editor = ref<{ open: boolean; product: Product | null }>({
    open: false,
    product: null,
});
const form = reactive({
    name: '',
    base_unit: 'kg',
    note: '',
    packagings: [] as DraftPackaging[],
});

function blank(): DraftPackaging {
    return {
        key: nextKey++,
        id: null,
        label: '',
        unit_name: '',
        base_qty: null,
    };
}

function openEditor(product: Product | null) {
    action.clear();
    form.name = product?.name ?? '';
    form.base_unit = product?.base_unit ?? 'kg';
    form.note = product?.note ?? '';
    form.packagings = (product?.packagings ?? [])
        .filter((p) => p.is_active)
        .map((p) => ({
            key: nextKey++,
            id: p.id,
            label: p.label,
            unit_name: p.unit_name,
            base_qty: p.base_qty,
        }));

    if (form.packagings.length === 0) {
        form.packagings.push(blank());
    }

    editor.value = { open: true, product };
}

onMounted(() => {
    if (consumeNewFlag() && mayEdit.value) {
        openEditor(null);
    }
});

// X11 Xóa quy cách đã lưu
async function removePackaging(index: number) {
    const row = form.packagings[index];

    if (row.id !== null) {
        const ok = await confirm({
            title: `Xóa quy cách ${row.label} của ${form.name}?`,
            body: 'Quy cách không còn hiện khi tạo phiếu mới. Các phiếu và lô đã dùng quy cách này vẫn giữ nguyên.',
            tone: 'red',
            icon: IconTrash,
            confirmText: 'Xóa quy cách',
        });

        if (!ok) {
            return;
        }
    }

    form.packagings.splice(index, 1);
}

const complete = computed(() =>
    form.packagings.filter((p) => p.label.trim() !== '' || p.base_qty),
);

/**
 * Đơn vị bán của quy cách lấy từ chữ đầu của tên: "Thùng 20 kg" là "thùng".
 * Quy cách đã lưu mà không đổi tên thì giữ đơn vị cũ.
 */
function unitOf(row: DraftPackaging): string {
    const saved = editor.value.product?.packagings.find((p) => p.id === row.id);

    if (saved && saved.label === row.label.trim() && saved.unit_name !== '') {
        return saved.unit_name;
    }

    return (row.label.trim().split(/\s+/)[0] ?? '').toLowerCase();
}

async function save() {
    const product = editor.value.product;
    // Bỏ các dòng trống trước khi gửi để câu báo lỗi của máy chủ khớp đúng dòng.
    form.packagings = [...complete.value];

    const data = {
        name: form.name.trim(),
        base_unit: form.base_unit.trim(),
        note: form.note.trim() === '' ? null : form.note.trim(),
        packagings: complete.value.map((p) => ({
            id: p.id,
            label: p.label.trim(),
            unit_name: unitOf(p),
            base_qty: p.base_qty,
        })),
    };
    const done = () => (editor.value.open = false);

    if (!product) {
        action.run('post', '/catalog/products', data, done);

        return;
    }

    // X08
    const noteBefore = product.note ?? '';
    const noteAfter = data.note ?? '';
    const added = data.packagings.filter((p) => p.id === null);
    const ok = await confirm({
        title: `Lưu thay đổi sản phẩm ${product.name}?`,
        body: 'Thay đổi áp dụng cho các phiếu tạo sau. Phiếu và lô cũ giữ nguyên hệ số đã nhập.',
        tone: 'green',
        icon: IconEdit,
        confirmText: 'Lưu thay đổi',
        details: [
            {
                label: 'Thêm quy cách',
                value:
                    added.length === 0
                        ? 'Không có'
                        : added
                              .map(
                                  (p) => `${p.label}, hệ số ${qty(p.base_qty)}`,
                              )
                              .join('; '),
            },
            {
                label: 'Ghi chú',
                value:
                    noteAfter === noteBefore
                        ? 'Không đổi'
                        : noteAfter === ''
                          ? 'Đã xóa ghi chú'
                          : noteAfter,
            },
        ],
    });

    if (ok) {
        action.run('put', `/catalog/products/${product.id}`, data, done);
    }
}

function packagingError(index: number): string | undefined {
    const errors = action.errors.value;

    return (
        errors[`packagings.${index}.label`] ??
        errors[`packagings.${index}.unit_name`] ??
        errors[`packagings.${index}.base_qty`]
    );
}

// X09 Ngừng, mở lại
async function setActive(product: Product, active: boolean) {
    const ok = await confirm(
        active
            ? {
                  title: `Mở lại sản phẩm ${product.name}?`,
                  body: 'Sản phẩm chọn lại được khi tạo phiếu nhập.',
                  tone: 'green',
                  icon: IconTag,
                  confirmText: 'Mở lại',
              }
            : {
                  title: `Ngừng sản phẩm ${product.name}?`,
                  body: 'Sản phẩm không còn chọn được khi tạo phiếu nhập. Các lô còn hàng vẫn bán bình thường và sản phẩm mở lại được sau.',
                  tone: 'yellow',
                  icon: IconAlert,
                  confirmText: 'Ngừng sản phẩm',
                  details: [
                      {
                          label: 'Lô còn hàng',
                          value:
                              product.lots_count > 0
                                  ? `${product.lots_count} lô ở ${product.lots_stalls_count} sạp`
                                  : 'Không còn lô nào',
                      },
                  ],
              },
    );

    if (ok) {
        action.run(
            'post',
            `/catalog/products/${product.id}/${active ? 'reopen' : 'stop'}`,
        );
    }
}

// X10 Xóa sản phẩm chưa có giao dịch
async function destroy(product: Product) {
    const ok = await confirm({
        title: `Xóa sản phẩm ${product.name}?`,
        body: 'Sản phẩm này chưa có phiếu nhập nào nên xóa được. Sản phẩm đã có giao dịch thì chỉ ngừng, không xóa.',
        tone: 'red',
        icon: IconTrash,
        confirmText: 'Xóa sản phẩm',
    });

    if (ok) {
        action.run('delete', `/catalog/products/${product.id}`);
    }
}
</script>

<template>
    <Head title="Danh mục sản phẩm" />

    <PageHeader
        title="Sản phẩm"
        description="Mỗi sản phẩm có một đơn vị gốc và các quy cách kèm hệ số mặc định. Hệ số sửa được trên từng dòng phiếu."
    >
        <button
            v-if="mayEdit"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openEditor(null)"
        >
            <IconPlus />
            Thêm sản phẩm
        </button>
    </PageHeader>

    <Banner v-if="action.message.value && !editor.open" tone="error">
        {{ action.message.value }}
    </Banner>

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 11px">
        <div class="crm-filters">
            <FilterField label="Tìm sản phẩm">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Tên sản phẩm"
                    @update:model-value="filters.applyLater()"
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
                    <option value="active">Đang dùng</option>
                    <option value="stopped">Đã ngừng</option>
                </select>
            </FilterField>
        </div>

        <EmptyState
            v-if="products.length === 0"
            :icon="IconTag"
            :filtered="filters.active.value"
            title="Chưa có sản phẩm nào"
            description="Thêm sản phẩm kèm quy cách để chọn khi lập phiếu nhập hàng."
            @reset="filters.reset()"
        >
            <button
                v-if="mayEdit && !filters.active.value"
                type="button"
                class="crm-btn crm-btn-primary"
                @click="openEditor(null)"
            >
                <IconPlus />
                Thêm sản phẩm
            </button>
        </EmptyState>

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th>Đơn vị gốc</th>
                        <th>Quy cách và hệ số mặc định</th>
                        <th class="r">Lô còn hàng</th>
                        <th>Trạng thái</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="product in shown" :key="product.id">
                        <td :title="product.note ?? undefined">
                            <span class="font-semibold">{{
                                product.name
                            }}</span>
                        </td>
                        <td>{{ product.base_unit }}</td>
                        <td class="wrap">
                            <span class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="packaging in product.packagings.filter(
                                        (p) => p.is_active,
                                    )"
                                    :key="packaging.id"
                                    class="rounded-md bg-idle-bg px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-idle-fg"
                                    :title="`1 ${packaging.unit_name} bằng ${qty(packaging.base_qty, product.base_unit)}`"
                                >
                                    {{ packaging.label }}
                                </span>
                            </span>
                        </td>
                        <td class="r">
                            <Link
                                v-if="product.lots_count > 0"
                                :href="`/stock?q=${encodeURIComponent(product.name)}`"
                                class="hover:text-brand-strong"
                            >
                                {{ product.lots_count }}
                            </Link>
                            <template v-else>0</template>
                        </td>
                        <td>
                            <StatusBadge
                                :tone="product.is_active ? 'ok' : 'idle'"
                                dot
                            >
                                {{
                                    product.is_active ? 'Đang dùng' : 'Đã ngừng'
                                }}
                            </StatusBadge>
                        </td>
                        <td>
                            <span
                                v-if="mayEdit"
                                class="flex items-center justify-end gap-1"
                            >
                                <button
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click="openEditor(product)"
                                >
                                    <IconEdit />
                                    Sửa
                                </button>
                                <button
                                    v-if="product.is_active"
                                    type="button"
                                    class="crm-btn crm-btn-danger-outline crm-btn-sm"
                                    @click="setActive(product, false)"
                                >
                                    Ngừng
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click="setActive(product, true)"
                                >
                                    Mở lại
                                </button>
                                <button
                                    v-if="!product.in_use"
                                    type="button"
                                    class="crm-icon-btn"
                                    :aria-label="`Xóa sản phẩm ${product.name}`"
                                    title="Xóa sản phẩm chưa có phiếu nhập"
                                    @click="destroy(product)"
                                >
                                    <IconTrash />
                                </button>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="products.length > 0"
            :meta="meta"
            unit="sản phẩm"
            local
            @page="(n) => (pageNo = n)"
        />
    </section>

    <!-- N03 Thêm và sửa sản phẩm -->
    <Drawer
        :open="editor.open"
        :title="editor.product ? 'Sửa sản phẩm' : 'Thêm sản phẩm'"
        :description="
            editor.product
                ? `${editor.product.name}, ${editor.product.lots_count > 0 ? `đang có ${editor.product.lots_count} lô còn hàng` : 'không còn lô nào còn hàng'}`
                : undefined
        "
        :width="560"
        :busy="action.busy.value"
        @close="editor.open = false"
    >
        <form class="flex flex-col gap-4" @submit.prevent="save">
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
                    label="Tên sản phẩm"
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
                    class="flex-[1_1_140px]"
                    label="Đơn vị gốc"
                    required
                    :error="action.errors.value.base_unit"
                    :hint="
                        editor.product?.in_use
                            ? 'Không đổi được khi đã có lô'
                            : 'Ví dụ: kg, bó'
                    "
                >
                    <input
                        v-model="form.base_unit"
                        type="text"
                        maxlength="20"
                        class="crm-input"
                        :disabled="editor.product?.in_use"
                        :aria-invalid="
                            action.errors.value.base_unit ? 'true' : undefined
                        "
                    />
                </Field>
            </div>

            <div class="flex flex-col gap-2">
                <div class="text-[13px] font-semibold text-ink">Quy cách</div>
                <div
                    class="grid grid-cols-[1fr_130px_32px] gap-2 text-xs font-medium text-ink-3"
                >
                    <span>Tên quy cách</span>
                    <span>
                        Hệ số mặc định, {{ form.base_unit || 'đơn vị gốc' }}
                    </span>
                    <span />
                </div>
                <template
                    v-for="(row, index) in form.packagings"
                    :key="row.key"
                >
                    <div
                        class="grid grid-cols-[1fr_130px_32px] items-center gap-2"
                    >
                        <input
                            v-model="row.label"
                            type="text"
                            maxlength="60"
                            class="crm-input"
                            placeholder="Thùng 20 kg"
                            :aria-label="`Tên quy cách ${index + 1}`"
                            :aria-invalid="
                                packagingError(index) ? 'true' : undefined
                            "
                        />
                        <input
                            v-model.number="row.base_qty"
                            type="number"
                            min="0"
                            step="0.001"
                            inputmode="decimal"
                            class="crm-input"
                            placeholder="20"
                            :aria-label="`Hệ số ${index + 1}`"
                            :aria-invalid="
                                packagingError(index) ? 'true' : undefined
                            "
                        />
                        <button
                            type="button"
                            class="crm-icon-btn"
                            :aria-label="`Xóa quy cách ${index + 1}`"
                            @click="removePackaging(index)"
                        >
                            <IconTrash />
                        </button>
                    </div>
                    <p
                        v-if="packagingError(index)"
                        class="flex items-center gap-1 text-[12.5px] font-medium text-danger-fg"
                        role="alert"
                    >
                        <IconAlert />
                        {{ packagingError(index) }}
                    </p>
                </template>
                <p
                    v-if="action.errors.value.packagings"
                    class="flex items-center gap-1 text-[12.5px] font-medium text-danger-fg"
                    role="alert"
                >
                    <IconAlert />
                    {{ action.errors.value.packagings }}
                </p>
                <button
                    type="button"
                    class="crm-btn crm-btn-secondary crm-btn-sm self-start"
                    @click="form.packagings.push(blank())"
                >
                    <IconPlus />
                    Thêm quy cách
                </button>
            </div>

            <div class="crm-note crm-note-info">
                <IconInfo />
                <span>
                    Hệ số ở đây là giá trị điền sẵn. Khi nhập phiếu, hệ số sửa
                    được trên từng dòng và gắn với lô đó, ví dụ thùng lần này
                    chỉ nặng 19,5 kg.
                </span>
            </div>

            <Field label="Ghi chú" :error="action.errors.value.note">
                <textarea
                    v-model="form.note"
                    rows="2"
                    maxlength="500"
                    class="crm-input"
                    placeholder="Không bắt buộc"
                />
            </Field>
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
                    form.name.trim().length < 2 ||
                    form.base_unit.trim() === '' ||
                    complete.length === 0
                "
                @click="save"
            >
                <Spinner v-if="action.busy.value" />
                {{ editor.product ? 'Lưu thay đổi' : 'Thêm sản phẩm' }}
            </button>
        </template>
    </Drawer>
</template>
