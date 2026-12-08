<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Ô chọn sạp, lấy danh sách sạp trong phạm vi từ dữ liệu khung. Dùng cho ô lọc và cho biểu mẫu.
// Thuộc tính truyền vào (class, id) gắn lên thẻ select, không gắn lên khung bọc ngoài.
defineOptions({ inheritAttrs: false });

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

const picked = computed(
    () =>
        stalls.value.find((stall) => stall.id === Number(props.modelValue)) ??
        null,
);
</script>

<template>
    <span class="relative block">
        <span
            v-if="chip && picked"
            class="pointer-events-none absolute top-1/2 left-1.5 flex size-[22px] -translate-y-1/2 items-center justify-center rounded-md bg-brand-soft text-[10px] font-bold text-brand-strong"
            aria-hidden="true"
        >
            {{ picked.code }}
        </span>
        <select
            v-bind="$attrs"
            class="crm-input"
            :class="[
                chip && picked ? 'pl-9' : '',
                picked || allLabel !== null ? '' : 'text-ink-4',
            ]"
            :value="modelValue ?? ''"
            :disabled="disabled"
            :aria-invalid="invalid ? 'true' : undefined"
            aria-label="Sạp"
            @change="
                emit(
                    'update:modelValue',
                    ($event.target as HTMLSelectElement).value === ''
                        ? null
                        : Number(($event.target as HTMLSelectElement).value),
                )
            "
        >
            <option v-if="allLabel !== null" value="">{{ allLabel }}</option>
            <option v-else value="" disabled>{{ placeholder }}</option>
            <option
                v-for="stall in stalls"
                :key="stall.id"
                :value="stall.id"
                class="text-ink"
            >
                {{ stall.name }}{{ stall.is_active ? '' : ' (đã ngừng)' }}
            </option>
        </select>
    </span>
</template>
