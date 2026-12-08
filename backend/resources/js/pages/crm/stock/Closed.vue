<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import DateField from '@/components/crm/DateField.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import FilterField from '@/components/crm/FilterField.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import type { Stat } from '@/components/crm/StatStrip.vue';
import TabBar from '@/components/crm/TabBar.vue';
import { useFilters } from '@/composables/useFilters';
import { dayMonth, fold, qty, time, today } from '@/lib/format';
import { IconClock } from '@/lib/icons';
import type { CountLine, ShiftRow } from '@/types';

// Thẻ Tồn đã chốt theo ngày: số trên sổ, số chốt và hao hụt từng lô tại lần chốt ca của một ngày.
defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kho' }, { title: 'Tồn kho', href: '/stock' }],
    },
});

const props = defineProps<{
    date: string | null;
    shifts: { shift: ShiftRow; lines: CountLine[] }[];
    filters: { stall_id: string | null; date: string | null };
}>();

const page = usePage();
const filters = useFilters(props.filters);
const term = ref('');
const onlyShrink = ref(false);

const rows = computed(() => {
    const needle = fold(term.value);

    return props.shifts.flatMap(({ shift, lines }) =>
        lines
            .filter(
                (line) =>
                    (!onlyShrink.value || line.shrink_qty > 0) &&
                    (needle === '' ||
                        fold(`${line.product_name} ${line.lot_code}`).includes(
                            needle,
                        )),
            )
            .map((line) => ({ shift, line })),
    );
});

// Các dòng đã tải hết về máy nên chia trang ngay tại đây.
const PER_PAGE = 12;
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

const all = computed(() => props.shifts.flatMap((s) => s.lines));

/** Tổng theo đơn vị gốc có nhiều hàng nhất, ví dụ "4.615 kg". */
function total(field: 'counted_qty' | 'shrink_qty'): string {
    const sums = new Map<string, number>();

    for (const line of all.value) {
        const unit = line.base_unit ?? '';
        sums.set(unit, (sums.get(unit) ?? 0) + line[field]);
    }

    const top = [...sums.entries()].sort((a, b) => b[1] - a[1])[0];

    return top ? qty(Math.round(top[1] * 10) / 10, top[0] || undefined) : '0';
}

const stats = computed<Stat[]>(() => {
    const scope = (page.props.auth.stalls ?? []).filter(
        (stall) =>
            stall.is_active &&
            (!props.filters.stall_id ||
                stall.id === Number(props.filters.stall_id)),
    );
    const closedIds = new Set(props.shifts.map((s) => s.shift.stall?.id));
    const waiting = scope.filter((stall) => !closedIds.has(stall.id));
    const shrinkLots = all.value.filter((l) => l.shrink_qty > 0).length;

    return [
        {
            label: props.date
                ? `Ca ngày ${dayMonth(props.date)}`
                : 'Ca đã chốt',
            value: `${props.shifts.length} trên ${Math.max(scope.length, props.shifts.length)} sạp đã chốt`,
            sub:
                waiting.length === 0
                    ? 'mọi sạp đã chốt'
                    : `${waiting.map((stall) => stall.name).join(', ')} chưa chốt`,
        },
        {
            label: 'Lô có tồn chốt',
            value: `${all.value.filter((l) => l.counted_qty > 0).length} lô`,
            sub: `của ${props.shifts.length} sạp đã chốt`,
        },
        {
            label: 'Tổng tồn chốt',
            value: total('counted_qty'),
            sub: 'sau khi trừ hao hụt',
        },
        {
            label: 'Hao hụt lúc chốt',
            value: total('shrink_qty'),
            sub: `${shrinkLots} lô có hao hụt`,
            tone: shrinkLots > 0 ? 'warn' : 'default',
        },
    ];
});
</script>

<template>
    <Head title="Tồn đã chốt theo ngày" />

    <PageHeader
        title="Tồn kho"
        description="Tồn của từng sạp tại lần chốt ca của một ngày đã qua"
    />

    <StatStrip :items="stats" />

    <section class="crm-panel" style="--px: 12px; --py: 11px">
        <TabBar
            :tabs="[
                { value: 'current', label: 'Tồn hiện tại' },
                { value: 'closed', label: 'Tồn đã chốt theo ngày' },
            ]"
            model-value="closed"
            @update:model-value="
                (tab) => tab === 'current' && router.visit('/stock')
            "
        />

        <div class="crm-filters">
            <FilterField label="Ca ngày" :basis="160" :max="200">
                <DateField
                    :model-value="filters.state.date ?? date"
                    label="Chọn ca ngày"
                    :max="today()"
                    @update:model-value="(day) => filters.set('date', day)"
                />
            </FilterField>
            <FilterField label="Sạp" :basis="160" :max="200">
                <StallSelect
                    :model-value="filters.state.stall_id"
                    @update:model-value="
                        (id) => filters.set('stall_id', id ? String(id) : null)
                    "
                />
            </FilterField>
            <FilterField label="Tìm sản phẩm">
                <SearchInput v-model="term" placeholder="Tên sản phẩm" />
            </FilterField>
            <label class="flex h-[34px] cursor-pointer items-center gap-2">
                <input v-model="onlyShrink" type="checkbox" />
                Chỉ lô có hao hụt
            </label>
        </div>

        <EmptyState
            v-if="shifts.length === 0"
            :icon="IconClock"
            title="Chưa có ca nào chốt trong ngày này"
            description="Chọn ngày khác, hoặc mở Ca và chốt ca để chốt thay cho sạp chưa chốt."
        />
        <EmptyState
            v-else-if="rows.length === 0"
            filtered
            @reset="
                term = '';
                onlyShrink = false;
            "
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Sạp</th>
                        <th>Sản phẩm</th>
                        <th>Lô</th>
                        <th class="r">Tồn trên sổ</th>
                        <th class="r">Tồn chốt</th>
                        <th class="r">Hao hụt</th>
                        <th>Chốt lúc</th>
                        <th>Người chốt</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="{ shift, line } in shown"
                        :key="`${shift.id}-${line.lot_id}`"
                        :title="line.note ?? undefined"
                    >
                        <td><StallCode :stall="shift.stall" with-name /></td>
                        <td>{{ line.product_name }}</td>
                        <td>
                            <Link
                                :href="`/stock?lot=${line.lot_id}`"
                                class="crm-link"
                            >
                                {{ line.lot_code ?? `Lô ${line.lot_id}` }}
                            </Link>
                        </td>
                        <td class="r">
                            {{
                                qty(line.book_qty, line.base_unit ?? undefined)
                            }}
                        </td>
                        <td class="r font-semibold">
                            {{
                                qty(
                                    line.counted_qty,
                                    line.base_unit ?? undefined,
                                )
                            }}
                        </td>
                        <td class="r">
                            <span
                                v-if="line.shrink_qty > 0"
                                class="font-medium text-danger-fg"
                            >
                                {{
                                    qty(
                                        line.shrink_qty,
                                        line.base_unit ?? undefined,
                                    )
                                }}
                            </span>
                            <span v-else class="text-ink-3">0</span>
                        </td>
                        <td>
                            <Link
                                :href="`/shifts/${shift.id}`"
                                class="hover:underline"
                            >
                                {{ dayMonth(shift.closed_at) }}
                                {{ time(shift.closed_at) }}
                            </Link>
                        </td>
                        <td>{{ shift.closed_by ?? '–' }}</td>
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
