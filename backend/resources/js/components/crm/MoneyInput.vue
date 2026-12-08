<script setup lang="ts">
import { computed, useAttrs } from 'vue';

// Ô nhập tiền: gõ số nguyên, hiện có dấu chấm ngăn nghìn, canh phải. Ô trống là null, không phải 0.
// Thuộc tính truyền vào: class gắn lên khung bọc để đặt bề rộng, còn lại (aria-label, id) gắn lên thẻ input.
defineOptions({ inheritAttrs: false });

const attrs = useAttrs();

function inputAttrs(): Record<string, unknown> {
    return Object.fromEntries(
        Object.entries(attrs).filter(([key]) => key !== 'class'),
    );
}

const props = withDefaults(
    defineProps<{
        modelValue: number | null | undefined;
        placeholder?: string;
        disabled?: boolean;
        invalid?: boolean;
        suffix?: string;
        /** Ô thấp 32 dùng trong bảng, như ô giá ở chi tiết phiếu của bộ mẫu. */
        compact?: boolean;
    }>(),
    {
        placeholder: '0',
        disabled: false,
        invalid: false,
        suffix: 'đ',
        compact: false,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: number | null];
    commit: [value: number | null];
}>();

const format = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 });

const text = computed(() =>
    props.modelValue === null || props.modelValue === undefined
        ? ''
        : format.format(props.modelValue),
);

function parse(raw: string): number | null {
    const digits = raw.replace(/\D/g, '');

    return digits === '' ? null : Number(digits.slice(0, 12));
}

function onInput(event: Event) {
    const input = event.target as HTMLInputElement;
    const value = parse(input.value);

    emit('update:modelValue', value);
    // Viết lại ngay để dấu ngăn nghìn luôn đúng khi đang gõ.
    input.value = value === null ? '' : format.format(value);
}
</script>

<template>
    <span class="relative block" :class="$attrs.class">
        <input
            v-bind="inputAttrs()"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            class="crm-input text-right"
            :class="[suffix ? 'pr-7' : '', compact ? 'h-8 px-2' : '']"
            :value="text"
            :placeholder="placeholder"
            :disabled="disabled"
            :aria-invalid="invalid ? 'true' : undefined"
            @input="onInput"
            @change="emit('commit', modelValue ?? null)"
        />
        <span
            v-if="suffix"
            class="pointer-events-none absolute top-1/2 right-2.5 -translate-y-1/2 text-xs text-ink-4"
        >
            {{ suffix }}
        </span>
    </span>
</template>
