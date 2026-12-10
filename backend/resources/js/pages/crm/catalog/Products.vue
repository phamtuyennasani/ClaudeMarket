<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import Banner from '@/components/crm/Banner.vue';
import Drawer from '@/components/crm/Drawer.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import Field from '@/components/crm/Field.vue';
import FilterField from '@/components/crm/FilterField.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import ProductThumb from '@/components/crm/ProductThumb.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { consumeNewFlag, useFilters } from '@/composables/useFilters';
import { fileSize, qty } from '@/lib/format';
import {
    IconAlert,
    IconEdit,
    IconImage,
    IconInfo,
    IconPlus,
    IconTag,
    IconTrash,
    IconUpload,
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

/** Ảnh đang lưu: tên tệp lúc tải lên, cỡ và dung lượng sau khi máy chủ thu nhỏ. */
type ImageMeta = {
    name: string | null;
    width: number | null;
    height: number | null;
    bytes: number | null;
};

type Product = {
    id: number;
    name: string;
    base_unit: string;
    note: string | null;
    image_url: string | null;
    image: ImageMeta | null;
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
    /** Dung lượng ảnh sản phẩm tối đa, MB. */
    image_max_mb: number;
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
    /** Ảnh mới chọn, chưa gửi. */
    image: null as File | null,
    /** Bấm "Xóa ảnh" với ảnh đã lưu. */
    removeImage: false,
});

// Ảnh sản phẩm: một ảnh, máy chủ thu nhỏ khi lưu. Chọn ảnh (bấm hoặc kéo thả vào ô) thì xem trước ngay
// trên trình duyệt, kèm tên tệp, cỡ và dung lượng như N03.
const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const imageInput = ref<HTMLInputElement | null>(null);
const imagePreview = ref<string | null>(null);
const imageError = ref<string | null>(null);
/** Thông tin ảnh đang xem trước: ảnh mới chọn, hoặc ảnh đã lưu của sản phẩm. */
const imageMeta = ref<ImageMeta | null>(null);
/** Đang kéo tệp ngang ô ảnh. */
const dragging = ref(false);

const imageText = computed(() => {
    const meta = imageMeta.value;

    if (!meta) {
        return '';
    }

    const parts = [];

    if (meta.width && meta.height) {
        parts.push(`${meta.width} × ${meta.height} px`);
    }

    if (meta.bytes) {
        parts.push(fileSize(meta.bytes));
    }

    return parts.join(', ');
});

const imageHint = computed(() => {
    if (imagePreview.value) {
        return 'Ảnh hiện ở màn bán hàng, tồn kho và nhận hàng trên ứng dụng của các sạp.';
    }

    const noImage =
        'Chưa có ảnh thì ứng dụng hiện ô màu có chữ cái đầu của tên sản phẩm.';

    if (form.removeImage) {
        return `Ảnh cũ bị xóa khi lưu. ${noImage}`;
    }

    return editor.value.product
        ? noImage
        : `${noImage} Thêm ảnh sau ở mục Sửa sản phẩm.`;
});

function setPreview(url: string | null) {
    if (imagePreview.value?.startsWith('blob:')) {
        URL.revokeObjectURL(imagePreview.value);
    }

    imagePreview.value = url;
}

function useFile(file: File | null | undefined) {
    if (!file) {
        return;
    }

    if (!IMAGE_TYPES.includes(file.type)) {
        imageError.value = 'Chọn ảnh JPG, PNG hoặc WebP.';

        return;
    }

    if (file.size > props.image_max_mb * 1024 * 1024) {
        imageError.value = `Ảnh sản phẩm tối đa ${props.image_max_mb} MB.`;

        return;
    }

    imageError.value = null;
    form.image = file;
    form.removeImage = false;
    const url = URL.createObjectURL(file);
    setPreview(url);

    const meta: ImageMeta = {
        name: file.name,
        width: null,
        height: null,
        bytes: file.size,
    };
    imageMeta.value = meta;

    // Cỡ ảnh chỉ biết sau khi trình duyệt đọc xong ảnh.
    const probe = new Image();
    probe.onload = () => {
        if (imagePreview.value === url) {
            imageMeta.value = {
                ...meta,
                width: probe.naturalWidth,
                height: probe.naturalHeight,
            };
        }
    };
    probe.src = url;
}

function pickImage(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    useFile(file);
}

function dropFile(event: DragEvent) {
    dragging.value = false;
    useFile(event.dataTransfer?.files[0]);
}

function dropImage() {
    imageError.value = null;
    form.image = null;
    form.removeImage = editor.value.product?.image_url != null;
    imageMeta.value = null;
    setPreview(null);
}

onBeforeUnmount(() => setPreview(null));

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
    form.image = null;
    form.removeImage = false;
    imageError.value = null;
    dragging.value = false;
    setPreview(product?.image_url ?? null);
    imageMeta.value = product?.image_url ? product.image : null;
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
        ...(form.image ? { image: form.image } : {}),
        ...(form.removeImage ? { remove_image: true } : {}),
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
            {
                label: 'Ảnh',
                value: form.image
                    ? product.image_url
                        ? 'Đổi ảnh mới'
                        : 'Thêm ảnh'
                    : form.removeImage
                      ? 'Xóa ảnh'
                      : 'Không đổi',
            },
        ],
    });

    if (!ok) {
        return;
    }

    // Gửi kèm tệp thì trình duyệt phải dùng POST, máy chủ đọc _method để hiểu là PUT.
    if (form.image) {
        action.run(
            'post',
            `/catalog/products/${product.id}`,
            { ...data, _method: 'put' },
            done,
        );
    } else {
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

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 14px">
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
                            <span class="flex items-center gap-3">
                                <ProductThumb
                                    :name="product.name"
                                    :url="product.image_url"
                                    class="size-11 rounded-[9px] text-lg"
                                />
                                <span class="font-semibold">{{
                                    product.name
                                }}</span>
                            </span>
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
            <!-- Ảnh sản phẩm: ô kéo thả khi chưa có ảnh, khối ảnh kèm tên tệp khi đã có (N03). -->
            <div class="crm-field">
                <span>
                    Ảnh sản phẩm
                    <span class="font-normal text-ink-4">không bắt buộc</span>
                </span>
                <input
                    ref="imageInput"
                    type="file"
                    :accept="IMAGE_TYPES.join(',')"
                    class="hidden"
                    aria-label="Chọn ảnh sản phẩm"
                    @change="pickImage"
                />
                <div
                    v-if="imagePreview"
                    class="mt-1 flex items-start gap-4 rounded-xl border bg-row-hover p-[13px]"
                    :class="dragging ? 'border-brand' : 'border-border'"
                    @dragover.prevent="dragging = true"
                    @dragleave="dragging = false"
                    @drop.prevent="dropFile"
                >
                    <img
                        :src="imagePreview"
                        :alt="`Ảnh ${form.name || 'sản phẩm'}`"
                        class="size-[106px] flex-none rounded-[10px] border border-border bg-card object-cover"
                    />
                    <div class="flex min-w-0 flex-col items-start gap-2 pt-px">
                        <p class="text-[13.5px] leading-[20.5px] font-normal">
                            <span class="font-semibold break-all text-ink">{{
                                imageMeta?.name ?? 'Ảnh đang dùng'
                            }}</span>
                            <span v-if="imageText" class="ml-1.5 text-ink-3">{{
                                imageText
                            }}</span>
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="crm-btn crm-btn-secondary crm-btn-sm"
                                @click="imageInput?.click()"
                            >
                                <IconUpload />
                                Đổi ảnh
                            </button>
                            <button
                                type="button"
                                class="crm-btn crm-btn-danger-outline crm-btn-sm"
                                @click="dropImage"
                            >
                                <IconTrash />
                                Xóa ảnh
                            </button>
                        </div>
                        <p
                            class="text-xs leading-[17.5px] font-normal text-ink-3"
                        >
                            JPG, PNG hoặc WebP, tối đa {{ image_max_mb }} MB.
                            Nên chụp vuông, nền sáng, thấy rõ sản phẩm.
                        </p>
                    </div>
                </div>
                <div
                    v-else
                    role="button"
                    tabindex="0"
                    aria-label="Chọn ảnh sản phẩm"
                    class="mt-1 flex cursor-pointer items-center gap-4 rounded-xl border border-dashed p-[17px] transition-colors focus-visible:ring-3 focus-visible:ring-brand-ring focus-visible:outline-none"
                    :class="
                        dragging
                            ? 'border-brand bg-brand-soft'
                            : 'border-brand-line bg-row-hover hover:border-brand'
                    "
                    @click="imageInput?.click()"
                    @keydown.enter.prevent="imageInput?.click()"
                    @keydown.space.prevent="imageInput?.click()"
                    @dragover.prevent="dragging = true"
                    @dragleave="dragging = false"
                    @drop.prevent="dropFile"
                >
                    <span
                        class="flex size-[72px] flex-none items-center justify-center rounded-xl bg-brand-soft text-brand dark:text-brand-strong"
                    >
                        <IconImage class="size-[30px]" />
                    </span>
                    <span class="flex min-w-0 flex-col items-start">
                        <span
                            class="text-sm leading-[21px] font-semibold text-ink"
                        >
                            Kéo ảnh vào đây hoặc bấm để chọn ảnh
                        </span>
                        <span
                            class="mt-1 text-xs leading-[17.5px] font-normal text-ink-3"
                        >
                            JPG, PNG hoặc WebP, tối đa {{ image_max_mb }} MB.
                            Nên chụp vuông, nền sáng, thấy rõ sản phẩm.
                        </span>
                        <span
                            class="crm-btn crm-btn-secondary crm-btn-sm mt-2"
                            aria-hidden="true"
                        >
                            <IconUpload />
                            Chọn ảnh từ máy
                        </span>
                    </span>
                </div>
                <span
                    v-if="imageError ?? action.errors.value.image"
                    class="flex items-start gap-1.5 text-[12.5px] font-medium text-danger-fg"
                    role="alert"
                >
                    <IconAlert class="mt-px flex-none" />
                    <span>{{ imageError ?? action.errors.value.image }}</span>
                </span>
                <span
                    v-else
                    class="text-xs leading-[18px] font-normal text-ink-3"
                >
                    {{ imageHint }}
                </span>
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
