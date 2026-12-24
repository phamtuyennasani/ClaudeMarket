<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import AdjustDebtDialog from '@/components/crm/dialogs/AdjustDebtDialog.vue';
import CollectDebtDialog from '@/components/crm/dialogs/CollectDebtDialog.vue';
import CustomerDialog from '@/components/crm/dialogs/CustomerDialog.vue';
import ReverseCollectionDialog from '@/components/crm/dialogs/ReverseCollectionDialog.vue';
import type { ReversibleCollection } from '@/components/crm/dialogs/ReverseCollectionDialog.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import OfflineMark from '@/components/crm/OfflineMark.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import PaymentProofs from '@/components/crm/PaymentProofs.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { useCrumbs } from '@/composables/useCrumbs';
import { dayMonth, money, phone, time } from '@/lib/format';
import { IconEdit, IconSliders, IconUndo, IconWallet } from '@/lib/icons';
import type { CustomerRow, Paged, PaymentProof } from '@/types';

// T13 Sổ nợ một khách. Nợ cộng dồn theo khách, không theo từng đơn.
// Thương lái thu nợ, điều chỉnh nợ và đảo lần thu tại đây; nhân viên thương lái chỉ xem.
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
        /** Ghi chú vựa nhập lúc tạo đơn. */
        note: string | null;
    } | null;
    collection: {
        id: number;
        /** Vựa thu: mã theo ca (TN-A1-111226-001). Thương lái thu trên CRM: TL-A1-231226-001. */
        code: string | null;
        amount: number;
        payment_method_label: string;
        /** Thương lái thu trên CRM và giữ tiền, không thuộc ca nào của vựa. */
        by_wholesaler: boolean;
        /** Đơn sinh ra lần thu này (tiền dư lúc thanh toán); null là vựa thu nợ riêng. */
        sale_id: number | null;
        collected_by: string | null;
        note: string | null;
        is_reversed: boolean;
        reversal_reason: string | null;
        created_at: string;
        /** Giờ máy lúc vựa thu khi mất mạng; null là gửi ngay. */
        offline_at: string | null;
        can_reverse: boolean;
        /** Ảnh chứng minh thanh toán vựa thêm ở app. */
        proofs: PaymentProof[];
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
        /** Tổng điều chỉnh từ đầu tháng: dương là tăng nợ, âm là giảm nợ. */
        adjusted: number;
        adjustments_count: number;
    };
    customer: CustomerRow;
    ledger: Paged<Entry>;
    can_edit: boolean;
    /** Thu nợ và điều chỉnh sổ nợ: chỉ thương lái. */
    can_adjust: boolean;
}>();

useCrumbs(() => [
    { title: 'Công nợ' },
    { title: 'Khách của vựa', href: '/customers' },
    { title: props.customer.name },
]);

const editing = ref(false);
const collecting = ref(false);
const adjusting = ref(false);
const reversing = ref<ReversibleCollection | null>(null);

/** Màu nhãn của từng loại dòng trên sổ, theo bộ mẫu. */
const LOOK: Record<string, string> = {
    opening: 'bg-idle-bg text-idle-fg',
    sale: 'bg-warn-bg text-warn-fg',
    collection: 'bg-brand-soft text-brand-strong',
    collection_reversal: 'bg-violet-bg text-violet-fg',
    sale_return: 'bg-teal-bg text-teal-fg',
    adjustment: 'bg-caution-bg text-caution-fg',
};

/** Số tiền có dấu: "+150.000đ" hoặc "−400.000đ". */
function signed(amount: number): string {
    return `${amount > 0 ? '+' : ''}${money(amount).replace('-', '−')}`;
}

function stamp(value: string): string {
    return `${dayMonth(value)} ${time(value)}`;
}

/** Ghi chú gõ lúc tạo đơn ghi nợ, lúc thu nợ, hoặc lý do điều chỉnh, hiện thành một dòng riêng. */
function typedNote(entry: Entry): string | null {
    if (entry.type === 'sale') {
        return entry.sale?.note ? `Ghi chú: ${entry.sale.note}` : null;
    }

    if (entry.type === 'collection' && !entry.collection?.sale_id) {
        const note = entry.collection?.note ?? entry.note;

        return note ? `Ghi chú: ${note}` : null;
    }

    if (entry.type === 'adjustment') {
        return entry.note ? `Lý do: ${entry.note}` : null;
    }

    return null;
}

function detail(entry: Entry): string {
    if (entry.type === 'collection') {
        return [
            entry.collection?.code ?? null,
            (entry.collection?.collected_by ?? entry.user)
                ? `${entry.collection?.collected_by ?? entry.user} thu${entry.collection?.by_wholesaler ? ' trên CRM' : ''}`
                : null,
            // Lần thu sinh từ tiền dư của đơn: câu do máy chủ tự ghi.
            entry.collection?.sale_id ? entry.collection.note : null,
            entry.collection?.by_wholesaler
                ? entry.collection.payment_method_label.toLowerCase()
                : null,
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

    if (entry.type === 'adjustment') {
        return `${entry.user ?? 'Thương lái'} ${entry.amount < 0 ? 'giảm nợ' : 'tăng nợ'}`;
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
        <template v-if="can_adjust && customer.is_active">
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                @click="adjusting = true"
            >
                <IconSliders />
                Điều chỉnh nợ
            </button>
            <button
                v-if="customer.debt_balance > 0"
                type="button"
                class="crm-btn crm-btn-primary"
                @click="collecting = true"
            >
                <IconWallet />
                Thu nợ
            </button>
        </template>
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
            ...(summary.adjustments_count > 0
                ? [
                      {
                          label: `Điều chỉnh từ ${dayMonth(summary.since)}`,
                          value: signed(summary.adjusted),
                          sub: `${summary.adjustments_count} lần, thương lái ghi`,
                      },
                  ]
                : []),
        ]"
    />

    <section class="crm-panel overflow-hidden" style="--px: 14px; --py: 11px">
        <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Sổ nợ</h2>
            <span class="text-xs text-ink-3">
                mới nhất ở trên; gồm cả dòng vựa ghi trên ứng dụng và dòng
                thương lái ghi tại đây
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
                        <th v-if="can_adjust" />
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
                            <p
                                v-if="typedNote(entry)"
                                class="max-w-xl text-xs break-words text-ink-3"
                            >
                                {{ typedNote(entry) }}
                            </p>
                            <div
                                v-if="
                                    entry.type === 'collection' &&
                                    entry.collection?.proofs.length
                                "
                                class="mt-0.5"
                            >
                                <PaymentProofs
                                    compact
                                    :proofs="entry.collection.proofs"
                                    :document="`lần thu ${entry.collection.code ?? ''}`"
                                />
                            </div>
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
                            {{ signed(entry.amount) }}
                        </td>
                        <td class="r font-semibold">
                            {{ money(entry.balance_after) }}
                        </td>
                        <td v-if="can_adjust" class="r">
                            <button
                                v-if="entry.collection?.can_reverse"
                                type="button"
                                class="crm-btn crm-btn-secondary crm-btn-sm"
                                :aria-label="`Đảo lần thu ${entry.collection.code ?? ''}`"
                                @click="reversing = entry.collection"
                            >
                                <IconUndo />
                                Đảo
                            </button>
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
    <CollectDebtDialog
        :open="collecting"
        :customer="customer"
        @close="collecting = false"
    />
    <AdjustDebtDialog
        :open="adjusting"
        :customer="customer"
        @close="adjusting = false"
    />
    <ReverseCollectionDialog
        :collection="reversing"
        :debt="customer.debt_balance"
        @close="reversing = null"
    />
</template>
