<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import DateRange from '@/components/crm/DateRange.vue';
import Segmented from '@/components/crm/Segmented.vue';
import { date, dayMonth, shiftDay, time, today } from '@/lib/format';
import { IconRefresh } from '@/lib/icons';
import { daysOf } from '@/lib/overview';
import type { OverviewFilters } from '@/lib/overview';

// Đầu trang của các trang Tổng quan: tên trang, kỳ đang xem so với kỳ nào, giờ cập nhật, nút tải lại; dưới là
// các nút chọn nhanh kỳ, ô khoảng ngày và chọn vựa (hoặc chọn nhà cung cấp khi trang truyền `suppliers`). Đổi bộ lọc
// thì tải lại đúng trang $path với bộ lọc mới.
const props = defineProps<{
    title: string;
    path: string;
    filters: OverviewFilters;
    /** Có danh sách này thì ô cuối là chọn nhà cung cấp thay cho chọn vựa. */
    suppliers?: { id: number; code: string; name: string }[];
}>();

const page = usePage();
const loadedAt = ref(new Date().toISOString());

function visit(params: {
    from?: string | null;
    to?: string | null;
    stall_id?: number | null;
    supplier_id?: number | null;
}) {
    const next = { ...props.filters, ...params };

    router.get(
        props.path,
        {
            ...(next.from ? { from: next.from } : {}),
            ...(next.to ? { to: next.to } : {}),
            ...(next.stall_id ? { stall_id: next.stall_id } : {}),
            ...(next.supplier_id ? { supplier_id: next.supplier_id } : {}),
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onSuccess: () => {
                loadedAt.value = new Date().toISOString();
            },
        },
    );
}

function reload() {
    router.reload({
        onSuccess: () => {
            loadedAt.value = new Date().toISOString();
        },
    });
}

// Các kỳ chọn nhanh; kỳ đang chọn không khớp kỳ nào thì không nút nào sáng.
const presets = computed(() => {
    const now = today();
    const yesterday = shiftDay(now, -1);
    const lastMonthEnd = shiftDay(`${now.slice(0, 7)}-01`, -1);

    return [
        {
            value: 'yesterday',
            label: 'Hôm qua',
            from: yesterday,
            to: yesterday,
        },
        { value: '7d', label: '7 ngày', from: shiftDay(now, -6), to: now },
        { value: '30d', label: '30 ngày', from: shiftDay(now, -29), to: now },
        {
            value: 'last-month',
            label: 'Tháng trước',
            from: `${lastMonthEnd.slice(0, 7)}-01`,
            to: lastMonthEnd,
        },
    ];
});

const preset = computed(
    () =>
        presets.value.find(
            (p) => p.from === props.filters.from && p.to === props.filters.to,
        )?.value ?? null,
);

function choosePreset(value: string | null) {
    const found = presets.value.find((p) => p.value === value);

    if (found) {
        visit({ from: found.from, to: found.to });
    }
}

const stallOptions = computed(() => [
    { value: null as number | null, label: 'Tất cả vựa' },
    ...(page.props.auth.stalls ?? [])
        .filter((s) => s.is_active || s.id === props.filters.stall_id)
        .map((s) => ({ value: s.id as number | null, label: s.name })),
]);

const dayCount = computed(
    () => daysOf(props.filters.from, props.filters.to).length,
);

const periodText = computed(() =>
    props.filters.from === props.filters.to
        ? date(props.filters.from)
        : `${date(props.filters.from)} – ${date(props.filters.to)}`,
);

const compareText = computed(() =>
    dayCount.value === 1
        ? `ngày ${dayMonth(props.filters.previous_from)}`
        : `${dayCount.value} ngày trước đó, ${dayMonth(props.filters.previous_from)} – ${dayMonth(props.filters.previous_to)}`,
);
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl leading-[1.3] font-semibold text-ink">
                {{ title }}
            </h1>
            <div class="text-[13px] text-ink-3">
                Kỳ {{ periodText }}, so với {{ compareText }}
            </div>
        </div>
        <div class="flex items-center gap-2 text-[13px] text-ink-3">
            <span class="size-2 rounded-full bg-chart-live" />
            Cập nhật lúc {{ time(loadedAt) }}
            <button
                type="button"
                data-tour="dash-refresh"
                class="crm-icon-btn-line"
                aria-label="Tải lại số liệu"
                @click="reload"
            >
                <IconRefresh />
            </button>
        </div>
    </div>

    <div data-tour="dash-filters" class="flex flex-wrap items-center gap-2.5">
        <Segmented
            :options="presets.map((p) => ({ value: p.value, label: p.label }))"
            :model-value="preset"
            @update:model-value="choosePreset"
        />
        <DateRange
            look="pill"
            :from="filters.from"
            :to="filters.to"
            :clearable="false"
            @change="(range) => visit(range)"
        />
        <span class="h-[22px] w-px bg-field" />
        <Combobox
            v-if="suppliers"
            class="w-[260px] [&>button]:h-9 [&>button]:rounded-[10px] [&>button]:px-3"
            :model-value="filters.supplier_id ?? null"
            :options="
                suppliers.map((s) => ({ id: s.id, name: s.name, hint: s.code }))
            "
            placeholder="Tất cả nhà cung cấp"
            search-label="Tìm nhà cung cấp"
            clearable
            @update:model-value="(id) => visit({ supplier_id: id })"
        />
        <Segmented
            v-else
            :options="stallOptions"
            :model-value="filters.stall_id"
            @update:model-value="(id) => visit({ stall_id: id })"
        />
    </div>
</template>
