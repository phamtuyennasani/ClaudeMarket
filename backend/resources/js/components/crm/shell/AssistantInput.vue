<script setup lang="ts">
import { computed } from 'vue';
import type { Column, Row } from './assistantOperation';

const props = defineProps<{ field: Column; row: Row }>();
const emit = defineEmits<{ set: [key: string, value: Row[string]] }>();
const field = props.field;
const options = computed(() =>
    Object.entries(field.options).filter(
        ([id]) =>
            !field.packs || field.packs[id][0] === Number(props.row.product_id),
    ),
);
const value = computed({
    get: () => props.row[field.key],
    set: (v: Row[string]) => {
        emit('set', field.key, v);
        if (field.key === 'product_id') {
            emit('set', 'packaging_id', null);
            emit('set', 'unit_base_qty', null);
        }
        if (field.packs)
            emit('set', 'unit_base_qty', field.packs[String(v)]?.[1] ?? null);
        if (field.key === 'stall_scope' && v === 'all')
            emit('set', 'stall_ids', []);
    },
});
const number = ['number', 'money', 'qty'].includes(field.type);
</script>

<template>
    <p
        v-if="field.type === 'fixed' && field.label"
        class="col-span-full font-semibold text-brand-strong"
    >
        {{ field.options[String(value)] ?? field.label + ' ' + value }}
    </p>
    <fieldset
        v-else-if="
            field.type === 'multi' &&
            !(field.key === 'stall_ids' && row.stall_scope === 'all')
        "
        class="col-span-full min-w-0 space-y-2"
    >
        <legend class="font-medium">{{ field.label }}</legend>
        <label
            v-for="[id, label] in options"
            :key="id"
            class="flex items-center gap-2 rounded-lg border border-border p-2"
        >
            <input
                v-model="value"
                type="checkbox"
                :value="Number(id)"
                class="size-4 accent-brand-strong"
            />{{ label }}
        </label>
        <p v-if="!options.length" class="text-ink-3">Không có mục phù hợp.</p>
    </fieldset>
    <label
        v-else-if="field.type === 'checkbox'"
        class="col-span-full flex items-center gap-2 py-1"
    >
        <input
            v-model="value"
            type="checkbox"
            class="size-4 accent-brand-strong"
        />{{ field.label }}
    </label>
    <label
        v-else-if="!['multi', 'fixed'].includes(field.type)"
        class="block min-w-0 space-y-1.5 font-medium"
        :class="{
            'col-span-full': [
                'pick',
                'customer_id',
                'note',
                'reason',
                'base_url',
                'api_key',
                'current_password',
            ].includes(field.key),
        }"
    >
        <span
            >{{ field.label
            }}<span v-if="field.required" class="ml-1 text-red-700"
                >*</span
            ></span
        >
        <select
            v-if="field.type === 'select'"
            v-model="value"
            :required="field.required"
        >
            <option :value="null">Chọn…</option>
            <option v-for="[id, label] in options" :key="id" :value="id">
                {{ label }}
            </option>
        </select>
        <textarea
            v-else-if="field.key === 'note' || field.key === 'reason'"
            :value="String(value ?? '')"
            @input="value = ($event.target as HTMLTextAreaElement).value"
            rows="2"
            maxlength="500"
            :required="field.required"
        />
        <input
            v-else
            v-model="value"
            :type="number ? 'number' : field.type"
            :step="field.type === 'qty' ? '0.001' : undefined"
            :min="number && field.key !== 'delta' ? 0 : undefined"
            :required="field.required"
            :autocomplete="field.type === 'password' ? 'new-password' : 'off'"
        />
    </label>
</template>
<style scoped>
select,
input:not([type='checkbox']),
textarea {
    width: 100%;
    min-height: 40px;
    padding: 8px 10px;
    background: var(--color-card);
    border: 1px solid var(--color-border);
    border-radius: 9px;
    font-weight: 400;
}
select:focus,
input:focus,
textarea:focus {
    outline: 2px solid var(--color-brand-strong);
    outline-offset: 1px;
}
</style>
