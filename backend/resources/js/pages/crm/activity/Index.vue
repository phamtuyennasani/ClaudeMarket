<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import DateRange from '@/components/crm/DateRange.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import FilterField from '@/components/crm/FilterField.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import { useFilters } from '@/composables/useFilters';
import { dayMonth, time } from '@/lib/format';
import { IconHistory } from '@/lib/icons';
import type { ActivityRow, Paged } from '@/types';

// T24 Nhật ký thao tác: ai làm gì, lúc nào, giá trị trước và sau. Chỉ xem.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Hệ thống' },
            { title: 'Nhật ký', href: '/activity' },
        ],
    },
});

const props = defineProps<{
    logs: Paged<ActivityRow>;
    groups: { value: string; label: string }[];
    people: { id: number; name: string; is_stall_staff: boolean }[];
    filters: {
        q: string | null;
        stall_id: string | null;
        user_id: string | null;
        group: string | null;
        from: string | null;
        to: string | null;
    };
}>();

const filters = useFilters(props.filters);

const peopleOptions = computed(() =>
    props.people.map((p) => ({
        id: p.id,
        name: p.name,
        hint: p.is_stall_staff ? 'Nhân viên sạp' : 'Đầu mối',
    })),
);

/** Trang của chứng từ mà dòng nhật ký nhắc tới, nếu có. */
function link(row: ActivityRow): string | null {
    if (row.subject_id === null) {
        return null;
    }

    switch (row.subject_type) {
        case 'receipts':
            return `/receipts/${row.subject_id}`;
        case 'lots':
            return `/stock?lot=${row.subject_id}`;
        case 'sales':
            return `/sales?sale=${row.subject_id}`;
        case 'shifts':
            return `/shifts/${row.subject_id}`;
        case 'customers':
            return `/customers/${row.subject_id}`;
        default:
            return null;
    }
}
</script>

<template>
    <Head title="Nhật ký thao tác" />

    <PageHeader
        title="Nhật ký thao tác"
        description="Ghi lại ai làm gì, lúc nào, giá trị trước và sau. Chỉ xem, không sửa và không xóa."
    />

    <section class="crm-panel overflow-hidden" style="--px: 12px; --py: 11px">
        <div class="crm-filters">
            <FilterField label="Tìm">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Mã phiếu, mã đơn, mã lô"
                    @update:model-value="filters.applyLater()"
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
            <FilterField label="Người làm" :basis="160" :max="200">
                <Combobox
                    :model-value="
                        filters.state.user_id
                            ? Number(filters.state.user_id)
                            : null
                    "
                    :options="peopleOptions"
                    placeholder="Tất cả"
                    search-label="Tìm người làm"
                    clearable
                    :panel-width="260"
                    @update:model-value="
                        (id) => filters.set('user_id', id ? String(id) : null)
                    "
                />
            </FilterField>
            <FilterField label="Loại thao tác" :basis="160" :max="200">
                <select
                    class="crm-input"
                    :value="filters.state.group ?? ''"
                    @change="
                        filters.set(
                            'group',
                            ($event.target as HTMLSelectElement).value || null,
                        )
                    "
                >
                    <option value="">Tất cả</option>
                    <option
                        v-for="group in groups"
                        :key="group.value"
                        :value="group.value"
                    >
                        {{ group.label }}
                    </option>
                </select>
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
        </div>

        <EmptyState
            v-if="logs.data.length === 0"
            :icon="IconHistory"
            :filtered="filters.active.value"
            title="Chưa có thao tác nào được ghi"
            description="Mọi thao tác trên CRM và trên ứng dụng của sạp sẽ được ghi tại đây."
            @reset="filters.reset()"
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Người làm</th>
                        <th>Sạp</th>
                        <th>Thao tác</th>
                        <th>Đối tượng</th>
                        <th>Trước</th>
                        <th>Sau</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in logs.data" :key="row.id">
                        <td>
                            {{ dayMonth(row.created_at) }}
                            {{ time(row.created_at) }}
                        </td>
                        <td>
                            <span
                                :title="
                                    row.user?.is_stall_staff
                                        ? 'Nhân viên sạp'
                                        : undefined
                                "
                            >
                                {{ row.user?.name ?? 'Hệ thống' }}
                            </span>
                        </td>
                        <td>
                            <StallCode
                                v-if="row.stall"
                                :stall="row.stall"
                                with-name
                            />
                        </td>
                        <td>
                            <span
                                class="inline-flex rounded-md bg-idle-bg px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-idle-fg"
                                :title="row.text ?? undefined"
                            >
                                {{ row.action_label }}
                            </span>
                        </td>
                        <td class="wrap">
                            <Link
                                v-if="link(row) && row.target"
                                :href="link(row)!"
                                class="crm-link"
                            >
                                {{ row.target }}
                            </Link>
                            <template v-else>{{ row.target ?? '' }}</template>
                            <span
                                v-if="row.text && !row.before && !row.after"
                                class="block text-xs text-ink-3"
                            >
                                {{ row.text }}
                            </span>
                        </td>
                        <td class="wrap max-w-64">
                            <span class="text-ink-3">{{
                                row.before ?? ''
                            }}</span>
                        </td>
                        <td class="wrap max-w-64">{{ row.after ?? '' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination v-if="logs.data.length > 0" :meta="logs.meta" unit="dòng" />
    </section>
</template>
