<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import CollectDebtDialog from '@/components/crm/dialogs/CollectDebtDialog.vue';
import CustomerDialog from '@/components/crm/dialogs/CustomerDialog.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import FilterField from '@/components/crm/FilterField.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { consumeNewFlag, useFilters } from '@/composables/useFilters';
import { dayMonth, money, moneyShort, phone, time } from '@/lib/format';
import { IconEdit, IconPlus, IconUsers, IconWallet } from '@/lib/icons';
import { canAct } from '@/lib/nav';
import type { CustomerRow, Paged } from '@/types';

// T12 Khách sỉ và công nợ của vựa. Thương lái tạo, sửa khách thay vựa và thu nợ được;
// điều chỉnh nợ, đảo lần thu nằm ở Sổ nợ của từng khách.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Công nợ' },
            { title: 'Khách của vựa', href: '/customers' },
        ],
    },
});

const props = defineProps<{
    customers: Paged<CustomerRow>;
    stall_totals: {
        id: number;
        code: string;
        name: string;
        is_active: boolean;
        customers_count: number;
        owing_count: number;
        total_debt: number;
    }[];
    filters: {
        q: string | null;
        stall_id: string | null;
        owing: boolean;
        include_inactive: boolean;
    };
}>();

const page = usePage();
const mayEdit = computed(() => canAct(page.props.auth, 'customers'));
/** Thu nợ: chỉ thương lái, không cấp cho nhân viên thương lái. */
const mayCollect = computed(() => page.props.auth.user?.is_owner === true);
const filters = useFilters(props.filters);

const totalDebt = computed(() =>
    props.stall_totals.reduce((sum, s) => sum + s.total_debt, 0),
);
const totalOwing = computed(() =>
    props.stall_totals.reduce((sum, s) => sum + s.owing_count, 0),
);

const dialog = ref<{ open: boolean; customer: CustomerRow | null }>({
    open: false,
    customer: null,
});

const collecting = ref<{ open: boolean; customer: CustomerRow | null }>({
    open: false,
    customer: null,
});

onMounted(() => {
    if (consumeNewFlag() && mayEdit.value) {
        dialog.value = { open: true, customer: null };
    }
});
</script>

<template>
    <Head title="Công nợ khách của vựa" />

    <PageHeader
        title="Khách sỉ và công nợ của vựa"
        :description="`Tổng ${moneyShort(totalDebt)}, ${totalOwing} khách sỉ đang nợ. Mở Sổ nợ của khách để xem từng lần ghi nợ, thu nợ và điều chỉnh nợ.`"
    >
        <button
            v-if="mayEdit"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="dialog = { open: true, customer: null }"
        >
            <IconPlus />
            Thêm khách sỉ
        </button>
    </PageHeader>

    <div v-if="stall_totals.length > 0" class="crm-stats">
        <button
            v-for="stall in stall_totals"
            :key="stall.id"
            type="button"
            class="crm-stat text-left hover:bg-row-hover"
            :class="{
                '!bg-brand-tint': Number(filters.state.stall_id) === stall.id,
            }"
            :aria-pressed="Number(filters.state.stall_id) === stall.id"
            :title="`Lọc danh sách theo ${stall.name}`"
            @click="
                filters.set(
                    'stall_id',
                    Number(filters.state.stall_id) === stall.id
                        ? null
                        : String(stall.id),
                )
            "
        >
            <div class="crm-stat-label">
                {{ stall.name }}{{ stall.is_active ? '' : ' (đã ngừng)' }}
            </div>
            <div class="crm-stat-value">
                {{ moneyShort(stall.total_debt) }}
            </div>
            <div class="crm-stat-sub">
                {{ stall.owing_count }} khách đang nợ
            </div>
        </button>
    </div>

    <section class="crm-panel" style="--px: 14px; --py: 11px">
        <div class="crm-filters">
            <FilterField label="Tìm khách">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Tên hoặc số điện thoại"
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
            <label class="flex h-[34px] cursor-pointer items-center gap-2">
                <input
                    type="checkbox"
                    :checked="!filters.state.owing"
                    @change="
                        filters.set(
                            'owing',
                            !($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                Hiện cả khách đã hết nợ
            </label>
            <label class="flex h-[34px] cursor-pointer items-center gap-2">
                <input
                    type="checkbox"
                    :checked="filters.state.include_inactive"
                    @change="
                        filters.set(
                            'include_inactive',
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                Hiện cả khách đã ngừng
            </label>
        </div>

        <EmptyState
            v-if="customers.data.length === 0"
            :filtered="filters.active.value"
            :icon="IconUsers"
            title="Chưa có khách sỉ nào"
            description="Khách sỉ do vựa tạo trên ứng dụng, hoặc thương lái tạo thay tại đây."
            @reset="filters.reset()"
        >
            <button
                v-if="mayEdit && !filters.active.value"
                type="button"
                class="crm-btn crm-btn-primary"
                @click="dialog = { open: true, customer: null }"
            >
                <IconPlus />
                Thêm khách sỉ
            </button>
        </EmptyState>

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Khách</th>
                        <th>Vựa</th>
                        <th>Điện thoại</th>
                        <th class="r">Nợ hiện tại</th>
                        <th>Lần thu gần nhất</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in customers.data"
                        :key="row.id"
                        class="is-link"
                        :title="row.note ?? undefined"
                        @click="router.visit(`/customers/${row.id}`)"
                    >
                        <td>
                            <span class="flex items-center gap-2.5">
                                <span
                                    class="flex size-[30px] flex-none items-center justify-center rounded-full bg-idle-bg text-[11px] font-semibold text-idle-fg"
                                >
                                    {{ row.initials }}
                                </span>
                                <span class="font-medium">{{ row.name }}</span>
                                <StatusBadge v-if="!row.is_active" tone="idle">
                                    Đã ngừng
                                </StatusBadge>
                            </span>
                        </td>
                        <td><StallCode :stall="row.stall" with-name /></td>
                        <td>
                            <template v-if="row.phone">{{
                                phone(row.phone)
                            }}</template>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td class="r">
                            <span
                                v-if="row.debt_balance > 0"
                                class="font-semibold"
                            >
                                {{ money(row.debt_balance) }}
                            </span>
                            <span v-else class="text-ink-3">0đ</span>
                        </td>
                        <td>
                            <template v-if="row.last_collected_at">
                                {{ dayMonth(row.last_collected_at) }}
                                {{ time(row.last_collected_at) }}
                            </template>
                            <span v-else class="text-ink-3">Chưa thu</span>
                        </td>
                        <td class="r">
                            <span class="inline-flex items-center gap-2.5">
                                <Link
                                    :href="`/customers/${row.id}`"
                                    class="crm-link"
                                    @click.stop
                                >
                                    Sổ nợ
                                </Link>
                                <button
                                    v-if="mayEdit"
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click.stop="
                                        dialog = { open: true, customer: row }
                                    "
                                >
                                    <IconEdit />
                                    Sửa
                                </button>
                                <button
                                    v-if="
                                        mayCollect &&
                                        row.is_active &&
                                        row.debt_balance > 0
                                    "
                                    type="button"
                                    class="crm-btn crm-btn-secondary crm-btn-sm"
                                    @click.stop="
                                        collecting = {
                                            open: true,
                                            customer: row,
                                        }
                                    "
                                >
                                    <IconWallet />
                                    Thu nợ
                                </button>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="customers.data.length > 0"
            :meta="customers.meta"
            unit="khách"
        />
    </section>

    <CustomerDialog
        :open="dialog.open"
        :customer="dialog.customer"
        :stall-id="
            filters.state.stall_id ? Number(filters.state.stall_id) : null
        "
        @close="dialog.open = false"
    />
    <CollectDebtDialog
        :open="collecting.open"
        :customer="collecting.customer"
        @close="collecting.open = false"
    />
</template>
