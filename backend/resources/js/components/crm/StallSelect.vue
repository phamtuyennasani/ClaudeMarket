<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import type { ComboOption } from '@/components/crm/Combobox.vue';

// Ô chọn sạp, lấy danh sách sạp trong phạm vi từ dữ liệu khung. Dùng cho ô lọc và cho biểu mẫu.
// Dựng trên Combobox để có ô tìm và bảng chọn giống mọi ô chọn khác của CRM.

const props = withDefaults(
    defineProps<{
        modelValue: number | string | null | undefined;
        /** Dòng "Tất cả sạp"; bỏ trống khi bắt buộc chọn một sạp. */
        allLabel?: string | null;
        /** Chữ hiện khi chưa chọn sạp, dùng ở biểu mẫu bắt buộc chọn. */
        placeholder?: string;
        /** Chỉ cho chọn sạp đang hoạt động. */
        activeOnly?: boolean;
        /** Hiện ô mã sạp màu xanh ở đầu ô chọn, như bộ mẫu. */
        chip?: boolean;
        invalid?: boolean;
        disabled?: boolean;
    }>(),
    {
        allLabel: 'Tất cả sạp',
        placeholder: 'Chọn sạp',
        activeOnly: false,
        chip: false,
        invalid: false,
        disabled: false,
    },
);

const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();

const page = usePage();
const stalls = computed(() =>
    (page.props.auth.stalls ?? []).filter(
        (stall) =>
            !props.activeOnly ||
            stall.is_active ||
            stall.id === Number(props.modelValue),
    ),
);

const value = computed(() =>
    props.modelValue === null ||
    props.modelValue === undefined ||
    props.modelValue === ''
        ? null
        : Number(props.modelValue),
);

const options = computed<ComboOption[]>(() =>
    stalls.value.map((stall) => ({
        id: stall.id,
        name: stall.is_active ? stall.name : `${stall.name} (đã ngừng)`,
    })),
);

const picked = computed(
    () => stalls.value.find((stall) => stall.id === value.value) ?? null,
);
</script>

<template>
    <Combobox
        :model-value="value"
        :options="options"
        :placeholder="allLabel ?? placeholder"
        search-label="Tìm sạp"
        :clearable="allLabel !== null"
        :invalid="invalid"
        :disabled="disabled"
        @update:model-value="(id) => emit('update:modelValue', id)"
    >
        <template v-if="chip && picked" #prefix>
            <span
                class="-ml-1 flex size-[22px] flex-none items-center justify-center rounded-md bg-brand-soft text-[10px] font-bold text-brand-strong"
                aria-hidden="true"
            >
                {{ picked.code }}
            </span>
        </template>
    </Combobox>
</template>
