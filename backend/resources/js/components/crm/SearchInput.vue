<script setup lang="ts">
// Ô tìm trong hàng bộ lọc: ô nhập trơn như bộ mẫu, nhãn do FilterField đặt phía trên.
// Gõ không dấu vẫn tìm được vì máy chủ so trên tên đã bỏ dấu.
defineProps<{
    modelValue: string | null | undefined;
    placeholder?: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
</script>

<template>
    <input
        type="text"
        class="crm-input"
        role="searchbox"
        :value="modelValue ?? ''"
        :placeholder="placeholder ?? 'Tìm kiếm'"
        :aria-label="placeholder ?? 'Tìm kiếm'"
        @input="
            emit('update:modelValue', ($event.target as HTMLInputElement).value)
        "
    />
</template>
