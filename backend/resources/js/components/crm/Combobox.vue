<script setup lang="ts" generic="T extends string | number = number">
import { onClickOutside, useEventListener } from '@vueuse/core';
import { computed, nextTick, ref, watch } from 'vue';
import { fold } from '@/lib/format';
import { IconDown } from '@/lib/icons';

// Ô chọn có tìm kiếm theo bộ mẫu: ô đóng trông như nút chọn, mở ra là bảng có ô tìm ở trên.
// Gõ không dấu vẫn tìm được. Đi được hết bằng bàn phím: gõ chữ hoặc mũi tên để mở,
// mũi tên để chọn, Enter để nhận, Esc để đóng.
// Bảng chọn đặt theo màn hình (position: fixed) nên không bị thân hộp thoại hay bảng cuộn ngang cắt mất;
// thiếu chỗ phía dưới thì bảng mở lên trên.
// Mọi ô chọn của CRM dùng thành phần này (không dùng <select> của trình duyệt) để ô nào cũng gõ tìm được.
// Giá trị là số (mã bản ghi) hoặc chuỗi (trạng thái, giờ, mẫu quyền), suy theo danh sách truyền vào.
export type ComboOption<V extends string | number = number> = {
    id: V;
    name: string;
    hint?: string;
    /** Chữ để tìm thêm, không hiện (ví dụ tên đầy đủ của ngân hàng). */
    keywords?: string;
    disabled?: boolean;
};

const props = withDefaults(
    defineProps<{
        modelValue: T | null | undefined;
        options: ComboOption<T>[];
        /** Gắn lên nút của ô, để <label for> trỏ tới. */
        id?: string;
        placeholder?: string;
        /** Nhãn của ô tìm trong bảng, ví dụ "Tìm nhà cung cấp". */
        searchLabel?: string;
        invalid?: boolean;
        disabled?: boolean;
        /** Có dòng đầu để bỏ chọn; dòng này mang chữ của placeholder. */
        clearable?: boolean;
        /** Bề rộng bảng chọn, tính bằng px. */
        panelWidth?: number;
        /**
         * Cho thêm mục mới: gõ chữ chưa có trong danh sách thì cuối bảng có dòng "Thêm …", chọn dòng đó phát
         * sự kiện `create` kèm chữ vừa gõ. Nơi dùng tự thêm mục vào danh sách và đặt làm giá trị đang chọn.
         */
        creatable?: boolean;
        /** Chữ đứng trước tên mục mới ở dòng thêm, ví dụ "Thêm loại chi". */
        createLabel?: string;
    }>(),
    {
        id: undefined,
        placeholder: 'Chọn',
        searchLabel: 'Tìm trong danh sách',
        invalid: false,
        disabled: false,
        clearable: false,
        panelWidth: 280,
        creatable: false,
        createLabel: 'Thêm',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: T | null];
    /** Đã chọn xong, để biểu mẫu chuyển sang ô kế tiếp. */
    picked: [];
    /** Chọn dòng thêm mục mới (chỉ khi bật `creatable`): tên đã bỏ khoảng trắng thừa. */
    create: [name: string];
}>();

const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const input = ref<HTMLInputElement | null>(null);
const list = ref<HTMLElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const probe = ref<HTMLElement | null>(null);
const panelStyle = ref<Record<string, string>>({});
const open = ref(false);
const term = ref('');
const cursor = ref(0);

const selected = computed(
    () => props.options.find((o) => o.id === props.modelValue) ?? null,
);

type Row =
    | ComboOption<T>
    | { id: null; name: string; hint?: string; create?: boolean };

/** Chữ đang gõ, bỏ khoảng trắng thừa: tên của mục sẽ thêm. */
const draft = computed(() => term.value.trim().replace(/\s+/g, ' '));

const rows = computed<Row[]>(() => {
    const needle = fold(term.value);
    const found =
        needle === ''
            ? props.options
            : props.options.filter((o) =>
                  fold(
                      `${o.name} ${o.hint ?? ''} ${o.keywords ?? ''}`,
                  ).includes(needle),
              );

    if (props.clearable && needle === '') {
        return [{ id: null, name: props.placeholder }, ...found];
    }

    // Chữ đang gõ chưa trùng tên mục nào (không phân biệt hoa thường) thì cho thêm thành mục mới.
    const fresh =
        props.creatable &&
        draft.value !== '' &&
        !props.options.some(
            (o) => o.name.toLowerCase() === draft.value.toLowerCase(),
        );

    return fresh
        ? [...found, { id: null, name: draft.value, create: true }]
        : found;
});

watch(term, () => {
    cursor.value = 0;
});

/**
 * Tính chỗ đặt bảng theo ô đóng. Ô mốc "probe" cho biết gốc tọa độ của phần tử fixed:
 * trong hộp thoại (khung có translate) gốc là góc hộp thoại, ngoài ra là góc màn hình.
 */
function place() {
    const anchor = trigger.value?.getBoundingClientRect();
    const origin = probe.value?.getBoundingClientRect();

    if (!open.value || !anchor || !origin) {
        return;
    }

    const gap = 6;
    const edge = 16;
    const width = Math.min(props.panelWidth, window.innerWidth - edge * 2);
    const height = panel.value?.offsetHeight ?? 0;
    const left = Math.max(
        edge,
        Math.min(anchor.left, window.innerWidth - edge - width),
    );
    const below = anchor.bottom + gap;
    const above = anchor.top - gap - height;
    const top =
        below + height > window.innerHeight - 8 && above >= 8 ? above : below;

    panelStyle.value = {
        width: `${width}px`,
        left: `${left - origin.left}px`,
        top: `${top - origin.top}px`,
    };
}

watch(rows, place, { flush: 'post' });
useEventListener(window, 'resize', place, { passive: true });
useEventListener(window, 'scroll', place, { capture: true, passive: true });

onClickOutside(root, () => close());

/** Cuộn danh sách cho dòng đang trỏ lọt vào khung, chỉ cuộn trong bảng, không kéo trang theo. */
function revealCursor() {
    const box = list.value;
    const row = box?.querySelector<HTMLElement>(
        `[data-index="${cursor.value}"]`,
    );

    if (!box || !row) {
        return;
    }

    if (row.offsetTop < box.scrollTop) {
        box.scrollTop = row.offsetTop;
    } else if (
        row.offsetTop + row.offsetHeight >
        box.scrollTop + box.clientHeight
    ) {
        box.scrollTop = row.offsetTop + row.offsetHeight - box.clientHeight;
    }
}

function show(seed = '') {
    if (props.disabled || open.value) {
        return;
    }

    open.value = true;
    term.value = seed;
    cursor.value = seed
        ? 0
        : Math.max(
              0,
              rows.value.findIndex((o) => o.id === props.modelValue),
          );
    void nextTick(() => {
        place();
        input.value?.focus({ preventScroll: true });
        // Danh sách dài (như ô chọn giờ) thì mở ra thấy ngay mục đang chọn.
        revealCursor();
    });
}

function close(refocus = false) {
    if (!open.value) {
        return;
    }

    open.value = false;
    term.value = '';

    if (refocus) {
        trigger.value?.focus();
    }
}

function pick(row: Row | undefined) {
    if (!row || ('disabled' in row && row.disabled)) {
        return;
    }

    if ('create' in row && row.create) {
        emit('create', row.name);
        close(true);
        emit('picked');

        return;
    }

    emit('update:modelValue', row.id);
    close(true);

    if (row.id !== null) {
        emit('picked');
    }
}

function move(step: number) {
    const size = rows.value.length;

    if (size === 0) {
        return;
    }

    cursor.value = (cursor.value + step + size) % size;
    void nextTick(revealCursor);
}

/** Đang đứng ở ô đóng mà gõ chữ thì mở bảng và tìm luôn theo chữ vừa gõ. */
function onTriggerKey(event: KeyboardEvent) {
    if (event.ctrlKey || event.metaKey || event.altKey) {
        return;
    }

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        show();

        return;
    }

    if (event.key.length === 1 && event.key !== ' ') {
        event.preventDefault();
        show(event.key);
    }
}

defineExpose({ focus: () => trigger.value?.focus() });
</script>

<template>
    <div ref="root" class="relative">
        <button
            :id="id"
            ref="trigger"
            type="button"
            role="combobox"
            class="crm-input flex items-center justify-between gap-1.5 pr-2 text-left"
            :data-open="open"
            :disabled="disabled"
            :aria-expanded="open"
            :aria-invalid="invalid ? 'true' : undefined"
            @click="open ? close() : show()"
            @keydown="onTriggerKey"
        >
            <slot name="prefix" :selected="selected" />
            <span
                class="min-w-0 flex-1 truncate"
                :class="{ 'text-ink-4': !selected }"
            >
                {{ selected?.name ?? placeholder }}
            </span>
            <IconDown class="text-ink-3" />
        </button>

        <span
            v-if="open"
            ref="probe"
            class="pointer-events-none fixed top-0 left-0 size-0"
            aria-hidden="true"
        />
        <div
            v-if="open"
            ref="panel"
            class="crm-pop fixed z-40 rounded-xl border border-border bg-card p-2 text-sm font-normal text-ink shadow-[0_8px_24px_rgba(16,41,31,0.16)]"
            :style="panelStyle"
        >
            <input
                ref="input"
                v-model="term"
                type="text"
                autocomplete="off"
                class="crm-input crm-input-lg mb-1.5"
                :aria-label="searchLabel"
                :placeholder="searchLabel"
                @keydown.down.prevent="move(1)"
                @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="pick(rows[cursor])"
                @keydown.esc.stop="close(true)"
                @keydown.tab="close()"
            />
            <div
                ref="list"
                class="relative max-h-60 overflow-y-auto"
                role="listbox"
            >
                <div
                    v-if="rows.length === 0"
                    class="px-3 py-2 text-[13px] text-ink-3"
                >
                    {{
                        creatable
                            ? 'Chưa có mục nào. Gõ tên để thêm mục mới.'
                            : 'Không có mục nào khớp.'
                    }}
                </div>
                <button
                    v-for="(row, index) in rows"
                    :key="
                        'create' in row && row.create
                            ? '__create__'
                            : (row.id ?? '__all__')
                    "
                    type="button"
                    tabindex="-1"
                    role="option"
                    :data-index="index"
                    :aria-selected="
                        !('create' in row && row.create) &&
                        row.id === (modelValue ?? null)
                    "
                    :disabled="'disabled' in row && row.disabled"
                    class="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-left disabled:cursor-not-allowed disabled:opacity-50"
                    :class="index === cursor ? 'bg-brand-soft' : ''"
                    @mouseenter="cursor = index"
                    @mousedown.prevent="pick(row)"
                >
                    <span
                        v-if="'create' in row && row.create"
                        class="min-w-0 truncate font-medium text-brand-strong"
                    >
                        {{ createLabel }} “{{ row.name }}”
                    </span>
                    <span v-else class="min-w-0 truncate">{{ row.name }}</span>
                    <span
                        v-if="row.hint"
                        class="flex-none text-[13px] text-ink-3"
                    >
                        {{ row.hint }}
                    </span>
                </button>
            </div>
            <div class="px-3 pt-1.5 pb-0.5 text-xs text-ink-3">
                Gõ không dấu vẫn tìm được
            </div>
        </div>
    </div>
</template>
