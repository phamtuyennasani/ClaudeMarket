<script setup lang="ts">
import { computed } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import DateRange from '@/components/crm/DateRange.vue';
import FilterField from '@/components/crm/FilterField.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import type { ProductOption, SupplierOption } from '@/types';

// Hàng bộ lọc của các báo cáo, nằm ngay trong khối số liệu: khoảng ngày luôn có,
// kèm sạp, nhà cung cấp và sản phẩm khi báo cáo cần. Ô riêng của từng báo cáo đặt vào khe "before" hoặc khe mặc định.
const props = withDefaults(
    defineProps<{
        filters: {
            from: string | null;
            to: string | null;
            stall_id: string | null;
            supplier_id?: string | null;
            product_id?: string | null;
        };
        suppliers?: SupplierOption[];
        products?: ProductOption[];
        dateLabel?: string;
    }>(),
    { dateLabel: 'Khoảng ngày' },
);

const emit = defineEmits<{ change: [patch: Record<string, string | null>] }>();

const supplierOptions = computed(() =>
    (props.suppliers ?? []).map((s) => ({
        id: s.id,
        name: s.name,
        hint: s.code,
    })),
);
const productOptions = computed(() =>
    (props.products ?? []).map((p) => ({ id: p.id, name: p.name })),
);
</script>

<template>
    <div class="crm-filters">
        <slot name="before" />
        <FilterField :label="dateLabel" :basis="160" :max="220">
            <DateRange
                :from="filters.from"
                :to="filters.to"
                :clearable="false"
                @change="(range) => emit('change', range)"
            />
        </FilterField>
        <FilterField label="Sạp" :basis="160" :max="200">
            <StallSelect
                :model-value="filters.stall_id"
                @update:model-value="
                    (id) => emit('change', { stall_id: id ? String(id) : null })
                "
            />
        </FilterField>
        <FilterField
            v-if="suppliers"
            label="Nhà cung cấp"
            :basis="160"
            :max="200"
        >
            <Combobox
                :model-value="
                    filters.supplier_id ? Number(filters.supplier_id) : null
                "
                :options="supplierOptions"
                placeholder="Tất cả"
                search-label="Tìm nhà cung cấp"
                clearable
                :panel-width="280"
                @update:model-value="
                    (id) =>
                        emit('change', { supplier_id: id ? String(id) : null })
                "
            />
        </FilterField>
        <FilterField v-if="products" label="Sản phẩm" :basis="160" :max="200">
            <Combobox
                :model-value="
                    filters.product_id ? Number(filters.product_id) : null
                "
                :options="productOptions"
                placeholder="Tất cả"
                search-label="Tìm sản phẩm"
                clearable
                :panel-width="260"
                @update:model-value="
                    (id) =>
                        emit('change', { product_id: id ? String(id) : null })
                "
            />
        </FilterField>
        <slot />
    </div>
</template>
