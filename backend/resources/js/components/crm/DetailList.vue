<script setup lang="ts">
// Khung nhãn và giá trị trong hộp thoại và ngăn kéo, nêu rõ đối tượng đang thao tác.
defineProps<{ rows: { label: string; value: string | number | null }[] }>();
</script>

<template>
    <dl class="crm-details">
        <div v-for="row in rows" :key="row.label">
            <dt>{{ row.label }}</dt>
            <dd>{{ row.value ?? '–' }}</dd>
        </div>
    </dl>
</template>
