<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import ReportFilters from '@/components/crm/ReportFilters.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import { useFilters } from '@/composables/useFilters';
import { dayMonth, number, qty } from '@/lib/format';
import { IconLayers } from '@/lib/icons';
import type { CountLine, ProductOption, StallRef } from '@/types';

// T18 Báo cáo hao hụt. Hao hụt ghi khi chốt ca (chênh giữa tồn trên sổ và tồn đếm thực tế) và khi phân lại hàng
// (phần hư bỏ đi), đều kèm ghi chú.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Báo cáo' },
            { title: 'Hao hụt', href: '/reports/shrinkage' },
        ],
    },
});

type Row = CountLine & {
    shift_id: number;
    work_date: string;
    shift_label: string;
    stall: StallRef | null;
    closed_by: string | null;
    closed_at: string | null;
    /** Chỉ có ở dòng hàng hư bỏ khi phân lại hàng. */
    repack_id?: number;
};

const props = defineProps<{
    rows: Row[];
    by_stall: {
        stall: StallRef | null;
        lines_count: number;
        shifts_count: number;
        shrink_qty: number;
    }[];
    /** Số dòng tối đa báo cáo tải về khi kỳ có nhiều hơn thế; null là đã tải đủ. */
    truncated_at: number | null;
    products: ProductOption[];
    filters: {
        stall_id: string | null;
        product_id: string | null;
        from: string;
        to: string;
    };
}>();

const filters = useFilters(props.filters);

function change(patch: Record<string, string | null>) {
    Object.assign(filters.state, patch);
    filters.apply();
}

/** Mỗi sản phẩm một đơn vị gốc riêng nên hao hụt cộng theo từng đơn vị: "89 kg, 12 bó". */
function sumByUnit(rows: Row[]): string {
    const byUnit = new Map<string, number>();

    for (const row of rows) {
        const unit = row.base_unit ?? '';
        byUnit.set(unit, (byUnit.get(unit) ?? 0) + row.shrink_qty);
    }

    return (
        [...byUnit.entries()]
            .map(([unit, value]) => qty(Math.round(value * 1000) / 1000, unit))
            .join(', ') || '0'
    );
}

const stats = computed(() => [
    {
        label: `Tổng hao hụt, ${dayMonth(props.filters.from)} – ${dayMonth(props.filters.to)}`,
        value: sumByUnit(props.rows),
        sub: `${new Set(props.rows.map((row) => row.lot_id)).size} lô có hao hụt`,
    },
    ...props.by_stall.map((item) => ({
        label: item.stall?.name ?? 'Vựa',
        value: sumByUnit(
            props.rows.filter((row) => row.stall?.id === item.stall?.id),
        ),
        sub: `${item.shifts_count} ca có hao hụt`,
    })),
]);

const PER_PAGE = 15;
const pageNo = ref(1);
const meta = computed(() => ({
    current_page: pageNo.value,
    last_page: Math.max(1, Math.ceil(props.rows.length / PER_PAGE)),
    per_page: PER_PAGE,
    total: props.rows.length,
}));
const shown = computed(() =>
    props.rows.slice((pageNo.value - 1) * PER_PAGE, pageNo.value * PER_PAGE),
);

watch(
    () => props.rows,
    () => (pageNo.value = 1),
);
</script>

<template>
    <Head title="Hao hụt" />

    <PageHeader
        title="Hao hụt"
        description="Ghi khi vựa chốt ca (tồn đếm được ít hơn tồn trên sổ) và khi phân lại hàng (phần hư bỏ đi), đều kèm ghi chú."
    />

    <Banner v-if="truncated_at !== null" tone="warn" title="Báo cáo chưa đủ.">
        Kỳ này có nhiều hơn {{ number(truncated_at) }} dòng hao hụt nên trang
        chỉ hiện {{ number(truncated_at) }} dòng của các ca gần nhất, và các số
        tổng bên dưới chỉ tính trên phần đó. Thu hẹp khoảng ngày hoặc lọc theo
        vựa, sản phẩm để xem đủ.
    </Banner>

    <StatStrip :items="stats" />

    <section class="crm-panel overflow-hidden" style="--px: 12px; --py: 11px">
        <ReportFilters
            :filters="filters.state"
            :products="products"
            @change="change"
        />

        <EmptyState
            v-if="rows.length === 0"
            :icon="IconLayers"
            title="Không có hao hụt trong kỳ"
            description="Các ca trong khoảng ngày này không bỏ hàng hư và đều có tồn chốt bằng tồn trên sổ."
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Ca</th>
                        <th>Vựa</th>
                        <th>Lô</th>
                        <th>Sản phẩm</th>
                        <th>Ghi lúc</th>
                        <th class="r">Tồn trên sổ</th>
                        <th class="r">Tồn thực tế</th>
                        <th class="r">Hao hụt</th>
                        <th>Ghi chú</th>
                        <th>Người ghi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in shown"
                        :key="`${row.shift_id}-${row.lot_id}-${row.repack_id ?? 0}`"
                    >
                        <td>
                            <Link
                                :href="`/shifts/${row.shift_id}`"
                                class="hover:text-brand-strong"
                            >
                                {{ row.shift_label }}
                            </Link>
                        </td>
                        <td><StallCode :stall="row.stall" with-name /></td>
                        <td>
                            <Link
                                :href="`/stock?lot=${row.lot_id}`"
                                class="crm-link"
                            >
                                {{ row.lot_code ?? `Lô ${row.lot_id}` }}
                            </Link>
                        </td>
                        <td>{{ row.product_name }}</td>
                        <td>
                            {{ row.repack_id ? 'Phân lại hàng' : 'Chốt ca' }}
                        </td>
                        <td class="r">
                            {{ qty(row.book_qty, row.base_unit ?? undefined) }}
                        </td>
                        <td class="r">
                            {{
                                qty(row.counted_qty, row.base_unit ?? undefined)
                            }}
                        </td>
                        <td class="r font-medium text-danger-fg">
                            {{
                                qty(row.shrink_qty, row.base_unit ?? undefined)
                            }}
                        </td>
                        <td class="wrap max-w-64">{{ row.note ?? '' }}</td>
                        <td>{{ row.closed_by ?? '' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="rows.length > 0"
            :meta="meta"
            unit="dòng"
            local
            @page="(n) => (pageNo = n)"
        />
    </section>
</template>
