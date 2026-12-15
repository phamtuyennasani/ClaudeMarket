<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import CustomerDialog from '@/components/crm/dialogs/CustomerDialog.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import OfflineMark from '@/components/crm/OfflineMark.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { useCrumbs } from '@/composables/useCrumbs';
import { dayMonth, money, phone, time } from '@/lib/format';
import { IconEdit, IconWallet } from '@/lib/icons';
import type { CustomerRow, Paged } from '@/types';

// T13 Sổ nợ một khách. Nợ cộng dồn theo khách, không theo từng đơn; thương lái chỉ xem.
type Entry = {
    id: number;
    type: string;
    label: string;
    amount: number;
    balance_after: number;
    occurred_at: string;
    note: string | null;
    user: string | null;
    sale: {
        id: number;
        code: string;
        payment_status_label: string;
        /** Giờ máy lúc vựa bán khi mất mạng; null là gửi ngay. */
        offline_at: string | null;
    } | null;
    collection: {
        id: number;
        /** Mã lần thu theo ca (TN-A1-111226-001), nội dung chuyển khoản qua mã QR. */
        code: string | null;
        collected_by: string | null;
        note: string | null;
        is_reversed: boolean;
        reversal_reason: string | null;
        created_at: string;
        /** Giờ máy lúc vựa thu khi mất mạng; null là gửi ngay. */
        offline_at: string | null;
    } | null;
};

/** Dòng sổ do vựa ghi lúc mất mạng: lần thu nợ, hoặc đơn ghi nợ. Dòng đảo thu không tính. */
function offline(entry: Entry): { at: string; verb: string } | null {
    if (entry.type === 'collection' && entry.collection?.offline_at) {
        return { at: entry.collection.offline_at, verb: 'Thu' };
    }

    if (entry.type === 'sale' && entry.sale?.offline_at) {
        return { at: entry.sale.offline_at, verb: 'Bán' };
    }

    return null;
}

const props = defineProps<{
    summary: {
        since: string;
        debt_added: number;
        debt_orders: number;
        collected: number;
        collections_count: number;
        reversals_count: number;
        returned: number;
        returns_count: number;
        last_return_at: string | null;
    };
    customer: CustomerRow;
    ledger: Paged<Entry>;
    can_edit: boolean;
}>();

useCrumbs(() => [
    { title: 'Công nợ' },
    { title: 'Khách của vựa', href: '/customers' },
    { title: props.customer.name },
]);

const editing = ref(false);

/** Màu nhãn của từng loại dòng trên sổ, theo bộ mẫu. */
const LOOK: Record<string, string> = {
    opening: 'bg-idle-bg text-idle-fg',
    sale: 'bg-warn-bg text-warn-fg',
    collection: 'bg-brand-soft text-brand-strong',
    collection_reversal: 'bg-violet-bg text-violet-fg',
    sale_return: 'bg-teal-bg text-teal-fg',
};

function stamp(value: string): string {
    return `${dayMonth(value)} ${time(value)}`;
}

function detail(entry: Entry): string {
    if (entry.type === 'collection') {
        return [
            entry.collection?.code ?? null,
            (entry.collection?.collected_by ?? entry.user)
                ? `${entry.collection?.collected_by ?? entry.user} thu`
                : null,
            entry.collection?.note ?? entry.note,
            entry.collection?.is_reversed ? 'đã bị đảo' : null,
        ]
            .filter(Boolean)
            .join(', ');
    }

    if (entry.type === 'collection_reversal') {
        return [
            entry.collection?.code ? `Đảo ${entry.collection.code}` : null,
            entry.collection?.reversal_reason ?? entry.note,
        ]
            .filter(Boolean)
            .join(', ');
    }

    return entry.note ?? '';
}
</script>

<template>
    <Head :title="`Sổ nợ ${customer.name}`" />

    <PageHeader :title="customer.name">
        <template v-if="!customer.is_active" #badge>
            <StatusBadge tone="idle" class="font-semibold"
                >Đã ngừng</StatusBadge
            >
        </template>
        <template #description>
            Khách sỉ của {{ customer.stall?.name ?? 'vựa'
            }}<template v-if="customer.phone"
                >, {{ phone(customer.phone) }}</template
            >. Nợ cộng dồn theo khách, không theo từng đơn.
        </template>
        <Link
            :href="`/sales?customer_id=${customer.id}`"
            class="crm-btn crm-btn-secondary"
        >
            Xem đơn của khách
        </Link>
        <button
            v-if="can_edit"
            type="button"
            class="crm-btn crm-btn-secondary"
            @click="editing = true"
        >
            <IconEdit />
            Sửa khách
        </button>
    </PageHeader>

    <StatStrip
        :items="[
            {
                label: 'Nợ hiện tại',
                value: money(customer.debt_balance),
                sub: customer.last_collected_at
                    ? `sau lần thu ${stamp(customer.last_collected_at)}`
                    : 'chưa có lần thu nào',
            },
            {
                label: `Ghi nợ từ ${dayMonth(summary.since)}`,
                value: money(summary.debt_added),
                sub: `${summary.debt_orders} đơn có ghi nợ`,
            },
            {
                label: `Đã thu từ ${dayMonth(summary.since)}`,
                value: money(summary.collected),
                sub:
                    summary.reversals_count > 0
                        ? `${summary.collections_count} lần thu, đã trừ ${summary.reversals_count} lần đảo`
                        : `${summary.collections_count} lần thu`,
            },
            {
                label: 'Trả hàng cấn nợ',
                value: money(summary.returned),
                sub:
                    summary.returns_count === 0
                        ? 'chưa có lần nào'
                        : summary.returns_count === 1
                          ? `1 lần, ngày ${dayMonth(summary.last_return_at)}`
                          : `${summary.returns_count} lần, gần nhất ${dayMonth(summary.last_return_at)}`,
            },
        ]"
    />

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 11px">
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Sổ nợ</h2>
            <span class="text-xs text-ink-3">
                mới nhất ở trên; thu nợ và đảo thu do vựa làm trên ứng dụng
            </span>
        </div>

        <EmptyState
            v-if="ledger.data.length === 0"
            :icon="IconWallet"
            title="Sổ nợ còn trống"
            description="Khách chưa có đơn ghi nợ hay lần thu nợ nào."
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Loại</th>
                        <th>Chứng từ</th>
                        <th class="r">Phát sinh</th>
                        <th class="r">Nợ sau</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="entry in ledger.data" :key="entry.id">
                        <td>{{ stamp(entry.occurred_at) }}</td>
                        <td>
                            <span
                                class="inline-flex rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
                                :class="
                                    LOOK[entry.type] ??
                                    'bg-idle-bg text-idle-fg'
                                "
                            >
                                {{ entry.label }}
                            </span>
                        </td>
                        <td class="wrap">
                            <template v-if="entry.sale">
                                <Link
                                    :href="`/sales?sale=${entry.sale.id}`"
                                    class="crm-link"
                                >
                                    {{ entry.sale.code }}</Link
                                ><span class="text-ink-3"
                                    >,
                                    {{
                                        entry.sale.payment_status_label.toLowerCase()
                                    }}</span
                                >
                            </template>
                            <span v-if="detail(entry)">
                                {{ entry.sale ? '. ' : '' }}{{ detail(entry) }}
                            </span>
                            <span
                                v-if="
                                    !entry.sale &&
                                    !detail(entry) &&
                                    !offline(entry)
                                "
                                class="text-ink-3"
                            >
                                –
                            </span>
                            <div v-if="offline(entry)" class="mt-0.5">
                                <OfflineMark
                                    :at="offline(entry)!.at"
                                    :verb="offline(entry)!.verb"
                                    :received-at="entry.occurred_at"
                                />
                            </div>
                        </td>
                        <td
                            class="r font-medium"
                            :class="
                                entry.amount < 0
                                    ? 'text-brand-strong'
                                    : entry.amount > 0
                                      ? 'text-danger-fg'
                                      : 'text-ink-3'
                            "
                        >
                            {{ entry.amount > 0 ? '+' : ''
                            }}{{ money(entry.amount).replace('-', '−') }}
                        </td>
                        <td class="r font-semibold">
                            {{ money(entry.balance_after) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="ledger.data.length > 0"
            :meta="ledger.meta"
            unit="dòng"
        />
    </section>

    <CustomerDialog
        :open="editing"
        :customer="customer"
        @close="editing = false"
    />
</template>
