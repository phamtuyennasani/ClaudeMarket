<script setup lang="ts">
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { IconAlert } from '@/lib/icons';

// Nhãn cho đơn còn món bán giá 0đ: vựa bán trước, nhập giá sau, chậm nhất là lúc chốt ca.
defineProps<{
    /** Số món chưa chốt giá của đơn. */
    count: number;
}>();
</script>

<template>
    <StatusBadge
        tone="warn"
        :title="`${count} món bán giá 0đ. Phải nhập giá trước khi chốt ca.`"
    >
        <IconAlert width="12" height="12" />
        Chưa chốt giá
    </StatusBadge>
</template>
