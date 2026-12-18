<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, reactive, ref } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import DateRange from '@/components/crm/DateRange.vue';
import DetailList from '@/components/crm/DetailList.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import Field from '@/components/crm/Field.vue';
import FilterField from '@/components/crm/FilterField.vue';
import Modal from '@/components/crm/Modal.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { useFilters } from '@/composables/useFilters';
import { date, money, time } from '@/lib/format';
import {
    IconAlert,
    IconBanknote,
    IconEdit,
    IconImage,
    IconLeft,
    IconPlus,
    IconRight,
    IconTrash,
    IconUpload,
    IconX,
} from '@/lib/icons';
import type { Paged } from '@/types';

// Phiếu chi (mục Công nợ): các khoản thương lái đã chi. Mã chi tự sinh, ngày tạo là lúc làm phiếu; loại chi chọn từ
// danh sách, thiếu thì bấm Thêm để thêm loại mới (được lưu lại cho các phiếu sau); một ảnh chứng từ, không bắt buộc.
// Tổng chi của kỳ hiện ở Tổng quan thương lái.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Công nợ' },
            { title: 'Phiếu chi', href: '/expenses' },
        ],
    },
});

type VoucherImage = { id: number; url: string; name: string | null };

type Row = {
    id: number;
    code: string;
    kind: string;
    amount: number;
    note: string | null;
    created_at: string;
    created_by: string | null;
    images: VoucherImage[];
};

const props = defineProps<{
    vouchers: Paged<Row>;
    summary: { total: number; count: number; today: number; month: number };
    kinds: string[];
    can_act: boolean;
    /** Dung lượng tối đa của một ảnh chứng từ, MB. */
    image_max_mb: number;
    /** Số ảnh chứng từ tối đa của một phiếu. */
    max_images: number;
    filters: {
        q: string | null;
        kind: string | null;
        from: string | null;
        to: string | null;
    };
}>();

const filters = useFilters(props.filters);
const action = useAction();

const stats = computed(() => [
    {
        label: filters.active.value ? 'Tổng chi theo bộ lọc' : 'Tổng chi',
        value: money(props.summary.total),
        sub: `${props.summary.count} phiếu chi`,
    },
    {
        label: 'Hôm nay',
        value: money(props.summary.today),
        sub: 'các phiếu tạo trong ngày',
    },
    {
        label: 'Tháng này',
        value: money(props.summary.month),
        sub: 'từ ngày 1 tới hôm nay',
    },
]);

/** "18/12/2026 14:05". */
function madeAt(value: string): string {
    return `${date(value)} ${time(value)}`;
}

const kindAction = useAction();

// Hộp tạo, sửa phiếu chi.
const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

type NewImage = { key: number; file: File; url: string };

const editor = reactive({
    open: false,
    voucher: null as Row | null,
});
const form = reactive({
    kind: null as string | null,
    amount: null as number | null,
    note: '',
    /** Ảnh đã lưu của phiếu đang sửa, trừ các ảnh vừa bấm bỏ. */
    kept: [] as VoucherImage[],
    /** Ảnh mới chọn, chưa gửi. */
    added: [] as NewImage[],
});
const imageInput = ref<HTMLInputElement | null>(null);
const imageError = ref<string | null>(null);
const dragging = ref(false);
let imageKey = 0;

const imageCount = computed(() => form.kept.length + form.added.length);
/** Mỗi phiếu chỉ một ảnh: chọn ảnh khác là thay ảnh đang có. */
const single = computed(() => props.max_images === 1);
const canAddImage = computed(
    () => single.value || imageCount.value < props.max_images,
);

// Loại chi: danh sách máy chủ trả về. Phiếu đang sửa mang loại không còn trong danh sách thì vẫn hiện được.
const kindOptions = computed(() =>
    [
        ...props.kinds,
        ...(form.kind && !props.kinds.includes(form.kind) ? [form.kind] : []),
    ].map((kind) => ({ id: kind, name: kind })),
);

// Ô thêm loại chi mới, mở bằng nút Thêm cạnh ô Loại chi.
const kindAdder = reactive({ open: false, name: '' });
const kindInput = ref<HTMLInputElement | null>(null);

function sameKind(a: string, b: string): boolean {
    return a.toLocaleLowerCase('vi') === b.toLocaleLowerCase('vi');
}

function openKindAdder() {
    kindAction.clear();
    kindAdder.name = '';
    kindAdder.open = true;
    void nextTick(() => kindInput.value?.focus());
}

/** Lưu loại chi mới vào danh sách rồi chọn luôn cho phiếu đang nhập. Loại đã có thì chỉ chọn. */
function saveKind(raw: string) {
    const name = raw.trim().replace(/\s+/g, ' ');

    if (name === '' || kindAction.busy.value) {
        return;
    }

    const known = props.kinds.find((kind) => sameKind(kind, name));

    if (known) {
        form.kind = known;
        kindAdder.open = false;

        return;
    }

    kindAction.run('post', '/expense-kinds', { name }, () => {
        form.kind = props.kinds.find((kind) => sameKind(kind, name)) ?? name;
        kindAdder.open = false;
    });
}

function clearAdded() {
    for (const image of form.added) {
        URL.revokeObjectURL(image.url);
    }

    form.added = [];
}

onBeforeUnmount(clearAdded);

function openEditor(voucher: Row | null) {
    action.clear();
    kindAction.clear();
    kindAdder.open = false;
    clearAdded();
    imageError.value = null;
    dragging.value = false;
    editor.voucher = voucher;
    form.kind = voucher?.kind ?? null;
    form.amount = voucher?.amount ?? null;
    form.note = voucher?.note ?? '';
    form.kept = [...(voucher?.images ?? [])];
    editor.open = true;
}

function closeEditor() {
    editor.open = false;
    clearAdded();
}

function useFiles(files: FileList | null | undefined) {
    imageError.value = null;

    for (const file of Array.from(files ?? [])) {
        if (!canAddImage.value) {
            imageError.value = `Mỗi phiếu chi tối đa ${props.max_images} ảnh chứng từ.`;

            return;
        }

        if (!IMAGE_TYPES.includes(file.type)) {
            imageError.value = 'Chọn ảnh JPG, PNG hoặc WebP.';

            continue;
        }

        if (file.size > props.image_max_mb * 1024 * 1024) {
            imageError.value = `Ảnh chứng từ tối đa ${props.image_max_mb} MB.`;

            continue;
        }

        if (single.value) {
            clearAdded();
            form.kept = [];
        }

        form.added.push({
            key: ++imageKey,
            file,
            url: URL.createObjectURL(file),
        });

        if (single.value) {
            return;
        }
    }
}

function pickImages(event: Event) {
    const input = event.target as HTMLInputElement;
    useFiles(input.files);
    input.value = '';
}

function dropFiles(event: DragEvent) {
    dragging.value = false;
    useFiles(event.dataTransfer?.files);
}

function dropAdded(image: NewImage) {
    URL.revokeObjectURL(image.url);
    form.added = form.added.filter((one) => one.key !== image.key);
    imageError.value = null;
}

function dropKept(image: VoucherImage) {
    form.kept = form.kept.filter((one) => one.id !== image.id);
    imageError.value = null;
}

/** Lỗi máy chủ báo cho ảnh: cả nhóm (quá số lượng) hoặc ảnh đầu tiên bị từ chối. */
const serverImageError = computed(() => {
    const errors = action.errors.value;
    const key = Object.keys(errors).find(
        (name) => name === 'images' || name.startsWith('images.'),
    );

    return key ? errors[key] : undefined;
});

const canSave = computed(
    () => !!form.kind?.trim() && !!form.amount && !action.busy.value,
);

function save() {
    if (!canSave.value) {
        return;
    }

    const voucher = editor.voucher;
    const removed = (voucher?.images ?? [])
        .filter((image) => !form.kept.some((one) => one.id === image.id))
        .map((image) => image.id);
    const data = {
        kind: form.kind?.trim() ?? '',
        amount: form.amount,
        note: form.note.trim() === '' ? null : form.note.trim(),
        ...(form.added.length > 0
            ? { images: form.added.map((image) => image.file) }
            : {}),
        ...(removed.length > 0 ? { remove_image_ids: removed } : {}),
    };

    if (!voucher) {
        action.run('post', '/expenses', data, closeEditor);

        return;
    }

    // Gửi kèm tệp thì trình duyệt phải dùng POST, máy chủ đọc _method để hiểu là PUT.
    if (form.added.length > 0) {
        action.run(
            'post',
            `/expenses/${voucher.id}`,
            { ...data, _method: 'put' },
            closeEditor,
        );
    } else {
        action.run('put', `/expenses/${voucher.id}`, data, closeEditor);
    }
}

async function remove(voucher: Row) {
    const ok = await confirm({
        title: `Xóa phiếu chi ${voucher.code}?`,
        body: 'Phiếu và ảnh chứng từ bị xóa hẳn, tổng chi giảm theo. Việc xóa có ghi vào Nhật ký.',
        tone: 'red',
        icon: IconTrash,
        confirmText: 'Xóa phiếu chi',
        details: [
            { label: 'Loại chi', value: voucher.kind },
            { label: 'Số tiền', value: money(voucher.amount) },
            { label: 'Ngày tạo', value: madeAt(voucher.created_at) },
        ],
    });

    if (ok) {
        action.run('delete', `/expenses/${voucher.id}`);
    }
}

// Xem ảnh chứng từ.
const viewer = ref<{ voucher: Row; index: number } | null>(null);
const viewing = computed(() =>
    viewer.value ? viewer.value.voucher.images[viewer.value.index] : null,
);

function stepImage(step: number) {
    if (!viewer.value) {
        return;
    }

    const size = viewer.value.voucher.images.length;
    viewer.value.index = (viewer.value.index + step + size) % size;
}
</script>

<template>
    <Head title="Phiếu chi" />

    <PageHeader
        title="Phiếu chi"
        description="Các khoản thương lái đã chi. Tổng chi của kỳ hiện ở Tổng quan thương lái."
    >
        <button
            v-if="can_act"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openEditor(null)"
        >
            <IconPlus />
            Tạo phiếu chi
        </button>
    </PageHeader>

    <StatStrip :items="stats" />

    <section class="crm-panel overflow-hidden" style="--px: 12px; --py: 11px">
        <div class="crm-filters">
            <FilterField label="Tìm phiếu">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Mã chi, loại chi, ghi chú"
                    @update:model-value="filters.applyLater()"
                />
            </FilterField>
            <FilterField label="Loại chi" :basis="160" :max="220">
                <Combobox
                    :model-value="filters.state.kind"
                    :options="kinds.map((kind) => ({ id: kind, name: kind }))"
                    placeholder="Tất cả"
                    search-label="Tìm loại chi"
                    clearable
                    @update:model-value="
                        (value) => filters.set('kind', value ?? null)
                    "
                />
            </FilterField>
            <FilterField label="Ngày tạo" :basis="160" :max="220">
                <DateRange
                    :from="filters.state.from"
                    :to="filters.state.to"
                    clearable
                    @change="
                        (range) => {
                            filters.state.from = range.from;
                            filters.state.to = range.to;
                            filters.apply();
                        }
                    "
                />
            </FilterField>
        </div>

        <EmptyState
            v-if="vouchers.data.length === 0"
            :icon="IconBanknote"
            :filtered="filters.active.value"
            title="Chưa có phiếu chi nào"
            description="Tạo phiếu chi để ghi lại một khoản đã chi: loại chi, số tiền, ghi chú và ảnh chứng từ nếu có."
            @reset="filters.reset()"
        >
            <button
                v-if="can_act"
                type="button"
                class="crm-btn crm-btn-primary"
                @click="openEditor(null)"
            >
                <IconPlus />
                Tạo phiếu chi
            </button>
        </EmptyState>

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Mã chi</th>
                        <th>Ngày tạo</th>
                        <th>Loại chi</th>
                        <th class="r">Số tiền</th>
                        <th>Ghi chú</th>
                        <th>Chứng từ</th>
                        <th>Người tạo</th>
                        <th v-if="can_act" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in vouchers.data" :key="row.id">
                        <td class="font-medium">{{ row.code }}</td>
                        <td>{{ madeAt(row.created_at) }}</td>
                        <td>{{ row.kind }}</td>
                        <td class="r font-semibold">{{ money(row.amount) }}</td>
                        <td class="wrap max-w-80 min-w-52">
                            {{ row.note ?? '' }}
                        </td>
                        <td>
                            <button
                                v-if="row.images.length > 0"
                                type="button"
                                class="flex items-center gap-1.5"
                                :aria-label="`Xem ảnh chứng từ của ${row.code}`"
                                @click="viewer = { voucher: row, index: 0 }"
                            >
                                <img
                                    :src="row.images[0].url"
                                    alt=""
                                    loading="lazy"
                                    class="size-9 rounded-md border border-border object-cover"
                                />
                                <span class="crm-link">
                                    {{
                                        row.images.length > 1
                                            ? `${row.images.length} ảnh`
                                            : 'Xem ảnh'
                                    }}
                                </span>
                            </button>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td>{{ row.created_by ?? '' }}</td>
                        <td v-if="can_act" class="text-right whitespace-nowrap">
                            <button
                                type="button"
                                class="crm-btn crm-btn-secondary crm-btn-sm"
                                @click="openEditor(row)"
                            >
                                Sửa
                            </button>
                            <button
                                type="button"
                                class="crm-btn crm-btn-danger-outline crm-btn-sm ml-1.5"
                                :disabled="action.busy.value"
                                @click="remove(row)"
                            >
                                Xóa
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="vouchers.data.length > 0"
            :meta="vouchers.meta"
            unit="phiếu"
        />
    </section>

    <!-- Tạo, sửa phiếu chi -->
    <Modal
        :open="editor.open"
        :title="editor.voucher ? 'Sửa phiếu chi' : 'Tạo phiếu chi'"
        :description="
            editor.voucher
                ? `${editor.voucher.code}, tạo lúc ${madeAt(editor.voucher.created_at)}`
                : 'Mã chi tự sinh, ngày tạo là lúc lưu phiếu'
        "
        :width="540"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="closeEditor"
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
                    class="flex-[1_1_240px]"
                    label="Loại chi"
                    required
                    :error="action.errors.value.kind"
                    hint="Chưa có loại cần dùng thì bấm Thêm"
                >
                    <div class="flex gap-2">
                        <Combobox
                            class="min-w-0 flex-1"
                            :model-value="form.kind"
                            :options="kindOptions"
                            placeholder="Chọn loại chi"
                            search-label="Tìm hoặc gõ loại chi mới"
                            creatable
                            create-label="Thêm loại chi"
                            :panel-width="320"
                            :invalid="!!action.errors.value.kind"
                            @update:model-value="(value) => (form.kind = value)"
                            @create="saveKind"
                        />
                        <button
                            type="button"
                            class="crm-btn crm-btn-secondary flex-none"
                            aria-label="Thêm loại chi mới"
                            :aria-expanded="kindAdder.open"
                            @click.prevent="openKindAdder"
                        >
                            <IconPlus />
                            Thêm
                        </button>
                    </div>
                </Field>
                <Field
                    class="flex-[1_1_180px]"
                    label="Số tiền"
                    required
                    :error="action.errors.value.amount"
                >
                    <MoneyInput
                        v-model="form.amount"
                        :invalid="!!action.errors.value.amount"
                    />
                </Field>
            </div>

            <!-- Thêm loại chi mới: lưu vào danh sách ngay, không chờ lưu phiếu. -->
            <div
                v-if="kindAdder.open"
                class="rounded-xl border border-border bg-row-hover p-3"
            >
                <label
                    for="expense-kind-name"
                    class="mb-1.5 block text-[13px] font-medium text-ink"
                >
                    Thêm loại chi mới
                </label>
                <div class="flex flex-wrap gap-2">
                    <input
                        id="expense-kind-name"
                        ref="kindInput"
                        v-model="kindAdder.name"
                        type="text"
                        maxlength="100"
                        class="crm-input min-w-0 flex-[1_1_180px]"
                        placeholder="Ví dụ: Tiền điện, Lương, Thuê kho"
                        @keydown.enter.prevent="saveKind(kindAdder.name)"
                    />
                    <button
                        type="button"
                        class="crm-btn crm-btn-primary"
                        :disabled="
                            kindAdder.name.trim() === '' ||
                            kindAction.busy.value
                        "
                        @click="saveKind(kindAdder.name)"
                    >
                        <Spinner v-if="kindAction.busy.value" />
                        Lưu loại chi
                    </button>
                    <button
                        type="button"
                        class="crm-btn crm-btn-secondary"
                        :disabled="kindAction.busy.value"
                        @click="kindAdder.open = false"
                    >
                        Thôi
                    </button>
                </div>
                <div
                    v-if="kindAction.message.value"
                    class="mt-1.5 flex items-start gap-1.5 text-[12.5px] font-medium text-danger-fg"
                    role="alert"
                >
                    <IconAlert class="mt-px flex-none" />
                    <span>{{ kindAction.message.value }}</span>
                </div>
                <div v-else class="mt-1.5 text-xs text-ink-3">
                    Loại chi thêm ở đây được lưu lại để chọn cho các phiếu sau.
                </div>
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

            <!-- Ảnh chứng từ: xem trước ngay trên trình duyệt; máy chủ thu nhỏ khi lưu. -->
            <div class="crm-field">
                <span>
                    Ảnh chứng từ
                    <span class="font-normal text-ink-4">không bắt buộc</span>
                </span>
                <input
                    ref="imageInput"
                    type="file"
                    :multiple="!single"
                    :accept="IMAGE_TYPES.join(',')"
                    class="hidden"
                    aria-label="Chọn ảnh chứng từ"
                    @change="pickImages"
                />
                <div
                    class="mt-1 flex flex-wrap gap-2.5 rounded-xl border border-dashed p-3 transition-colors"
                    :class="
                        dragging
                            ? 'border-brand bg-brand-soft'
                            : 'border-brand-line bg-row-hover'
                    "
                    @dragover.prevent="dragging = true"
                    @dragleave="dragging = false"
                    @drop.prevent="dropFiles"
                >
                    <div
                        v-for="image in form.kept"
                        :key="`kept-${image.id}`"
                        class="relative size-[84px] flex-none"
                    >
                        <img
                            :src="image.url"
                            :alt="image.name ?? 'Ảnh chứng từ đã lưu'"
                            class="size-full rounded-[10px] border border-border bg-card object-cover"
                        />
                        <button
                            type="button"
                            class="absolute -top-1.5 -right-1.5 flex size-6 items-center justify-center rounded-full border border-border bg-card text-ink-2 shadow-sm hover:text-danger-fg"
                            :aria-label="`Bỏ ảnh ${image.name ?? 'chứng từ'}`"
                            @click="dropKept(image)"
                        >
                            <IconX />
                        </button>
                    </div>
                    <div
                        v-for="image in form.added"
                        :key="`added-${image.key}`"
                        class="relative size-[84px] flex-none"
                    >
                        <img
                            :src="image.url"
                            :alt="image.file.name"
                            class="size-full rounded-[10px] border border-brand bg-card object-cover"
                        />
                        <button
                            type="button"
                            class="absolute -top-1.5 -right-1.5 flex size-6 items-center justify-center rounded-full border border-border bg-card text-ink-2 shadow-sm hover:text-danger-fg"
                            :aria-label="`Bỏ ảnh ${image.file.name}`"
                            @click="dropAdded(image)"
                        >
                            <IconX />
                        </button>
                    </div>
                    <button
                        v-if="canAddImage"
                        type="button"
                        class="flex min-h-[84px] min-w-[84px] flex-1 flex-col items-center justify-center gap-1 rounded-[10px] px-3 text-[13px] font-medium text-brand-strong hover:bg-brand-soft focus-visible:ring-3 focus-visible:ring-brand-ring focus-visible:outline-none"
                        @click="imageInput?.click()"
                    >
                        <component
                            :is="imageCount > 0 ? IconUpload : IconImage"
                            class="size-5"
                        />
                        {{
                            imageCount === 0
                                ? 'Kéo ảnh vào đây hoặc bấm để chọn'
                                : single
                                  ? 'Đổi ảnh khác'
                                  : 'Thêm ảnh'
                        }}
                    </button>
                </div>
                <span
                    v-if="imageError ?? serverImageError"
                    class="flex items-start gap-1.5 text-[12.5px] font-medium text-danger-fg"
                    role="alert"
                >
                    <IconAlert class="mt-px flex-none" />
                    <span>{{ imageError ?? serverImageError }}</span>
                </span>
                <span v-else class="text-xs font-normal text-ink-3">
                    <template v-if="single">
                        Mỗi phiếu một ảnh JPG, PNG hoặc WebP, tối đa
                        {{ image_max_mb }} MB.
                    </template>
                    <template v-else>
                        JPG, PNG hoặc WebP, mỗi ảnh tối đa
                        {{ image_max_mb }} MB, tối đa {{ max_images }} ảnh. Đã
                        có {{ imageCount }} ảnh.
                    </template>
                </span>
            </div>
            <button type="submit" class="hidden" />
        </form>

        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="closeEditor"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="!canSave"
                @click="save"
            >
                <Spinner v-if="action.busy.value" />
                <IconEdit v-else-if="editor.voucher" />
                {{ editor.voucher ? 'Lưu thay đổi' : 'Tạo phiếu chi' }}
            </button>
        </template>
    </Modal>

    <!-- Xem ảnh chứng từ -->
    <Modal
        :open="viewer !== null"
        :title="viewer ? `Chứng từ của ${viewer.voucher.code}` : 'Chứng từ'"
        :description="
            viewer && viewer.voucher.images.length > 1
                ? `Ảnh ${viewer.index + 1} trên ${viewer.voucher.images.length}`
                : undefined
        "
        :width="760"
        @close="viewer = null"
    >
        <template v-if="viewer && viewing">
            <div
                class="flex h-[min(520px,calc(100vh-340px))] items-center justify-center overflow-hidden rounded-xl bg-row-hover"
            >
                <img
                    :key="viewing.id"
                    :src="viewing.url"
                    :alt="`Ảnh chứng từ ${viewer.index + 1} của ${viewer.voucher.code}`"
                    class="max-h-full max-w-full object-contain"
                />
            </div>
            <DetailList
                :rows="[
                    { label: 'Loại chi', value: viewer.voucher.kind },
                    { label: 'Số tiền', value: money(viewer.voucher.amount) },
                    {
                        label: 'Ngày tạo',
                        value: madeAt(viewer.voucher.created_at),
                    },
                ]"
            />
        </template>
        <template #footer>
            <a
                v-if="viewing"
                :href="viewing.url"
                target="_blank"
                rel="noopener"
                class="crm-btn crm-btn-link mr-auto"
            >
                Mở ảnh ở thẻ mới
            </a>
            <template v-if="viewer && viewer.voucher.images.length > 1">
                <button
                    type="button"
                    class="crm-btn crm-btn-secondary"
                    @click="stepImage(-1)"
                >
                    <IconLeft />
                    Ảnh trước
                </button>
                <button
                    type="button"
                    class="crm-btn crm-btn-secondary"
                    @click="stepImage(1)"
                >
                    Ảnh sau
                    <IconRight />
                </button>
            </template>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                @click="viewer = null"
            >
                Đóng
            </button>
        </template>
    </Modal>
</template>
