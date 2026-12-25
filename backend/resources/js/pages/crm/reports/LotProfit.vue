<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import FilterField from '@/components/crm/FilterField.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import ReportFilters from '@/components/crm/ReportFilters.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StallCode from '@/components/crm/StallCode.vue';
import { useFilters } from '@/composables/useFilters';
import { fold, money, number, qty } from '@/lib/format';
import { IconLayers } from '@/lib/icons';
import type { LotRow, SupplierOption } from '@/types';

// T17 Báo cáo lợi nhuận theo lô. Lợi nhuận vựa tính trên phần đã bán trừ hàng hư khi phân lại, lợi nhuận
// thương lái tính trên số thực nhận.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Báo cáo' },
            { title: 'Lợi nhuận theo lô', href: '/reports/lot-profit' },
        ],
    },
});

const props = defineProps<{
    lots: LotRow[];
    /** Số lô tối đa báo cáo tải về khi kỳ có nhiều hơn thế; null là đã tải đủ. */
    truncated_at: number | null;
    suppliers: SupplierOption[];
    filters: {
        stall_id: string | null;
        product_id: string | null;
        supplier_id: string | null;
        from: string;
        to: string;
    };
}>();

const page = usePage();
const seesCost = computed(() => page.props.auth.sees_cost);
const filters = useFilters(props.filters);

function change(patch: Record<string, string | null>) {
    Object.assign(filters.state, patch);
    filters.apply();
}

// Tìm và lọc "còn hàng" chạy ngay trên trình duyệt, không tải lại báo cáo.
const term = ref('');
const onlyRemaining = ref(false);

const rows = computed(() => {
    const needle = fold(term.value);

    return props.lots.filter(
        (lot) =>
            (!onlyRemaining.value || lot.remaining_qty > 0) &&
            (needle === '' ||
                fold(`${lot.code} ${lot.product_name}`).includes(needle)),
    );
});

const PER_PAGE = 15;
const pageNo = ref(1);
const meta = computed(() => ({
    current_page: pageNo.value,
    last_page: Math.max(1, Math.ceil(rows.value.length / PER_PAGE)),
    per_page: PER_PAGE,
    total: rows.value.length,
}));
const shown = computed(() =>
    rows.value.slice((pageNo.value - 1) * PER_PAGE, pageNo.value * PER_PAGE),
);

watch(rows, () => (pageNo.value = 1));

/** Số lượng tính theo quy cách của lô (bịch, thùng), làm tròn hai chữ số lẻ khi lẻ quy cách. */
function units(lot: LotRow, baseQty: number): string {
    return qty(
        lot.packaging.base_qty > 0
            ? Math.round((baseQty / lot.packaging.base_qty) * 100) / 100
            : baseQty,
    );
}
</script>

<template>
    <Head title="Lợi nhuận theo lô" />

    <PageHeader
        title="Lợi nhuận theo lô"
        description="Mỗi lô là một dòng phiếu đã nhận. Lợi nhuận vựa tính trên phần đã bán, trừ tiền hàng hư khi phân lại hàng; lợi nhuận thương lái tính trên số thực nhận."
    />

    <Banner v-if="truncated_at !== null" tone="warn" title="Báo cáo chưa đủ.">
        Kỳ này có nhiều hơn {{ number(truncated_at) }} lô nên trang chỉ hiện
        {{ number(truncated_at) }} lô nhận gần nhất. Thu hẹp khoảng ngày hoặc
        lọc theo vựa, sản phẩm, nhà cung cấp để xem đủ.
    </Banner>

    <section class="crm-panel overflow-hidden" style="--px: 12px; --py: 11px">
        <ReportFilters
            :filters="filters.state"
            :suppliers="suppliers"
            date-label="Ngày nhận"
            @change="change"
        >
            <template #before>
                <FilterField label="Tìm lô">
                    <SearchInput
                        v-model="term"
                        placeholder="Mã lô hoặc sản phẩm"
                    />
                </FilterField>
            </template>
            <label
                class="flex h-[34px] cursor-pointer items-center gap-2 text-ink"
            >
                <input v-model="onlyRemaining" type="checkbox" />
                Chỉ lô còn hàng
            </label>
        </ReportFilters>

        <EmptyState
            v-if="lots.length === 0"
            :icon="IconLayers"
            title="Chưa có lô nào nhận trong kỳ"
            description="Đổi khoảng ngày hoặc bỏ bớt điều kiện lọc để xem số liệu."
        />
        <EmptyState
            v-else-if="rows.length === 0"
            filtered
            @reset="
                term = '';
                onlyRemaining = false;
            "
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Lô</th>
                        <th>Sản phẩm</th>
                        <th>Vựa</th>
                        <th>Nhà cung cấp</th>
                        <th class="r">Thực nhận</th>
                        <th class="r">Đã bán</th>
                        <th class="r">Còn lại</th>
                        <th class="r">Hao hụt</th>
                        <th class="r">Lợi nhuận vựa</th>
                        <th v-if="seesCost" class="r">Lợi nhuận thương lái</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="lot in shown" :key="lot.id">
                        <td>
                            <Link
                                :href="`/stock?lot=${lot.id}`"
                                class="crm-link"
                            >
                                {{ lot.code ?? `Lô ${lot.id}` }}
                            </Link>
                        </td>
                        <td>
                            <span class="flex flex-col">
                                <span class="font-medium">
                                    {{ lot.product_name }}
                                </span>
                                <span class="text-xs text-ink-3">
                                    {{ lot.packaging.label }}
                                </span>
                            </span>
                        </td>
                        <td><StallCode :stall="lot.stall" with-name /></td>
                        <td>{{ lot.supplier_name ?? '' }}</td>
                        <td class="r">
                            {{ units(lot, lot.net_received_qty) }}
                        </td>
                        <td class="r">{{ units(lot, lot.sold_qty ?? 0) }}</td>
                        <td class="r">{{ units(lot, lot.remaining_qty) }}</td>
                        <td class="r">
                            <span
                                v-if="(lot.shrink_qty ?? 0) > 0"
                                class="font-medium text-danger-fg"
                            >
                                {{ qty(lot.shrink_qty, lot.base_unit) }}
                            </span>
                            <span v-else class="text-ink-3">0</span>
                        </td>
                        <td class="r">
                            <span
                                v-if="(lot.stall_profit ?? null) === null"
                                class="text-ink-3"
                            >
                                Chưa có giá cho lái
                            </span>
                            <template v-else>
                                {{ money(lot.stall_profit) }}
                            </template>
                        </td>
                        <td v-if="seesCost" class="r">
                            <span
                                v-if="(lot.hub_profit ?? null) === null"
                                class="text-ink-3"
                            >
                                Thiếu giá
                            </span>
                            <span v-else class="font-semibold">
                                {{ money(lot.hub_profit) }}
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="rows.length > 0"
            :meta="meta"
            unit="lô"
            local
            @page="(n) => (pageNo = n)"
        />
    </section>
</template>
