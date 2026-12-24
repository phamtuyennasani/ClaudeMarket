<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import ActivityFeed from '@/components/crm/ActivityFeed.vue';
import Banner from '@/components/crm/Banner.vue';
import ClampText from '@/components/crm/ClampText.vue';
import DetailList from '@/components/crm/DetailList.vue';
import PayDialog from '@/components/crm/dialogs/PayDialog.vue';
import type { PayItem } from '@/components/crm/dialogs/PayDialog.vue';
import Drawer from '@/components/crm/Drawer.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Segmented from '@/components/crm/Segmented.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import type { Stat } from '@/components/crm/StatStrip.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { useCrumbs } from '@/composables/useCrumbs';
import { date, dayMonth, money, qty, signed, time } from '@/lib/format';
import {
    IconAlert,
    IconCheck,
    IconEdit,
    IconHistory,
    IconImage,
    IconInfo,
    IconLeft,
    IconPlay,
    IconPlus,
    IconRight,
    IconTrash,
    IconX,
} from '@/lib/icons';
import { keys } from '@/lib/keys';
import { canAct } from '@/lib/nav';
import { PAYABLE_STATUS, RECEIPT_OVER, RECEIPT_STATUS } from '@/lib/status';
import type { ActivityRow, ReceiptStatus, StallRef, Tone } from '@/types';

// T05 Chi tiết phiếu nhập hàng, cùng các hộp H06, H07, H08, H09, H13, H14 và ngăn N04.
// Mỗi trạng thái của phiếu có một bộ chỉ số, một bộ cột và các nút riêng, theo đúng năm màn của bộ mẫu.

type Media = {
    id: number;
    type: string;
    mime: string | null;
    original_name: string | null;
    url: string;
};

type Line = {
    id: number;
    product_name: string;
    base_unit: string;
    supplier_id: number | null;
    supplier_name: string | null;
    packaging: { label: string; unit_name: string; base_qty: number };
    expected_qty: number;
    received_qty: number | null;
    short_qty: number | null;
    /** Phần vựa báo nhận nhiều hơn phiếu, chưa vào kho của phiếu này; 0 là không dư. */
    over_qty: number;
    /** Còn chờ thương lái lập phiếu cho phần dư hoặc bỏ qua. */
    over_pending: boolean;
    over_receipt: { id: number; code: string } | null;
    over_resolved_at: string | null;
    over_resolved_by: string | null;
    note: string | null;
    stall_note: string | null;
    default_sale_price: number | null;
    bao_price: number | null;
    media: Media[];
    lot: {
        id: number;
        code: string | null;
        net_received_units: number;
        adjusted_units: number;
        remaining_units: number;
        sold_units: number;
        sold_amount: number;
        avg_sale_price: number | null;
        stall_profit: number | null;
        cost_value?: number | null;
        hub_profit?: number | null;
    } | null;
    cost_price?: number | null;
    payable_paid?: boolean;
};

type PriceField = 'default_sale_price' | 'bao_price' | 'cost_price';

type Expense = {
    id: number;
    kind: string;
    amount: number;
    note: string | null;
    created_by: string | null;
    created_at: string | null;
};

type Payable = {
    supplier_id: number;
    supplier_name: string;
    lines_count: number;
    status: string;
    /** Khoản đã trả thì là số thực trả, phần nhà cung cấp bớt nằm ở discount_amount. */
    amount: number | null;
    discount_amount: number;
    paid_on: string | null;
    paid_method_label: string | null;
};

const props = defineProps<{
    receipt: {
        id: number;
        code: string;
        status: ReceiptStatus;
        status_label: string;
        stall: StallRef | null;
        receipt_date: string;
        note: string | null;
        lines_count: number;
        short_lines_count: number;
        over_lines_count: number;
        /** Phiếu gốc, chỉ có ở phiếu lập cho phần nhận dư. */
        parent: { id: number; code: string } | null;
        suppliers: string[];
        created_by: string | null;
        created_at: string | null;
        sent_at: string | null;
        received_at: string | null;
        received_by: string | null;
        received_on_behalf: boolean;
        receive_note: string | null;
        short_confirmed_at: string | null;
        completed_at: string | null;
        cancelled_at: string | null;
        cancelled_by: string | null;
        cancel_reason: string | null;
        bao_price_due_at: string | null;
        bao_missing_count: number;
        bao_price_overdue: boolean;
        lines: Line[];
        hub_profit?: { profit: number | null; missing_prices: number };
    };
    payables: Payable[] | null;
    /** Null khi người xem không có quyền giá vốn. */
    expenses: { rows: Expense[]; total: number; kinds: string[] } | null;
    history: ActivityRow[];
    can: {
        edit: boolean;
        cancel: boolean;
        receive: boolean;
        confirm_short: boolean;
        resolve_over: boolean;
        set_prices: boolean;
        set_cost: boolean;
        delete_line: boolean;
        complete: boolean;
        expenses: boolean;
    };
}>();

const page = usePage();
const seesCost = computed(() => page.props.auth.sees_cost);
const status = computed(() => props.receipt.status);
const stallName = computed(() => props.receipt.stall?.name ?? 'vựa');
const action = useAction();

useCrumbs(() => [
    { title: 'Nhập hàng' },
    { title: 'Phiếu nhập hàng', href: '/receipts' },
    { title: props.receipt.code },
]);

/** "07/12/2026 21:40", cách ghi thời điểm ở đầu trang và dải chỉ số của bộ mẫu. */
function full(value: string | null): string {
    return value ? `${date(value)} ${time(value)}` : '–';
}

function cap(text: string): string {
    return text.charAt(0).toUpperCase() + text.slice(1);
}

/** "07/12 21:40", cách ghi thời điểm ở cột lịch sử. */
function stamp(value: string): string {
    return `${dayMonth(value)} ${time(value)}`;
}

// Thanh các bước. Phiếu đã qua bước nhận hàng mà không thiếu thì bỏ bước "Nhận thiếu hàng".
const steps = computed(() => {
    const passed = ['received', 'completed'].includes(status.value);
    const wentShort =
        status.value === 'short' || props.receipt.short_confirmed_at !== null;
    const order: ReceiptStatus[] = [
        'draft',
        'waiting',
        ...(!passed || wentShort ? (['short'] as ReceiptStatus[]) : []),
        'received',
        'completed',
    ];
    const at = order.indexOf(status.value);

    return order.map((value, index) => ({
        value,
        label: RECEIPT_STATUS[value].label,
        done: at > index || status.value === 'completed',
        current: at === index && status.value !== 'completed',
    }));
});

const lots = computed(() => props.receipt.lines.filter((l) => l.lot !== null));
const baoDone = computed(
    () => lots.value.filter((l) => l.bao_price !== null).length,
);
const costDone = computed(
    () => lots.value.filter((l) => (l.cost_price ?? null) !== null).length,
);
const shortLines = computed(() =>
    props.receipt.lines.filter((l) => (l.short_qty ?? 0) > 0),
);

/** Các dòng vựa nhận dư mà chưa lập phiếu cho phần dư, cũng chưa bỏ qua. */
const overLines = computed(() =>
    props.receipt.lines.filter((l) => l.over_pending),
);

function overText(line: Line): string {
    return `${line.product_name} dư ${qty(line.over_qty, line.packaging.unit_name)}`;
}

/** Số vựa đã đếm lúc nhận hàng: phần vào kho theo phiếu cộng phần dư. */
function countedQty(line: Line): number {
    return Number(((line.received_qty ?? 0) + line.over_qty).toFixed(3));
}

const headline = computed(() => {
    const r = props.receipt;

    switch (r.status) {
        case 'draft':
            return `${stallName.value}, tạo ${full(r.created_at)}, vựa chưa thấy phiếu này`;
        case 'waiting':
            return `${stallName.value}, gửi ${full(r.sent_at)}, ${r.lines_count} dòng hàng của ${r.suppliers.join(', ') || 'chưa rõ nhà cung cấp'}`;
        case 'short':
            return `${stallName.value}, gửi ${full(r.sent_at)}, ${r.received_on_behalf ? 'nhận thay' : 'vựa nhận'} ${full(r.received_at)}${r.received_by ? ` bởi ${r.received_by}` : ''}`;
        case 'completed':
            return `${stallName.value}, nhận hàng ${full(r.received_at)}, hoàn tất ${full(r.completed_at)}`;
        case 'cancelled':
            return `${stallName.value}, tạo ${full(r.created_at)}, hủy ${full(r.cancelled_at)}${r.cancelled_by ? ` bởi ${r.cancelled_by}` : ''}`;
        default:
            return '';
    }
});

const shortText = computed(() =>
    shortLines.value
        .map((l) =>
            l.received_qty === 0
                ? `${l.product_name} không về`
                : `${l.product_name} thiếu ${qty(l.short_qty, l.packaging.unit_name)}`,
        )
        .join(', '),
);

const stats = computed<Stat[]>(() => {
    const r = props.receipt;
    const all = r.lines_count;
    const n = lots.value.length;
    const profit = r.hub_profit;

    switch (r.status) {
        case 'draft':
        case 'waiting': {
            const priced = r.lines.filter(
                (l) => l.default_sale_price !== null,
            ).length;

            return [
                {
                    label: 'Vựa nhận',
                    value: stallName.value,
                    sub: r.sent_at
                        ? `gửi ${full(r.sent_at)}`
                        : `tạo ${full(r.created_at)}`,
                },
                {
                    label: 'Số dòng hàng',
                    value: `${all} dòng`,
                    sub: `${r.suppliers.length} nhà cung cấp`,
                },
                {
                    label: 'Giá bán mặc định',
                    value:
                        priced === all
                            ? `Đủ ${all} dòng`
                            : `${priced} trên ${all} dòng`,
                    sub: 'vựa đổi được sau khi nhận',
                },
                {
                    label: seesCost.value
                        ? 'Giá cho lái và giá vốn'
                        : 'Giá cho lái',
                    value: 'Chưa nhập',
                    sub: 'nhập sau khi vựa nhận hàng',
                },
            ];
        }
        case 'short':
            return [
                {
                    label: 'Dòng đủ hàng',
                    value: `${all - shortLines.value.length} trên ${all} dòng`,
                    sub: r.received_on_behalf
                        ? 'thương lái nhận thay vựa'
                        : 'vựa đã tích Đủ',
                },
                {
                    label: 'Dòng thiếu',
                    value: `${shortLines.value.length} dòng`,
                    sub: shortText.value,
                },
                {
                    label: 'Giá cho lái',
                    value: `${baoDone.value} trên ${n} dòng`,
                    sub: r.bao_price_due_at
                        ? `${r.bao_price_overdue ? 'quá hạn từ' : 'hạn nhập'} ${date(r.bao_price_due_at)}`
                        : 'vựa nhập sau khi bán',
                    tone: r.bao_price_overdue ? 'danger' : 'default',
                },
                ...(seesCost.value
                    ? [
                          {
                              label: 'Giá vốn',
                              value: `${costDone.value} trên ${n} dòng`,
                              sub: 'nhập được sau khi xác nhận hoặc ngay bây giờ',
                          },
                      ]
                    : []),
            ];
        case 'received':
            return [
                {
                    label: 'Vựa nhận',
                    value: stallName.value,
                    sub: r.parent
                        ? `Phần nhận dư của ${r.parent.code}`
                        : `Gửi ${full(r.sent_at)}`,
                },
                {
                    label: 'Nhận hàng',
                    value: full(r.received_at),
                    sub: `${r.received_on_behalf ? `${r.received_by ?? 'Thương lái'} nhận thay vựa` : `${r.received_by ?? 'Vựa'} nhận`}${shortLines.value.length > 0 ? `, thiếu ${shortLines.value.length} dòng đã xác nhận` : ', đủ hàng'}${overLines.value.length > 0 ? `, dư ${overLines.value.length} dòng` : ''}`,
                },
                {
                    label: 'Giá cho lái',
                    value: `${baoDone.value}/${n} dòng`,
                    sub: r.bao_price_overdue
                        ? `Quá hạn từ ${full(r.bao_price_due_at)}`
                        : baoDone.value === n
                          ? 'Vựa đã nhập. Thương lái sửa được, vựa sẽ nhận thông báo'
                          : r.bao_price_due_at
                            ? `Hạn nhập ${full(r.bao_price_due_at)}`
                            : 'Vựa nhập sau khi bán',
                    tone: r.bao_price_overdue
                        ? 'danger'
                        : baoDone.value < n
                          ? 'warn'
                          : 'default',
                },
                ...(seesCost.value
                    ? [
                          {
                              label: 'Giá vốn',
                              value: `${costDone.value}/${n} dòng`,
                              sub: props.can.set_cost
                                  ? `Tab sang ô kế, ${keys.enter} xuống dòng dưới`
                                  : 'Thương lái nhập',
                              tone:
                                  costDone.value < n
                                      ? ('warn' as const)
                                      : ('default' as const),
                          },
                      ]
                    : []),
            ];
        case 'completed':
            return [
                {
                    label: 'Vựa nhận',
                    value: stallName.value,
                    sub:
                        shortLines.value.length > 0
                            ? `nhận ${n} dòng, thiếu ${shortLines.value.length} dòng`
                            : `nhận đủ ${n} dòng`,
                },
                {
                    label: 'Giá cho lái',
                    value: `Đủ ${baoDone.value} dòng`,
                    sub: 'vựa nhập sau khi bán',
                },
                ...(seesCost.value
                    ? [
                          {
                              label: 'Giá vốn',
                              value: `Đủ ${costDone.value} dòng`,
                              sub: 'thương lái nhập',
                          },
                          {
                              label: 'Lợi nhuận thương lái',
                              value: money(profit?.profit),
                              sub: 'giá cho lái trừ giá vốn, theo số thực nhận',
                              tone: 'ok' as const,
                          },
                      ]
                    : []),
            ];
        default: {
            const wasSent = r.sent_at !== null;

            return [
                {
                    label: 'Vựa nhận',
                    value: stallName.value,
                    sub: 'chưa nhận dòng nào',
                },
                {
                    label: 'Trạng thái trước khi hủy',
                    value: wasSent
                        ? RECEIPT_STATUS.waiting.label
                        : RECEIPT_STATUS.draft.label,
                    sub: wasSent
                        ? `gửi lúc ${full(r.sent_at)}`
                        : `tạo lúc ${full(r.created_at)}`,
                },
                {
                    label: 'Người hủy',
                    value: r.cancelled_by ?? '–',
                    sub: full(r.cancelled_at),
                },
                {
                    label: 'Lý do hủy',
                    value: r.cancel_reason ?? 'Không ghi',
                    sub: 'ghi khi hủy phiếu',
                },
            ];
        }
    }
});

// Các cột của bảng theo từng trạng thái.
const show = computed(() => {
    const s = status.value;
    const before = s === 'draft' || s === 'waiting';

    return {
        supplier: s !== 'completed',
        pack: before || s === 'cancelled',
        received: !before,
        result: s === 'short',
        profit: seesCost.value && (s === 'received' || s === 'completed'),
        note: before || s === 'cancelled' || s === 'short',
        media: s === 'short' || s === 'received',
        remove:
            props.can.delete_line &&
            props.receipt.lines.some((l) => l.received_qty === 0),
    };
});

/** Chú thích của cột "Bán bình quân" (rê chuột hoặc Tab vào tiêu đề cột). */
const AVG_HINT =
    'Giá vựa thực bán cho một đơn vị quy cách nhập (một thùng, một bao...), bình quân qua các đơn bán từ lô này, đã trừ hàng khách trả. "Chưa bán" là lô chưa có đơn nào.';

const priceCols = computed(() => {
    const s = status.value;
    const out: { key: PriceField | 'avg'; label: string }[] = [];

    if (s !== 'short') {
        out.push({
            key: 'default_sale_price',
            label: s === 'received' ? 'Giá mặc định' : 'Giá bán mặc định',
        });
    }

    if (s === 'received' || s === 'completed') {
        out.push({ key: 'avg', label: 'Bán bình quân' });
    }

    if (s !== 'cancelled') {
        out.push({ key: 'bao_price', label: 'Giá cho lái' });

        if (seesCost.value) {
            out.push({ key: 'cost_price', label: 'Giá vốn' });
        }
    }

    return out;
});

/** Số cột đứng trước cột lợi nhuận, để dòng tổng ở chân bảng nằm đúng cột. */
const leadCols = computed(
    () =>
        2 +
        (show.value.supplier ? 1 : 0) +
        (show.value.pack ? 1 : 0) +
        (show.value.received ? 1 : 0) +
        (show.value.result ? 1 : 0) +
        priceCols.value.length,
);

const tablePad = computed(() =>
    status.value === 'received'
        ? '--px: 10px; --py: 10px'
        : status.value === 'short'
          ? '--px: 10px; --py: 11px'
          : '--px: 12px; --py: 11px',
);

/**
 * Ghi chú cho cả phiếu: thương lái ghi lúc lập phiếu, vựa ghi lúc nhận hàng (hoặc thương lái khi nhận thay).
 * Có khi dài tới 500 ký tự nên nằm ở khối riêng, không chen vào đầu bảng hàng.
 */
const receiptNotes = computed(() => {
    const r = props.receipt;

    return [
        {
            label: 'Ghi chú của thương lái cho vựa',
            text: (r.note ?? '').trim(),
        },
        {
            label: r.received_on_behalf
                ? 'Ghi chú của thương lái lúc nhận thay'
                : 'Ghi chú của vựa lúc nhận hàng',
            text: (r.receive_note ?? '').trim(),
        },
    ].filter((note) => note.text !== '');
});

const panelNote = computed(() => {
    const r = props.receipt;

    switch (r.status) {
        case 'short':
            return overLines.value.length > 0
                ? 'dòng thiếu và dòng dư được tô nền'
                : 'dòng thiếu được tô nền';
        case 'completed':
            return r.suppliers.join(', ');
        case 'cancelled':
            return `${r.lines_count} dòng, chưa nhận`;
        default:
            return '';
    }
});

// Nhập giá tại chỗ như bộ mẫu: gõ xong rời ô (Tab, Enter) là lưu, không có nút lưu riêng.
const FIELDS: PriceField[] = ['default_sale_price', 'bao_price', 'cost_price'];
type Draft = Record<PriceField, number | null>;
const drafts = reactive<Record<number, Draft>>({});
/** Giá máy chủ đang giữ, để biết ô nào người dùng đã gõ mà chưa lưu. */
const saved: Record<number, Draft> = {};

function syncDrafts() {
    const alive = new Set(props.receipt.lines.map((l) => l.id));

    for (const key of Object.keys(drafts)) {
        if (!alive.has(Number(key))) {
            delete drafts[Number(key)];
            delete saved[Number(key)];
        }
    }

    for (const line of props.receipt.lines) {
        const next: Draft = {
            default_sale_price: line.default_sale_price,
            bao_price: line.bao_price,
            cost_price: line.cost_price ?? null,
        };
        const draft = drafts[line.id];
        const prev = saved[line.id];

        if (!draft || !prev) {
            drafts[line.id] = { ...next };
        } else {
            // Ô đang gõ dở thì giữ nguyên, chỉ cập nhật các ô chưa bị đụng tới.
            for (const field of FIELDS) {
                if (draft[field] === prev[field]) {
                    draft[field] = next[field];
                }
            }
        }

        saved[line.id] = next;
    }
}

syncDrafts();
watch(() => props.receipt.lines, syncDrafts);

function canEdit(line: Line, field: PriceField): boolean {
    if (line.lot === null) {
        return false;
    }

    if (field === 'cost_price') {
        return props.can.set_cost && !line.payable_paid;
    }

    if (field === 'default_sale_price') {
        return props.can.set_prices && line.lot.remaining_units > 0;
    }

    return props.can.set_prices;
}

// Các ô vừa đổi được gom lại và gửi từng lượt một, lượt sau chờ lượt trước xong.
const queue = new Map<number, Record<string, number | null>>();

function flush() {
    if (action.busy.value || queue.size === 0) {
        return;
    }

    const lines = [...queue.values()];
    queue.clear();
    action.run('put', `/receipts/${props.receipt.id}/prices`, { lines });
}

watch(
    () => action.busy.value,
    (busy) => {
        if (!busy) {
            flush();
        }
    },
);

async function commit(line: Line, field: PriceField) {
    const before = saved[line.id]?.[field] ?? null;
    const after = drafts[line.id][field];

    if (after === before || !canEdit(line, field)) {
        return;
    }

    // X05 và X18: sửa giá vựa đã thấy thì hỏi lại, kèm giá trước và sau.
    if (before !== null && field !== 'cost_price') {
        const isBao = field === 'bao_price';
        const ok = await confirm({
            title: isBao
                ? 'Sửa giá cho lái vựa đã nhập?'
                : 'Đổi giá bán mặc định thay vựa?',
            body: isBao
                ? 'Vựa sẽ nhận thông báo về giá mới. Lần sửa được lưu vào lịch sử thay đổi của phiếu.'
                : 'Vựa sẽ nhận thông báo. Giá mới chỉ áp dụng cho các đơn tạo sau, đơn đã bán không đổi.',
            tone: 'yellow',
            icon: IconEdit,
            confirmText: isBao ? 'Sửa giá cho lái' : 'Đổi giá',
            details: [
                isBao
                    ? {
                          label: 'Dòng hàng',
                          value: `${line.product_name}, ${props.receipt.code}`,
                      }
                    : {
                          label: 'Lô',
                          value: `${line.product_name}, ${props.receipt.code}, ${stallName.value}`,
                      },
            ],
            before: money(before),
            after: money(after),
            beforeLabel: isBao ? 'Giá vựa đã nhập' : 'Giá đang dùng',
            afterLabel: 'Giá mới',
        });

        if (!ok) {
            drafts[line.id][field] = before;

            return;
        }
    }

    const row = queue.get(line.id) ?? { line_id: line.id };
    row[field] = after;
    queue.set(line.id, row);
    flush();
}

const table = ref<HTMLElement | null>(null);

/** Enter trong ô giá: xuống cùng cột ở dòng dưới. */
function nextRow(event: KeyboardEvent, row: number, field: PriceField) {
    event.preventDefault();
    void nextTick(() => {
        for (let next = row + 1; next < props.receipt.lines.length; next++) {
            const input = table.value?.querySelector<HTMLInputElement>(
                `[data-row="${next}"] [data-cell="${field}"] input:not(:disabled)`,
            );

            if (input) {
                input.focus();
                input.select();

                return;
            }
        }

        // Hết dòng thì rời ô để giá vừa gõ được lưu.
        (event.target as HTMLElement).blur();
    });
}

/**
 * Ghi chú của một dòng: thương lái ghi cho sản phẩm lúc tạo phiếu, vựa ghi lúc nhận hàng (dòng nào cũng ghi được).
 * Hai ghi chú lưu riêng nên có cái nào hiện cái đó, có cả hai thì hiện cả hai.
 */
function lineNotes(line: Line): { by: string; text: string }[] {
    return [
        { by: 'Thương lái', text: (line.note ?? '').trim() },
        { by: 'Vựa', text: (line.stall_note ?? '').trim() },
    ].filter((note) => note.text !== '');
}

function result(line: Line): { text: string; tone: Tone } | null {
    if (line.received_qty === null) {
        return null;
    }

    if (line.received_qty === 0) {
        return { text: 'Không về hàng', tone: 'danger' };
    }

    if (line.over_qty > 0) {
        return {
            text: `Dư ${qty(line.over_qty)}`,
            tone: line.over_pending ? 'amber' : 'idle',
        };
    }

    return (line.short_qty ?? 0) > 0
        ? { text: `Thiếu ${qty(line.short_qty)}`, tone: 'warn' }
        : { text: 'Đủ', tone: 'ok' };
}

/** ", Trần Hoài 09/12 08:20" ghi sau việc đã xử lý phần dư. */
function overResolvedText(line: Line): string {
    if (!line.over_resolved_at) {
        return '';
    }

    return `, ${line.over_resolved_by ? `${line.over_resolved_by} ` : ''}${stamp(line.over_resolved_at)}`;
}

// Phần nhận dư: kho chỉ tăng theo số trên phiếu, thương lái lập phiếu mới cho phần dư hoặc bỏ qua.
const overOpen = ref(false);
const overPicked = ref<number[]>([]);

function openOver(lines: Line[]) {
    action.clear();
    overPicked.value = lines.map((l) => l.id);
    overOpen.value = true;
}

function submitOver() {
    action.run(
        'post',
        `/receipts/${props.receipt.id}/over-receipt`,
        { line_ids: overPicked.value },
        () => (overOpen.value = false),
    );
}

const dismissing = ref<Line | null>(null);
const dismissReason = ref('');

function openDismiss(line: Line) {
    action.clear();
    dismissReason.value = '';
    dismissing.value = line;
}

function submitDismiss() {
    if (!dismissing.value) {
        return;
    }

    action.run(
        'post',
        `/receipts/${props.receipt.id}/over-dismiss`,
        {
            line_ids: [dismissing.value.id],
            reason: dismissReason.value.trim(),
        },
        () => (dismissing.value = null),
    );
}

// X04 Xóa dòng không về hàng
async function deleteLine(line: Line) {
    const ok = await confirm({
        title: `Xóa dòng ${line.product_name} khỏi phiếu?`,
        body: 'Dòng này có số thực nhận bằng 0. Hàng giao bù sau phải tạo phiếu mới.',
        tone: 'red',
        confirmText: 'Xóa dòng',
        details: [
            {
                label: 'Phiếu',
                value: `${props.receipt.code}, ${stallName.value}`,
            },
            {
                label: 'Dòng hàng',
                value: `${line.product_name}, ${qty(line.expected_qty, line.packaging.unit_name)}, ${line.supplier_name ?? ''}`,
            },
        ],
    });

    if (ok) {
        action.run('delete', `/receipts/${props.receipt.id}/lines/${line.id}`);
    }
}

// H08 Hủy phiếu
const cancelOpen = ref(false);
const cancelReason = ref('');

function cancelReceipt() {
    action.run(
        'post',
        `/receipts/${props.receipt.id}/cancel`,
        { reason: cancelReason.value.trim() },
        () => (cancelOpen.value = false),
    );
}

// H14 Nhận hàng thay vựa
const receiveOpen = ref(false);
const receiveNote = ref('');
const receiveRows = reactive<
    Record<number, { full: boolean; qty: number | null }>
>({});

function openReceive() {
    action.clear();
    receiveNote.value = '';

    for (const line of props.receipt.lines) {
        receiveRows[line.id] = { full: true, qty: line.expected_qty };
    }

    receiveOpen.value = true;
}

function receivedOf(line: Line): number {
    const row = receiveRows[line.id];

    if (!row || row.full) {
        return line.expected_qty;
    }

    return Math.max(Number(row.qty) || 0, 0);
}

/** Phần nhận nhiều hơn phiếu của dòng, 0 khi đủ hoặc thiếu. */
function receivedOver(line: Line): number {
    return Math.max(
        Number((receivedOf(line) - line.expected_qty).toFixed(3)),
        0,
    );
}

function receiveResult(line: Line): {
    text: string;
    tone: Tone;
} {
    const got = receivedOf(line);

    if (receivedOver(line) > 0) {
        return { text: `Dư ${qty(receivedOver(line))}`, tone: 'amber' };
    }

    if (got >= line.expected_qty) {
        return { text: 'Đủ', tone: 'ok' };
    }

    return got === 0
        ? { text: 'Không về hàng', tone: 'danger' }
        : { text: `Thiếu ${qty(line.expected_qty - got)}`, tone: 'warn' };
}

const receiveShort = computed(() =>
    props.receipt.lines.filter((l) => receivedOf(l) < l.expected_qty),
);
const receiveOver = computed(() =>
    props.receipt.lines.filter((l) => receivedOver(l) > 0),
);

async function submitReceive() {
    // X06
    const ok = await confirm({
        title: `Xác nhận nhận hàng thay ${stallName.value}?`,
        body: 'Tồn kho của vựa tăng ngay theo số thực nhận, nhiều nhất bằng số trên phiếu. Sau bước này số thực nhận không sửa trên phiếu được, chỉ sửa bằng điều chỉnh tồn.',
        tone: 'yellow',
        confirmText: 'Xác nhận đã nhận',
        details: [
            {
                label: 'Dòng đủ',
                value: `${props.receipt.lines.length - receiveShort.value.length - receiveOver.value.length} dòng`,
            },
            {
                label: 'Dòng thiếu',
                value:
                    receiveShort.value.length === 0
                        ? 'Không có'
                        : receiveShort.value
                              .map(
                                  (l) =>
                                      `${l.product_name}, thiếu ${qty(l.expected_qty - receivedOf(l), l.packaging.unit_name)}`,
                              )
                              .join('; '),
            },
            ...(receiveOver.value.length > 0
                ? [
                      {
                          label: 'Dòng dư, chờ lập phiếu',
                          value: receiveOver.value
                              .map(
                                  (l) =>
                                      `${l.product_name}, dư ${qty(receivedOver(l), l.packaging.unit_name)}`,
                              )
                              .join('; '),
                      },
                  ]
                : []),
        ],
    });

    if (!ok) {
        return;
    }

    action.run(
        'post',
        `/receipts/${props.receipt.id}/receive`,
        {
            lines: props.receipt.lines.map((l) => ({
                line_id: l.id,
                received_qty: receivedOf(l),
            })),
            note:
                receiveNote.value.trim() === ''
                    ? null
                    : receiveNote.value.trim(),
        },
        () => (receiveOpen.value = false),
    );
}

// H06 Xác nhận phiếu thiếu hàng
const shortOpen = ref(false);
const shortDelete = ref<number[]>([]);
const emptyLines = computed(() =>
    shortLines.value.filter((l) => l.received_qty === 0),
);

function openShort() {
    action.clear();
    // Dòng không về hàng được tích sẵn để xóa khỏi phiếu, như bộ mẫu.
    shortDelete.value = emptyLines.value.map((l) => l.id);
    shortOpen.value = true;
}

function submitShort() {
    action.run(
        'post',
        `/receipts/${props.receipt.id}/confirm-short`,
        { delete_line_ids: shortDelete.value },
        () => (shortOpen.value = false),
    );
}

// H07 Hoàn tất phiếu
const completeOpen = ref(false);
const baoReady = computed(() => baoDone.value === lots.value.length);
const costReady = computed(
    () => !seesCost.value || costDone.value === lots.value.length,
);
const overReady = computed(() => overLines.value.length === 0);
const readyToComplete = computed(
    () => baoReady.value && costReady.value && overReady.value,
);

const completeHint = computed(() => {
    if (readyToComplete.value) {
        return '';
    }

    if (!overReady.value) {
        return `Cần xử lý phần nhận dư ở ${overLines.value.length} dòng`;
    }

    return baoReady.value
        ? `Cần đủ giá vốn cho ${lots.value.length - costDone.value} dòng còn lại`
        : `Cần đủ giá cho lái ở ${lots.value.length - baoDone.value} dòng còn lại`;
});

const payableText = computed(() => {
    const rows = props.payables ?? [];

    if (rows.length === 0) {
        return null;
    }

    const paid = rows.filter((row) => row.status === 'paid').length;
    const total = rows.reduce((sum, row) => sum + (row.amount ?? 0), 0);

    return `${money(total)}, ${paid === rows.length ? 'đã trả' : paid === 0 ? 'chưa trả' : `đã trả ${paid} trên ${rows.length} khoản`}`;
});

function submitComplete() {
    action.run('post', `/receipts/${props.receipt.id}/complete`, {}, () => {
        completeOpen.value = false;
    });
}

// H09 Đánh dấu đã trả ngay trên phiếu
const mayPay = computed(() => canAct(page.props.auth, 'payables'));
const paying = ref<PayItem[]>([]);

function openPay(row: Payable) {
    if (row.amount === null) {
        return;
    }

    paying.value = [
        {
            receipt_id: props.receipt.id,
            supplier_id: row.supplier_id,
            receipt_code: props.receipt.code,
            supplier_name: row.supplier_name,
            amount: row.amount,
        },
    ];
}

// Chi phí phát sinh của phiếu: thương lái ghi loại chi, số tiền, ghi chú.
const expenseOpen = ref(false);
const expenseEditing = ref<Expense | null>(null);
const expenseForm = reactive<{
    kind: string;
    amount: number | null;
    note: string;
}>({ kind: '', amount: null, note: '' });

function openExpense(row: Expense | null) {
    action.clear();
    expenseEditing.value = row;
    expenseForm.kind = row?.kind ?? '';
    expenseForm.amount = row?.amount ?? null;
    expenseForm.note = row?.note ?? '';
    expenseOpen.value = true;
}

function saveExpense() {
    const url = `/receipts/${props.receipt.id}/expenses`;
    const data = {
        kind: expenseForm.kind.trim(),
        amount: expenseForm.amount,
        note: expenseForm.note.trim() || null,
    };
    const done = () => {
        expenseOpen.value = false;
    };

    if (expenseEditing.value) {
        action.run('put', `${url}/${expenseEditing.value.id}`, data, done);
    } else {
        action.run('post', url, data, done);
    }
}

async function deleteExpense(row: Expense) {
    const ok = await confirm({
        title: `Xóa chi phí ${row.kind}?`,
        body: 'Khoản chi bị bỏ khỏi phiếu và khỏi số tổng ở Tổng quan thương lái. Lần xóa được ghi vào lịch sử của phiếu.',
        tone: 'red',
        icon: IconTrash,
        confirmText: 'Xóa chi phí',
        details: [
            { label: 'Phiếu', value: props.receipt.code },
            {
                label: 'Khoản chi',
                value: `${row.kind}, ${money(row.amount)}${row.note ? `, ${row.note}` : ''}`,
            },
        ],
    });

    if (ok) {
        action.run(
            'delete',
            `/receipts/${props.receipt.id}/expenses/${row.id}`,
        );
    }
}

// H13 Xem ảnh và video
const viewer = ref<{ line: Line; index: number } | null>(null);
const viewing = computed(() =>
    viewer.value ? viewer.value.line.media[viewer.value.index] : null,
);

function isVideo(media: Media): boolean {
    return media.type === 'video' || (media.mime ?? '').startsWith('video/');
}

function mediaLabel(line: Line): string {
    const videos = line.media.filter(isVideo).length;
    const images = line.media.length - videos;

    return [
        images > 0 ? `${images} ảnh` : null,
        videos > 0 ? `${videos} video` : null,
    ]
        .filter(Boolean)
        .join(', ');
}

function stepMedia(step: number) {
    if (!viewer.value) {
        return;
    }

    const size = viewer.value.line.media.length;
    viewer.value.index = (viewer.value.index + step + size) % size;
}

// N04 Lịch sử thay đổi
const historyOpen = ref(false);
const historyKind = ref<string | null>(null);
const historyKinds = computed(() => [
    { value: null, label: 'Tất cả' },
    { value: 'bao', label: 'Giá cho lái' },
    ...(seesCost.value
        ? [
              { value: 'cost', label: 'Giá vốn' },
              { value: 'expense', label: 'Chi phí' },
          ]
        : []),
    { value: 'qty', label: 'Số lượng' },
    { value: 'status', label: 'Trạng thái' },
]);
const historyRows = computed(() =>
    historyKind.value === null
        ? props.history
        : props.history.filter((row) => row.kind === historyKind.value),
);

/** Một dòng của khối Lịch sử trên trang: tên người làm rồi tới việc đã làm. */
function historyLine(row: ActivityRow): string {
    const text =
        row.text ?? `${row.action_label}${row.target ? ` ${row.target}` : ''}`;

    return `${row.user?.name ?? 'Hệ thống'} ${text.charAt(0).toLowerCase()}${text.slice(1)}`;
}
</script>

<template>
    <Head :title="`Phiếu ${receipt.code}`" />

    <PageHeader :title="receipt.code" :description="headline">
        <template #badge>
            <StatusBadge
                :tone="RECEIPT_STATUS[receipt.status].tone"
                :dot="status !== 'received'"
                :class="{ 'font-semibold': status !== 'received' }"
            >
                {{ RECEIPT_STATUS[receipt.status].label }}
            </StatusBadge>
            <StatusBadge
                v-if="receipt.over_lines_count > 0"
                :tone="RECEIPT_OVER.tone"
                dot
            >
                {{ RECEIPT_OVER.label }}
            </StatusBadge>
        </template>

        <span
            v-if="can.complete && completeHint"
            class="text-[13px] text-ink-3"
        >
            {{ completeHint }}
        </span>
        <button
            v-if="can.cancel"
            type="button"
            class="crm-btn crm-btn-danger-outline"
            @click="
                action.clear();
                cancelOpen = true;
            "
        >
            Hủy phiếu
        </button>
        <Link
            v-if="can.edit"
            :href="`/receipts/${receipt.id}/edit`"
            class="crm-btn crm-btn-secondary"
        >
            <IconEdit />
            Sửa phiếu
        </Link>
        <button
            v-if="status !== 'waiting' && status !== 'draft'"
            type="button"
            class="crm-btn crm-btn-secondary"
            @click="historyOpen = true"
        >
            <IconHistory />
            Lịch sử thay đổi
        </button>
        <button
            v-if="can.receive"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openReceive"
        >
            <IconCheck />
            Nhận hàng thay
        </button>
        <button
            v-if="can.confirm_short"
            type="button"
            class="crm-btn crm-btn-primary"
            @click="openShort"
        >
            <IconCheck />
            Xác nhận phiếu thiếu hàng
        </button>
        <button
            v-if="can.complete"
            type="button"
            class="crm-btn crm-btn-primary px-4"
            :disabled="!readyToComplete"
            @click="
                action.clear();
                completeOpen = true;
            "
        >
            Hoàn tất
        </button>
    </PageHeader>

    <Banner v-if="status === 'waiting'" tone="blue" title="Vựa chưa nhận hàng.">
        Ở trạng thái này thương lái còn sửa được toàn bộ phiếu, hủy phiếu, hoặc
        nhận hàng thay khi vựa không tự nhận được.
        <template v-if="can.receive" #action>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                @click="openReceive"
            >
                <IconCheck />
                Nhận hàng thay
            </button>
        </template>
    </Banner>
    <Banner
        v-else-if="status === 'short'"
        tone="warn"
        :title="`Vựa báo nhận thiếu ${shortLines.length} trên ${receipt.lines_count} dòng, đang chờ thương lái xác nhận.`"
    >
        Kiểm tra số thực nhận bên dưới rồi bấm xác nhận để phiếu chuyển sang Đã
        nhận hàng. Tồn kho của vựa đã tăng theo số thực nhận từ lúc vựa nhận.
        <template v-if="can.confirm_short" #action>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                @click="openShort"
            >
                <IconCheck />
                Xác nhận phiếu thiếu hàng
            </button>
        </template>
    </Banner>
    <Banner
        v-else-if="status === 'completed'"
        tone="locked"
        title="Phiếu đã hoàn tất, chỉ xem."
    >
        Không sửa giá cho lái và giá vốn. Tồn các lô vẫn điều chỉnh được ở trang
        Điều chỉnh tồn.
    </Banner>
    <Banner
        v-else-if="status === 'cancelled'"
        tone="locked"
        title="Phiếu đã hủy, chỉ xem."
    >
        Vựa không còn thấy phiếu này. Phiếu vẫn nằm trong danh sách ở thẻ Hủy và
        không khôi phục được; cần giao hàng thì tạo phiếu mới.
    </Banner>
    <Banner v-else-if="status === 'draft'" tone="locked" title="Phiếu nháp.">
        Vựa chưa thấy phiếu này. Tài khoản của bạn chỉ được xem.
    </Banner>

    <Banner
        v-if="overLines.length > 0"
        tone="warn"
        :title="`Vựa nhận dư so với phiếu: ${overLines.map(overText).join(', ')}.`"
    >
        Kho mới tăng theo số trên phiếu. Tạo phiếu mới để phần dư vào kho của
        vựa, hoặc bỏ qua ở từng dòng nếu vựa nhập nhầm số.
        <template v-if="can.resolve_over" #action>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                @click="openOver(overLines)"
            >
                <IconPlus />
                Tạo phiếu cho phần dư
            </button>
        </template>
    </Banner>
    <Banner
        v-if="receipt.parent && status !== 'cancelled'"
        tone="info"
        title="Phiếu lập cho phần hàng nhận dư."
    >
        Phiếu gốc là
        <Link :href="`/receipts/${receipt.parent.id}`" class="crm-link">
            {{ receipt.parent.code }}</Link
        >. Hàng đã ở vựa từ lúc nhận phiếu gốc nên phiếu này lấy ngày nhận của
        phiếu gốc và vào kho ngay, vựa chỉ cần về giá cho lái.
    </Banner>

    <ol
        v-if="status !== 'cancelled'"
        class="crm-panel flex flex-wrap items-center gap-2 px-5 py-3.5"
    >
        <template v-for="(step, index) in steps" :key="step.value">
            <li
                v-if="index > 0"
                class="h-0.5 flex-[1_1_24px]"
                :class="step.done || step.current ? 'bg-brand' : 'bg-border'"
                aria-hidden="true"
            />
            <li
                class="flex items-center gap-2"
                :class="
                    step.current
                        ? 'font-semibold text-ink'
                        : step.done
                          ? 'text-ink'
                          : 'text-ink-3'
                "
                :aria-current="step.current ? 'step' : undefined"
            >
                <span
                    class="flex size-[22px] flex-none items-center justify-center rounded-full text-xs"
                    :class="
                        step.done
                            ? 'bg-brand text-white'
                            : step.current
                              ? status === 'short'
                                  ? 'border-2 border-warn-strong bg-card font-medium text-warn-strong'
                                  : 'border-2 border-brand bg-card font-medium text-brand-strong'
                              : 'bg-idle-bg font-normal text-ink-3'
                    "
                >
                    <IconCheck v-if="step.done" width="13" height="13" />
                    <template v-else>{{ index + 1 }}</template>
                </span>
                {{ step.label }}
            </li>
        </template>
    </ol>

    <StatStrip :items="stats" />

    <section
        v-if="receiptNotes.length > 0"
        class="crm-stats"
        aria-label="Ghi chú của phiếu"
    >
        <div
            v-for="note in receiptNotes"
            :key="note.label"
            class="crm-stat flex-[1_1_320px]"
        >
            <h2 class="crm-stat-label">{{ note.label }}</h2>
            <ClampText
                :text="note.text"
                class="mt-0.5 max-w-[90ch] text-sm leading-[1.5] text-ink"
            />
        </div>
    </section>

    <Banner
        v-if="
            action.message.value &&
            !cancelOpen &&
            !receiveOpen &&
            !shortOpen &&
            !completeOpen &&
            !overOpen &&
            !dismissing &&
            !expenseOpen
        "
        tone="error"
        title="Chưa lưu được."
    >
        {{ action.message.value }}
    </Banner>

    <section
        data-tour="receipt-lines"
        class="crm-panel overflow-hidden"
        :style="tablePad"
    >
        <div class="flex flex-wrap items-baseline gap-x-2.5 px-5 py-3.5">
            <h2 class="crm-panel-title">Hàng trong phiếu</h2>
            <span v-if="panelNote" class="text-xs text-ink-3">
                {{ panelNote }}
            </span>
        </div>

        <div ref="table" class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th v-if="show.supplier">Nhà cung cấp</th>
                        <th v-if="show.pack">Quy cách và hệ số</th>
                        <th class="r">SL nhập</th>
                        <th v-if="show.received" class="r">Thực nhận</th>
                        <th v-if="show.result">Kết quả</th>
                        <th v-for="col in priceCols" :key="col.key" class="r">
                            <TooltipProvider
                                v-if="col.key === 'avg'"
                                :delay-duration="150"
                            >
                                <Tooltip>
                                    <TooltipTrigger as-child>
                                        <span
                                            class="inline-flex cursor-help items-center gap-1"
                                            tabindex="0"
                                            data-hint="avg"
                                        >
                                            {{ col.label }}
                                            <IconInfo
                                                class="size-3.5 text-ink-4"
                                            />
                                        </span>
                                    </TooltipTrigger>
                                    <TooltipContent
                                        side="top"
                                        class="max-w-72 text-left text-[13px] leading-5 font-normal"
                                    >
                                        {{ AVG_HINT }}
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                            <template v-else>{{ col.label }}</template>
                        </th>
                        <th v-if="show.profit" class="r">
                            {{
                                status === 'completed'
                                    ? 'Lợi nhuận thương lái'
                                    : 'Lợi nhuận'
                            }}
                        </th>
                        <th v-if="show.note">Ghi chú</th>
                        <th v-if="show.media">Đính kèm</th>
                        <th v-if="show.remove" />
                    </tr>
                </thead>
                <tbody>
                    <template
                        v-for="(line, row) in receipt.lines"
                        :key="line.id"
                    >
                        <tr
                            :data-row="row"
                            class="focus-within:!bg-brand-tint"
                            :class="{
                                '!bg-warn-row':
                                    line.over_pending ||
                                    (status === 'short' &&
                                        (line.short_qty ?? 0) > 0),
                            }"
                        >
                            <td>
                                <span class="font-medium">
                                    {{ line.product_name }}
                                </span>
                                <template v-if="!show.pack">
                                    <br />
                                    <span class="text-[13px] text-ink-3">
                                        {{ line.packaging.label }}
                                    </span>
                                </template>
                            </td>
                            <td v-if="show.supplier">
                                {{ line.supplier_name ?? '–' }}
                            </td>
                            <td v-if="show.pack">
                                {{ cap(line.packaging.unit_name) }},
                                {{
                                    qty(line.packaging.base_qty, line.base_unit)
                                }}
                            </td>
                            <td class="r">{{ qty(line.expected_qty) }}</td>
                            <td v-if="show.received" class="r">
                                <span
                                    v-if="line.received_qty === null"
                                    class="text-ink-3"
                                >
                                    –
                                </span>
                                <template v-else>
                                    <span
                                        :class="{
                                            'font-semibold': status === 'short',
                                        }"
                                    >
                                        {{ qty(line.received_qty) }}
                                    </span>
                                    <!-- Tiền nhà cung cấp và lợi nhuận tính theo số sau điều chỉnh. -->
                                    <div
                                        v-if="
                                            line.lot &&
                                            line.lot.adjusted_units !== 0
                                        "
                                        class="text-xs text-ink-3"
                                    >
                                        điều chỉnh
                                        {{ signed(line.lot.adjusted_units) }}
                                    </div>
                                    <div
                                        v-if="
                                            status !== 'short' &&
                                            (line.short_qty ?? 0) > 0
                                        "
                                    >
                                        <StatusBadge tone="warn">
                                            Thiếu {{ qty(line.short_qty) }}
                                        </StatusBadge>
                                    </div>
                                    <div
                                        v-if="!show.result && line.over_qty > 0"
                                    >
                                        <StatusBadge
                                            :tone="
                                                line.over_pending
                                                    ? 'amber'
                                                    : 'idle'
                                            "
                                        >
                                            Dư {{ qty(line.over_qty) }}
                                        </StatusBadge>
                                    </div>
                                </template>
                            </td>
                            <td v-if="show.result">
                                <StatusBadge
                                    v-if="result(line)"
                                    :tone="result(line)!.tone"
                                    class="font-semibold"
                                >
                                    {{ result(line)!.text }}
                                </StatusBadge>
                            </td>
                            <td
                                v-for="col in priceCols"
                                :key="col.key"
                                class="r"
                                :data-cell="col.key"
                            >
                                <template v-if="col.key === 'avg'">
                                    <span
                                        v-if="
                                            line.lot?.avg_sale_price === null ||
                                            line.lot?.avg_sale_price ===
                                                undefined
                                        "
                                        class="text-ink-4"
                                    >
                                        Chưa bán
                                    </span>
                                    <template v-else>
                                        {{ money(line.lot.avg_sale_price) }}
                                    </template>
                                </template>
                                <label
                                    v-else-if="canEdit(line, col.key)"
                                    class="inline-flex items-center gap-1"
                                    @keydown.enter="
                                        nextRow($event, row, col.key)
                                    "
                                >
                                    <MoneyInput
                                        v-model="drafts[line.id][col.key]"
                                        class="w-24"
                                        compact
                                        suffix=""
                                        placeholder="Nhập giá"
                                        :aria-label="`${col.label} ${line.product_name}`"
                                        @commit="commit(line, col.key)"
                                    />
                                    đ
                                </label>
                                <template v-else>
                                    <span
                                        v-if="(line[col.key] ?? null) === null"
                                        class="text-ink-4"
                                    >
                                        {{
                                            status === 'cancelled' ||
                                            line.received_qty === 0
                                                ? '–'
                                                : 'Chưa có'
                                        }}
                                    </span>
                                    <template v-else>
                                        {{ money(line[col.key]) }}
                                    </template>
                                </template>
                            </td>
                            <td v-if="show.profit" class="r">
                                <template v-if="line.lot === null">–</template>
                                <StatusBadge
                                    v-else-if="
                                        (line.lot.hub_profit ?? null) === null
                                    "
                                    tone="amber"
                                >
                                    Thiếu giá
                                </StatusBadge>
                                <span
                                    v-else
                                    :class="{
                                        'font-medium text-brand-strong':
                                            status === 'completed',
                                    }"
                                >
                                    {{ money(line.lot.hub_profit) }}
                                </span>
                            </td>
                            <td v-if="show.note" class="wrap max-w-64">
                                <div
                                    v-for="note in lineNotes(line)"
                                    :key="note.by"
                                    data-line-note
                                >
                                    <span class="text-ink-3"
                                        >{{ note.by }}:</span
                                    >
                                    {{ note.text }}
                                </div>
                            </td>
                            <td v-if="show.media">
                                <button
                                    v-if="line.media.length > 0"
                                    type="button"
                                    class="crm-link"
                                    @click="viewer = { line, index: 0 }"
                                >
                                    {{ mediaLabel(line) }}
                                </button>
                                <span v-else class="text-ink-3">–</span>
                            </td>
                            <td v-if="show.remove" class="r">
                                <button
                                    v-if="line.received_qty === 0"
                                    type="button"
                                    class="crm-btn crm-btn-danger-outline crm-btn-sm"
                                    @click="deleteLine(line)"
                                >
                                    Xóa dòng
                                </button>
                            </td>
                        </tr>
                        <!-- Phần nhận dư của dòng: còn chờ thì có nút lập phiếu mới, xử lý rồi thì ghi đã làm gì. -->
                        <tr
                            v-if="line.over_qty > 0"
                            class="crm-table-sub"
                            :class="{ '!bg-warn-row': line.over_pending }"
                            data-line-over
                        >
                            <td colspan="99">
                                <span
                                    class="flex flex-wrap items-center gap-x-3 gap-y-2"
                                >
                                    <span v-if="line.over_pending">
                                        Vựa nhận
                                        {{
                                            qty(
                                                countedQty(line),
                                                line.packaging.unit_name,
                                            )
                                        }}, dư
                                        {{
                                            qty(
                                                line.over_qty,
                                                line.packaging.unit_name,
                                            )
                                        }}
                                        so với phiếu, phần dư chưa vào kho.
                                    </span>
                                    <span v-else-if="line.over_receipt">
                                        Phần dư
                                        {{
                                            qty(
                                                line.over_qty,
                                                line.packaging.unit_name,
                                            )
                                        }}
                                        đã lập phiếu
                                        <Link
                                            :href="`/receipts/${line.over_receipt.id}`"
                                            class="crm-link"
                                            >{{ line.over_receipt.code }}</Link
                                        >{{ overResolvedText(line) }}
                                    </span>
                                    <span v-else>
                                        Phần dư
                                        {{
                                            qty(
                                                line.over_qty,
                                                line.packaging.unit_name,
                                            )
                                        }}
                                        đã bỏ qua, không nhập kho{{
                                            overResolvedText(line)
                                        }}
                                    </span>
                                    <template
                                        v-if="
                                            line.over_pending &&
                                            can.resolve_over
                                        "
                                    >
                                        <button
                                            type="button"
                                            class="crm-btn crm-btn-primary crm-btn-sm"
                                            @click="openOver([line])"
                                        >
                                            <IconPlus />
                                            Tạo phiếu mới
                                        </button>
                                        <button
                                            type="button"
                                            class="crm-btn crm-btn-secondary crm-btn-sm"
                                            @click="openDismiss(line)"
                                        >
                                            Bỏ qua
                                        </button>
                                    </template>
                                </span>
                            </td>
                        </tr>
                        <!-- Bảng đã nhận và đã hoàn tất không có cột Ghi chú: ghi chú của dòng nằm ở dòng phụ ngay bên dưới. -->
                        <tr
                            v-if="!show.note && lineNotes(line).length > 0"
                            class="crm-table-sub"
                        >
                            <td colspan="99">
                                <span
                                    v-for="note in lineNotes(line)"
                                    :key="note.by"
                                    data-line-note
                                    class="mr-5 inline-block"
                                >
                                    <span class="text-ink-3">
                                        {{ note.by }} ghi chú:
                                    </span>
                                    {{ note.text }}
                                </span>
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tfoot v-if="status === 'received' && show.profit">
                    <tr>
                        <td
                            :colspan="leadCols"
                            class="r border-t border-line !py-3.5 text-ink-3"
                        >
                            {{
                                receipt.hub_profit?.missing_prices
                                    ? `Lợi nhuận thương lái tạm tính, ${lots.length - receipt.hub_profit.missing_prices}/${lots.length} dòng`
                                    : 'Lợi nhuận thương lái'
                            }}
                        </td>
                        <td
                            class="r border-t border-line !py-3.5 text-base font-semibold"
                        >
                            {{ money(receipt.hub_profit?.profit) }}
                        </td>
                        <td
                            :colspan="
                                (show.media ? 1 : 0) + (show.remove ? 1 : 0)
                            "
                            class="border-t border-line"
                        />
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>

    <div v-if="status === 'short'" class="crm-note crm-note-info">
        <IconInfo />
        <span>
            Hàng giao bù sau phải tạo phiếu mới. Nếu vựa đếm sai, sửa bằng Điều
            chỉnh tồn trước khi hoàn tất phiếu. Dòng không về hàng có thể xóa
            khỏi phiếu.
        </span>
    </div>

    <section
        v-if="expenses"
        data-tour="receipt-expenses"
        class="crm-panel overflow-hidden"
        style="--px: 12px; --py: 11px"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-2.5 px-5 py-3.5"
        >
            <div class="flex items-baseline gap-2.5">
                <h2 class="crm-panel-title">Chi phí phát sinh</h2>
                <span class="text-xs text-ink-3">
                    Xe, bốc xếp, bao bì… của phiếu này, tính vào Tổng quan
                    thương lái
                </span>
            </div>
            <button
                v-if="can.expenses"
                type="button"
                class="crm-btn crm-btn-brand-outline crm-btn-sm px-3"
                @click="openExpense(null)"
            >
                <IconPlus class="size-4" />
                Thêm chi phí
            </button>
        </div>
        <div v-if="expenses.rows.length" class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Loại chi</th>
                        <th class="r">Số tiền</th>
                        <th>Ghi chú</th>
                        <th>Người ghi</th>
                        <th v-if="can.expenses" class="w-[76px]" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in expenses.rows" :key="row.id">
                        <td class="font-medium">{{ row.kind }}</td>
                        <td class="r tabular-nums">{{ money(row.amount) }}</td>
                        <td class="text-ink-2">{{ row.note ?? '' }}</td>
                        <td class="text-ink-3">
                            {{
                                [
                                    row.created_by,
                                    row.created_at
                                        ? stamp(row.created_at)
                                        : null,
                                ]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </td>
                        <td v-if="can.expenses">
                            <div class="flex justify-end gap-0.5">
                                <button
                                    type="button"
                                    class="crm-icon-btn"
                                    :aria-label="`Sửa chi phí ${row.kind}`"
                                    @click="openExpense(row)"
                                >
                                    <IconEdit class="size-4" />
                                </button>
                                <button
                                    type="button"
                                    class="crm-icon-btn hover:text-danger-fg"
                                    :aria-label="`Xóa chi phí ${row.kind}`"
                                    @click="deleteExpense(row)"
                                >
                                    <IconTrash class="size-4" />
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <td class="font-semibold">
                            Tổng {{ expenses.rows.length }} khoản
                        </td>
                        <td class="r font-semibold tabular-nums">
                            {{ money(expenses.total) }}
                        </td>
                        <td :colspan="can.expenses ? 3 : 2" />
                    </tr>
                </tfoot>
            </table>
        </div>
        <p v-else class="px-5 pb-4 text-[13px] text-ink-3">
            Chưa có khoản chi nào.
            <template v-if="can.expenses">
                Bấm “Thêm chi phí” để ghi tiền xe, bốc xếp hay các khoản khác
                của phiếu.
            </template>
        </p>
    </section>

    <div
        v-if="payables || status === 'received'"
        class="flex flex-wrap items-start gap-4"
    >
        <section
            v-if="payables"
            class="crm-panel min-w-0 flex-[3_1_520px] overflow-hidden"
            style="--px: 12px; --py: 11px"
        >
            <h2 class="crm-panel-title px-5 pt-[18px] pb-3.5">
                Khoản phải trả nhà cung cấp
            </h2>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Nhà cung cấp</th>
                            <th class="r">Số dòng</th>
                            <th class="r">Số tiền</th>
                            <th>Trạng thái</th>
                            <th v-if="payables.some((row) => row.paid_on)">
                                Ngày trả, hình thức
                            </th>
                            <th
                                v-if="
                                    mayPay &&
                                    payables.some(
                                        (row) => row.status === 'unpaid',
                                    )
                                "
                            />
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in payables" :key="row.supplier_id">
                            <td class="font-medium">
                                {{ row.supplier_name }}
                            </td>
                            <td class="r">{{ row.lines_count }}</td>
                            <td class="r">
                                <StatusBadge
                                    v-if="row.amount === null"
                                    tone="amber"
                                >
                                    Thiếu giá
                                </StatusBadge>
                                <template v-else>
                                    {{ money(row.amount) }}
                                </template>
                                <div
                                    v-if="row.discount_amount > 0"
                                    class="text-xs text-ink-3"
                                >
                                    được bớt {{ money(row.discount_amount) }}
                                </div>
                            </td>
                            <td>
                                <span
                                    v-if="row.status === 'waiting'"
                                    class="text-ink-3"
                                >
                                    Chờ đủ giá vốn
                                </span>
                                <StatusBadge
                                    v-else
                                    :tone="PAYABLE_STATUS[row.status].tone"
                                >
                                    {{ PAYABLE_STATUS[row.status].label }}
                                </StatusBadge>
                            </td>
                            <td v-if="payables.some((item) => item.paid_on)">
                                {{
                                    row.paid_on
                                        ? `${date(row.paid_on)}, ${(row.paid_method_label ?? '').toLowerCase()}`
                                        : ''
                                }}
                            </td>
                            <td
                                v-if="
                                    mayPay &&
                                    payables.some(
                                        (item) => item.status === 'unpaid',
                                    )
                                "
                                class="r"
                            >
                                <button
                                    v-if="row.status === 'unpaid'"
                                    type="button"
                                    class="crm-btn crm-btn-brand-outline crm-btn-sm px-3"
                                    @click="openPay(row)"
                                >
                                    Đánh dấu đã trả
                                </button>
                            </td>
                        </tr>
                        <tr v-if="payables.length === 0">
                            <td colspan="6" class="text-center text-ink-3">
                                Chưa có khoản nào.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section
            v-if="status === 'received'"
            data-tour="receipt-history"
            class="crm-panel flex min-w-0 flex-[2_1_360px] flex-col gap-2.5 px-5 py-4"
        >
            <h2 class="crm-panel-title">Lịch sử</h2>
            <p v-if="history.length === 0" class="text-[13px] text-ink-3">
                Chưa có thay đổi nào được ghi.
            </p>
            <div
                v-for="row in history.slice(0, 6)"
                :key="row.id"
                class="flex gap-3"
            >
                <span class="flex-[0_0_84px] text-[13px] text-ink-3">
                    {{ stamp(row.created_at) }}
                </span>
                <span class="min-w-0">{{ historyLine(row) }}</span>
            </div>
            <button
                v-if="history.length > 6"
                type="button"
                class="crm-link self-start text-[13px]"
                @click="historyOpen = true"
            >
                Xem tất cả {{ history.length }} lần thay đổi
            </button>
        </section>
    </div>

    <!-- Thêm, sửa chi phí phát sinh -->
    <Modal
        :open="expenseOpen"
        :title="
            expenseEditing ? 'Sửa chi phí phát sinh' : 'Thêm chi phí phát sinh'
        "
        :description="`${receipt.code}, ${stallName}`"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="expenseOpen = false"
    >
        <div v-if="action.errors.value.domain" class="crm-note crm-note-danger">
            <IconAlert />
            <span>{{ action.errors.value.domain }}</span>
        </div>
        <Field label="Loại chi" required :error="action.errors.value.kind">
            <input
                v-model="expenseForm.kind"
                type="text"
                maxlength="100"
                class="crm-input"
                list="receipt-expense-kinds"
                placeholder="Ví dụ: Tiền xe, Bốc xếp, Bao bì"
                autofocus
            />
            <datalist id="receipt-expense-kinds">
                <option
                    v-for="kind in expenses?.kinds ?? []"
                    :key="kind"
                    :value="kind"
                />
            </datalist>
        </Field>
        <Field label="Số tiền" required :error="action.errors.value.amount">
            <MoneyInput
                v-model="expenseForm.amount"
                :invalid="!!action.errors.value.amount"
            />
        </Field>
        <Field label="Ghi chú" :error="action.errors.value.note">
            <textarea
                v-model="expenseForm.note"
                rows="2"
                maxlength="500"
                class="crm-input"
                placeholder="Không bắt buộc"
            />
        </Field>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="expenseOpen = false"
            >
                Đóng
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="
                    action.busy.value ||
                    !expenseForm.kind.trim() ||
                    !expenseForm.amount
                "
                @click="saveExpense"
            >
                {{ expenseEditing ? 'Lưu chi phí' : 'Thêm chi phí' }}
            </button>
        </template>
    </Modal>

    <!-- H08 Hủy phiếu -->
    <Modal
        :open="cancelOpen"
        :title="`Hủy phiếu ${receipt.code}?`"
        :busy="action.busy.value"
        @close="cancelOpen = false"
    >
        <DetailList
            :rows="[
                { label: 'Vựa nhận', value: stallName },
                { label: 'Trạng thái', value: receipt.status_label },
                { label: 'Số dòng hàng', value: `${receipt.lines_count} dòng` },
            ]"
        />
        <Field
            label="Lý do hủy"
            :required="status === 'waiting'"
            :error="action.errors.value.reason ?? action.errors.value.domain"
        >
            <textarea
                v-model="cancelReason"
                rows="2"
                maxlength="500"
                class="crm-input"
                :placeholder="
                    status === 'waiting'
                        ? 'Vựa đang thấy phiếu nên cần ghi lý do'
                        : 'Không bắt buộc'
                "
            />
        </Field>
        <div class="crm-note crm-note-danger">
            <IconAlert />
            <span>
                Chỉ hủy được phiếu Lưu nháp hoặc Chờ vựa nhận hàng. Phiếu đã hủy
                vẫn nằm trong danh sách và không khôi phục được.
            </span>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="cancelOpen = false"
            >
                Giữ phiếu
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-danger"
                :disabled="action.busy.value"
                @click="cancelReceipt"
            >
                Hủy phiếu
            </button>
        </template>
    </Modal>

    <!-- H14 Nhận hàng thay vựa -->
    <Drawer
        :open="receiveOpen"
        title="Nhận hàng thay vựa"
        :description="`${receipt.code}, ${stallName}. Ghi nhận như vựa tự nhận: tồn kho tăng ngay theo số thực nhận.`"
        :width="640"
        :busy="action.busy.value"
        @close="receiveOpen = false"
    >
        <div
            v-if="action.message.value"
            class="crm-note crm-note-danger"
            role="alert"
        >
            <IconAlert />
            <span>{{ action.message.value }}</span>
        </div>
        <div
            class="-mx-5 flex-none overflow-x-auto"
            style="--px: 10px; --py: 9px"
        >
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th class="r">SL nhập</th>
                        <th>Đủ</th>
                        <th class="r">Thực nhận</th>
                        <th>Kết quả</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in receipt.lines" :key="line.id">
                        <td>
                            <span class="font-medium">
                                {{ line.product_name }}
                            </span>
                            <br />
                            <span class="text-xs text-ink-3">
                                {{ line.packaging.label }}
                            </span>
                        </td>
                        <td class="r">{{ qty(line.expected_qty) }}</td>
                        <td>
                            <input
                                v-if="receiveRows[line.id]"
                                v-model="receiveRows[line.id].full"
                                type="checkbox"
                                :aria-label="`Đủ ${line.product_name}`"
                            />
                        </td>
                        <td class="r">
                            <input
                                v-if="receiveRows[line.id]"
                                v-model.number="receiveRows[line.id].qty"
                                type="number"
                                min="0"
                                step="0.001"
                                class="crm-input ml-auto h-8 w-[84px] px-2 text-right"
                                :aria-label="`Thực nhận ${line.product_name}`"
                                :disabled="receiveRows[line.id].full"
                            />
                        </td>
                        <td>
                            <StatusBadge
                                class="font-semibold"
                                :tone="receiveResult(line).tone"
                            >
                                {{ receiveResult(line).text }}
                            </StatusBadge>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="crm-note crm-note-info">
            <IconInfo />
            <span>
                Tích Đủ khi nhận đúng số nhập. Dòng không về hàng thì nhập 0.
                Nhận nhiều hơn phiếu thì nhập đúng số đếm được: kho tăng theo số
                trên phiếu, phần dư chờ lập phiếu mới.
            </span>
        </div>
        <Field label="Ghi chú nhận hàng">
            <textarea
                v-model="receiveNote"
                rows="2"
                maxlength="500"
                class="crm-input"
            />
        </Field>
        <div v-if="receiveShort.length > 0" class="crm-note crm-note-warn">
            <IconAlert />
            <span>
                Có {{ receiveShort.length }} dòng thiếu nên phiếu sẽ sang Nhận
                thiếu hàng và chờ thương lái xác nhận.
            </span>
        </div>
        <div v-if="receiveOver.length > 0" class="crm-note crm-note-warn">
            <IconAlert />
            <span>
                Có {{ receiveOver.length }} dòng nhận dư nên phiếu sẽ có nhãn
                Nhận dư hàng, chờ thương lái lập phiếu cho phần dư.
            </span>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="receiveOpen = false"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="action.busy.value"
                @click="submitReceive"
            >
                <Spinner v-if="action.busy.value" />
                Cập nhật đã nhận hàng
            </button>
        </template>
    </Drawer>

    <!-- H06 Xác nhận phiếu thiếu hàng -->
    <Modal
        :open="shortOpen"
        title="Xác nhận phiếu thiếu hàng"
        :description="`${receipt.code}, ${stallName} nhận lúc ${full(receipt.received_at)}`"
        :width="580"
        :busy="action.busy.value"
        @close="shortOpen = false"
    >
        <div
            v-if="action.message.value"
            class="crm-note crm-note-danger"
            role="alert"
        >
            <IconAlert />
            <span>{{ action.message.value }}</span>
        </div>
        <div
            class="-mx-5 flex-none overflow-x-auto"
            style="--px: 10px; --py: 9px"
        >
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th class="r">SL nhập</th>
                        <th class="r">Thực nhận</th>
                        <th class="r">Thiếu</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in shortLines" :key="line.id">
                        <td>
                            <span class="font-medium">
                                {{ line.product_name }}
                            </span>
                            <br />
                            <span class="text-xs text-ink-3">
                                {{ line.packaging.label
                                }}<template v-if="line.supplier_name"
                                    >, {{ line.supplier_name }}</template
                                >
                            </span>
                        </td>
                        <td class="r">{{ qty(line.expected_qty) }}</td>
                        <td class="r">{{ qty(line.received_qty) }}</td>
                        <td class="r font-medium text-danger-fg">
                            {{ qty(line.short_qty) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <label
            v-for="line in emptyLines"
            :key="line.id"
            class="flex cursor-pointer items-center gap-2 text-[13.5px]"
        >
            <input v-model="shortDelete" type="checkbox" :value="line.id" />
            Xóa dòng {{ line.product_name }} không về hàng khỏi phiếu
        </label>
        <div class="crm-note crm-note-warn">
            <IconAlert />
            <span>
                Tồn kho và lợi nhuận thương lái tính theo số thực nhận. Hàng
                giao bù sau phải tạo phiếu mới.
            </span>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="shortOpen = false"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="action.busy.value"
                @click="submitShort"
            >
                <Spinner v-if="action.busy.value" />
                Xác nhận, chuyển sang Đã nhận hàng
            </button>
        </template>
    </Modal>

    <!-- Lập phiếu mới cho phần nhận dư -->
    <Modal
        :open="overOpen"
        title="Tạo phiếu cho phần nhận dư"
        :description="`Từ phiếu ${receipt.code}, ${stallName}`"
        :width="580"
        :busy="action.busy.value"
        @close="overOpen = false"
    >
        <div
            v-if="action.message.value"
            class="crm-note crm-note-danger"
            role="alert"
        >
            <IconAlert />
            <span>{{ action.message.value }}</span>
        </div>
        <div
            class="-mx-5 flex-none overflow-x-auto"
            style="--px: 10px; --py: 9px"
        >
            <table class="crm-table">
                <thead>
                    <tr>
                        <th v-if="overLines.length > 1">Chọn</th>
                        <th>Sản phẩm</th>
                        <th class="r">SL nhập</th>
                        <th class="r">Vựa nhận</th>
                        <th class="r">Phần dư</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in overLines" :key="line.id">
                        <td v-if="overLines.length > 1">
                            <input
                                v-model="overPicked"
                                type="checkbox"
                                :value="line.id"
                                :aria-label="`Đưa ${line.product_name} vào phiếu mới`"
                            />
                        </td>
                        <td>
                            <span class="font-medium">
                                {{ line.product_name }}
                            </span>
                            <br />
                            <span class="text-xs text-ink-3">
                                {{ line.packaging.label
                                }}<template v-if="line.supplier_name"
                                    >, {{ line.supplier_name }}</template
                                >
                            </span>
                        </td>
                        <td class="r">{{ qty(line.expected_qty) }}</td>
                        <td class="r">{{ qty(countedQty(line)) }}</td>
                        <td class="r font-medium text-amber-fg">
                            {{ qty(line.over_qty) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <DetailList
            :rows="[
                { label: 'Vựa nhận', value: stallName },
                {
                    label: 'Ngày nhận',
                    value: `${full(receipt.received_at)}, theo phiếu gốc`,
                },
                {
                    label: 'Nhận hàng',
                    value: 'Tự ghi đã nhận, vào kho ngay',
                },
                { label: 'Giá cho lái', value: 'Vựa tự về giá' },
                ...(seesCost
                    ? [
                          {
                              label: 'Giá vốn',
                              value: 'Để trống, nhập trên phiếu mới',
                          },
                      ]
                    : []),
            ]"
        />
        <div class="crm-note crm-note-warn">
            <IconAlert />
            <span>
                Bấm tạo là kho của vựa tăng ngay và vựa nhận thông báo để về
                giá. Phiếu này không hủy được, chỉ sửa tồn bằng Điều chỉnh tồn.
            </span>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="overOpen = false"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="action.busy.value || overPicked.length === 0"
                @click="submitOver"
            >
                <Spinner v-if="action.busy.value" />
                Tạo phiếu mới
            </button>
        </template>
    </Modal>

    <!-- Bỏ qua phần nhận dư -->
    <Modal
        :open="dismissing !== null"
        title="Bỏ qua phần nhận dư?"
        :busy="action.busy.value"
        @close="dismissing = null"
    >
        <DetailList
            v-if="dismissing"
            :rows="[
                { label: 'Phiếu', value: `${receipt.code}, ${stallName}` },
                { label: 'Phần dư', value: overText(dismissing) },
            ]"
        />
        <Field
            label="Lý do bỏ qua"
            required
            :error="action.errors.value.reason ?? action.errors.value.domain"
        >
            <textarea
                v-model="dismissReason"
                rows="2"
                maxlength="300"
                class="crm-input"
                placeholder="Ví dụ: vựa nhập nhầm số, đã trả lại hàng dư"
            />
        </Field>
        <div class="crm-note crm-note-warn">
            <IconAlert />
            <span>
                Phần dư không vào kho và không lập phiếu được nữa. Vựa nhận
                thông báo kèm lý do.
            </span>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="dismissing = null"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="action.busy.value || dismissReason.trim() === ''"
                @click="submitDismiss"
            >
                <Spinner v-if="action.busy.value" />
                Bỏ qua phần dư
            </button>
        </template>
    </Modal>

    <!-- H07 Hoàn tất phiếu -->
    <Modal
        :open="completeOpen"
        :title="`Hoàn tất phiếu ${receipt.code}`"
        :description="`${stallName}, nhận hàng ngày ${date(receipt.received_at)}`"
        :width="520"
        :busy="action.busy.value"
        @close="completeOpen = false"
    >
        <div
            v-if="action.message.value"
            class="crm-note crm-note-danger"
            role="alert"
        >
            <IconAlert />
            <span>{{ action.message.value }}</span>
        </div>
        <div class="rounded-[10px] border border-line text-[13.5px]">
            <div class="px-3 py-[9px] font-semibold">Điều kiện hoàn tất</div>
            <div
                v-for="item in [
                    {
                        label: 'Giá cho lái',
                        ok: baoReady,
                        done: baoDone,
                    },
                    ...(seesCost
                        ? [{ label: 'Giá vốn', ok: costReady, done: costDone }]
                        : []),
                ]"
                :key="item.label"
                class="flex items-center gap-2.5 border-t border-line px-3 py-[9px]"
            >
                <span
                    class="flex size-5 flex-none items-center justify-center rounded-full"
                    :class="
                        item.ok
                            ? 'bg-brand-soft text-brand-strong'
                            : 'bg-amber-bg text-amber-fg'
                    "
                >
                    <component
                        :is="item.ok ? IconCheck : IconAlert"
                        width="12"
                        height="12"
                    />
                </span>
                <span class="flex-1">{{ item.label }}</span>
                <span class="font-medium">
                    {{ item.ok ? 'Đủ' : 'Mới có' }} {{ item.done }} trên
                    {{ lots.length }} dòng
                </span>
            </div>
        </div>
        <div v-if="seesCost" class="crm-details">
            <div>
                <span>Lợi nhuận thương lái của phiếu</span>
                <span class="text-base !font-semibold">
                    {{ money(receipt.hub_profit?.profit) }}
                </span>
            </div>
            <div v-if="payableText">
                <span>Khoản phải trả nhà cung cấp</span>
                <span>{{ payableText }}</span>
            </div>
        </div>
        <div class="crm-note crm-note-warn">
            <IconAlert />
            <span>
                Hoàn tất là bước cuối. Sau đó không sửa giá cho lái và giá vốn.
                Tồn các lô vẫn điều chỉnh được ở trang Điều chỉnh tồn.
            </span>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="completeOpen = false"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-primary"
                :disabled="action.busy.value || !readyToComplete"
                @click="submitComplete"
            >
                <Spinner v-if="action.busy.value" />
                Hoàn tất phiếu
            </button>
        </template>
    </Modal>

    <!-- H09 Đánh dấu đã trả -->
    <PayDialog :open="paying.length > 0" :items="paying" @close="paying = []" />

    <!-- H13 Xem ảnh và video vựa chụp lúc nhận hàng: phủ kín màn hình, nền tối -->
    <DialogRoot
        :open="viewer !== null"
        @update:open="(value) => !value && (viewer = null)"
    >
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-50 bg-[rgba(10,24,18,0.86)]"
            />
            <DialogContent
                v-if="viewer && viewing"
                class="fixed inset-0 z-50 flex flex-col items-center gap-4 overflow-y-auto px-6 py-8 text-white outline-none"
                @keydown.left="stepMedia(-1)"
                @keydown.right="stepMedia(1)"
            >
                <div
                    class="flex w-full max-w-[980px] items-center justify-between gap-3"
                >
                    <div class="min-w-0">
                        <DialogTitle class="text-base font-semibold">
                            {{ viewer.line.product_name }},
                            {{ viewer.line.packaging.label }}
                        </DialogTitle>
                        <DialogDescription class="text-[13px] text-[#c3d3cb]">
                            {{ receipt.code }}, {{ stallName }} chụp lúc nhận
                            hàng {{ full(receipt.received_at) }}
                        </DialogDescription>
                    </div>
                    <div class="flex flex-none items-center gap-2">
                        <span class="text-[13px] text-[#c3d3cb]">
                            {{ isVideo(viewing) ? 'Video' : 'Ảnh' }}
                            {{ viewer.index + 1 }} trên
                            {{ viewer.line.media.length }}
                        </span>
                        <DialogClose
                            class="flex size-9 items-center justify-center rounded-lg bg-white/[0.14] text-white hover:bg-white/25"
                            aria-label="Đóng"
                        >
                            <IconX />
                        </DialogClose>
                    </div>
                </div>
                <div class="flex w-full max-w-[980px] items-center gap-3">
                    <button
                        type="button"
                        class="flex size-10 flex-none items-center justify-center rounded-full bg-white/[0.14] text-white hover:bg-white/25 disabled:opacity-40"
                        aria-label="Ảnh trước"
                        :disabled="viewer.line.media.length < 2"
                        @click="stepMedia(-1)"
                    >
                        <IconLeft />
                    </button>
                    <div
                        class="flex h-[min(560px,calc(100vh-260px))] min-w-0 flex-1 items-center justify-center overflow-hidden rounded-xl bg-[#1b2f26]"
                    >
                        <video
                            v-if="isVideo(viewing)"
                            :key="viewing.id"
                            :src="viewing.url"
                            controls
                            class="max-h-full max-w-full"
                        />
                        <img
                            v-else
                            :key="`image-${viewing.id}`"
                            :src="viewing.url"
                            :alt="`Ảnh ${viewer.index + 1} của ${viewer.line.product_name}`"
                            class="max-h-full max-w-full object-contain"
                        />
                    </div>
                    <button
                        type="button"
                        class="flex size-10 flex-none items-center justify-center rounded-full bg-white/[0.14] text-white hover:bg-white/25 disabled:opacity-40"
                        aria-label="Ảnh sau"
                        :disabled="viewer.line.media.length < 2"
                        @click="stepMedia(1)"
                    >
                        <IconRight />
                    </button>
                </div>
                <div class="flex flex-wrap justify-center gap-2.5">
                    <button
                        v-for="(media, index) in viewer.line.media"
                        :key="media.id"
                        type="button"
                        class="flex h-[54px] w-[72px] items-center justify-center overflow-hidden rounded-lg bg-[#2a4035] text-[#c3d3cb]"
                        :class="
                            index === viewer.index
                                ? 'shadow-[0_0_0_2px_#fff]'
                                : 'opacity-70 hover:opacity-100'
                        "
                        :aria-label="`${isVideo(media) ? 'Video' : 'Ảnh'} ${index + 1}`"
                        @click="viewer.index = index"
                    >
                        <IconPlay v-if="isVideo(media)" />
                        <img
                            v-else-if="media.url"
                            :src="media.url"
                            alt=""
                            class="size-full object-cover"
                        />
                        <IconImage v-else />
                    </button>
                </div>
                <div class="text-xs text-[#c3d3cb]">
                    Ảnh và video lưu 2 tháng kể từ ngày nhận hàng, video tối đa
                    200 MB
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>

    <!-- N04 Lịch sử thay đổi -->
    <Drawer
        :open="historyOpen"
        title="Lịch sử thay đổi"
        :description="`${receipt.code}, ${stallName}`"
        :width="540"
        @close="historyOpen = false"
    >
        <div class="flex">
            <Segmented v-model="historyKind" :options="historyKinds" />
        </div>
        <p
            v-if="historyRows.length === 0"
            class="py-10 text-center text-[13px] text-ink-3"
        >
            Không có thay đổi nào thuộc nhóm này.
        </p>
        <ActivityFeed v-else :items="historyRows" :show-stall="false" />
    </Drawer>
</template>
