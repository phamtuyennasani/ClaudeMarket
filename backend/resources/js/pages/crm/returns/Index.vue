<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import DateRange from '@/components/crm/DateRange.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import FilterField from '@/components/crm/FilterField.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import { useFilters } from '@/composables/useFilters';
import { dayMonth, money, qty, time } from '@/lib/format';
import { IconUndo } from '@/lib/icons';
import type { Paged, StallRef } from '@/types';

// T09 Khách trả hàng: các lần trả vựa ghi trên app và thương lái ghi ở chi tiết đơn (trang Đơn bán).
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Hoạt động của vựa' },
            { title: 'Khách trả hàng', href: '/returns' },
        ],
    },
});

type Row = {
    id: number;
    sale_id: number;
    shift_id: number;
    work_date: string | null;
    shift_label: string | null;
    created_at: string;
    total_amount: number;
    debt_offset_amount: number;
    cash_refund_amount: number;
    debt_after: number | null;
    note: string | null;
    stall: StallRef | null;
    sale_code: string | null;
    sale_payment_label: string | null;
    customer_label: string;
    user: string | null;
    lines: {
        sale_line_id: number;
        product_name: string | null;
        packaging_label: string | null;
        unit_name: string | null;
        quantity: number;
        amount: number;
    }[];
};

const props = defineProps<{
    returns: Paged<Row>;
    summary: {
        count: number;
        total_amount: number;
        debt_offset_amount: number;
        cash_refund_amount: number;
    };
    filters: {
        q: string | null;
        stall_id: string | null;
        from: string | null;
        to: string | null;
    };
}>();

const filters = useFilters(props.filters);

function goods(row: Row): string {
    return row.lines
        .map(
            (line) =>
                `${line.product_name ?? 'Hàng'}, ${qty(line.quantity)} ${(line.packaging_label ?? line.unit_name ?? '').toLowerCase()}`,
        )
        .join('; ');
}
</script>

<template>
    <Head title="Khách trả hàng" />

    <PageHeader
        title="Khách trả hàng"
        description="Hàng trả nhập lại đúng lô cũ và ghi vào ca đang mở. Tiền xử lý theo cách thanh toán của đơn gốc."
    />

    <section class="crm-panel" style="--px: 12px; --py: 11px">
        <div class="crm-filters">
            <FilterField label="Tìm">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Mã đơn gốc hoặc khách"
                    @update:model-value="filters.applyLater()"
                />
            </FilterField>
            <FilterField label="Vựa" :basis="160" :max="200">
                <StallSelect
                    :model-value="filters.state.stall_id"
                    @update:model-value="
                        (id) => filters.set('stall_id', id ? String(id) : null)
                    "
                />
            </FilterField>
            <FilterField label="Khoảng ngày" :basis="160" :max="220">
                <DateRange
                    :from="filters.state.from"
                    :to="filters.state.to"
                    clearable
                    @change="
                        (range) => {
                            filters.state.from = range.from;
                            filters.state.to = range.to;
                            filters.apply();
                        }
                    "
                />
            </FilterField>
            <span
                v-if="returns.meta.total > 0"
                class="ml-auto flex h-[34px] items-center text-[13px] text-ink-3"
            >
                Tổng giá trị trả {{ money(summary.total_amount) }}, cấn nợ
                {{ money(summary.debt_offset_amount) }}, trả lại tiền
                {{ money(summary.cash_refund_amount) }}
            </span>
        </div>

        <EmptyState
            v-if="returns.data.length === 0"
            :filtered="filters.active.value"
            :icon="IconUndo"
            title="Chưa có lần trả hàng nào"
            description="Vựa ghi khách trả hàng trên ứng dụng, hoặc thương lái ghi ở chi tiết đơn, thì lần trả hiện ở đây."
            @reset="filters.reset()"
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Vựa</th>
                        <th>Đơn gốc</th>
                        <th>Khách</th>
                        <th>Hàng trả</th>
                        <th class="r">Giá trị trả</th>
                        <th class="r">Cấn nợ</th>
                        <th class="r">Trả lại tiền</th>
                        <th>Ca ghi nhận</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in returns.data" :key="row.id">
                        <td>
                            {{ dayMonth(row.created_at) }}
                            {{ time(row.created_at) }}
                        </td>
                        <td><StallCode :stall="row.stall" with-name /></td>
                        <td>
                            <Link
                                :href="`/sales?sale=${row.sale_id}`"
                                class="crm-link"
                            >
                                {{ row.sale_code ?? `Đơn ${row.sale_id}` }}
                            </Link>
                            <template v-if="row.sale_payment_label">
                                <br />
                                <span class="text-xs text-ink-3">
                                    {{ row.sale_payment_label }}
                                </span>
                            </template>
                        </td>
                        <td
                            :class="{
                                'text-ink-3': row.customer_label === 'Khách lẻ',
                            }"
                        >
                            {{ row.customer_label }}
                        </td>
                        <td class="wrap max-w-80">
                            {{ goods(row) }}
                            <p v-if="row.note" class="text-xs text-ink-3">
                                Ghi chú: {{ row.note }}
                            </p>
                        </td>
                        <td class="r">{{ money(row.total_amount) }}</td>
                        <td class="r">
                            <template v-if="row.debt_offset_amount > 0">
                                {{ money(row.debt_offset_amount) }}
                            </template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td class="r">
                            <template v-if="row.cash_refund_amount > 0">
                                {{ money(row.cash_refund_amount) }}
                            </template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td>
                            <Link
                                :href="`/shifts/${row.shift_id}`"
                                class="hover:underline"
                                :title="
                                    row.user
                                        ? `Người ghi: ${row.user}`
                                        : undefined
                                "
                            >
                                {{ row.shift_label ?? 'Mở ca' }}
                            </Link>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="returns.data.length > 0"
            :meta="returns.meta"
            unit="lần trả"
        />
    </section>
</template>
