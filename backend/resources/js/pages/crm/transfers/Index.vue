<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import TabBar from '@/components/crm/TabBar.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { dateTime, money } from '@/lib/format';
import {
    IconAlert,
    IconCheck,
    IconEye,
    IconEyeOff,
    IconWallet,
} from '@/lib/icons';
import type { PageMeta, StallRef, Tone } from '@/types';

// Chuyển khoản: thiết lập webhook SePay để app vựa biết khách đã chuyển tiền, và nhật ký các giao dịch
// ngân hàng SePay báo về. Chỉ thương lái.
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Hệ thống' },
            { title: 'Chuyển khoản', href: '/transfers' },
        ],
    },
});

type Status = 'matched' | 'unmatched' | 'outgoing';

type TransferRow = {
    id: number;
    provider_id: number;
    is_test: boolean;
    transacted_at: string | null;
    gateway: string | null;
    account_number: string | null;
    amount: number;
    transfer_type: 'in' | 'out';
    content: string | null;
    reference_code: string | null;
    status: Status;
    matched_code: string | null;
    stall: StallRef | null;
    sale: {
        id: number;
        code: string;
        customer_label: string;
        expected_amount: number;
        received_amount: number;
    } | null;
    collection: {
        id: number;
        code: string | null;
        customer_id: number;
        customer_label: string | null;
        expected_amount: number;
        received_amount: number;
    } | null;
};

const props = defineProps<{
    webhook: {
        url: string;
        key: string | null;
        key_created_at: string | null;
        last_received_at: string | null;
    };
    transfers: { data: TransferRow[]; meta: PageMeta };
    counts: Record<'all' | Status, number>;
    status: Status | null;
}>();

const action = useAction();
const showKey = ref(false);
const copied = ref<'url' | 'key' | null>(null);

const tabs = computed(() => [
    { value: null, label: 'Tất cả', count: props.counts.all },
    {
        value: 'unmatched' as const,
        label: 'Chưa khớp mã',
        count: props.counts.unmatched,
    },
    {
        value: 'matched' as const,
        label: 'Đã khớp',
        count: props.counts.matched,
    },
    {
        value: 'outgoing' as const,
        label: 'Tiền ra',
        count: props.counts.outgoing,
    },
]);

const maskedKey = computed(() =>
    props.webhook.key === null
        ? ''
        : `${'•'.repeat(12)}${props.webhook.key.slice(-4)}`,
);

function pick(status: Status | null) {
    router.get('/transfers', status === null ? {} : { status }, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}

async function copy(what: 'url' | 'key', text: string) {
    try {
        await navigator.clipboard.writeText(text);
        copied.value = what;
        window.setTimeout(() => {
            if (copied.value === what) {
                copied.value = null;
            }
        }, 2000);
    } catch {
        copied.value = null;
    }
}

async function generate() {
    if (props.webhook.key !== null) {
        const ok = await confirm({
            title: 'Tạo khóa mới?',
            body: 'Khóa đang dùng thôi có hiệu lực ngay. Phải dán khóa mới vào webhook trên SePay, nếu không app vựa sẽ không biết tiền đã về.',
            tone: 'yellow',
            icon: IconAlert,
            confirmText: 'Tạo khóa mới',
        });

        if (!ok) {
            return;
        }
    }

    action.run('post', '/transfers/key', {}, () => {
        showKey.value = true;
    });
}

async function disable() {
    const ok = await confirm({
        title: 'Tắt nhận webhook SePay?',
        body: 'SePay gửi tới sẽ bị từ chối. App vựa vẫn hiện mã QR nhưng không tự báo tiền đã về.',
        tone: 'yellow',
        icon: IconAlert,
        confirmText: 'Tắt webhook',
    });

    if (ok) {
        action.run('delete', '/transfers/key');
    }
}

function statusTone(row: TransferRow): Tone {
    if (row.is_test) {
        return 'idle';
    }

    if (row.status === 'outgoing') {
        return 'idle';
    }

    if (row.status === 'unmatched') {
        return 'warn';
    }

    const doc = row.sale ?? row.collection;

    return doc && doc.received_amount !== doc.expected_amount ? 'amber' : 'ok';
}

function statusLabel(row: TransferRow): string {
    if (row.is_test) {
        return 'Giao dịch thử';
    }

    if (row.status === 'outgoing') {
        return 'Tiền ra';
    }

    if (row.status === 'unmatched') {
        return 'Chưa khớp mã';
    }

    // So tổng các lần chuyển của chứng từ (khách chuyển thiếu rồi chuyển thêm), không so từng lần.
    const doc = row.sale ?? row.collection;

    if (doc && doc.received_amount !== doc.expected_amount) {
        return doc.received_amount < doc.expected_amount
            ? 'Khớp mã, còn thiếu'
            : 'Khớp mã, dư tiền';
    }

    return 'Đã khớp, đủ tiền';
}
</script>

<template>
    <Head title="Chuyển khoản" />

    <PageHeader
        title="Chuyển khoản"
        description="SePay báo tiền khách chuyển về tài khoản, app vựa tự chuyển sang màn đã nhận tiền"
    />

    <Banner v-if="action.message.value" tone="error">
        {{ action.message.value }}
    </Banner>

    <section class="crm-panel" data-test="sepay-webhook">
        <h2 class="crm-panel-title flex items-center gap-2 px-5 py-3.5">
            Webhook SePay
            <StatusBadge v-if="webhook.key" tone="ok" dot>Đang bật</StatusBadge>
            <StatusBadge v-else tone="idle" dot>Đang tắt</StatusBadge>
        </h2>

        <div
            class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-3.5"
        >
            <span class="flex min-w-0 flex-[1_1_280px] flex-col">
                <span class="font-medium text-ink">Địa chỉ nhận webhook</span>
                <span class="text-[13px] text-ink-3">
                    Dán vào ô URL khi thêm webhook trên my.sepay.vn.
                </span>
            </span>
            <span class="flex min-w-0 flex-[2_1_420px] items-center gap-2">
                <input
                    type="text"
                    class="crm-input font-mono text-[13px]"
                    :value="webhook.url"
                    readonly
                    aria-label="Địa chỉ nhận webhook"
                    data-test="webhook-url"
                />
                <button
                    type="button"
                    class="crm-btn crm-btn-secondary flex-none"
                    @click="copy('url', webhook.url)"
                >
                    <IconCheck v-if="copied === 'url'" />
                    {{ copied === 'url' ? 'Đã chép' : 'Chép' }}
                </button>
            </span>
        </div>

        <div
            class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-3.5"
        >
            <span class="flex min-w-0 flex-[1_1_280px] flex-col">
                <span class="font-medium text-ink">Khóa bí mật</span>
                <span class="text-[13px] text-ink-3">
                    Ở bước Bảo mật của SePay chọn HMAC-SHA256 (nên dùng) hoặc
                    API Key, rồi dán khóa này.
                    <template v-if="webhook.key_created_at">
                        Tạo lúc {{ dateTime(webhook.key_created_at) }}.
                    </template>
                </span>
            </span>
            <span
                class="flex min-w-0 flex-[2_1_420px] flex-wrap items-center gap-2"
            >
                <template v-if="webhook.key">
                    <input
                        type="text"
                        class="crm-input min-w-0 flex-1 font-mono text-[13px]"
                        :value="showKey ? webhook.key : maskedKey"
                        readonly
                        aria-label="Khóa bí mật"
                        data-test="webhook-key"
                    />
                    <button
                        type="button"
                        class="crm-btn crm-btn-secondary flex-none"
                        :aria-label="showKey ? 'Ẩn khóa' : 'Hiện khóa'"
                        @click="showKey = !showKey"
                    >
                        <IconEyeOff v-if="showKey" />
                        <IconEye v-else />
                    </button>
                    <button
                        type="button"
                        class="crm-btn crm-btn-secondary flex-none"
                        @click="copy('key', webhook.key)"
                    >
                        <IconCheck v-if="copied === 'key'" />
                        {{ copied === 'key' ? 'Đã chép' : 'Chép' }}
                    </button>
                </template>
                <button
                    type="button"
                    class="crm-btn flex-none"
                    :class="
                        webhook.key ? 'crm-btn-secondary' : 'crm-btn-primary'
                    "
                    :disabled="action.busy.value"
                    data-test="generate-key"
                    @click="generate"
                >
                    <Spinner v-if="action.busy.value" />
                    {{
                        webhook.key ? 'Tạo khóa mới' : 'Tạo khóa và bật webhook'
                    }}
                </button>
                <button
                    v-if="webhook.key"
                    type="button"
                    class="crm-btn crm-btn-danger-outline flex-none"
                    :disabled="action.busy.value"
                    @click="disable"
                >
                    Tắt
                </button>
            </span>
        </div>

        <div class="border-t border-line px-5 py-3.5 text-[13px] text-ink-2">
            <p class="mb-1.5 font-medium text-ink">Cách thiết lập trên SePay</p>
            <ol class="list-decimal space-y-1 pl-5">
                <li>
                    Liên kết tài khoản ngân hàng nhận tiền của các vựa (số tài
                    khoản nhập ở Danh mục, Vựa) vào SePay.
                </li>
                <li>
                    Vào my.sepay.vn, mục Webhooks, bấm Thêm webhook. Sự kiện:
                    tiền vào. Kiểu nội dung: application/json. Dán địa chỉ và
                    khóa ở trên.
                </li>
                <li>
                    Bật "Tự động gửi lại khi server trả lỗi": lúc máy chủ bận
                    hoặc đang cập nhật, SePay báo lại giao dịch sau một hai
                    phút, không bị sót.
                </li>
                <li>
                    Để tắt "Chỉ gửi khi có mã thanh toán" và "Lọc theo mã thanh
                    toán": SePay không nhận ra mã đơn, mã thu nợ là mã thanh
                    toán, bật lên thì tiền về không được báo.
                </li>
                <li>
                    Bấm Gửi thử trên SePay: giao dịch thử hiện trong bảng dưới
                    với nhãn Giao dịch thử là đã thông. Giao dịch thử không tính
                    vào tiền của đơn hay lần thu nợ nào.
                </li>
            </ol>
            <p class="mt-1.5 text-ink-3">
                App vựa hiện mã QR sau khi lưu đơn hoặc lần thu nợ, nội dung
                chuyển khoản là mã đơn (DB-…) hoặc mã thu nợ (TN-…). Tiền về
                khớp mã thì app tự báo đã nhận.
                <template v-if="webhook.last_received_at">
                    SePay báo giao dịch gần nhất lúc
                    {{ dateTime(webhook.last_received_at) }}.
                </template>
            </p>
        </div>
    </section>

    <section class="crm-panel" style="--px: 12px; --py: 11px">
        <TabBar :tabs="tabs" :model-value="status" @update:model-value="pick" />

        <EmptyState
            v-if="transfers.data.length === 0"
            :icon="IconWallet"
            :title="
                status === null
                    ? 'Chưa có giao dịch nào'
                    : 'Không có giao dịch nào ở mục này'
            "
            description="Tiền khách chuyển khoản về tài khoản đã liên kết SePay sẽ hiện ở đây."
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table" data-test="transfers-table">
                <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Ngân hàng</th>
                        <th class="r">Số tiền</th>
                        <th>Nội dung</th>
                        <th>Khớp với</th>
                        <th>Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in transfers.data" :key="row.id">
                        <td class="whitespace-nowrap">
                            {{ dateTime(row.transacted_at) }}
                        </td>
                        <td>
                            <span class="flex flex-col">
                                <span>{{ row.gateway ?? '–' }}</span>
                                <span
                                    v-if="row.account_number"
                                    class="text-xs text-ink-3"
                                >
                                    {{ row.account_number }}
                                </span>
                            </span>
                        </td>
                        <td class="r whitespace-nowrap">
                            <span
                                class="font-semibold"
                                :class="
                                    row.transfer_type === 'out'
                                        ? 'text-ink-3'
                                        : 'text-brand-strong'
                                "
                            >
                                {{ row.transfer_type === 'out' ? '−' : '+'
                                }}{{ money(row.amount) }}
                            </span>
                        </td>
                        <td class="max-w-[320px]">
                            <span class="line-clamp-2 break-words">
                                {{ row.content ?? '–' }}
                            </span>
                            <span
                                v-if="row.reference_code"
                                class="text-xs text-ink-3"
                            >
                                Mã GD {{ row.reference_code }}
                            </span>
                        </td>
                        <td>
                            <span
                                v-if="row.sale"
                                class="flex items-center gap-2"
                            >
                                <StallCode :stall="row.stall" />
                                <span class="flex flex-col">
                                    <Link
                                        :href="`/sales?sale=${row.sale.id}`"
                                        class="crm-link"
                                    >
                                        {{ row.sale.code }}
                                    </Link>
                                    <span class="text-xs text-ink-3">
                                        {{ row.sale.customer_label }}, đã nhận
                                        {{ money(row.sale.received_amount) }}
                                        /
                                        {{ money(row.sale.expected_amount) }}
                                    </span>
                                </span>
                            </span>
                            <span
                                v-else-if="row.collection"
                                class="flex items-center gap-2"
                            >
                                <StallCode :stall="row.stall" />
                                <span class="flex flex-col">
                                    <Link
                                        :href="`/customers/${row.collection.customer_id}`"
                                        class="crm-link"
                                    >
                                        {{ row.collection.code }}
                                    </Link>
                                    <span class="text-xs text-ink-3">
                                        Thu nợ
                                        {{ row.collection.customer_label }}, đã
                                        nhận
                                        {{
                                            money(
                                                row.collection.received_amount,
                                            )
                                        }}
                                        /
                                        {{
                                            money(
                                                row.collection.expected_amount,
                                            )
                                        }}
                                    </span>
                                </span>
                            </span>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                        <td>
                            <StatusBadge :tone="statusTone(row)">
                                {{ statusLabel(row) }}
                            </StatusBadge>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="transfers.data.length > 0"
            :meta="transfers.meta"
            unit="giao dịch"
        />
    </section>
</template>
