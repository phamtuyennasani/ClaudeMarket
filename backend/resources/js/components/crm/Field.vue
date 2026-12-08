<script setup lang="ts">
import { IconAlert } from '@/lib/icons';

// Một ô của biểu mẫu theo bộ mẫu: nhãn nằm trên, ô nhập (slot), câu báo lỗi màu đỏ có biểu tượng ngay dưới.
defineProps<{
    label?: string;
    error?: string;
    hint?: string;
    required?: boolean;
}>();
</script>

<template>
    <label class="crm-field">
        <span v-if="label">
            {{ label }}
            <span v-if="required" class="text-danger-fg" aria-hidden="true">
                *
            </span>
        </span>
        <slot />
        <span
            v-if="error"
            class="flex items-start gap-1.5 text-[12.5px] font-medium text-danger-fg"
            role="alert"
        >
            <IconAlert class="mt-px flex-none" />
            <span>{{ error }}</span>
        </span>
        <span v-else-if="hint" class="text-xs font-normal text-ink-3">
            {{ hint }}
        </span>
    </label>
</template>
