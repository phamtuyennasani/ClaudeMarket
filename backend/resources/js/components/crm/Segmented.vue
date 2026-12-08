<script setup lang="ts" generic="T extends string | number | boolean | null">
// Nhóm nút chọn một theo bộ mẫu (kỳ, sạp, chỉ số biểu đồ, hướng điều chỉnh): nền xám xanh, nút đang chọn nền trắng.
defineProps<{
    options: { value: T; label: string }[];
    modelValue: T;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: T] }>();
</script>

<template>
    <div class="crm-seg" role="radiogroup">
        <button
            v-for="option in options"
            :key="String(option.value)"
            type="button"
            role="radio"
            :aria-checked="option.value === modelValue"
            @click="emit('update:modelValue', option.value)"
        >
            {{ option.label }}
        </button>
    </div>
</template>
